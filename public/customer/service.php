<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = $_SESSION['user'] ?? null;
$listingId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$hasEventParam = array_key_exists('event_id', $_GET);
$eventId = $hasEventParam ? filter_var($_GET['event_id'], FILTER_VALIDATE_INT) : null;
$replaceBookingId = filter_var($_GET['replace_booking_id'] ?? null, FILTER_VALIDATE_INT);
$returnToEditor = ($_GET['return_to_editor'] ?? '') === '1' && $eventId;
$returnQuery = http_build_query(['edit_id' => $returnToEditor ? (int) $eventId : null]);
$listing = null;
$selectedEvent = null;
$events = [];
$selectedListingIds = [];
$bookedListingIds = [];
$trayServices = [];
$errorMessage = getFlash('error');
$successMessage = getFlash('success');
$warningMessage = getFlash('warning');

try {
    $pdo = getDbConnection();
    if ($listingId) {
        $stmt = $pdo->prepare(
            'SELECT l.listing_id, l.listing_name, l.description, l.price, l.pricing_type,
                    l.location, l.image_path, c.category_name, p.provider_id, p.business_name, p.business_description,
                    p.business_email, p.business_phone, p.business_address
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
        $stmt->execute([':listing_id' => $listingId]);
        $listing = $stmt->fetch() ?: null;
    }

    if ($user && $user['role'] === 'customer') {
        $eventsStmt = $pdo->prepare(
            'SELECT event_id, event_name, event_date, event_location, guest_count,
                    event_status, type_name
             FROM `EVENT` e
             INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
             WHERE customer_user_id = :user_id
               AND deleted_at IS NULL
               AND event_status IN (\'planning\', \'booked\')
               AND event_date >= :today
             ORDER BY event_date'
        );
        $eventsStmt->execute([
            ':user_id' => $user['user_id'],
            ':today' => date('Y-m-d'),
        ]);
        $events = $eventsStmt->fetchAll();

        if ($hasEventParam) {
            if (!$eventId || $eventId < 1) {
                $errorMessage = 'Choose a valid event.';
            } else {
                $selectedEvent = getOwnedCustomerEvent($pdo, (int) $eventId, (int) $user['user_id']);
                if (
                    !$selectedEvent
                    || !in_array($selectedEvent['event_status'], ['planning', 'booked'], true)
                    || $selectedEvent['event_date'] < date('Y-m-d')
                ) {
                    $selectedEvent = null;
                    $eventId = null;
                    $errorMessage = 'That event is not available for new service requests.';
                }
            }
        }

        if ($selectedEvent && $listing) {
            $bookedStmt = $pdo->prepare(
                'SELECT booking_id FROM BOOKING
                 WHERE event_id = :event_id
                   AND listing_id = :listing_id
                   AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')
                 LIMIT 1'
            );
            $bookedStmt->execute([
                ':event_id' => $selectedEvent['event_id'],
                ':listing_id' => $listing['listing_id'],
            ]);
            $isBooked = (bool) $bookedStmt->fetchColumn();
            $eventKey = (string) $selectedEvent['event_id'];
            $selection = $_SESSION['service_selection'][$eventKey] ?? [];
            $isSelected = isset($selection[(int) $listing['listing_id']]);
            if ($isBooked) {
                $bookedListingIds[] = (int) $listing['listing_id'];
            } elseif ($isSelected) {
                $selectedListingIds[] = (int) $listing['listing_id'];
            }

            $selectedIds = array_map('intval', array_keys($selection));
            if ($selectedIds) {
                $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
                $trayStmt = $pdo->prepare(
                    'SELECT l.listing_id, l.listing_name, l.price, l.pricing_type,
                            l.listing_status, p.registration_status, a.account_status
                     FROM LISTING l
                     INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
                     INNER JOIN ACCOUNT a ON a.user_id = p.user_id
                     WHERE l.listing_id IN (' . $placeholders . ')
                     ORDER BY l.listing_name'
                );
                $trayStmt->execute($selectedIds);
                $trayServices = $trayStmt->fetchAll();
            }
        }
    } elseif ($hasEventParam && $user) {
        $errorMessage = 'Only customer accounts can add services to an event.';
    } elseif ($hasEventParam && !$user) {
        $errorMessage = 'Sign in as a customer to select an event.';
    }
} catch (PDOException $e) {
    error_log('Service details database error: ' . $e->getMessage());
    $errorMessage = $errorMessage ?: 'Service details are temporarily unavailable. Please try again.';
}

$loginTarget = '/customer/book.php?listing_id=' . (int) $listingId . ($eventId ? '&event_id=' . (int) $eventId : '');
$trayEstimate = calculateSelectionEstimate($trayServices, (int) ($selectedEvent['guest_count'] ?? 0));
$pageTitle = APP_NAME . ' | ' . ($listing['listing_name'] ?? 'Service details');
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>

    <main class="dashboard-page<?= $selectedEvent && $trayServices ? ' has-selection-tray' : '' ?>">
        <div class="container page-stack">
            <?php renderBreadcrumbs([
                ['label' => $selectedEvent ? $selectedEvent['event_name'] : 'Explore Services', 'href' => $selectedEvent ? 'event-detail.php?id=' . (int) $selectedEvent['event_id'] : 'services.php'],
                ['label' => $listing['listing_name'] ?? 'Service details'],
            ]); ?>
            <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
            <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>
            <?php if ($warningMessage): ?><div class="flash-message warning" role="status"><?= h($warningMessage) ?></div><?php endif; ?>
            <div data-service-feedback aria-live="polite"></div>

            <?php if ($selectedEvent): ?>
                <section class="panel event-context-banner">
                    <div>
                        <span class="listing-category">Booking for</span>
                        <h3><?= h($selectedEvent['event_name']) ?></h3>
                        <p><?= h($selectedEvent['type_name']) ?> · <?= h(date('F j, Y', strtotime($selectedEvent['event_date']))) ?> · <?= h($selectedEvent['event_location'] ?: 'Location not set') ?> · <?= (int) $selectedEvent['guest_count'] ?> guests</p>
                    </div>
                    <?php if (!$replaceBookingId): ?>
                        <button class="btn btn-outline"
                                type="button"
                                data-open-change-event
                                data-listing-id="<?= (int) $listingId ?>"
                                data-current-event-id="<?= (int) $selectedEvent['event_id'] ?>">Change event</button>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (!$listing): ?>
                <section class="panel empty-state-block">
                    <h2>Service unavailable</h2>
                    <p>This service is not active or is no longer available.</p>
                    <a class="btn btn-outline" href="services.php<?= $eventId ? '?event_id=' . (int) $eventId . ($replaceBookingId ? '&amp;replace_booking_id=' . (int) $replaceBookingId : '') . ($returnToEditor ? '&amp;return_to_editor=1' : '') : '' ?>">Back to services</a>
                </section>
            <?php else: ?>
                <section class="dashboard-hero">
                    <div>
                        <span class="listing-category"><?= h($listing['category_name']) ?></span>
                        <h2><?= h($listing['listing_name']) ?></h2>
                        <p><?= h($listing['business_name']) ?></p>
                    </div>
                    <strong class="listing-price"><?= h(formatPrice($listing['price'], $listing['pricing_type'])) ?></strong>
                </section>
                <section class="panel service-detail">
                    <?php $imagePath = categoryImagePath($listing['category_name'], $listing['image_path'], (int) $listing['listing_id']); ?>
                    <?php if ($imagePath): ?><img class="listing-image" src="<?= h($imagePath) ?>" alt="<?= h(categoryImageAlt($listing['category_name'])) ?>"><?php else: ?><div class="listing-image image-placeholder" aria-hidden="true"></div><?php endif; ?>
                    <div>
                        <h3>About this service</h3>
                        <p><?= nl2br(h($listing['description'] ?: 'Contact the provider for more information about this service.')) ?></p>
                    </div>
                    <div>
                        <h3>Provider</h3>
                        <p><strong><?= h($listing['business_name']) ?></strong></p>
                        <?php if ($listing['business_description']): ?><p><?= nl2br(h($listing['business_description'])) ?></p><?php endif; ?>
                        <?php if ($listing['business_email']): ?><p><?= h($listing['business_email']) ?></p><?php endif; ?>
                        <?php if ($listing['business_phone']): ?><p><?= h($listing['business_phone']) ?></p><?php endif; ?>
                        <p><?= h($listing['location'] ?: $listing['business_address'] ?: 'Location available on request') ?></p>
                    </div>
                    <div class="panel-actions">
                        <?php if ($user && $user['role'] === 'customer' && $selectedEvent): ?>
                            <?php if (in_array((int) $listing['listing_id'], $bookedListingIds, true)): ?>
                                <span class="status-badge status-confirmed" aria-label="Already requested">Already requested</span>
                            <?php else: ?>
                                <a class="btn btn-primary" href="book.php?listing_id=<?= (int) $listing['listing_id'] ?>&amp;event_id=<?= (int) $selectedEvent['event_id'] ?><?= $replaceBookingId ? '&amp;replace_booking_id=' . (int) $replaceBookingId : '' ?>">
                                    <?= $replaceBookingId ? 'Replace with this service' : 'Request this service' ?>
                                </a>
                            <?php endif; ?>
                        <?php elseif ($user && $user['role'] === 'customer'): ?>
                            <a class="btn btn-primary"
                               href="book.php?listing_id=<?= (int) $listing['listing_id'] ?>"
                               data-request-service
                               data-listing-id="<?= (int) $listing['listing_id'] ?>"
                               data-listing-name="<?= h($listing['listing_name']) ?>">Request this service</a>
                        <?php elseif (!$user): ?>
                            <a class="btn btn-primary" href="../auth/login.html?next=<?= rawurlencode($loginTarget) ?>">Log in to request this service</a>
                        <?php else: ?>
                            <p>Service bookings are available to customer accounts.</p>
                        <?php endif; ?>
                        <a class="btn btn-outline" href="services.php<?= $selectedEvent ? '?event_id=' . (int) $selectedEvent['event_id'] . ($replaceBookingId ? '&amp;replace_booking_id=' . (int) $replaceBookingId : '') . ($returnToEditor ? '&amp;return_to_editor=1' : '') : '' ?>">Back to services</a>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </main>

    <?php if ($user && $user['role'] === 'customer'): ?>
        <?php
        require_once dirname(__DIR__, 2) . '/includes/components/add_to_event_modal.php';
        renderAddToEventModal([
            'action_url' => 'service-selection.php',
            'events_endpoint' => 'available-events.php',
            'plan_event_url' => 'events.php#create-event',
            'return_page' => 'service.php',
            'return_query' => http_build_query(array_filter([
                'return_to_editor' => $returnToEditor ? '1' : null,
            ])),
        ]);
        require_once dirname(__DIR__, 2) . '/includes/components/request_service_modal.php';
        renderRequestServiceModal([
            'book_url' => 'book.php',
            'events_endpoint' => 'available-events.php',
            'plan_event_url' => 'events.php#create-event',
        ]);
        ?>
    <?php endif; ?>
    <?php if ($selectedEvent): ?>
        <aside class="selected-service-tray panel" aria-label="Selected services for this event" data-selected-service-tray<?= $trayServices ? '' : ' hidden' ?>>
            <div class="selected-service-tray-items" data-tray-items>
                <strong>Selected for this event <span class="status-badge status-pending" data-tray-count><?= count($trayServices) ?></span></strong>
                <?php foreach ($trayServices as $service): ?>
                    <span><?= h($service['listing_name']) ?> · <?= h(formatPrice($service['price'], $service['pricing_type'])) ?>
                        <?php if ($service['listing_status'] !== 'active' || $service['registration_status'] !== 'approved' || ($service['account_status'] ?? 'active') !== 'active'): ?><span class="status-badge status-inactive">Unavailable</span><?php endif; ?>
                        <form method="POST" action="service-selection.php" class="selected-service-remove-form">
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="event_id" value="<?= (int) $selectedEvent['event_id'] ?>">
                            <input type="hidden" name="listing_id" value="<?= (int) $service['listing_id'] ?>">
                            <input type="hidden" name="return_page" value="service.php">
                            <input type="hidden" name="return_query" value="<?= h(http_build_query(['return_to_editor' => $returnToEditor ? '1' : null])) ?>">
                            <button type="submit" aria-label="Remove <?= h($service['listing_name']) ?> from selection">×</button>
                        </form>
                    </span>
                <?php endforeach; ?>
            </div>
            <strong>Estimated total: <span data-tray-total><?= h($trayEstimate['formatted']) ?></span></strong>
            <form method="POST" action="service-selection.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="action" value="done">
                <input type="hidden" name="event_id" value="<?= (int) $selectedEvent['event_id'] ?>">
                <input type="hidden" name="return_page" value="<?= $returnToEditor ? 'events.php' : 'event-detail.php' ?>">
                <input type="hidden" name="return_query" value="<?= h($returnQuery) ?>">
                <input type="hidden" name="listing_id" value="<?= (int) $listingId ?>">
                <button class="btn btn-primary" type="submit">Done</button>
            </form>
        </aside>
    <?php endif; ?>

<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
