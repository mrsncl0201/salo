<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireRole(['provider']);
$successMessage = getFlash('success');
$errorMessage = getFlash('error');

try {
    $pdo = getDbConnection();
    ensureLookupData($pdo);
    $providerStmt = $pdo->prepare(
        'SELECT provider_id, business_name, business_email, business_phone,
                business_address, business_description, registration_status
         FROM PROVIDER WHERE user_id = :user_id LIMIT 1'
    );
    $providerStmt->execute([':user_id' => $user['user_id']]);
    $provider = $providerStmt->fetch();

    if (!$provider) {
        throw new RuntimeException('Provider account is missing its provider profile.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if (!verifyCsrfToken()) {
            $errorMessage = 'Your form expired. Please try again.';
        } elseif ($action === 'create_listing') {
            if ($provider['registration_status'] !== 'approved') {
                $errorMessage = 'Your provider profile must be approved before submitting listings.';
            } else {
                $listingName = trim((string) ($_POST['listing_name'] ?? ''));
                $description = trim((string) ($_POST['description'] ?? ''));
                $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
                $priceValue = trim((string) ($_POST['price'] ?? ''));
                $pricingType = (string) ($_POST['pricing_type'] ?? 'fixed');
                $location = trim((string) ($_POST['location'] ?? ''));

                if (
                    $listingName === '' || strlen($listingName) > 150 || !$categoryId
                    || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $priceValue)
                    || !in_array($pricingType, ['fixed', 'per_hour', 'per_guest', 'custom'], true)
                    || strlen($location) > 255
                ) {
                    $errorMessage = 'Enter a service name, category, valid non-negative price, pricing unit, and location.';
                } else {
                    $insert = $pdo->prepare(
                        'INSERT INTO LISTING
                            (provider_id, category_id, listing_name, description, price,
                             pricing_type, location, listing_status)
                         VALUES
                            (:provider_id, :category_id, :listing_name, :description, :price,
                             :pricing_type, :location, \'pending\')'
                    );
                    $insert->execute([
                        ':provider_id' => $provider['provider_id'],
                        ':category_id' => $categoryId,
                        ':listing_name' => $listingName,
                        ':description' => $description !== '' ? $description : null,
                        ':price' => number_format((float) $priceValue, 2, '.', ''),
                        ':pricing_type' => $pricingType,
                        ':location' => $location !== '' ? $location : null,
                    ]);
                    setFlash('success', 'Your service listing was submitted for admin review.');
                    redirect('provider.php');
                }
            }
        } elseif ($action === 'booking_status') {
            $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
            $nextStatus = (string) ($_POST['next_status'] ?? '');

            if ($provider['registration_status'] !== 'approved') {
                $errorMessage = 'Only approved providers can manage bookings.';
            } elseif (!$bookingId || !in_array($nextStatus, ['confirmed', 'cancelled'], true)) {
                $errorMessage = 'Choose a valid booking action.';
            } else {
                $infoStmt = $pdo->prepare(
                    'SELECT b.booking_id, e.customer_user_id, e.event_name, l.listing_name
                     FROM BOOKING b
                     INNER JOIN LISTING l ON l.listing_id = b.listing_id
                     INNER JOIN `EVENT` e ON e.event_id = b.event_id
                     WHERE b.booking_id = :booking_id AND l.provider_id = :provider_id
                     LIMIT 1'
                );
                $infoStmt->execute([':booking_id' => $bookingId, ':provider_id' => $provider['provider_id']]);
                $bookingInfo = $infoStmt->fetch();

                $update = $pdo->prepare(
                    'UPDATE BOOKING b
                     INNER JOIN LISTING l ON l.listing_id = b.listing_id
                     SET b.booking_status = :new_status,
                         b.cancelled_at = :cancelled_at
                     WHERE b.booking_id = :booking_id
                       AND l.provider_id = :provider_id
                       AND b.booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')'
                );
                $update->execute([
                    ':new_status' => $nextStatus,
                    ':cancelled_at' => $nextStatus === 'cancelled' ? date('Y-m-d H:i:s') : null,
                    ':booking_id' => $bookingId,
                    ':provider_id' => $provider['provider_id'],
                ]);
                if ($update->rowCount() === 1) {
                    if ($bookingInfo) {
                        createNotification(
                            $pdo,
                            (int) $bookingInfo['customer_user_id'],
                            $nextStatus === 'confirmed' ? 'Booking confirmed' : 'Booking cancelled by provider',
                            sprintf(
                                '%s %s your booking for %s (%s).',
                                $provider['business_name'],
                                $nextStatus === 'confirmed' ? 'confirmed' : 'cancelled',
                                $bookingInfo['listing_name'],
                                $bookingInfo['event_name']
                            ),
                            'booking',
                            '/customer/bookings.php'
                        );
                    }
                    setFlash(
                        'success',
                        $nextStatus === 'confirmed'
                            ? 'Booking confirmed. The customer now sees "Confirmed by provider" on their event and bookings.'
                            : 'Booking cancelled and moved to your cancelled booking history.'
                    );
                    redirect('provider.php');
                }
                $errorMessage = 'That booking is no longer available to update.';
            }
        } elseif ($action === 'payment_status') {
            $paymentId = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT);
            $nextPayStatus = (string) ($_POST['next_payment_status'] ?? '');

            if ($provider['registration_status'] !== 'approved') {
                $errorMessage = 'Only approved providers can update payment records.';
            } elseif (!$paymentId || !in_array($nextPayStatus, ['paid', 'failed', 'refunded'], true)) {
                $errorMessage = 'Choose a valid payment status.';
            } else {
                $pdo->beginTransaction();
                $payStmt = $pdo->prepare(
                    'SELECT pay.payment_id, pay.payment_status, pay.amount, pay.reference_number,
                            e.customer_user_id, l.listing_name
                     FROM PAYMENT pay
                     INNER JOIN BOOKING b ON b.booking_id = pay.booking_id
                     INNER JOIN LISTING l ON l.listing_id = b.listing_id
                     INNER JOIN `EVENT` e ON e.event_id = b.event_id
                     WHERE pay.payment_id = :payment_id
                       AND l.provider_id = :provider_id
                     LIMIT 1
                     FOR UPDATE'
                );
                $payStmt->execute([
                    ':payment_id' => $paymentId,
                    ':provider_id' => $provider['provider_id'],
                ]);
                $payRow = $payStmt->fetch();

                $allowedTransitions = [
                    'pending' => ['paid', 'failed'],
                    'paid' => ['refunded'],
                ];
                $currentPayStatus = $payRow['payment_status'] ?? '';
                if (!$payRow || !in_array($nextPayStatus, $allowedTransitions[$currentPayStatus] ?? [], true)) {
                    $pdo->rollBack();
                    $errorMessage = 'That payment status transition is not allowed.';
                } else {
                    $pdo->prepare(
                        'UPDATE PAYMENT
                         SET payment_status = :status,
                             payment_date = CASE WHEN :paid_flag = \'paid\' THEN COALESCE(payment_date, NOW()) ELSE payment_date END
                         WHERE payment_id = :payment_id'
                    )->execute([
                        ':status' => $nextPayStatus,
                        ':paid_flag' => $nextPayStatus,
                        ':payment_id' => $paymentId,
                    ]);

                    createNotification(
                        $pdo,
                        (int) $payRow['customer_user_id'],
                        'Payment ' . paymentStatusLabel($nextPayStatus),
                        sprintf(
                            'Your %s payment (%s) for %s was marked %s by %s.',
                            formatBookingPrice($payRow['amount'], 'fixed'),
                            $payRow['reference_number'] ?: ('#' . $paymentId),
                            $payRow['listing_name'],
                            paymentStatusLabel($nextPayStatus),
                            $provider['business_name']
                        ),
                        'payment',
                        '/customer/bookings.php'
                    );
                    $pdo->commit();
                    setFlash('success', 'Payment record marked ' . paymentStatusLabel($nextPayStatus) . '.');
                    redirect('provider.php#provider-bookings');
                }
            }
        }
    }

    $categories = $pdo->query('SELECT category_id, category_name FROM LISTING_CATEGORY ORDER BY category_name')->fetchAll();
    $listingsStmt = $pdo->prepare(
        'SELECT l.listing_id, l.listing_name, l.price, l.pricing_type,
                l.listing_status, c.category_name
         FROM LISTING l
         INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
         WHERE l.provider_id = :provider_id
         ORDER BY l.created_at DESC'
    );
    $listingsStmt->execute([':provider_id' => $provider['provider_id']]);
    $listings = $listingsStmt->fetchAll();

    $bookingsStmt = $pdo->prepare(
        'SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.agreed_price,
                b.booking_status, b.booking_notes, b.cancelled_at, e.event_name, e.event_location,
                e.guest_count, u.first_name, u.last_name, l.listing_name, l.pricing_type,
                (SELECT lp.payment_id FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_id,
                (SELECT lp.payment_status FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_status,
                (SELECT lp.amount FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_amount,
                (SELECT lp.reference_number FROM PAYMENT lp WHERE lp.booking_id = b.booking_id ORDER BY lp.created_at DESC, lp.payment_id DESC LIMIT 1) AS latest_payment_ref
         FROM BOOKING b
         INNER JOIN LISTING l ON l.listing_id = b.listing_id
         INNER JOIN `EVENT` e ON e.event_id = b.event_id
         INNER JOIN `USER` u ON u.user_id = e.customer_user_id
         WHERE l.provider_id = :provider_id
         ORDER BY b.created_at DESC'
    );
    $bookingsStmt->execute([':provider_id' => $provider['provider_id']]);
    $bookings = $bookingsStmt->fetchAll();
    $bookingHistory = array_values(array_filter(
        $bookings,
        static fn (array $booking): bool => $booking['booking_status'] === 'cancelled'
    ));
    $bookings = array_values(array_filter(
        $bookings,
        static fn (array $booking): bool => $booking['booking_status'] !== 'cancelled'
    ));
} catch (PDOException $e) {
    error_log('Provider dashboard database error: ' . $e->getMessage());
    $provider = $provider ?? null;
    $categories = $categories ?? [];
    $listings = $listings ?? [];
    $bookings = $bookings ?? [];
    $bookingHistory = $bookingHistory ?? [];
    $errorMessage = $errorMessage ?: 'Provider information is temporarily unavailable.';
} catch (RuntimeException $e) {
    error_log('Provider profile error: ' . $e->getMessage());
    $provider = null;
    $categories = $listings = $bookings = $bookingHistory = [];
    $errorMessage = 'Your provider profile could not be found. Contact an administrator.';
}
$pageTitle = APP_NAME . ' | Provider Portal';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>

    <main class="dashboard-page">
        <div class="container page-stack">
            <?php renderBreadcrumbs([['label' => 'Home', 'href' => '../index.html'], ['label' => 'Provider dashboard']]); ?>
            <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
            <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

            <?php if ($provider): ?>
                <div class="dashboard-hero">
                    <div><h2><?= h($provider['business_name']) ?></h2><p>Provider dashboard</p></div>
                    <span class="status-badge status-<?= h($provider['registration_status']) ?>"><?= h(ucfirst($provider['registration_status'])) ?></span>
                </div>

                <?php if ($provider['registration_status'] === 'pending'): ?>
                    <div class="panel">
                        <h3>Approval pending</h3>
                        <p>Your provider application is awaiting admin review. Once approved, you can submit service listings for publication and respond to incoming booking requests.</p>
                    </div>
                <?php elseif ($provider['registration_status'] === 'rejected'): ?>
                    <div class="panel">
                        <h3>Application not approved</h3>
                        <p>Your provider profile is currently marked rejected. Contact an administrator if you need a follow-up review.</p>
                    </div>
                <?php elseif ($provider['registration_status'] !== 'approved'): ?>
                    <div class="panel">
                        <h3>Profile status: <?= h(ucfirst($provider['registration_status'])) ?></h3>
                        <p>Active listings and booking responses require an approved provider profile.</p>
                    </div>
                <?php endif; ?>

                <section class="panel">
                    <div class="panel-header"><h3>Business information</h3></div>
                    <p><?= h($provider['business_description'] ?: 'No business description provided.') ?></p>
                    <p><?= h($provider['business_address'] ?: 'Location not provided') ?> · <?= h($provider['business_email'] ?: $user['email']) ?><?= $provider['business_phone'] ? ' · ' . h($provider['business_phone']) : '' ?></p>
                </section>

                <?php if ($provider['registration_status'] === 'approved'): ?>
                    <section class="panel">
                        <div class="panel-header"><h3>Submit a service listing</h3><span>New listings start as Pending and stay unpublished until approved</span></div>
                        <form method="POST" class="auth-form-grid">
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="action" value="create_listing">
                            <div class="field-group">
                                <label for="listing_name">Service name</label>
                                <input id="listing_name" name="listing_name" type="text" maxlength="150" placeholder="Example: Classic Filipino Buffet" required>
                            </div>
                            <div class="field-group">
                                <label for="category_id">Category</label>
                                <select id="category_id" name="category_id" required>
                                    <option value="">Select category</option>
                                    <?php foreach ($categories as $category): ?><option value="<?= (int) $category['category_id'] ?>"><?= h($category['category_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field-group">
                                <label for="price">Price (PHP)</label>
                                <input id="price" name="price" type="number" min="0" step="0.01" required>
                            </div>
                            <div class="field-group">
                                <label for="pricing_type">Pricing unit</label>
                                <select id="pricing_type" name="pricing_type">
                                    <option value="fixed">Per event</option><option value="per_hour">Per hour</option>
                                    <option value="per_guest">Per guest</option><option value="custom">Custom</option>
                                </select>
                            </div>
                            <div class="field-group field-full">
                                <label for="location">Location</label><input id="location" name="location" type="text" maxlength="255" placeholder="Example: Cagayan de Oro City">
                            </div>
                            <div class="field-group field-full">
                                <label for="description">Description</label><textarea id="description" name="description" rows="3" placeholder="Example: Includes main dishes, dessert station, and on-site serving staff."></textarea>
                            </div>
                            <div class="field-group field-full"><button class="btn btn-primary" type="submit">Submit listing for review</button></div>
                        </form>
                    </section>
                <?php endif; ?>

                <section class="panel" id="provider-listings">
                    <div class="panel-header"><h3>Your listings</h3><span><?= count($listings) ?> submitted</span></div>
                    <?php if ($listings): ?>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Service</th><th>Category</th><th>Price</th><th>Status</th></tr></thead>
                            <tbody><?php foreach ($listings as $listing): ?><tr>
                                <td><?= h($listing['listing_name']) ?></td><td><?= h($listing['category_name']) ?></td>
                                <td><?= h(formatPrice($listing['price'], $listing['pricing_type'])) ?></td>
                                <td><span class="status-badge status-<?= h($listing['listing_status']) ?>"><?= h(ucfirst($listing['listing_status'])) ?></span></td>
                            </tr><?php endforeach; ?></tbody>
                        </table></div>
                    <?php else: ?><p class="empty-state">You haven’t submitted any services yet.</p><?php endif; ?>
                </section>

                <section class="panel" id="provider-bookings">
                    <div class="panel-header"><h3>Incoming bookings</h3><span><?= count($bookings) ?> active</span></div>
                    <?php if ($bookings): ?>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Customer & event</th><th>Service</th><th>Date & time</th><th>Price</th><th>Status / action</th></tr></thead>
                            <tbody><?php foreach ($bookings as $booking): ?><tr>
                                <td><?= h($booking['first_name'] . ' ' . $booking['last_name']) ?><small><?= h($booking['event_name']) ?> · <?= (int) $booking['guest_count'] ?> guests</small><?php if ($booking['booking_notes']): ?><small><?= h($booking['booking_notes']) ?></small><?php endif; ?></td>
                                <td><?= h($booking['listing_name']) ?></td>
                                <td>
                                    <?= h(date('M j, Y', strtotime($booking['booking_date']))) ?>
                                    <?php
                                    $startShort = substr((string) ($booking['start_time'] ?? ''), 0, 5);
                                    $endShort = substr((string) ($booking['end_time'] ?? ''), 0, 5);
                                    ?>
                                    <small><?= ($startShort !== '' && $endShort !== '') ? h($startShort . '–' . $endShort) : 'Time flexible' ?></small>
                                </td>
                                <td>
                                    <?= h(formatBookingPrice($booking['agreed_price'], $booking['pricing_type'])) ?>
                                    <?php if (!empty($booking['latest_payment_id'])): ?>
                                        <small>
                                            <span class="status-badge status-<?= h(paymentStatusClass((string) $booking['latest_payment_status'])) ?>">
                                                <?= h(paymentStatusLabel((string) $booking['latest_payment_status'])) ?>
                                            </span>
                                            <?= h(formatBookingPrice($booking['latest_payment_amount'], 'fixed')) ?>
                                            <?php if (!empty($booking['latest_payment_ref'])): ?>· <?= h($booking['latest_payment_ref']) ?><?php endif; ?>
                                        </small>
                                        <?php if ($provider['registration_status'] === 'approved' && in_array($booking['latest_payment_status'], ['pending', 'paid'], true)): ?>
                                            <form method="POST" class="inline-actions">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                <input type="hidden" name="action" value="payment_status">
                                                <input type="hidden" name="payment_id" value="<?= (int) $booking['latest_payment_id'] ?>">
                                                <?php if ($booking['latest_payment_status'] === 'pending'): ?>
                                                    <button class="text-button" name="next_payment_status" value="paid" type="submit">Mark Paid</button>
                                                    <button class="text-button" name="next_payment_status" value="failed" type="submit">Mark Failed</button>
                                                <?php elseif ($booking['latest_payment_status'] === 'paid'): ?>
                                                    <button class="text-button" name="next_payment_status" value="refunded" type="submit">Mark Refunded</button>
                                                <?php endif; ?>
                                            </form>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <small>Demo/manual record — no payment recorded yet</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-badge status-<?= h(bookingStatusClass($booking['booking_status'])) ?>"><?= h(bookingStatusLabel($booking['booking_status'])) ?></span>
                                    <?php if ($provider['registration_status'] === 'approved' && in_array($booking['booking_status'], ['pending', 'pending_changes_requested', 'confirmed'], true)): ?>
                                        <form method="POST" class="inline-actions">
                                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="booking_status">
                                            <input type="hidden" name="booking_id" value="<?= (int) $booking['booking_id'] ?>">
                                            <?php if (in_array($booking['booking_status'], ['pending', 'pending_changes_requested'], true)): ?><button class="text-button" name="next_status" value="confirmed" type="submit">Confirm</button><?php endif; ?>
                                            <button class="text-button" name="next_status" value="cancelled" type="submit">Cancel</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr><?php endforeach; ?></tbody>
                        </table></div>
                    <?php else: ?><p class="empty-state">No customers have requested your services yet.</p><?php endif; ?>
                </section>
                <?php if ($bookingHistory): ?>
                    <section class="panel">
                        <div class="panel-header"><h3>Cancelled booking history</h3><span><?= count($bookingHistory) ?> cancelled</span></div>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Customer & event</th><th>Service</th><th>Date</th><th>Status</th></tr></thead>
                            <tbody><?php foreach ($bookingHistory as $booking): ?><tr>
                                <td><?= h($booking['first_name'] . ' ' . $booking['last_name']) ?><small><?= h($booking['event_name']) ?></small></td>
                                <td><?= h($booking['listing_name']) ?></td>
                                <td><?= h(date('M j, Y', strtotime($booking['booking_date']))) ?><small><?= $booking['cancelled_at'] ? 'Cancelled ' . h(date('M j, Y', strtotime($booking['cancelled_at']))) : '' ?></small></td>
                                <td><span class="status-badge status-cancelled">Cancelled</span></td>
                            </tr><?php endforeach; ?></tbody>
                        </table></div>
                    </section>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
