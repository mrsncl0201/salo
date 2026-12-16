<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireRole(['customer']);
$successMessage = getFlash('success');
$errorMessage = getFlash('error');
$replacePromptEventId = getFlash('replace_prompt_event_id');

try {
    $pdo = getDbConnection();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'record_demo_payment') {
        $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
        $paymentMethod = trim((string) ($_POST['payment_method'] ?? ''));
        $amountRaw = $_POST['amount'] ?? '';
        $amount = is_numeric($amountRaw) ? round((float) $amountRaw, 2) : 0.0;
        $refInput = strtoupper(trim((string) ($_POST['reference_number'] ?? '')));

        if (!verifyCsrfToken()) {
            setFlash('error', 'Your form expired. Please try again.');
            redirect('bookings.php');
        }
        if (
            !$bookingId
            || !in_array($paymentMethod, ['GCash', 'Bank Transfer', 'Cash'], true)
            || $amount <= 0
            || ($refInput !== '' && (!preg_match('/^[A-Z0-9-]{4,50}$/', $refInput)))
        ) {
            setFlash('error', 'Enter a valid payment method, amount above 0, and optional alphanumeric reference.');
            redirect('bookings.php');
        }

        try {
            $pdo->beginTransaction();
            $bkStmt = $pdo->prepare(
                'SELECT b.booking_id, b.agreed_price, b.booking_status,
                        e.event_name, l.listing_name, p.user_id AS provider_user_id
                 FROM BOOKING b
                 INNER JOIN `EVENT` e ON e.event_id = b.event_id
                 INNER JOIN LISTING l ON l.listing_id = b.listing_id
                 INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
                 WHERE b.booking_id = :booking_id
                   AND e.customer_user_id = :user_id
                   AND e.deleted_at IS NULL
                 LIMIT 1
                 FOR UPDATE'
            );
            $bkStmt->execute([
                ':booking_id' => $bookingId,
                ':user_id' => $user['user_id'],
            ]);
            $targetBooking = $bkStmt->fetch();

            if (!$targetBooking || !in_array($targetBooking['booking_status'], ['confirmed', 'completed'], true)) {
                $pdo->rollBack();
                setFlash('error', 'Payments can only be recorded for confirmed or completed bookings.');
                redirect('bookings.php');
            }
            if ($amount > (float) $targetBooking['agreed_price']) {
                $pdo->rollBack();
                setFlash('error', 'Payment amount cannot exceed the agreed booking price.');
                redirect('bookings.php');
            }

            $pendingCheck = $pdo->prepare(
                'SELECT payment_id FROM PAYMENT
                 WHERE booking_id = :booking_id AND payment_status = \'pending\'
                 LIMIT 1 FOR UPDATE'
            );
            $pendingCheck->execute([':booking_id' => $bookingId]);
            if ($pendingCheck->fetchColumn()) {
                $pdo->rollBack();
                setFlash('error', 'This booking already has a pending payment record awaiting confirmation.');
                redirect('bookings.php');
            }

            $reference = $refInput !== '' ? $refInput : ('SALO-DEMO-' . strtoupper(bin2hex(random_bytes(4))));
            $dupRef = $pdo->prepare('SELECT 1 FROM PAYMENT WHERE reference_number = :ref LIMIT 1');
            $dupRef->execute([':ref' => $reference]);
            if ($dupRef->fetchColumn()) {
                $pdo->rollBack();
                setFlash('error', 'That reference number is already in use. Leave it blank or enter a unique reference.');
                redirect('bookings.php');
            }

            $pdo->prepare(
                'INSERT INTO PAYMENT (booking_id, amount, payment_date, payment_method, payment_status, reference_number)
                 VALUES (:booking_id, :amount, NULL, :payment_method, \'pending\', :reference_number)'
            )->execute([
                ':booking_id' => $bookingId,
                ':amount' => $amount,
                ':payment_method' => $paymentMethod,
                ':reference_number' => $reference,
            ]);

            createNotification(
                $pdo,
                (int) $targetBooking['provider_user_id'],
                'Pending payment recorded',
                sprintf(
                    '%s recorded a %s demo payment (%s) for %s (%s). Review and update its status in the Provider Portal.',
                    trim($user['first_name'] . ' ' . $user['last_name']),
                    $paymentMethod,
                    formatBookingPrice($amount, 'fixed'),
                    $targetBooking['listing_name'],
                    $reference
                ),
                'payment',
                '/provider/provider.php#provider-bookings'
            );

            $pdo->commit();
            setFlash('success', 'Demo payment recorded as Pending (' . $reference . '). The provider can mark it Paid after verification.');
            redirect('bookings.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Customer demo payment error: ' . $e->getMessage());
            setFlash('error', 'Could not record that payment right now. Please try again.');
            redirect('bookings.php');
        }
    }

    $stmt = $pdo->prepare(
        'SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.agreed_price,
                b.booking_status, b.booking_notes, b.created_at,
                e.event_id, e.event_name, l.listing_name, l.pricing_type,
                c.category_name, p.business_name, p.business_email, p.business_phone,
                (SELECT lp.payment_status FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_status,
                (SELECT lp.amount FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_amount,
                (SELECT lp.reference_number FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_ref,
                COALESCE((SELECT SUM(CASE WHEN pay.payment_status = \'paid\' THEN pay.amount ELSE 0 END) FROM PAYMENT pay WHERE pay.booking_id = b.booking_id), 0) AS paid_total
         FROM BOOKING b
         INNER JOIN `EVENT` e ON e.event_id = b.event_id
         INNER JOIN LISTING l ON l.listing_id = b.listing_id
         INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
         INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
         WHERE e.customer_user_id = :user_id
         ORDER BY b.created_at DESC'
    );
    $stmt->execute([':user_id' => $user['user_id']]);
    $bookings = $stmt->fetchAll();
    $eventsStmt = $pdo->prepare(
        'SELECT event_id, event_name, event_date FROM `EVENT`
         WHERE customer_user_id = :user_id AND deleted_at IS NULL AND event_status <> \'cancelled\'
         ORDER BY event_date'
    );
    $eventsStmt->execute([':user_id' => $user['user_id']]);
    $customerEvents = $eventsStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Customer bookings database error: ' . $e->getMessage());
    $bookings = [];
    $customerEvents = [];
    $errorMessage = $errorMessage ?: 'Your bookings are temporarily unavailable. Please try again.';
}
$pageTitle = APP_NAME . ' | My Bookings';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>

    <main class="dashboard-page">
        <div class="container page-stack">
            <?php renderBreadcrumbs([['label' => 'Home', 'href' => '/index.html'], ['label' => 'My Bookings']]); ?>
            <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
            <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>
            <?php if ($replacePromptEventId): ?>
                <section class="panel event-context-banner">
                    <div><h3>Do you want to find another service for this event?</h3></div>
                    <a class="btn btn-primary" href="services.php?event_id=<?= (int) $replacePromptEventId ?>&amp;return_to_editor=1">Find another service</a>
                    <a class="btn btn-outline" href="bookings.php">Not now</a>
                </section>
            <?php endif; ?>
            <div class="dashboard-hero"><div><h2>My Bookings</h2></div><a class="btn btn-primary" href="services.php">Browse services</a></div>

            <?php if ($bookings): ?>
                <div class="panel table-panel">
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>Service</th><th>Event</th><th>Provider</th><th>Date & time</th><th>Agreed price</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($bookings as $booking): ?>
                                    <tr>
                                        <td><?= h($booking['listing_name']) ?><small><?= h($booking['category_name']) ?></small><?php if ($booking['booking_notes']): ?><small><?= h($booking['booking_notes']) ?></small><?php endif; ?></td>
                                        <td><a href="events.php?edit_id=<?= (int) $booking['event_id'] ?>#event-services"><?= h($booking['event_name']) ?></a></td>
                                        <td><?= h($booking['business_name']) ?><small><?= h($booking['business_email']) ?></small></td>
                                        <td>
                                            <?= h(date('M j, Y', strtotime($booking['booking_date']))) ?>
                                            <?php
                                            $startShort = substr((string) ($booking['start_time'] ?? ''), 0, 5);
                                            $endShort = substr((string) ($booking['end_time'] ?? ''), 0, 5);
                                            ?>
                                            <small><?= ($startShort !== '' || $endShort !== '') ? h($startShort . '–' . $endShort) : 'Time flexible' ?></small>
                                        </td>
                                        <td>
                                            <?= h(formatBookingPrice($booking['agreed_price'], $booking['pricing_type'])) ?>
                                            <?php if (!empty($booking['latest_payment_status'])): ?>
                                                <small>
                                                    <span class="status-badge status-<?= h(paymentStatusClass((string) $booking['latest_payment_status'])) ?>">
                                                        <?= h(paymentStatusLabel((string) $booking['latest_payment_status'])) ?>
                                                    </span>
                                                    <?= h(formatBookingPrice($booking['latest_payment_amount'], 'fixed')) ?>
                                                    <?php if (!empty($booking['latest_payment_ref'])): ?>· <?= h($booking['latest_payment_ref']) ?><?php endif; ?>
                                                </small>
                                            <?php endif; ?>
                                            <small>Demo/manual record — no online payment collected</small>
                                            <?php if (
                                                in_array($booking['booking_status'], ['confirmed', 'completed'], true)
                                                && ($booking['latest_payment_status'] ?? '') !== 'pending'
                                                && (float) ($booking['paid_total'] ?? 0) < (float) $booking['agreed_price']
                                            ): ?>
                                                <details class="booking-edit-details">
                                                    <summary class="btn btn-outline btn-sm">Record demo payment</summary>
                                                    <form method="POST" class="inline-payment-form">
                                                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                        <input type="hidden" name="action" value="record_demo_payment">
                                                        <input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>">
                                                        <label>Method
                                                            <select name="payment_method" required>
                                                                <option value="GCash">GCash</option>
                                                                <option value="Bank Transfer">Bank Transfer</option>
                                                                <option value="Cash">Cash</option>
                                                            </select>
                                                        </label>
                                                        <label>Amount (PHP)
                                                            <input name="amount" type="number" step="0.01" min="1" max="<?= h((string) $booking['agreed_price']) ?>" value="<?= h((string) max(0, (float) $booking['agreed_price'] - (float) ($booking['paid_total'] ?? 0))) ?>" required>
                                                        </label>
                                                        <label>Reference <span class="field-hint">(optional)</span>
                                                            <input name="reference_number" type="text" maxlength="50" placeholder="Auto-generated if blank">
                                                        </label>
                                                        <button class="btn btn-primary btn-sm" type="submit">Submit as Pending</button>
                                                    </form>
                                                </details>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?= h(bookingStatusClass($booking['booking_status'])) ?>"><?= h(bookingStatusLabel($booking['booking_status'])) ?></span>
                                            <?php if (in_array($booking['booking_status'], ['pending', 'pending_changes_requested', 'confirmed'], true)): ?>
                                                <div class="booking-actions-row">
                                                    <button class="btn btn-outline btn-sm"
                                                            type="button"
                                                            data-edit-service-trigger
                                                            data-booking-id="<?= (int) $booking['booking_id'] ?>"
                                                            data-event-id="<?= (int) $booking['event_id'] ?>"
                                                            data-listing-name="<?= h($booking['listing_name']) ?>"
                                                            data-business-name="<?= h($booking['business_name']) ?>"
                                                            data-booking-status="<?= h($booking['booking_status']) ?>"
                                                            data-booking-notes="<?= h((string) ($booking['booking_notes'] ?? '')) ?>"
                                                            data-start-time="<?= h($startShort) ?>"
                                                            data-end-time="<?= h($endShort) ?>"
                                                            data-replace-href="services.php?event_id=<?= (int) $booking['event_id'] ?>&amp;replace_booking_id=<?= (int) $booking['booking_id'] ?>&amp;return_to_editor=1">Edit service</button>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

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
                        <input type="hidden" name="return_to" value="bookings">
                        <input type="hidden" name="booking_id" value="" data-edit-service-booking-id>
                        <div class="field-group field-full">
                            <label for="edit-booking-event">Event</label>
                            <select id="edit-booking-event" name="event_id" data-edit-service-event-id required>
                                <?php foreach ($customerEvents as $customerEvent): ?>
                                    <option value="<?= (int) $customerEvent['event_id'] ?>"><?= h($customerEvent['event_name']) ?> — <?= h(date('M j, Y', strtotime($customerEvent['event_date']))) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="edit-service-time-grid">
                            <div class="field-group">
                                <label for="edit-booking-start-time">Start time</label>
                                <input id="edit-booking-start-time" name="start_time" type="time" data-edit-service-start-time>
                            </div>
                            <div class="field-group">
                                <label for="edit-booking-end-time">End time</label>
                                <input id="edit-booking-end-time" name="end_time" type="time" data-edit-service-end-time>
                            </div>
                        </div>
                        <div class="field-group field-full">
                            <label for="edit-service-note">Note for provider</label>
                            <textarea id="edit-service-note" name="booking_notes" rows="3" maxlength="5000" placeholder="Example: Setup by 3:00 PM, outdoor garden area" data-edit-service-note></textarea>
                        </div>
                    </form>

                    <div class="edit-service-footer edit-service-footer--triple">
                        <div class="edit-service-secondary-actions" data-edit-service-secondary>
                            <a href="#" class="btn btn-outline" data-edit-service-replace>Replace service</a>
                            <button type="button" class="btn btn-destructive" data-edit-service-remove-open>Cancel booking</button>
                        </div>
                        <button class="btn btn-primary" type="submit" form="edit-service-form">Save changes</button>
                    </div>
                    <p class="form-help edit-service-reapprove-note" data-edit-service-reapprove hidden>Saving changes will set this booking to Pending (changes requested) for provider re-approval.</p>

                    <div class="edit-service-remove-confirm" data-edit-service-remove-confirm hidden>
                        <p class="confirm-dialog-desc">Cancel this booking? This service request will remain in your booking history as Cancelled.</p>
                        <form method="POST" action="booking-actions.php" class="confirm-dialog-actions">
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="return_to" value="bookings">
                            <input type="hidden" name="booking_id" value="" data-edit-service-remove-booking-id>
                            <button class="btn btn-destructive" type="submit">Confirm cancel</button>
                            <button class="btn btn-outline" type="button" data-edit-service-remove-cancel>Keep booking</button>
                        </form>
                    </div>
                </dialog>
            <?php else: ?>
                <div class="panel empty-state-block"><h3>No bookings yet</h3><p>Once you request an available service, its provider, event date, price, and status will show here.</p><a class="btn btn-primary" href="services.php">Explore services</a></div>
            <?php endif; ?>
        </div>
    </main>

<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
