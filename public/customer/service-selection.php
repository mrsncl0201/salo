<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireRole(['customer']);
$action = (string) ($_POST['action'] ?? '');
$eventId = filter_var($_POST['event_id'] ?? null, FILTER_VALIDATE_INT);
$listingId = filter_var($_POST['listing_id'] ?? null, FILTER_VALIDATE_INT);
$returnPage = (string) ($_POST['return_page'] ?? 'services.php');
$returnPage = in_array($returnPage, ['index.php', 'services.php', 'service.php', 'events.php', 'event-detail.php'], true)
    ? $returnPage
    : 'services.php';

$wantsJson = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
    || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch';

$returnQueryValues = [];
parse_str((string) ($_POST['return_query'] ?? ''), $submittedQuery);
foreach (['q', 'sort', 'dir', 'search', 'category', 'category_name', 'location', 'return_to_editor'] as $key) {
    if (isset($submittedQuery[$key]) && is_string($submittedQuery[$key]) && $submittedQuery[$key] !== '') {
        $returnQueryValues[$key] = $submittedQuery[$key];
    }
}

$isEditorFlow = ($submittedQuery['return_to_editor'] ?? '') === '1'
    || ($eventId && filter_var($submittedQuery['edit_id'] ?? null, FILTER_VALIDATE_INT) === $eventId);

if ($returnPage === 'service.php' && $isEditorFlow) {
    $returnQueryValues['return_to_editor'] = '1';
}
if ($returnPage === 'events.php') {
    $editorEventId = filter_var($submittedQuery['edit_id'] ?? null, FILTER_VALIDATE_INT) ?: $eventId;
    if (!$editorEventId) {
        $returnPage = 'services.php';
        $returnQueryValues = [];
    } else {
        $returnQueryValues = ['edit_id' => (string) $editorEventId];
    }
}
if ($returnPage === 'services.php' && $isEditorFlow) {
    $returnQueryValues['return_to_editor'] = '1';
}
if ($returnPage === 'service.php' && $listingId) {
    $returnQueryValues['id'] = (string) $listingId;
}
if ($eventId && !in_array($returnPage, ['events.php'], true)) {
    $returnQueryValues['event_id'] = (string) $eventId;
}

$returnUrl = ($returnPage === 'index.php' ? '../index.html' : $returnPage)
    . ($returnQueryValues ? '?' . http_build_query($returnQueryValues) : '');
if ($returnPage === 'events.php') {
    $returnUrl .= '#event-services';
}

$doneUrl = $eventId
    ? ($isEditorFlow
        ? 'events.php?edit_id=' . (int) $eventId . '#event-services'
        : 'event-detail.php?id=' . (int) $eventId)
    : 'events.php';

/**
 * Emits either a JSON response (for fetch requests) or flash + redirect.
 */
$respond = static function (
    bool $ok,
    string $message,
    string $redirectTo,
    array $extra = []
) use ($wantsJson): never {
    if ($wantsJson) {
        header('Content-Type: application/json; charset=UTF-8');
        http_response_code($ok ? 200 : 422);
        echo json_encode(array_merge([
            'ok' => $ok,
            'message' => $message,
            'redirect' => $redirectTo,
        ], $extra), JSON_UNESCAPED_UNICODE);
        exit;
    }

    setFlash($ok ? 'success' : 'error', $message);
    if (!empty($extra['warning']) && is_string($extra['warning'])) {
        setFlash('warning', $extra['warning']);
    }
    redirect($redirectTo);
};

/**
 * Builds the live tray snapshot for a customer event from session + DB.
 *
 * @return array{count: int, total: float, total_formatted: string, done_href: string, items: array<int, array<string, mixed>>}
 */
