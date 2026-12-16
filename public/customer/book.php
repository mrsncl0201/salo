<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireRole(['customer']);
$listingId = filter_var($_POST['listing_id'] ?? $_GET['listing_id'] ?? null, FILTER_VALIDATE_INT);
$eventId = filter_var($_POST['event_id'] ?? $_GET['event_id'] ?? null, FILTER_VALIDATE_INT);
$replaceBookingId = filter_var($_POST['replace_booking_id'] ?? $_GET['replace_booking_id'] ?? null, FILTER_VALIDATE_INT);
$errorMessage = getFlash('error');
$successMessage = getFlash('success');
$warningMessage = getFlash('warning');
$events = [];
$listing = null;
$event = null;
$alreadyBooked = false;
$dateConflict = false;

try {
    $pdo = getDbConnection();
    $eventsStmt = $pdo->prepare(
        'SELECT e.event_id, e.event_name, e.event_date, e.event_location,
                e.guest_count, et.type_name
         FROM `EVENT` e
         INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
         WHERE e.customer_user_id = :user_id
           AND e.deleted_at IS NULL
           AND e.event_status IN (\'planning\', \'booked\')
           AND e.event_date >= :today
         ORDER BY event_date ASC'
    );
    $eventsStmt->execute([
        ':user_id' => $user['user_id'],
        ':today' => date('Y-m-d'),
    ]);
    $events = $eventsStmt->fetchAll();

    $listingStmt = $pdo->prepare(
        'SELECT l.listing_id, l.listing_name, l.price, l.pricing_type, p.provider_id,
                l.location, c.category_name, p.business_name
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
    $listingStmt->execute([':listing_id' => $listingId ?: 0]);
    $listing = $listingStmt->fetch();

    if ($eventId) {
        $event = getOwnedCustomerEvent($pdo, (int) $eventId, (int) $user['user_id']);
        if (
            !$event
            || !in_array($event['event_status'], ['planning', 'booked'], true)
            || $event['event_date'] < date('Y-m-d')
        ) {
            $event = null;
            $errorMessage = 'That event is not available for new service requests.';
        }
    }

    if ($listing && $event) {
        $alreadyStmt = $pdo->prepare(
            'SELECT 1 FROM BOOKING
             WHERE event_id = :event_id
               AND listing_id = :listing_id
               AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')
             LIMIT 1'
        );
        $alreadyStmt->execute([
            ':event_id' => $event['event_id'],
            ':listing_id' => $listing['listing_id'],
        ]);
        $alreadyBooked = (bool) $alreadyStmt->fetchColumn();

        $conflictStmt = $pdo->prepare(
            'SELECT 1
             FROM BOOKING b
             INNER JOIN LISTING existing_listing
                ON existing_listing.listing_id = b.listing_id
             WHERE existing_listing.provider_id = :provider_id
               AND b.booking_date = :booking_date
               AND b.booking_status = \'confirmed\'
             LIMIT 1'
        );
        $conflictStmt->execute([
            ':provider_id' => $listing['provider_id'],
            ':booking_date' => $event['event_date'],
        ]);
        $dateConflict = (bool) $conflictStmt->fetchColumn();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $eventId = filter_var($_POST['event_id'] ?? null, FILTER_VALIDATE_INT);
        $bookingDate = trim((string) ($_POST['booking_date'] ?? ''));
        $startTime = trim((string) ($_POST['start_time'] ?? ''));
        $endTime = trim((string) ($_POST['end_time'] ?? ''));
        $notes = trim((string) ($_POST['booking_notes'] ?? ''));

        $event = $eventId
            ? getOwnedCustomerEvent($pdo, (int) $eventId, (int) $user['user_id'])
            : null;

        $parsedDate = DateTime::createFromFormat('!Y-m-d', $bookingDate);
        $validDate = $parsedDate && $parsedDate->format('Y-m-d') === $bookingDate;
        $validStart = DateTime::createFromFormat('!H:i', $startTime);
        $validEnd = DateTime::createFromFormat('!H:i', $endTime);
        $validTimes = $validStart && $validStart->format('H:i') === $startTime
            && $validEnd && $validEnd->format('H:i') === $endTime
            && $endTime > $startTime;

        if (!verifyCsrfToken()) {
            $errorMessage = 'Your form expired. Please try again.';
        } elseif (
            !$listing || !$event
            || !in_array($event['event_status'], ['planning', 'booked'], true)
            || $event['event_date'] < date('Y-m-d')
            || !$validDate || $bookingDate < date('Y-m-d') || !$validTimes || strlen($notes) > 5000
        ) {
            $errorMessage = 'Check that you selected your event, a valid event date, and an end time after the start time.';
        } elseif ($bookingDate !== $event['event_date']) {
            $errorMessage = 'The booking date must match the selected event date.';
        } elseif ($alreadyBooked) {
            $errorMessage = 'This service is already added to your event.';
        } else {
            $pdo->beginTransaction();
            $lockEvent = $pdo->prepare(
                'SELECT event_date, event_status, guest_count, event_name FROM `EVENT`
                 WHERE event_id = :event_id
                   AND customer_user_id = :user_id
                   AND deleted_at IS NULL
                 LIMIT 1
                 FOR UPDATE'
            );
            $lockEvent->execute([
                ':event_id' => $event['event_id'],
                ':user_id' => $user['user_id'],
            ]);
            $lockedEvent = $lockEvent->fetch();
            if (
                !$lockedEvent
                || !in_array($lockedEvent['event_status'], ['planning', 'booked'], true)
                || $lockedEvent['event_date'] !== $bookingDate
            ) {
                $pdo->rollBack();
                $errorMessage = 'That event is no longer available for this booking.';
            } else {
            $duplicateStmt = $pdo->prepare(
                'SELECT booking_id FROM BOOKING
                 WHERE event_id = :event_id
                   AND listing_id = :listing_id
                   AND booking_id <> :replace_booking_id
                   AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')
                 LIMIT 1
                 FOR UPDATE'
            );
            $duplicateStmt->execute([
                ':event_id' => $event['event_id'],
                ':listing_id' => $listing['listing_id'],
                ':replace_booking_id' => $replaceBookingId ?: 0,
            ]);
            if ($duplicateStmt->fetchColumn()) {
                $pdo->rollBack();
                $errorMessage = 'This service is already added to your event.';
            } else {
            $lockListing = $pdo->prepare(
                'SELECT l.price, l.pricing_type, l.listing_name, p.user_id AS provider_user_id
                 FROM LISTING l
                 INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
                 INNER JOIN ACCOUNT a ON a.user_id = p.user_id
                 WHERE l.listing_id = :listing_id
                   AND l.listing_status = \'active\'
                   AND p.registration_status = \'approved\'
                   AND a.account_status = \'active\'
                 FOR UPDATE'
            );
            $lockListing->execute([':listing_id' => $listing['listing_id']]);
            $lockedListing = $lockListing->fetch();

            if (!$lockedListing) {
                $pdo->rollBack();
                $errorMessage = 'This service is no longer available.';
            } else {
                $unitPrice = (float) $lockedListing['price'];
                $pricingType = (string) $lockedListing['pricing_type'];
                if ($pricingType === 'per_hour') {
                    $hours = max(0.0, (strtotime($endTime) - strtotime($startTime)) / 3600);
                    $agreedPrice = round($unitPrice * $hours, 2);
                } elseif ($pricingType === 'per_guest') {
                    $agreedPrice = round($unitPrice * max(1, (int) $lockedEvent['guest_count']), 2);
                } else {
                    $agreedPrice = $unitPrice;
                }
                $conflictStmt = $pdo->prepare(
                    'SELECT booking_id
                     FROM BOOKING
                     WHERE listing_id = :listing_id
                       AND booking_date = :booking_date
                       AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')
                       AND start_time IS NOT NULL AND end_time IS NOT NULL
                       AND start_time < :requested_end
                       AND end_time > :requested_start
                     LIMIT 1
                     FOR UPDATE'
                );
                $conflictStmt->execute([
                    ':listing_id' => $listing['listing_id'],
                    ':booking_date' => $bookingDate,
                    ':requested_end' => $endTime . ':00',
                    ':requested_start' => $startTime . ':00',
                ]);

                if ($conflictStmt->fetch()) {
                    $pdo->rollBack();
                    $errorMessage = 'This service already has a booking that overlaps that time. Choose another time.';
                } else {
                    $insert = $pdo->prepare(
                        'INSERT INTO BOOKING
                            (event_id, listing_id, booking_date, start_time, end_time,
                             agreed_price, booking_notes, booking_status)
                         VALUES
                            (:event_id, :listing_id, :booking_date, :start_time, :end_time,
                             :agreed_price, :booking_notes, \'pending\')'
                    );
                    $insert->execute([
                        ':event_id' => $event['event_id'],
                        ':listing_id' => $listing['listing_id'],
                        ':booking_date' => $bookingDate,
                        ':start_time' => $startTime . ':00',
                        ':end_time' => $endTime . ':00',
                        ':agreed_price' => $agreedPrice,
                        ':booking_notes' => $notes !== '' ? $notes : null,
                    ]);
                    $bookingId = (int) $pdo->lastInsertId();
                    if ($replaceBookingId) {
                        $replaceStmt = $pdo->prepare(
                            'UPDATE BOOKING
                             SET booking_status = \'cancelled\',
                                 cancelled_at = CURRENT_TIMESTAMP,
                                 replaced_by_booking_id = :new_booking_id
                             WHERE booking_id = :old_booking_id
                               AND event_id = :event_id
                               AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')'
                        );
                        $replaceStmt->execute([
                            ':new_booking_id' => $bookingId,
                            ':old_booking_id' => $replaceBookingId,
                            ':event_id' => $event['event_id'],
                        ]);
                    }
                    createNotification(
                        $pdo,
                        (int) $lockedListing['provider_user_id'],
                        'New booking request',
                        sprintf(
                            '%s requested %s for %s on %s.',
                            trim($user['first_name'] . ' ' . $user['last_name']),
                            $lockedListing['listing_name'],
                            $lockedEvent['event_name'],
                            date('M j, Y', strtotime($bookingDate))
                        ),
                        'booking',
                        '/provider/provider.php#provider-bookings'
                    );
                    $pdo->commit();
                    unset($_SESSION['service_selection'][(string) $event['event_id']][(int) $listing['listing_id']]);
                    setFlash(
                        'success',
                        $replaceBookingId
                            ? 'Previous booking cancelled and replacement booking request sent to the provider. Track its status in My Bookings or below.'
                            : 'Booking request sent to the provider. Track its status in My Bookings or below.'
                    );
                    redirect('events.php?edit_id=' . (int) $event['event_id'] . '#event-services');
                }
            }
            }
            }
        }
    }

    if ($eventId && !isset($event)) {
        $event = getOwnedCustomerEvent($pdo, (int) $eventId, (int) $user['user_id']);
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Booking creation database error: ' . $e->getMessage());
    $errorMessage = 'We could not load or save this booking. Please try again.';
    $events = $events ?? [];
    $listing = $listing ?? null;
    $event = $event ?? null;
}

$draftEntry = $event && $listing
    ? ($_SESSION['service_selection'][(string) $event['event_id']][(int) $listing['listing_id']] ?? null)
    : null;
$draftNote = is_array($draftEntry)
    ? (string) ($draftEntry['notes'] ?? '')
    : (is_string($draftEntry) ? $draftEntry : '');
$selectedEventDate = $event['event_date'] ?? '';
$pageTitle = APP_NAME . ' | Book a Service';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>

    <main class="dashboard-page">
        <div class="container page-stack">
            <?php renderBreadcrumbs([['label' => 'Home', 'href' => '/index.html'], ['label' => 'Explore Services', 'href' => 'services.php'], ['label' => 'Request a booking']]); ?>
            <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
            <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>
            <?php if ($warningMessage): ?><div class="flash-message warning" role="status"><?= h($warningMessage) ?></div><?php endif; ?>
            <?php if (!$listing): ?>
                <div class="panel empty-state-block"><h2>Service unavailable</h2><p>This listing is not active or no longer available to book.</p><a class="btn btn-outline" href="services.php">Back to services</a></div>
            <?php elseif (!$events): ?>
                <div class="panel empty-state-block"><h2>Create an event first</h2><p>Service requests must be attached to one of your events.</p><a class="btn btn-primary" href="events.php?service_id=<?= (int) $listing['listing_id'] ?>#create-event">Create an event</a></div>
            <?php elseif (!$event): ?>
                <section class="panel event-selector-panel">
                    <h2>Which event is this for?</h2>
                    <p><?= h($listing['listing_name']) ?> · <?= h($listing['business_name']) ?></p>
                    <form method="GET" class="event-selector-form">
                        <input type="hidden" name="listing_id" value="<?= (int) $listing['listing_id'] ?>">
                        <div class="field-group">
                            <label for="event_id">Choose your event</label>
                            <select id="event_id" name="event_id" required>
                                <option value="">Select an event</option>
                                <?php foreach ($events as $customerEvent): ?>
                                    <option value="<?= (int) $customerEvent['event_id'] ?>"><?= h($customerEvent['event_name']) ?> — <?= h(date('M j, Y', strtotime($customerEvent['event_date']))) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="btn btn-primary" type="submit">Choose event</button>
                    </form>
                    <a class="view-link" href="events.php#create-event">Plan an event</a>
                </section>
            <?php else: ?>
                <section class="panel event-context-banner">
                    <div>
                        <span class="listing-category">Booking for</span>
                        <h3><?= h($event['event_name']) ?></h3>
                        <p><?= h($event['type_name']) ?> · <?= h(date('F j, Y', strtotime($event['event_date']))) ?> · <?= h($event['event_location'] ?: 'Location not set') ?> · <?= (int) $event['guest_count'] ?> guests</p>
                    </div>
                    <a class="btn btn-outline" href="book.php?listing_id=<?= (int) $listing['listing_id'] ?>">Change event</a>
                </section>
                <?php if ($dateConflict): ?>
                    <div class="flash-message warning availability-warning" role="status">
                        This provider has another confirmed booking on your event date. You can still send a request; the provider will confirm availability.
                    </div>
                <?php endif; ?>
                <?php
                $pricingType = (string) $listing['pricing_type'];
                $priceLabel = match ($pricingType) {
                    'per_hour' => 'Rate: ' . formatPrice($listing['price'], $pricingType),
                    'per_guest' => 'Rate: ' . formatPrice($listing['price'], $pricingType) . ' · Est. ' . formatPrice((float) $listing['price'] * max(1, (int) $event['guest_count']), 'fixed') . ' (' . (int) $event['guest_count'] . ' guests)',
                    'custom' => 'Estimate: ' . formatPrice($listing['price'], $pricingType),
                    default => formatPrice($listing['price'], $pricingType),
                };
                ?>
                <div class="dashboard-hero">
                    <div><h2>Request a booking</h2><p><?= h($listing['listing_name']) ?> · <?= h($listing['business_name']) ?></p></div>
                    <strong class="listing-price"><?= h($priceLabel) ?></strong>
                </div>
                <section class="panel">
                    <?php if ($alreadyBooked): ?>
                        <h3>Already added to this event</h3>
                        <p>This service already has an active request for <?= h($event['event_name']) ?>.</p>
                        <a class="btn btn-outline" href="events.php?edit_id=<?= (int) $event['event_id'] ?>#event-services">Edit event services</a>
                    <?php else: ?>
                        <form method="POST" class="auth-form-grid" data-booking-form>
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="listing_id" value="<?= (int) $listing['listing_id'] ?>">
                            <input type="hidden" name="event_id" value="<?= (int) $event['event_id'] ?>">
                            <?php if ($replaceBookingId): ?><input type="hidden" name="replace_booking_id" value="<?= (int) $replaceBookingId ?>"><?php endif; ?>
                            <div class="field-group field-full">
                                <label for="selected_event">Event</label>
                                <input id="selected_event" type="text" value="<?= h($event['event_name'] . ' — ' . date('M j, Y', strtotime($event['event_date']))) ?>" readonly>
                                <a class="view-link" href="book.php?listing_id=<?= (int) $listing['listing_id'] ?>">Change</a>
                            </div>
                            <div class="field-group">
                                <label for="booking_date">Booking date (event date)</label>
                                <input id="booking_date" name="booking_date" type="date" min="<?= h(date('Y-m-d')) ?>" value="<?= h($_POST['booking_date'] ?? $selectedEventDate) ?>" required>
                            </div>
                            <div class="field-group">
                                <label for="start_time">Start time</label>
                                <input id="start_time" name="start_time" type="time" value="<?= h($_POST['start_time'] ?? '') ?>" required>
                            </div>
                            <div class="field-group">
                                <label for="end_time">End time</label>
                                <input id="end_time" name="end_time" type="time" value="<?= h($_POST['end_time'] ?? '') ?>" required>
                            </div>
                            <div class="field-group field-full">
                                <label for="booking_notes">Optional notes</label>
                                <textarea id="booking_notes" name="booking_notes" rows="3" maxlength="5000" placeholder="Example: Outdoor garden setup by 3:00 PM, warm neutral theme"><?= h($_POST['booking_notes'] ?? $draftNote) ?></textarea>
                            </div>
                            <div class="field-group field-full">
                                <?php if ($listing['pricing_type'] === 'per_hour'): ?>
                                    <p class="form-help">Estimated rate shown is per hour. This form does not calculate total hours automatically; the final price is determined by your confirmed start and end times with the provider. Payment is not collected in this demo.</p>
                                <?php elseif ($listing['pricing_type'] === 'per_guest'): ?>
                                    <p class="form-help">Estimated rate shown is per guest (your event currently lists <?= (int) $event['guest_count'] ?> guest<?= (int) $event['guest_count'] === 1 ? '' : 's' ?>). The final price is determined by final guest count and provider confirmation. Payment is not collected in this demo.</p>
                                <?php elseif ($listing['pricing_type'] === 'custom'): ?>
                                    <p class="form-help">Custom pricing — the shown amount is an estimate. Final price is determined by the provider based on your notes and requirements. Payment is not collected in this demo.</p>
                                <?php else: ?>
                                    <p class="form-help">Fixed listing price. Your booking request will be sent to the provider for confirmation. Payment is not collected in this demo.</p>
                                <?php endif; ?>
                                <button type="submit" class="btn btn-primary">Send booking request</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    </main>

<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
