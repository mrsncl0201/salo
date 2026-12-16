<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireRole(['customer']);
$errorMessage = getFlash('error');
$successMessage = getFlash('success');
$celebration = getFlash('celebration');
$replacePromptEventId = filter_var(getFlash('replace_prompt_event_id'), FILTER_VALIDATE_INT);
$preselectedServiceId = filter_var($_GET['service_id'] ?? null, FILTER_VALIDATE_INT);
$showCreateEvent = $_SERVER['REQUEST_METHOD'] === 'POST' || (bool) $preselectedServiceId;
$editingEvent = null;
$editId = filter_var($_GET['edit_id'] ?? null, FILTER_VALIDATE_INT);
$eventTypes = [];
$events = [];
$eventBookings = [];
$pickerListings = [];
$categories = [];
$selectedServiceRows = [];

$editingInvites = [];
$editingParticipants = [];
$createEventDrafts = [];

/**
 * Normalize a single event's posted form fields and selected services.
 */
function normalizeCreateEventDraft(array $raw): array
{
    $visibility = (string) ($raw['visibility'] ?? 'private');
    if (!in_array($visibility, ['private', 'open'], true)) {
        $visibility = 'private';
    }

    return [
        'event_name' => trim((string) ($raw['event_name'] ?? '')),
        'event_type_id' => filter_var($raw['event_type_id'] ?? null, FILTER_VALIDATE_INT) ?: '',
        'event_date' => trim((string) ($raw['event_date'] ?? '')),
        'guest_count' => (string) ($raw['guest_count'] ?? '1'),
        'event_location' => trim((string) ($raw['event_location'] ?? '')),
        'event_description' => trim((string) ($raw['event_description'] ?? '')),
        'visibility' => $visibility,
        'requires_approval' => $visibility === 'open' && !empty($raw['requires_approval']) ? 1 : 0,
        'services' => is_array($raw['services'] ?? null) ? $raw['services'] : [],
    ];
}