$buildTraySnapshot = static function (PDO $pdo, int $eventId, string $doneHref, int $guestCount = 0): array {
    $selectionKey = (string) $eventId;
    $selectedIds = array_values(array_unique(array_filter(
        array_map('intval', array_keys($_SESSION['service_selection'][$selectionKey] ?? [])),
        static fn (int $id): bool => $id > 0
    )));
    if (!$selectedIds) {
        return [
            'count' => 0,
            'total' => 0.0,
            'total_formatted' => formatPrice(0, 'fixed'),
            'done_href' => $doneHref,
            'items' => [],
        ];
    }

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
    $rows = $trayStmt->fetchAll();

    $items = [];
    foreach ($rows as $row) {
        $items[] = [
            'listing_id' => (int) $row['listing_id'],
            'listing_name' => (string) $row['listing_name'],
            'price_formatted' => formatPrice($row['price'], $row['pricing_type']),
            'unavailable' => $row['listing_status'] !== 'active'
                || $row['registration_status'] !== 'approved'
                || $row['account_status'] !== 'active',
        ];
    }
    $estimate = calculateSelectionEstimate($rows, $guestCount);

    return [
        'count' => count($items),
        'total' => $estimate['total'],
        'total_formatted' => $estimate['formatted'],
        'done_href' => $doneHref,
        'items' => $items,
    ];
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken()) {
    $respond(false, 'Your form expired. Please try again.', $returnUrl);
}
if (!$eventId) {
    $respond(false, 'Choose one of your events before selecting a service.', 'services.php');
}

