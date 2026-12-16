<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireRole(['customer']);
$successMessage = getFlash('success');
$errorMessage = getFlash('error');
$replacePromptEventId = getFlash('replace_prompt_event_id');

try {
    $pdo = getDbConnection();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['select_cash_payment', 'submit_gcash_proof'], true)) {
        $postAction = (string) $_POST['action'];
        $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);

        if (!verifyCsrfToken()) {
            setFlash('error', 'Your form expired. Please try again.');
            redirect('bookings.php');
        }
        if (!$bookingId) {
            setFlash('error', 'Choose a valid booking for payment.');
            redirect('bookings.php');
        }

        $refInput = '';
        if ($postAction === 'submit_gcash_proof') {
            $refInput = strtoupper(trim((string) ($_POST['reference_number'] ?? '')));
            if (!preg_match('/^[A-Z0-9-]{4,50}$/', $refInput)) {
                setFlash('error', 'Enter a valid GCash reference number (4–50 letters, numbers, or hyphens).');
                redirect('bookings.php');
            }
        }

        $newProofFilename = null;
        $oldProofToDelete = null;

        try {
            $pdo->beginTransaction();
            $bkStmt = $pdo->prepare(
                'SELECT b.booking_id, b.agreed_price, b.booking_status,
                        e.event_name, l.listing_name
                 FROM BOOKING b
                 INNER JOIN `EVENT` e ON e.event_id = b.event_id
                 INNER JOIN LISTING l ON l.listing_id = b.listing_id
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
                setFlash('error', 'Payments can only be arranged for confirmed or completed bookings.');
                redirect('bookings.php');
            }

            $paidStmt = $pdo->prepare(
                'SELECT COALESCE(SUM(CASE WHEN payment_status = \'paid\' THEN amount ELSE 0 END), 0)
                 FROM PAYMENT
                 WHERE booking_id = :booking_id'
            );
            $paidStmt->execute([':booking_id' => $bookingId]);
            $paidTotal = (float) $paidStmt->fetchColumn();
            $remainingAmount = round(max(0.0, (float) $targetBooking['agreed_price'] - $paidTotal), 2);

            if ($remainingAmount <= 0) {
                $pdo->rollBack();
                setFlash('error', 'This booking is already paid in full.');
                redirect('bookings.php');
            }

            $existingStmt = $pdo->prepare(
                'SELECT payment_id, payment_status, payment_method, proof_image_path
                 FROM PAYMENT
                 WHERE booking_id = :booking_id
                 ORDER BY created_at DESC, payment_id DESC
                 FOR UPDATE'
            );
            $existingStmt->execute([':booking_id' => $bookingId]);
            $existingPayments = $existingStmt->fetchAll();
            $latestPayment = $existingPayments[0] ?? null;

            foreach ($existingPayments as $ep) {
                if ($ep['payment_status'] === 'pending' || $ep['payment_status'] === 'cash_due') {
                    $pdo->rollBack();
                    setFlash('error', 'This booking already has a payment awaiting meetup or verification.');
                    redirect('bookings.php');
                }
                if ($postAction === 'select_cash_payment' && $ep['payment_status'] === 'proof_submitted') {
                    $pdo->rollBack();
                    setFlash('error', 'GCash proof is already submitted for this booking and awaiting admin review.');
                    redirect('bookings.php');
                }
            }

            if ($postAction === 'select_cash_payment') {
                if ($latestPayment && $latestPayment['payment_status'] === 'rejected') {
                    $oldProofToDelete = $latestPayment['proof_image_path'] ?: null;
                    $pdo->prepare(
                        'UPDATE PAYMENT
                         SET amount = :amount,
                             payment_date = NULL,
                             payment_method = \'Cash on Meetup\',
                             payment_status = \'cash_due\',
                             reference_number = NULL,
                             proof_image_path = NULL,
                             proof_submitted_at = NULL,
                             reviewed_by_admin_id = NULL,
                             reviewed_at = NULL,
                             rejection_reason = NULL
                         WHERE payment_id = :payment_id'
                    )->execute([
                        ':amount' => $remainingAmount,
                        ':payment_id' => $latestPayment['payment_id'],
                    ]);
                } else {
                    $pdo->prepare(
                        'INSERT INTO PAYMENT (booking_id, amount, payment_date, payment_method, payment_status, reference_number)
                         VALUES (:booking_id, :amount, NULL, \'Cash on Meetup\', \'cash_due\', NULL)'
                    )->execute([
                        ':booking_id' => $bookingId,
                        ':amount' => $remainingAmount,
                    ]);
                }

                $pdo->commit();
                deletePaymentProofFile($oldProofToDelete);
                setFlash('success', 'Cash on meetup selected. Payment is marked Due at meetup until an admin confirms cash receipt.');
                redirect('bookings.php');
            }

            // GCash manual proof submission or replacement/resubmission
            $canUpdateExisting = $latestPayment && in_array($latestPayment['payment_status'], ['proof_submitted', 'rejected'], true);
            $excludePaymentId = $canUpdateExisting ? (int) $latestPayment['payment_id'] : 0;

            $dupRef = $pdo->prepare(
                'SELECT payment_id FROM PAYMENT
                 WHERE reference_number = :ref AND payment_id <> :exclude_id
                 LIMIT 1'
            );
            $dupRef->execute([
                ':ref' => $refInput,
                ':exclude_id' => $excludePaymentId,
            ]);
            if ($dupRef->fetchColumn()) {
                $pdo->rollBack();
                setFlash('error', 'That GCash reference number is already used by another payment. Check your receipt and try again.');
                redirect('bookings.php');
            }

            $upload = storePaymentProofUpload($_FILES['proof_image'] ?? [], (int) $bookingId);
            if (!$upload['ok']) {
                $pdo->rollBack();
                setFlash('error', $upload['error']);
                redirect('bookings.php');
            }
            $newProofFilename = $upload['filename'];

            if ($canUpdateExisting) {
                $oldProofToDelete = $latestPayment['proof_image_path'] ?: null;
                $pdo->prepare(
                    'UPDATE PAYMENT
                     SET amount = :amount,
                         payment_date = NULL,
                         payment_method = \'GCash\',
                         payment_status = \'proof_submitted\',
                         reference_number = :reference_number,
                         proof_image_path = :proof_image_path,
                         proof_submitted_at = NOW(),
                         reviewed_by_admin_id = NULL,
                         reviewed_at = NULL,
                         rejection_reason = NULL
                     WHERE payment_id = :payment_id'
                )->execute([
                    ':amount' => $remainingAmount,
                    ':reference_number' => $refInput,
                    ':proof_image_path' => $newProofFilename,
                    ':payment_id' => $latestPayment['payment_id'],
                ]);
            } else {
                $pdo->prepare(
                    'INSERT INTO PAYMENT
                        (booking_id, amount, payment_date, payment_method, payment_status,
                         reference_number, proof_image_path, proof_submitted_at)
                     VALUES
                        (:booking_id, :amount, NULL, \'GCash\', \'proof_submitted\',
                         :reference_number, :proof_image_path, NOW())'
                )->execute([
                    ':booking_id' => $bookingId,
                    ':amount' => $remainingAmount,
                    ':reference_number' => $refInput,
                    ':proof_image_path' => $newProofFilename,
                ]);
            }

            $customerName = trim($user['first_name'] . ' ' . $user['last_name']);
            createNotification(
                $pdo,
                (int) $user['user_id'],
                'GCash proof submitted',
                sprintf(
                    'Your GCash proof (%s, %s) for %s was submitted for manual admin verification.',
                    formatBookingPrice($remainingAmount, 'fixed'),
                    $refInput,
                    $targetBooking['listing_name']
                ),
                'payment',
                '/customer/bookings.php'
            );
            notifyActiveAdmins(
                $pdo,
                'GCash proof needs review',
                sprintf(
                    '%s submitted GCash proof (%s, %s) for %s (%s). Review and verify in Admin Payments.',
                    $customerName,
                    formatBookingPrice($remainingAmount, 'fixed'),
                    $refInput,
                    $targetBooking['listing_name'],
                    $targetBooking['event_name']
                ),
                'payment',
                '/admin/payments.php?status=proof_submitted'
            );

            $pdo->commit();
            deletePaymentProofFile($oldProofToDelete);
            setFlash('success', 'GCash proof submitted (' . $refInput . '). It remains unverified until an authorized admin reviews it.');
            redirect('bookings.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            deletePaymentProofFile($newProofFilename);
            error_log('Customer payment error: ' . $e->getMessage());
            setFlash('error', 'Could not save your payment details right now. Please try again.');
            redirect('bookings.php');
        }
    }

    $stmt = $pdo->prepare(
        'SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.agreed_price,
                b.booking_status, b.booking_notes, b.created_at,
                e.event_id, e.event_name, l.listing_name, l.pricing_type,
                c.category_name, p.business_name, p.business_email, p.business_phone,
                (SELECT lp.payment_id FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_id,
                (SELECT lp.payment_status FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_status,
                (SELECT lp.payment_method FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_method,
                (SELECT lp.amount FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_amount,
                (SELECT lp.reference_number FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_ref,
                (SELECT lp.payment_date FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_date,
                (SELECT lp.proof_image_path FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_proof_image_path,
                (SELECT lp.rejection_reason FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_rejection_reason,
                (SELECT lp.reviewed_at FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_reviewed_at,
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
            <div class="dashboard-hero"><div><h2>My Bookings</h2></div><?php if ($bookings): ?><a class="btn btn-primary" href="services.php">Explore services</a><?php endif; ?></div>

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
                                            <?php
                                            $payStatus = (string) ($booking['latest_payment_status'] ?? '');
                                            $payMethod = (string) ($booking['latest_payment_method'] ?? '');
                                            $remainingDue = max(0.0, (float) $booking['agreed_price'] - (float) ($booking['paid_total'] ?? 0));
                                            $isEligibleBooking = in_array($booking['booking_status'], ['confirmed', 'completed'], true);
                                            ?>
                                            <?php if ($payStatus !== ''): ?>
                                                <small>
                                                    <span class="status-badge status-<?= h(paymentStatusClass($payStatus)) ?>">
                                                        <?= h(paymentStatusLabel($payStatus)) ?>
                                                    </span>
                                                    <?= h(paymentMethodLabel($payMethod)) ?> · <?= h(formatBookingPrice($booking['latest_payment_amount'], 'fixed')) ?>
                                                    <?php if (!empty($booking['latest_payment_ref'])): ?> · Ref: <?= h($booking['latest_payment_ref']) ?><?php endif; ?>
                                                </small>
                                                <?php if ($payStatus === 'paid' && !empty($booking['latest_payment_date'])): ?>
                                                    <small>Confirmed on <?= h(date('M j, Y g:i A', strtotime((string) $booking['latest_payment_date']))) ?></small>
                                                <?php elseif ($payStatus === 'cash_due'): ?>
                                                    <small>Pay cash at your meetup. An authorized admin will mark this Paid once cash receipt is confirmed.</small>
                                                <?php elseif ($payStatus === 'proof_submitted'): ?>
                                                    <small>
                                                        Awaiting manual admin review (Salo is not connected directly to GCash).
                                                        <?php if (!empty($booking['latest_proof_image_path'])): ?>
                                                            <a href="/payment-proof.php?payment_id=<?= (int) $booking['latest_payment_id'] ?>" target="_blank" rel="noopener">View uploaded proof</a>
                                                        <?php endif; ?>
                                                    </small>
                                                <?php elseif ($payStatus === 'rejected'): ?>
                                                    <small class="payment-rejection-note">
                                                        Rejected<?= !empty($booking['latest_reviewed_at']) ? ' on ' . h(date('M j, Y', strtotime((string) $booking['latest_reviewed_at']))) : '' ?>:
                                                        <?= h($booking['latest_rejection_reason'] ?: 'Please upload a clearer GCash receipt and valid reference number.') ?>
                                                        <?php if (!empty($booking['latest_proof_image_path'])): ?>
                                                            · <a href="/payment-proof.php?payment_id=<?= (int) $booking['latest_payment_id'] ?>" target="_blank" rel="noopener">View previous proof</a>
                                                        <?php endif; ?>
                                                    </small>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <small>Manual verification — choose Cash on meetup or GCash proof after booking confirmation.</small>
                                            <?php endif; ?>

                                            <?php if ($isEligibleBooking && $remainingDue > 0): ?>
                                                <?php if (in_array($payStatus, ['', 'rejected', 'failed', 'refunded'], true)): ?>
                                                    <details class="booking-edit-details">
                                                        <summary class="btn btn-outline btn-sm"><?= $payStatus === 'rejected' ? 'Resubmit payment' : 'Choose payment method' ?></summary>
                                                        <div class="inline-payment-form">
                                                            <p class="field-hint">
                                                                Amount due: <strong><?= h(formatBookingPrice($remainingDue, 'fixed')) ?></strong>.
                                                                Manual verification only — Salo is not connected directly to GCash.
                                                            </p>
                                                            <form method="POST" class="payment-option-block">
                                                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                                <input type="hidden" name="action" value="select_cash_payment">
                                                                <input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>">
                                                                <strong>Option 1: Cash on meetup</strong>
                                                                <p class="field-hint">Pay in cash directly at your meetup. Status stays &ldquo;Due at meetup&rdquo; until an authorized admin records cash receipt.</p>
                                                                <button class="btn btn-outline btn-sm" type="submit">Select Cash on Meetup</button>
                                                            </form>
                                                            <hr class="payment-divider">
                                                            <form method="POST" enctype="multipart/form-data" class="payment-option-block">
                                                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                                <input type="hidden" name="action" value="submit_gcash_proof">
                                                                <input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>">
                                                                <strong>Option 2: GCash (manual verification)</strong>
                                                                <p class="field-hint">Send payment via GCash, then enter your reference number and upload a receipt screenshot (JPG, PNG, or WebP, max 5 MB). Never share your GCash PIN or OTP.</p>
                                                                <label>GCash reference number
                                                                    <input name="reference_number" type="text" maxlength="50" pattern="[A-Za-z0-9-]{4,50}" value="<?= $payStatus === 'rejected' ? h((string) ($booking['latest_payment_ref'] ?? '')) : '' ?>" placeholder="e.g. 9012345678901" required>
                                                                </label>
                                                                <label>Receipt screenshot
                                                                    <input name="proof_image" type="file" accept="image/jpeg,image/png,image/webp" required>
                                                                </label>
                                                                <button class="btn btn-primary btn-sm" type="submit"><?= $payStatus === 'rejected' ? 'Resubmit GCash Proof' : 'Submit GCash Proof' ?></button>
                                                            </form>
                                                        </div>
                                                    </details>
                                                <?php elseif ($payStatus === 'proof_submitted'): ?>
                                                    <details class="booking-edit-details">
                                                        <summary class="btn btn-outline btn-sm">Replace GCash proof</summary>
                                                        <form method="POST" enctype="multipart/form-data" class="inline-payment-form">
                                                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                            <input type="hidden" name="action" value="submit_gcash_proof">
                                                            <input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>">
                                                            <p class="field-hint">Replace your unverified GCash reference or screenshot before an admin reviews it. Never share your GCash PIN or OTP.</p>
                                                            <label>GCash reference number
                                                                <input name="reference_number" type="text" maxlength="50" pattern="[A-Za-z0-9-]{4,50}" value="<?= h((string) ($booking['latest_payment_ref'] ?? '')) ?>" required>
                                                            </label>
                                                            <label>New receipt screenshot (JPG, PNG, WebP, max 5 MB)
                                                                <input name="proof_image" type="file" accept="image/jpeg,image/png,image/webp" required>
                                                            </label>
                                                            <button class="btn btn-primary btn-sm" type="submit">Update GCash Proof</button>
                                                        </form>
                                                    </details>
                                                <?php endif; ?>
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
                <div class="panel empty-state-block"><h3>No bookings yet</h3><p>Once you request an available service, its provider, event date, price, and status will show here.</p><a class="btn btn-subtle" href="services.php">Explore services →</a></div>
            <?php endif; ?>
        </div>
    </main>

<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