try {
    $pdo = getDbConnection();
    ensureLookupData($pdo);
    $eventTypes = $pdo->query(
        'SELECT event_type_id, type_name FROM EVENT_TYPE ORDER BY type_name'
    )->fetchAll();
    if ($editId) {
        $editingEvent = getOwnedCustomerEvent($pdo, (int) $editId, (int) $user['user_id']);
        if (!$editingEvent || !in_array($editingEvent['event_status'], ['planning', 'booked'], true)) {
            setFlash('error', 'That event is not available to edit.');
            redirect('events.php');
        }
        $showCreateEvent = true;

        $invStmt = $pdo->prepare(
            'SELECT id, invited_email, token, status, created_at, responded_at
             FROM event_invites
             WHERE event_id = :event_id
             ORDER BY created_at DESC'
        );
        $invStmt->execute([':event_id' => $editingEvent['event_id']]);
        $editingInvites = $invStmt->fetchAll();

        $partStmt = $pdo->prepare(
            'SELECT ep.id, ep.user_id, ep.status, ep.joined_at, u.first_name, u.last_name, a.email
             FROM event_participants ep
             INNER JOIN `USER` u ON u.user_id = ep.user_id
             INNER JOIN ACCOUNT a ON a.user_id = ep.user_id
             WHERE ep.event_id = :event_id
             ORDER BY (ep.status = \'pending_approval\') DESC, ep.joined_at DESC'
        );
        $partStmt->execute([':event_id' => $editingEvent['event_id']]);
        $editingParticipants = $partStmt->fetchAll();
    }
    $categories = $pdo->query(
        'SELECT category_id, category_name FROM LISTING_CATEGORY ORDER BY category_name'
    )->fetchAll();
    $pickerListings = $pdo->query(
        'SELECT l.listing_id, l.listing_name, l.price, l.pricing_type, l.location, l.image_path,
                c.category_id, c.category_name, p.business_name
         FROM LISTING l
         INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
         INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
         INNER JOIN ACCOUNT a ON a.user_id = p.user_id
         WHERE l.listing_status = \'active\'
           AND p.registration_status = \'approved\'
           AND a.account_status = \'active\'
         ORDER BY l.listing_name'
    )->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? 'create_event');

        if (!verifyCsrfToken()) {
            $errorMessage = 'Your form expired. Please try again.';
        } elseif ($action === 'create_event') {
            $rawEvents = [];
            if (isset($_POST['events']) && is_array($_POST['events'])) {
                foreach ($_POST['events'] as $rawEvent) {
                    if (is_array($rawEvent)) {
                        $rawEvents[] = $rawEvent;
                    }
                }
            } else {
                $rawEvents[] = $_POST;
            }

            if (!$rawEvents) {
                $errorMessage = 'Add at least one event to continue.';
            } elseif (count($rawEvents) > 20) {
                $errorMessage = 'You can create up to 20 events at once.';
            }

            $validatedEvents = [];
            $allTypeIds = [];
            $allServiceIds = [];

            foreach ($rawEvents as $idx => $rawEvent) {
                $draft = normalizeCreateEventDraft($rawEvent);
                $createEventDrafts[] = $draft;

                if ($errorMessage) {
                    continue;
                }

                $eventLabel = count($rawEvents) > 1 ? 'Event ' . ($idx + 1) . ': ' : '';
                $eventName = $draft['event_name'];
                $eventTypeId = filter_var($draft['event_type_id'], FILTER_VALIDATE_INT);
                $eventDate = $draft['event_date'];
                $guestCount = filter_var($draft['guest_count'], FILTER_VALIDATE_INT);
                $eventLocation = $draft['event_location'];
                $eventDescription = $draft['event_description'];

                $selectedIds = [];
                $serviceNotes = [];
                foreach ($draft['services'] as $service) {
                    if (!is_array($service)) {
                        continue;
                    }
                    $serviceId = filter_var($service['listing_id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$serviceId || in_array($serviceId, $selectedIds, true)) {
                        $errorMessage = $eventLabel . 'Remove duplicate or invalid services and try again.';
                        break;
                    }
                    $note = trim((string) ($service['booking_notes'] ?? ''));
                    if (strlen($note) > 5000) {
                        $errorMessage = $eventLabel . 'Service notes must be 5,000 characters or fewer.';
                        break;
                    }
                    $selectedIds[] = (int) $serviceId;
                    $serviceNotes[(int) $serviceId] = $note;
                    $allServiceIds[(int) $serviceId] = true;
                }

                $parsedDate = DateTime::createFromFormat('!Y-m-d', $eventDate);
                $validDate = $parsedDate && $parsedDate->format('Y-m-d') === $eventDate;

                if (!$errorMessage && (
                    $eventName === '' || strlen($eventName) > 150 || !$eventTypeId || !$validDate
                    || $eventDate < date('Y-m-d') || $guestCount === false || $guestCount < 1
                    || $guestCount > 10000 || strlen($eventLocation) > 255 || strlen($eventDescription) > 10000
                )) {
                    $errorMessage = $eventLabel . 'Please provide a name, event type, valid event date, and guest count between 1 and 10,000.';
                }

                if (!$errorMessage) {
                    $allTypeIds[(int) $eventTypeId] = true;
                    $validatedEvents[] = [
                        'event_name' => $eventName,
                        'event_type_id' => (int) $eventTypeId,
                        'event_date' => $eventDate,
                        'guest_count' => (int) $guestCount,
                        'event_location' => $eventLocation,
                        'event_description' => $eventDescription,
                        'visibility' => $draft['visibility'],
                        'requires_approval' => $draft['requires_approval'],
                        'selected_ids' => $selectedIds,
                        'service_notes' => $serviceNotes,
                    ];
                }
            }

            if (!$errorMessage && $allTypeIds) {
                $typeIds = array_keys($allTypeIds);
                $typePlaceholders = implode(',', array_fill(0, count($typeIds), '?'));
                $typeCheck = $pdo->prepare(
                    'SELECT event_type_id FROM EVENT_TYPE WHERE event_type_id IN (' . $typePlaceholders . ')'
                );
                $typeCheck->execute($typeIds);
                if (count($typeCheck->fetchAll(PDO::FETCH_COLUMN)) !== count($typeIds)) {
                    $errorMessage = 'Choose a valid event type for every event.';
                }
            }

            if (!$errorMessage && $allServiceIds) {
                $uniqueServiceIds = array_keys($allServiceIds);
                $placeholders = implode(',', array_fill(0, count($uniqueServiceIds), '?'));
                $selectedStmt = $pdo->prepare(
                    'SELECT l.listing_id
                     FROM LISTING l
                     INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
                     WHERE l.listing_id IN (' . $placeholders . ')
                       AND l.listing_status = \'active\'
                       AND p.registration_status = \'approved\''
                );
                $selectedStmt->execute($uniqueServiceIds);
                if (count($selectedStmt->fetchAll(PDO::FETCH_COLUMN)) !== count($uniqueServiceIds)) {
                    $errorMessage = 'One or more selected services are no longer available. Review your selection.';
                }
            }

            if (!$errorMessage && $validatedEvents) {
                try {
                    $pdo->beginTransaction();
                    $insertEvent = $pdo->prepare(
                        'INSERT INTO `EVENT`
                            (customer_user_id, event_type_id, event_name, event_description,
                             event_date, event_location, guest_count, visibility, requires_approval)
                         VALUES
                            (:user_id, :type_id, :event_name, :event_description,
                             :event_date, :event_location, :guest_count, :visibility, :requires_approval)'
                    );

                    $totalServiceCount = 0;
                    $createdEventIds = [];

                    foreach ($validatedEvents as $item) {
                        $insertEvent->execute([
                            ':user_id' => $user['user_id'],
                            ':type_id' => $item['event_type_id'],
                            ':event_name' => $item['event_name'],
                            ':event_description' => $item['event_description'] !== '' ? $item['event_description'] : null,
                            ':event_date' => $item['event_date'],
                            ':event_location' => $item['event_location'] !== '' ? $item['event_location'] : null,
                            ':guest_count' => $item['guest_count'],
                            ':visibility' => $item['visibility'],
                            ':requires_approval' => $item['requires_approval'],
                        ]);
                        $newEventId = (int) $pdo->lastInsertId();
                        $createdEventIds[] = $newEventId;

                        if ($item['selected_ids']) {
                            $_SESSION['service_selection'][(string) $newEventId] ??= [];
                            foreach ($item['selected_ids'] as $serviceId) {
                                $note = $item['service_notes'][$serviceId] ?? '';
                                $_SESSION['service_selection'][(string) $newEventId][(int) $serviceId] = [
                                    'notes' => $note,
                                ];
                                $totalServiceCount++;
                            }
                        }
                    }

                    $pdo->commit();
                    $createdCount = count($validatedEvents);
                    if ($createdCount === 1) {
                        if ($totalServiceCount > 0) {
                            setFlash(
                                'success',
                                sprintf(
                                    'Event created with %d draft service%s. Complete booking details (date & time) for each service to send requests.',
                                    $totalServiceCount,
                                    $totalServiceCount === 1 ? '' : 's'
                                )
                            );
                            setFlash('celebration', 'event-created');
                            redirect('events.php?edit_id=' . $createdEventIds[0] . '#event-services');
                        }
                        setFlash('success', 'Event created.');
                    } else {
                        setFlash(
                            'success',
                            $totalServiceCount > 0
                                ? sprintf(
                                    'Created %d events with %d total draft service selection%s. Open an event to complete booking details.',
                                    $createdCount,
                                    $totalServiceCount,
                                    $totalServiceCount === 1 ? '' : 's'
                                )
                                : sprintf('Created %d events.', $createdCount)
                        );
                    }
                    setFlash('celebration', 'event-created');
                    redirect('events.php');
                } catch (RuntimeException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errorMessage = $e->getMessage();
                }
            }
        }
    }

    if (!$editingEvent) {
        if (!$createEventDrafts) {
            $createEventDrafts[] = normalizeCreateEventDraft([]);
        }

        $allDraftServiceIds = [];
        foreach ($createEventDrafts as $draft) {
            foreach ($draft['services'] as $entry) {
                if (is_array($entry)) {
                    $id = filter_var($entry['listing_id'] ?? null, FILTER_VALIDATE_INT);
                    if ($id) {
                        $allDraftServiceIds[(int) $id] = true;
                    }
                }
            }
        }

        $selectedById = [];
        if ($allDraftServiceIds) {
            $ids = array_keys($allDraftServiceIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $selectedStmt = $pdo->prepare(
                'SELECT l.listing_id, l.listing_name, l.price, l.pricing_type, l.location,
                        l.listing_status, c.category_id, c.category_name,
                        p.business_name, p.registration_status, a.account_status
                 FROM LISTING l
                 INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
                 INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
                 INNER JOIN ACCOUNT a ON a.user_id = p.user_id
                 WHERE l.listing_id IN (' . $placeholders . ')'
            );
            $selectedStmt->execute($ids);
            foreach ($selectedStmt->fetchAll() as $row) {
                $selectedById[(int) $row['listing_id']] = $row;
            }
        } elseif ($preselectedServiceId) {
            $preStmt = $pdo->prepare(
                'SELECT l.listing_id, l.listing_name, l.price, l.pricing_type, l.location,
                        l.listing_status, c.category_id, c.category_name,
                        p.business_name, p.registration_status
                 FROM LISTING l
                 INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
                 INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
                 INNER JOIN ACCOUNT a ON a.user_id = p.user_id
                 WHERE l.listing_id = :listing_id
                   AND l.listing_status = \'active\'
                   AND p.registration_status = \'approved\'
                   AND a.account_status = \'active\'
                 LIMIT 1'
            );
            $preStmt->execute([':listing_id' => (int) $preselectedServiceId]);
            $preRow = $preStmt->fetch();
            if ($preRow) {
                $preRow['booking_notes'] = '';
                $createEventDrafts[0]['service_rows'][] = $preRow;
            }
        }

        foreach ($createEventDrafts as $draftIdx => $draft) {
            if (!isset($createEventDrafts[$draftIdx]['service_rows'])) {
                $createEventDrafts[$draftIdx]['service_rows'] = [];
            }
            foreach ($draft['services'] as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $id = filter_var($entry['listing_id'] ?? null, FILTER_VALIDATE_INT);
                if ($id && isset($selectedById[(int) $id])) {
                    $row = $selectedById[(int) $id];
                    $row['booking_notes'] = (string) ($entry['booking_notes'] ?? '');
                    $createEventDrafts[$draftIdx]['service_rows'][] = $row;
                }
            }
        }
    }

    $eventsStmt = $pdo->prepare(
        'SELECT e.event_id, e.event_name, e.event_description, e.event_date, e.event_location,
                e.guest_count, e.event_status, e.visibility, e.requires_approval, et.type_name,
                COUNT(b.booking_id) AS booking_count
         FROM `EVENT` e
         INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
         LEFT JOIN BOOKING b ON b.event_id = e.event_id
              AND b.booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')
         WHERE e.customer_user_id = :user_id
           AND e.deleted_at IS NULL
         GROUP BY e.event_id, e.event_name, e.event_description, e.event_date,
                  e.event_location, e.guest_count, e.event_status, e.visibility,
                  e.requires_approval, et.type_name
         ORDER BY e.event_date DESC'
    );
    $eventsStmt->execute([':user_id' => $user['user_id']]);
    $events = $eventsStmt->fetchAll();

    if ($events) {
        $bookingStmt = $pdo->prepare(
            'SELECT b.booking_id, b.event_id, b.booking_date, b.start_time, b.end_time,
                    b.agreed_price, b.booking_status,
                    b.booking_notes, l.listing_id, l.listing_name, l.image_path,
                    l.pricing_type, c.category_name, p.business_name
             FROM BOOKING b
             INNER JOIN `EVENT` e ON e.event_id = b.event_id
             INNER JOIN LISTING l ON l.listing_id = b.listing_id
             INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
             INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
             WHERE e.customer_user_id = :user_id
               AND e.deleted_at IS NULL
             ORDER BY b.created_at DESC'
        );
        $bookingStmt->execute([':user_id' => $user['user_id']]);
        foreach ($bookingStmt->fetchAll() as $booking) {
            $eventBookings[(int) $booking['event_id']][] = $booking;
        }
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Events page database error: ' . $e->getMessage());
    $events = [];
    $eventTypes = [];
    $pickerListings = [];
    $categories = [];
    $errorMessage = $errorMessage ?: 'Events are temporarily unavailable. Please try again.';
}
$pageTitle = APP_NAME . ' | My Events';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>

    <main class="dashboard-page"<?= $celebration === 'event-created' ? ' data-celebration="event-created"' : '' ?>>
        <div class="container page-stack">
            <?php if ($editingEvent): ?>
                <?php renderBreadcrumbs([['label' => 'Home', 'href' => '/index.html'], ['label' => 'My Events', 'href' => 'events.php'], ['label' => 'Edit ' . $editingEvent['event_name']]]); ?>
            <?php else: ?>
                <?php renderBreadcrumbs([['label' => 'Home', 'href' => '/index.html'], ['label' => 'My Events']]); ?>
            <?php endif; ?>
            <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
            <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>
            <?php if ($warningMessage = getFlash('warning')): ?><div class="flash-message warning" role="status"><?= h($warningMessage) ?></div><?php endif; ?>

            <div class="dashboard-hero">
                <div>
                    <?php if ($editingEvent):
                        $editingEventName = (string) ($_POST['event_name'] ?? $editingEvent['event_name'] ?? '');
                    ?>
                        <div class="event-hero-title-row" data-event-title-editor>
                            <h2 class="event-hero-title" data-event-title-display><?= h($editingEventName) ?></h2>
                            <button type="button" class="event-title-edit-btn" aria-label="Edit event name" title="Edit event name" data-event-title-edit-btn>
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 20h9"/>
                                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                </svg>
                            </button>
                            <input type="text"
                                   class="event-title-inline-input"
                                   maxlength="150"
                                   value="<?= h($editingEventName) ?>"
                                   aria-label="Event name"
                                   data-event-title-input
                                   hidden>
                        </div>
                    <?php else: ?>
                        <h2>My Events</h2>
                    <?php endif; ?>
                </div>
                <?php if (!$editingEvent): ?>
                    <button class="btn btn-primary" type="button" data-open-event-form
                            aria-expanded="<?= $showCreateEvent ? 'true' : 'false' ?>"
                            aria-controls="create-event">Plan an event</button>
                <?php endif; ?>
            </div>

            <section id="create-event" class="panel create-event-panel" tabindex="-1"<?= $showCreateEvent ? '' : ' hidden' ?>>
                <div class="panel-header">
                    <div>
                        <?php if (!$editingEvent): ?>
                            <p class="event-step-label">Plan one or multiple events</p>
                        <?php endif; ?>
                        <h3><?= $editingEvent ? 'Event details' : 'Plan your events' ?></h3>
                    </div>
                </div>
                <?php if ($eventTypes): ?>
                    <form id="<?= $editingEvent ? 'event-details' : 'create-event-form' ?>" method="POST" action="<?= $editingEvent ? 'event-actions.php' : 'events.php#create-event' ?>" class="auth-form-grid" data-event-create-form data-dirty-form>
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="<?= $editingEvent ? 'update' : 'create_event' ?>">
                        <?php if ($editingEvent): ?>
                            <input type="hidden" name="event_id" value="<?= (int) $editingEvent['event_id'] ?>">
                            <input type="hidden" id="event_name" name="event_name" value="<?= h($editingEventName) ?>" data-event-title-hidden>
                            <div class="field-group">
                                <label for="event_type_id">Event type</label>
                                <select id="event_type_id" name="event_type_id" data-event-type-select required>
                                    <option value="">Select event type</option>
                                    <?php foreach ($eventTypes as $type): ?>
                                        <option value="<?= (int) $type['event_type_id'] ?>"
                                                data-default-visibility="<?= h(defaultEventVisibility($type['type_name'])) ?>"
                                                <?= (string) ($_POST['event_type_id'] ?? $editingEvent['event_type_id'] ?? '') === (string) $type['event_type_id'] ? 'selected' : '' ?>><?= h($type['type_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field-group">
                                <label for="event_date">Event date</label>
                                <input id="event_date" name="event_date" type="date" min="<?= h(date('Y-m-d')) ?>" value="<?= h($_POST['event_date'] ?? $editingEvent['event_date'] ?? '') ?>" required>
                            </div>
                            <div class="field-group">
                                <label for="guest_count">Guest count</label>
                                <input id="guest_count" name="guest_count" type="number" min="1" max="10000" value="<?= h($_POST['guest_count'] ?? $editingEvent['guest_count'] ?? '1') ?>" required>
                            </div>
                            <div class="field-group">
                                <label for="event_location">Location</label>
                                <input id="event_location" name="event_location" type="text" maxlength="255" value="<?= h($_POST['event_location'] ?? $editingEvent['event_location'] ?? '') ?>">
                            </div>
                            <?php
                            $currentVisibility = (string) ($_POST['visibility'] ?? $editingEvent['visibility'] ?? 'private');
                            $currentRequiresApproval = !empty($_POST)
                                ? !empty($_POST['requires_approval'])
                                : !empty($editingEvent['requires_approval']);
                            ?>
                            <div class="field-group field-full">
                                <span class="field-label-text">Who can attend?</span>
                                <div class="visibility-options" data-visibility-group>
                                    <label class="visibility-card">
                                        <input type="radio" name="visibility" value="private" <?= $currentVisibility === 'private' ? 'checked' : '' ?>>
                                        <div>
                                            <strong>Invitation only</strong>
                                            <span>Only people you invite can see and join this event.</span>
                                        </div>
                                    </label>
                                    <label class="visibility-card">
                                        <input type="radio" name="visibility" value="open" <?= $currentVisibility === 'open' ? 'checked' : '' ?>>
                                        <div>
                                            <strong>Open event</strong>
                                            <span>Listed in browse events. Anyone can join.</span>
                                        </div>
                                    </label>
                                </div>
                                <label class="visibility-approval-check" data-approval-toggle<?= $currentVisibility === 'open' ? '' : ' hidden' ?>>
                                    <input type="checkbox" name="requires_approval" value="1" <?= $currentRequiresApproval ? 'checked' : '' ?>>
                                    <span>I want to approve each guest.</span>
                                </label>
                            </div>
                            <div class="field-group field-full">
                                <label for="event_description">Event details</label>
                                <textarea id="event_description" name="event_description" rows="3" maxlength="10000"><?= h($_POST['event_description'] ?? $editingEvent['event_description'] ?? '') ?></textarea>
                            </div>
                            <div class="field-group field-full event-editor-services" data-edit-added-services hidden>
                                <div class="panel-header">
                                    <div><p class="event-step-label">New draft services to add on save</p><h4>Draft services to add</h4></div>
                                    <button class="btn btn-outline" type="button" data-open-service-picker
                                            aria-haspopup="dialog" aria-controls="event-service-picker">+ Add another</button>
                                </div>
                                <div class="selected-event-services" data-selected-event-services data-services-name-prefix="services"></div>
                                <div class="event-editor-total" aria-live="polite">
                                    <span data-selected-service-count>0 selected</span>
                                    <strong>Draft services total: <span data-selected-service-total>₱0.00</span></strong>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="field-group field-full multi-event-switcher" data-multi-event-switcher>
                                <div class="multi-event-tabs" data-multi-event-tabs role="tablist" aria-label="Events to create">
                                    <?php foreach ($createEventDrafts as $tabIndex => $tabDraft):
                                        $tabTitle = $tabDraft['event_name'] !== '' ? $tabDraft['event_name'] : 'Event ' . ($tabIndex + 1);
                                    ?>
                                        <button type="button"
                                                role="tab"
                                                class="multi-event-tab<?= $tabIndex === 0 ? ' is-active' : '' ?>"
                                                aria-selected="<?= $tabIndex === 0 ? 'true' : 'false' ?>"
                                                data-event-tab
                                                data-event-index="<?= (int) $tabIndex ?>">
                                            <span class="multi-event-dot" aria-hidden="true"></span>
                                            <span class="multi-event-tab-label"><?= h($tabTitle) ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                    <button class="multi-event-tab multi-event-tab-add" type="button" data-add-event-card aria-label="Add another event">+ Add event</button>
                                </div>
                            </div>
                            <div class="field-group field-full multi-event-list" data-multi-event-list>
                                <?php foreach ($createEventDrafts as $draftIndex => $draft):
                                    $draftServices = $draft['service_rows'] ?? [];
                                    $draftServicesTotal = array_sum(array_map(static fn (array $service): float => (float) $service['price'], $draftServices));
                                    $prefix = 'events[' . $draftIndex . ']';
                                    $idPrefix = 'event_' . $draftIndex . '_';
                                ?>
                                    <fieldset class="multi-event-card" data-event-card data-event-index="<?= (int) $draftIndex ?>"<?= $draftIndex > 0 ? ' hidden' : '' ?>>
                                        <div class="multi-event-card-header">
                                            <legend class="multi-event-card-title" data-event-card-title>Event <?= (int) $draftIndex + 1 ?></legend>
                                            <div class="multi-event-card-actions">
                                                <button class="btn btn-outline btn-sm" type="button" data-duplicate-event>Duplicate</button>
                                                <button class="btn btn-destructive btn-sm" type="button" data-remove-event<?= count($createEventDrafts) <= 1 ? ' hidden' : '' ?>>Remove</button>
                                            </div>
                                        </div>
                                        <div class="auth-form-grid">
                                            <div class="field-group field-full">
                                                <label for="<?= h($idPrefix) ?>name">Event name</label>
                                                <input id="<?= h($idPrefix) ?>name" name="<?= h($prefix) ?>[event_name]" type="text" maxlength="150" placeholder="Example: Maya’s 25th Birthday Dinner" value="<?= h($draft['event_name']) ?>" required>
                                            </div>
                                            <div class="field-group">
                                                <label for="<?= h($idPrefix) ?>type_id">Event type</label>
                                                <select id="<?= h($idPrefix) ?>type_id" name="<?= h($prefix) ?>[event_type_id]" data-event-type-select required>
                                                    <option value="">Select event type</option>
                                                    <?php foreach ($eventTypes as $type): ?>
                                                        <option value="<?= (int) $type['event_type_id'] ?>"
                                                                data-default-visibility="<?= h(defaultEventVisibility($type['type_name'])) ?>"
                                                                <?= (string) $draft['event_type_id'] === (string) $type['event_type_id'] ? 'selected' : '' ?>><?= h($type['type_name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="field-group">
                                                <label for="<?= h($idPrefix) ?>date">Event date</label>
                                                <input id="<?= h($idPrefix) ?>date" name="<?= h($prefix) ?>[event_date]" type="date" min="<?= h(date('Y-m-d')) ?>" value="<?= h($draft['event_date']) ?>" required>
                                            </div>
                                            <div class="field-group">
                                                <label for="<?= h($idPrefix) ?>guest_count">Guest count</label>
                                                <input id="<?= h($idPrefix) ?>guest_count" name="<?= h($prefix) ?>[guest_count]" type="number" min="1" max="10000" value="<?= h($draft['guest_count']) ?>" required>
                                            </div>
                                            <div class="field-group">
                                                <label for="<?= h($idPrefix) ?>location">Location</label>
                                                <input id="<?= h($idPrefix) ?>location" name="<?= h($prefix) ?>[event_location]" type="text" maxlength="255" placeholder="Example: Garden Pavilion, Cagayan de Oro" value="<?= h($draft['event_location']) ?>">
                                            </div>
                                            <div class="field-group field-full">
                                                <span class="field-label-text">Who can attend?</span>
                                                <div class="visibility-options" data-visibility-group>
                                                    <label class="visibility-card">
                                                        <input type="radio" name="<?= h($prefix) ?>[visibility]" value="private" <?= $draft['visibility'] === 'private' ? 'checked' : '' ?>>
                                                        <div>
                                                            <strong>Invitation only</strong>
                                                            <span>Only people you invite can see and join this event.</span>
                                                        </div>
                                                    </label>
                                                    <label class="visibility-card">
                                                        <input type="radio" name="<?= h($prefix) ?>[visibility]" value="open" <?= $draft['visibility'] === 'open' ? 'checked' : '' ?>>
                                                        <div>
                                                            <strong>Open event</strong>
                                                            <span>Listed in browse events. Anyone can join.</span>
                                                        </div>
                                                    </label>
                                                </div>
                                                <label class="visibility-approval-check" data-approval-toggle<?= $draft['visibility'] === 'open' ? '' : ' hidden' ?>>
                                                    <input type="checkbox" name="<?= h($prefix) ?>[requires_approval]" value="1" <?= !empty($draft['requires_approval']) ? 'checked' : '' ?>>
                                                    <span>I want to approve each guest.</span>
                                                </label>
                                            </div>
                                            <div class="field-group field-full">
                                                <label for="<?= h($idPrefix) ?>description">Event details</label>
                                                <textarea id="<?= h($idPrefix) ?>description" name="<?= h($prefix) ?>[event_description]" rows="3" maxlength="10000"><?= h($draft['event_description']) ?></textarea>
                                            </div>
                                            <div class="field-group field-full event-editor-services">
                                                <div class="panel-header">
                                                    <div><p class="event-step-label">Services (optional)</p><h4>Services for this event</h4></div>
                                                    <button class="btn btn-primary" type="button" data-open-service-picker
                                                            aria-haspopup="dialog" aria-controls="event-service-picker">+ Add service</button>
                                                </div>
                                                <p class="empty-state" data-create-services-empty<?= $draftServices ? ' hidden' : '' ?>>No services yet. Add your first service.</p>
                                                <div class="selected-event-services" data-selected-event-services data-services-name-prefix="<?= h($prefix) ?>[services]">
                                                    <?php foreach ($draftServices as $service): ?>
                                                        <article class="event-service-row" data-selected-service="<?= (int) $service['listing_id'] ?>" data-price="<?= h($service['price']) ?>">
                                                            <input type="hidden" name="<?= h($prefix) ?>[services][<?= (int) $service['listing_id'] ?>][listing_id]" value="<?= (int) $service['listing_id'] ?>">
                                                            <div>
                                                                <strong><?= h($service['listing_name']) ?></strong>
                                                                <span><?= h($service['business_name']) ?> · <?= h(formatPrice($service['price'], $service['pricing_type'])) ?></span>
                                                                <?php if ($service['listing_status'] !== 'active' || $service['registration_status'] !== 'approved' || ($service['account_status'] ?? 'active') !== 'active'): ?>
                                                                    <span class="form-help">This service is no longer available. Remove it to continue.</span>
                                                                <?php endif; ?>
                                                                <label class="event-service-note">Note for provider
                                                                    <textarea name="<?= h($prefix) ?>[services][<?= (int) $service['listing_id'] ?>][booking_notes]" rows="2" maxlength="5000"><?= h($service['booking_notes']) ?></textarea>
                                                                </label>
                                                            </div>
                                                            <button class="btn btn-outline event-service-remove" type="button" aria-label="Remove <?= h($service['listing_name']) ?>" data-remove-selected-service>×</button>
                                                        </article>
                                                    <?php endforeach; ?>
                                                </div>
                                                <div class="event-editor-total" aria-live="polite">
                                                    <span data-selected-service-count><?= count($draftServices) ?> selected</span>
                                                    <strong>Estimated total: <span data-selected-service-total><?= h(formatPrice($draftServicesTotal, 'custom')) ?></span></strong>
                                                </div>
                                            </div>
                                        </div>
                                    </fieldset>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </form>

                    <?php
                    $editingBookedListingIds = [];
                    if ($editingEvent) {
                        foreach ($eventBookings[(int) $editingEvent['event_id']] ?? [] as $existingBookingRow) {
                            if (in_array($existingBookingRow['booking_status'], ['pending', 'pending_changes_requested', 'confirmed'], true)) {
                                $editingBookedListingIds[] = (int) $existingBookingRow['listing_id'];
                            }
                        }
                    }
                    ?>
                    <dialog id="event-service-picker" class="panel event-service-picker" aria-labelledby="event-service-picker-title" data-event-service-picker>
                        <div class="panel-header">
                            <h3 id="event-service-picker-title">Choose services</h3>
                            <button class="btn btn-outline" type="button" aria-label="Close service picker" data-close-service-picker>Done</button>
                        </div>
                        <div class="single-search-bar picker-search-bar">
                            <input id="picker-search" type="search" placeholder="Search services, providers, or places" aria-label="Search services, providers, or places" data-picker-search>
                        </div>
                        <div class="sort-by-bar picker-sort-bar">
                            <span class="sort-count" data-picker-visible-count><?= count($pickerListings) ?> services</span>
                            <div class="sort-by-form">
                                <label for="picker-sort">Sort by:</label>
                                <select id="picker-sort" data-picker-sort>
                                    <option value="">Default</option>
                                    <option value="location">Location</option>
                                    <option value="price">Price</option>
                                </select>
                                <button type="button" class="sort-dir-btn" data-picker-sort-dir aria-label="Price: low to high" title="Price: low to high" hidden>
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="picker-selection-summary" aria-live="polite">
                            <span><strong data-picker-selection-count>0 selected</strong></span>
                            <span>Estimated total: <strong data-picker-selection-total>₱0.00</strong></span>
                        </div>
                        <div class="event-service-picker-list" data-event-service-picker-list>
                            <?php foreach ($pickerListings as $listing):
                                $alreadyBookedInEditor = in_array((int) $listing['listing_id'], $editingBookedListingIds, true);
                            ?>
                                <article class="panel event-service-option"
                                         data-service-option
                                         data-listing-id="<?= (int) $listing['listing_id'] ?>"
                                         data-category-id="<?= (int) $listing['category_id'] ?>"
                                         data-search="<?= h(strtolower($listing['listing_name'] . ' ' . $listing['business_name'] . ' ' . $listing['category_name'] . ' ' . ($listing['location'] ?? ''))) ?>"
                                         data-location="<?= h(strtolower(trim((string) ($listing['location'] ?? '')))) ?>"
                                         data-price="<?= h($listing['price']) ?>"
                                         <?= $alreadyBookedInEditor ? ' data-already-booked="1"' : '' ?>>
                                    <?php $imagePath = categoryImagePath($listing['category_name'], $listing['image_path'], (int) $listing['listing_id']); ?>
                                    <?php if ($imagePath): ?><img class="listing-image" src="<?= h($imagePath) ?>" alt="<?= h(categoryImageAlt($listing['category_name'])) ?>"><?php else: ?><div class="listing-image image-placeholder" aria-hidden="true"></div><?php endif; ?>
                                    <div>
                                        <span class="listing-category"><?= h($listing['category_name']) ?></span>
                                        <h4><?= h($listing['listing_name']) ?></h4>
                                        <p><?= h($listing['business_name']) ?> · <?= h($listing['location'] ?: 'Location available on request') ?></p>
                                    </div>
                                    <div class="event-service-option-action">
                                        <strong><?= h(formatPrice($listing['price'], $listing['pricing_type'])) ?></strong>
                                        <button class="btn btn-primary" type="button" data-select-event-service<?= $alreadyBookedInEditor ? ' disabled' : '' ?>><?= $alreadyBookedInEditor ? 'Already added' : 'Add' ?></button>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                            <p class="empty-state" data-picker-empty hidden>No services match those filters.</p>
                        </div>
                    </dialog>
                    <?php if ($editingEvent):
                        $editingServiceRows = $eventBookings[(int) $editingEvent['event_id']] ?? [];
                        $activeEditingServiceRows = array_values(array_filter(
                            $editingServiceRows,
                            static fn (array $booking): bool => in_array(
                                $booking['booking_status'],
                                ['pending', 'pending_changes_requested', 'confirmed'],
                                true
                            )
                        ));
                        $editingServiceTotal = array_sum(array_map(
                            static fn (array $booking): float => (float) $booking['agreed_price'],
                            $activeEditingServiceRows
                        ));

                        $editingDraftEntries = $_SESSION['service_selection'][(string) $editingEvent['event_id']] ?? [];
                        $editingDraftRows = [];
                        if (is_array($editingDraftEntries) && $editingDraftEntries) {
                            $draftIds = array_values(array_diff(
                                array_map('intval', array_keys($editingDraftEntries)),
                                $editingBookedListingIds
                            ));
                            if ($draftIds) {
                                $draftPlaceholders = implode(',', array_fill(0, count($draftIds), '?'));
                                $draftStmt = $pdo->prepare(
                                    'SELECT l.listing_id, l.listing_name, l.price, l.pricing_type, l.image_path,
                                            l.listing_status, c.category_name, p.business_name, p.registration_status, a.account_status
                                     FROM LISTING l
                                     INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
                                     INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
                                     INNER JOIN ACCOUNT a ON a.user_id = p.user_id
                                     WHERE l.listing_id IN (' . $draftPlaceholders . ')
                                     ORDER BY l.listing_name'
                                );
                                $draftStmt->execute($draftIds);
                                foreach ($draftStmt->fetchAll() as $draftRow) {
                                    $lid = (int) $draftRow['listing_id'];
                                    $entry = $editingDraftEntries[$lid] ?? null;
                                    $draftRow['draft_notes'] = is_array($entry)
                                        ? trim((string) ($entry['notes'] ?? ''))
                                        : (is_string($entry) ? trim($entry) : '');
                                    $editingDraftRows[] = $draftRow;
                                }
                            }
                        }
                        $editingDraftTotal = array_sum(array_map(
                            static fn (array $draft): float => (float) $draft['price'],
                            $editingDraftRows
                        ));
                    ?>
                        <section id="event-services" class="event-editor-services">
                            <div class="panel-header">
                                <div><p class="event-step-label">Step 2 of 2: Services</p><h3>Services for this event</h3></div>
                                <a class="btn btn-primary" href="services.php?event_id=<?= (int) $editingEvent['event_id'] ?>&amp;return_to_editor=1">Find services</a>
                            </div>
                            <?php if ($replacePromptEventId === (int) $editingEvent['event_id']): ?>
                                <div class="event-replace-prompt">
                                    <h4>Do you want to find another service for this event?</h4>
                                    <a class="btn btn-primary" href="services.php?event_id=<?= (int) $editingEvent['event_id'] ?>&amp;return_to_editor=1">Find another service</a>
                                    <a class="btn btn-outline" href="events.php?edit_id=<?= (int) $editingEvent['event_id'] ?>#event-services">Not now</a>
                                </div>
                            <?php endif; ?>
                            <?php if ($editingDraftRows): ?>
                                <div class="event-editor-service-list">
                                    <?php foreach ($editingDraftRows as $draft):
                                        $draftAvailable = $draft['listing_status'] === 'active'
                                            && $draft['registration_status'] === 'approved'
                                            && ($draft['account_status'] ?? 'active') === 'active';
                                    ?>
                                        <article class="event-editor-service-row">
                                            <?php $imagePath = categoryImagePath($draft['category_name'], $draft['image_path'], (int) $draft['listing_id']); ?>
                                            <?php if ($imagePath): ?>
                                                <img class="listing-image" src="<?= h($imagePath) ?>" alt="<?= h(categoryImageAlt($draft['category_name'])) ?>">
                                            <?php else: ?>
                                                <div class="listing-image image-placeholder" aria-hidden="true"></div>
                                            <?php endif; ?>
                                            <div class="event-editor-service-info">
                                                <h4><?= h($draft['listing_name']) ?></h4>
                                                <p><?= h($draft['business_name']) ?> · Saved selection only (not sent to provider yet)</p>
                                                <?php if ($draft['draft_notes'] !== ''): ?><p><?= h($draft['draft_notes']) ?></p><?php endif; ?>
                                                <strong><?= h(formatPrice($draft['price'], $draft['pricing_type'])) ?></strong>
                                            </div>
                                            <span class="status-badge status-pending">Saved selection</span>
                                            <div class="event-editor-service-actions">
                                                <?php if ($draftAvailable): ?>
                                                    <a class="btn btn-primary btn-sm" href="book.php?listing_id=<?= (int) $draft['listing_id'] ?>&amp;event_id=<?= (int) $editingEvent['event_id'] ?>">Request this service</a>
                                                <?php endif; ?>
                                                <form method="POST" action="service-selection.php" class="inline-form">
                                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="remove">
                                                    <input type="hidden" name="event_id" value="<?= (int) $editingEvent['event_id'] ?>">
                                                    <input type="hidden" name="listing_id" value="<?= (int) $draft['listing_id'] ?>">
                                                    <input type="hidden" name="return_page" value="events.php">
                                                    <input type="hidden" name="return_query" value="edit_id=<?= (int) $editingEvent['event_id'] ?>">
                                                    <button class="btn btn-outline btn-sm" type="submit">Remove</button>
                                                </form>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($editingServiceRows): ?>
                                <div class="event-editor-service-list">
                                    <?php foreach ($editingServiceRows as $booking):
                                        $startShort = substr((string) ($booking['start_time'] ?? ''), 0, 5);
                                        $endShort = substr((string) ($booking['end_time'] ?? ''), 0, 5);
                                    ?>
                                        <article class="event-editor-service-row">
                                            <?php $imagePath = categoryImagePath($booking['category_name'], $booking['image_path'], (int) $booking['listing_id']); ?>
                                            <?php if ($imagePath): ?>
                                                <img class="listing-image" src="<?= h($imagePath) ?>" alt="<?= h(categoryImageAlt($booking['category_name'])) ?>">
                                            <?php else: ?>
                                                <div class="listing-image image-placeholder" aria-hidden="true"></div>
                                            <?php endif; ?>
                                            <div class="event-editor-service-info">
                                                <h4><?= h($booking['listing_name']) ?></h4>
                                                <p><?= h($booking['business_name']) ?> · <?= h(date('M j, Y', strtotime($booking['booking_date']))) ?><?= ($startShort !== '' && $endShort !== '') ? ' · ' . h($startShort . '–' . $endShort) : '' ?></p>
                                                <strong><?= h(formatBookingPrice($booking['agreed_price'], $booking['pricing_type'])) ?></strong>
                                            </div>
                                            <span class="status-badge status-<?= h(bookingStatusClass($booking['booking_status'])) ?>"><?= h(bookingStatusLabel($booking['booking_status'])) ?></span>
                                            <?php if (in_array($booking['booking_status'], ['pending', 'pending_changes_requested', 'confirmed'], true)): ?>
                                                <div class="event-editor-service-actions">
                                                    <button class="btn btn-outline btn-sm"
                                                            type="button"
                                                            data-edit-service-trigger
                                                            data-booking-id="<?= (int) $booking['booking_id'] ?>"
                                                            data-event-id="<?= (int) $editingEvent['event_id'] ?>"
                                                            data-listing-name="<?= h($booking['listing_name']) ?>"
                                                            data-business-name="<?= h($booking['business_name']) ?>"
                                                            data-booking-status="<?= h($booking['booking_status']) ?>"
                                                            data-booking-notes="<?= h((string) ($booking['booking_notes'] ?? '')) ?>"
                                                            data-replace-href="services.php?event_id=<?= (int) $editingEvent['event_id'] ?>&amp;replace_booking_id=<?= (int) $booking['booking_id'] ?>&amp;return_to_editor=1">Edit service</button>
                                                </div>
                                            <?php endif; ?>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!$editingDraftRows && !$editingServiceRows): ?>
                                <p class="empty-state">No services yet. Add your first service.</p>
                            <?php endif; ?>
                            <?php $editingTotalEstimate = calculateSelectionEstimate(array_merge($activeEditingServiceRows, $editingDraftRows), (int) ($editingEvent['guest_count'] ?? 0)); ?>
                            <div class="event-editor-total"><span>Estimated total</span><strong><?= h($editingTotalEstimate['formatted']) ?></strong></div>
                        </section>

                        <dialog id="edit-service-modal"
                                class="confirm-dialog edit-service-dialog"
                                aria-labelledby="edit-service-modal-title"
                                data-edit-service-modal>
                            <div class="edit-service-header">
                                <div>
                                    <h3 id="edit-service-modal-title" class="confirm-dialog-title">Edit service</h3>
                                    <p class="confirm-dialog-desc edit-service-target" data-edit-service-summary></p>
                                </div>
                                <button type="button" class="edit-service-close" aria-label="Close" data-close-dialog>&times;</button>
                            </div>

                            <form id="edit-service-form" method="POST" action="booking-actions.php" class="edit-service-form" data-edit-service-form>
                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                <input type="hidden" name="action" value="edit">
                                <input type="hidden" name="return_to" value="editor">
                                <input type="hidden" name="event_id" value="<?= (int) $editingEvent['event_id'] ?>" data-edit-service-event-id>
                                <input type="hidden" name="booking_id" value="" data-edit-service-booking-id>
                                <div class="field-group field-full">
                                    <label for="edit-service-note">Note for provider</label>
                                    <textarea id="edit-service-note" name="booking_notes" rows="3" maxlength="5000" placeholder="Example: Setup by 3:00 PM, outdoor garden area" data-edit-service-note></textarea>
                                </div>
                            </form>

                            <div class="edit-service-footer edit-service-footer--triple">
                                <div class="edit-service-secondary-actions" data-edit-service-secondary>
                                    <a href="#" class="btn btn-outline" data-edit-service-replace>Replace service</a>
                                    <button type="button" class="btn btn-destructive" data-edit-service-remove-open>Remove service</button>
                                </div>
                                <button class="btn btn-primary" type="submit" form="edit-service-form">Save note</button>
                            </div>
                            <p class="form-help edit-service-reapprove-note" data-edit-service-reapprove hidden>Saving this note asks the provider to re-approve.</p>

                            <div class="edit-service-remove-confirm" data-edit-service-remove-confirm hidden>
                                <p class="confirm-dialog-desc">Remove this service? This service request will remain in your event history as Cancelled.</p>
                                <form method="POST" action="booking-actions.php" class="confirm-dialog-actions">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="return_to" value="editor">
                                    <input type="hidden" name="booking_id" value="" data-edit-service-remove-booking-id>
                                    <button class="btn btn-destructive" type="submit">Confirm remove</button>
                                    <button class="btn btn-outline" type="button" data-edit-service-remove-cancel>Keep service</button>
                                </form>
                            </div>
                        </dialog>

                        <section id="event-guests" class="event-editor-services">
                            <div class="panel-header">
                                <div>
                                    <h3>Guest and invitation</h3>
                                </div>
                                <span><?= count(array_filter($editingParticipants, static fn (array $p): bool => $p['status'] === 'going')) ?> / <?= (int) $editingEvent['guest_count'] ?> going</span>
                            </div>

                            <form method="POST" action="event-actions.php" class="invite-add-form">
                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                <input type="hidden" name="action" value="add_invites">
                                <input type="hidden" name="event_id" value="<?= (int) $editingEvent['event_id'] ?>">
                                <div class="field-group">
                                    <label for="invite_emails">Create invite links by email</label>
                                    <div class="invite-input-row">
                                        <input id="invite_emails" name="invite_emails" type="text" placeholder="Example: guest1@example.com, guest2@example.com" required>
                                        <button type="submit" class="btn btn-primary">Create invite links</button>
                                    </div>
                                </div>
                            </form>

                            <?php if ($editingInvites): ?>
                                <div class="guest-list">
                                    <?php foreach ($editingInvites as $invite):
                                        $inviteLink = '/customer/event-detail.php?id=' . (int) $editingEvent['event_id'] . '&invite=' . rawurlencode($invite['token']);
                                    ?>
                                        <div class="guest-row">
                                            <div class="guest-info">
                                                <strong><?= h($invite['invited_email']) ?></strong>
                                                <span class="status-badge status-invite-<?= h($invite['status']) ?>"><?= h(ucfirst($invite['status'])) ?></span>
                                            </div>
                                            <div class="guest-actions">
                                                <?php if ($invite['status'] === 'pending'): ?>
                                                    <button type="button" class="btn btn-outline btn-sm" data-copy-invite="<?= h($inviteLink) ?>">Copy invite link</button>
                                                <?php endif; ?>
                                                <?php if (in_array($invite['status'], ['pending', 'accepted'], true)): ?>
                                                    <form method="POST" action="event-actions.php" class="inline-form">
                                                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                        <input type="hidden" name="action" value="revoke_invite">
                                                        <input type="hidden" name="event_id" value="<?= (int) $editingEvent['event_id'] ?>">
                                                        <input type="hidden" name="invite_id" value="<?= (int) $invite['id'] ?>">
                                                        <button type="submit" class="btn btn-destructive btn-sm">Revoke</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($editingParticipants): ?>
                                <div class="guest-participants-block">
                                    <h4>Joined &amp; requested guests</h4>
                                    <div class="guest-list">
                                        <?php foreach ($editingParticipants as $part): ?>
                                            <div class="guest-row">
                                                <div class="guest-info">
                                                    <strong><?= h(trim($part['first_name'] . ' ' . $part['last_name'])) ?></strong>
                                                    <span class="guest-email"><?= h($part['email']) ?></span>
                                                    <span class="status-badge status-<?= $part['status'] === 'going' ? 'confirmed' : ($part['status'] === 'pending_approval' ? 'pending' : 'cancelled') ?>">
                                                        <?= $part['status'] === 'pending_approval' ? 'Pending approval' : h(ucfirst($part['status'])) ?>
                                                    </span>
                                                </div>
                                                <div class="guest-actions">
                                                    <?php if ($part['status'] === 'pending_approval'): ?>
                                                        <form method="POST" action="event-actions.php" class="inline-form">
                                                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                            <input type="hidden" name="action" value="approve_participant">
                                                            <input type="hidden" name="event_id" value="<?= (int) $editingEvent['event_id'] ?>">
                                                            <input type="hidden" name="participant_id" value="<?= (int) $part['id'] ?>">
                                                            <button type="submit" class="btn btn-primary btn-sm">Approve</button>
                                                        </form>
                                                        <form method="POST" action="event-actions.php" class="inline-form">
                                                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                            <input type="hidden" name="action" value="decline_participant">
                                                            <input type="hidden" name="event_id" value="<?= (int) $editingEvent['event_id'] ?>">
                                                            <input type="hidden" name="participant_id" value="<?= (int) $part['id'] ?>">
                                                            <button type="submit" class="btn btn-destructive btn-sm">Decline</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </section>
                    <?php endif; ?>
                    <div class="event-editor-sticky-bar">
                        <?php if ($editingEvent): ?>
                            <button type="submit" form="event-details" class="btn btn-primary">Save changes</button>
                        <?php else: ?>
                            <a class="btn btn-outline" href="events.php">Cancel</a>
                            <?php $draftCount = count($createEventDrafts); ?>
                            <button type="submit" form="create-event-form" class="btn btn-primary" data-create-events-submit><?= $draftCount === 1 ? 'Create event' : 'Create ' . $draftCount . ' events' ?></button>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <p class="empty-state">Event types are not available right now.</p>
                <?php endif; ?>
            </section>

            <?php if (!$editingEvent): ?>
            <section class="panel">
                <div class="panel-header">
                    <h3>Your events · <?= count($events) ?></h3>
                </div>
                <div class="events-toolbar" data-events-toolbar>
                    <div class="events-toolbar-filters">
                        <input type="search" id="events-search" placeholder="Search events by name..." aria-label="Search events by name" data-events-search>
                    </div>
                </div>
                <?php if ($events): ?>
                    <div class="event-card-grid" data-events-grid>
                        <?php foreach ($events as $cardEvent):
                            $bookingsForEvent = $eventBookings[(int) $cardEvent['event_id']] ?? [];
                            $activeBookingsForEvent = array_values(array_filter(
                                $bookingsForEvent,
                                static fn (array $booking): bool => in_array(
                                    $booking['booking_status'],
                                    ['pending', 'pending_changes_requested', 'confirmed'],
                                    true
                                )
                            ));
                            $pendingCount = count(array_filter(
                                $activeBookingsForEvent,
                                static fn (array $booking): bool => in_array(
                                    $booking['booking_status'],
                                    ['pending', 'pending_changes_requested'],
                                    true
                                )
                            ));
                            $confirmedCount = count(array_filter(
                                $activeBookingsForEvent,
                                static fn (array $booking): bool => $booking['booking_status'] === 'confirmed'
                            ));
                            $cardMode = 'owner';
                            $cardBasePath = '';
                            $cardActiveBookingCount = (int) $cardEvent['booking_count'];
                            $cardServicesSummary = $activeBookingsForEvent
                                ? count($activeBookingsForEvent) . ' services: ' . $pendingCount . ' pending, ' . $confirmedCount . ' confirmed'
                                : 'No services yet';
                            require dirname(__DIR__, 2) . '/includes/components/event_card.php';
                        endforeach; ?>
                    </div>
                    <p class="empty-state" data-events-filter-empty hidden>No events match your search.</p>
                <?php else: ?>
                    <p class="empty-state">No events yet. Create your first event</p>
                <?php endif; ?>
            </section>
            <?php endif; ?>
        </div>
    </main>

<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