try {
    $pdo = getDbConnection();
    $event = getOwnedCustomerEvent($pdo, (int) $eventId, (int) $user['user_id']);
    if (
        !$event
        || !in_array($event['event_status'], ['planning', 'booked'], true)
        || $event['event_date'] < date('Y-m-d')
    ) {
        $respond(false, 'That event is not available for new service requests.', 'services.php');
    }

    $selectionKey = (string) $eventId;
    $_SESSION['service_selection'][$selectionKey] ??= [];

    if ($action === 'remove') {
        if ($listingId) {
            unset($_SESSION['service_selection'][$selectionKey][(int) $listingId]);
        }

        $respond(
            true,
            'Service removed from your draft selection.',
            $returnUrl,
            ['tray' => $buildTraySnapshot($pdo, (int) $eventId, $doneUrl, (int) ($event['guest_count'] ?? 0))]
        );
    }

    if (in_array($action, ['add', 'replace'], true)) {
        if (!$listingId) {
            $respond(false, 'Choose a valid service.', $returnUrl);
        }

        $pdo->beginTransaction();
        $lockEvent = $pdo->prepare(
            'SELECT event_id, event_date, event_name
             FROM `EVENT`
             WHERE event_id = :event_id
               AND customer_user_id = :user_id
               AND deleted_at IS NULL
             FOR UPDATE'
        );
        $lockEvent->execute([
            ':event_id' => $eventId,
            ':user_id' => $user['user_id'],
        ]);
        $lockedEvent = $lockEvent->fetch();
        if (!$lockedEvent) {
            $pdo->rollBack();
            $respond(false, 'That event does not belong to your account.', 'services.php');
        }

        $listingStmt = $pdo->prepare(
            'SELECT l.listing_id, l.listing_name, l.price, p.provider_id, p.business_name
             FROM LISTING l
             INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
             INNER JOIN ACCOUNT a ON a.user_id = p.user_id
             WHERE l.listing_id = :listing_id
               AND l.listing_status = \'active\'
               AND p.registration_status = \'approved\'
               AND a.account_status = \'active\'
             FOR UPDATE'
        );
        $listingStmt->execute([':listing_id' => $listingId]);
        $listing = $listingStmt->fetch();
        if (!$listing) {
            $pdo->rollBack();
            $respond(false, 'This service is no longer available.', $returnUrl);
        }

        if ($action === 'replace') {
            $replaceBookingId = filter_var($_POST['replace_booking_id'] ?? null, FILTER_VALIDATE_INT);
            $oldStmt = $pdo->prepare(
                'SELECT b.booking_id, b.listing_id, b.booking_status
                 FROM BOOKING b
                 INNER JOIN `EVENT` e ON e.event_id = b.event_id
                 WHERE b.booking_id = :booking_id
                   AND b.event_id = :event_id
                   AND e.customer_user_id = :user_id
                   AND e.deleted_at IS NULL
                 FOR UPDATE'
            );
            $oldStmt->execute([
                ':booking_id' => $replaceBookingId ?: 0,
                ':event_id' => $eventId,
                ':user_id' => $user['user_id'],
            ]);
            $oldBooking = $oldStmt->fetch();
            if (!$oldBooking || !in_array($oldBooking['booking_status'], ['pending', 'pending_changes_requested', 'confirmed'], true)) {
                $pdo->rollBack();
                $respond(false, 'That booking is not available to replace.', $returnUrl);
            }
            $duplicateStmt = $pdo->prepare(
                'SELECT booking_id FROM BOOKING
                 WHERE event_id = :event_id AND listing_id = :listing_id
                   AND booking_id <> :old_booking_id
                   AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')
                 LIMIT 1'
            );
            $duplicateStmt->execute([
                ':event_id' => $eventId,
                ':listing_id' => $listingId,
                ':old_booking_id' => $oldBooking['booking_id'],
            ]);
            if ($duplicateStmt->fetchColumn()) {
                $pdo->rollBack();
                $respond(false, 'This service is already requested for the event.', $returnUrl);
            }
            $bookReplaceUrl = 'book.php?' . http_build_query([
                'listing_id' => (int) $listingId,
                'event_id' => (int) $eventId,
                'replace_booking_id' => (int) $oldBooking['booking_id'],
            ]);
            $pdo->commit();
            $respond(true, 'Choose your date and time to complete the replacement booking.', $bookReplaceUrl);
        }

        $existingStmt = $pdo->prepare(
            'SELECT booking_id FROM BOOKING
             WHERE event_id = :event_id
               AND listing_id = :listing_id
               AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')
             LIMIT 1'
        );
        $existingStmt->execute([
            ':event_id' => $eventId,
            ':listing_id' => $listingId,
        ]);
        if ($existingStmt->fetchColumn()) {
            $pdo->commit();
            $respond(false, 'This service is already added to ' . $lockedEvent['event_name'] . '.', $returnUrl, [
                'already_added' => true,
            ]);
        }

        $conflictStmt = $pdo->prepare(
            'SELECT 1 FROM BOOKING
             INNER JOIN LISTING existing_listing
                ON existing_listing.listing_id = BOOKING.listing_id
             WHERE existing_listing.provider_id = :provider_id
               AND BOOKING.booking_date = :booking_date
               AND BOOKING.booking_status = \'confirmed\'
             LIMIT 1'
        );
        $conflictStmt->execute([
            ':provider_id' => $listing['provider_id'],
            ':booking_date' => $lockedEvent['event_date'],
        ]);
        $hasConflict = (bool) $conflictStmt->fetchColumn();

        $bookingNotes = trim((string) ($_POST['booking_notes'] ?? ''));
        if (strlen($bookingNotes) > 5000) {
            $pdo->rollBack();
            $respond(false, 'Provider notes must be 5,000 characters or fewer.', $returnUrl);
        }

        $pdo->commit();

        $_SESSION['service_selection'][$selectionKey][(int) $listingId] = [
            'notes' => $bookingNotes,
        ];

        $warningMsg = $hasConflict
            ? 'Availability note: this provider already has a confirmed booking on this event date.'
            : null;

        $respond(
            true,
            'Saved selection for ' . $lockedEvent['event_name'] . ' (not sent to provider yet — submit date & time to request).',
            $returnUrl,
            [
                'event_id' => (int) $eventId,
                'event_name' => (string) $lockedEvent['event_name'],
                'view_event_href' => '/customer/events.php?edit_id=' . (int) $eventId . '#event-services',
                'listing_id' => (int) $listingId,
                'warning' => $warningMsg,
                'tray' => $buildTraySnapshot($pdo, (int) $eventId, $doneUrl, (int) ($event['guest_count'] ?? 0)),
            ]
        );
    }

    if (in_array($action, ['submit', 'done'], true)) {
        $selected = $_SESSION['service_selection'][$selectionKey] ?? [];
        if (!is_array($selected) || !$selected) {
            redirect($doneUrl);
        }

        $totalAdded = count($selected);
        $respond(
            true,
            sprintf(
                '%d draft service%s saved for %s. Complete booking details (date & time) to send requests.',
                $totalAdded,
                $totalAdded === 1 ? '' : 's',
                $event['event_name']
            ),
            'events.php?edit_id=' . (int) $eventId . '#event-services'
        );
    }

    $respond(false, 'Choose a valid service selection action.', $returnUrl);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Service selection runtime error: ' . $e->getMessage());
    $respond(false, $e->getMessage(), $returnUrl);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Service selection database error: ' . $e->getMessage());
    $respond(false, 'We could not save this service selection right now. Please try again.', $returnUrl);
}
