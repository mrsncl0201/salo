<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/admin_helpers.php';

$user = requireRole(['admin']);
$successMessage = getFlash('success');
$errorMessage = getFlash('error');

$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
if (!in_array($statusFilter, ['all', 'proof_submitted', 'cash_due', 'paid', 'rejected', 'pending', 'failed', 'refunded'], true)) {
    $statusFilter = 'all';
}

$counts = ['total' => 0, 'proof_submitted' => 0, 'cash_due' => 0, 'paid' => 0, 'paid_total' => 0.0];
$payments = [];

try {
    $pdo = getDbConnection();
    $adminId = getCurrentAdminId($pdo, (int) $user['user_id']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'payment_status') {
        $paymentId = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT);
        $nextStatus = (string) ($_POST['next_status'] ?? '');
        $rejectionReason = trim((string) ($_POST['rejection_reason'] ?? ''));

        if (!verifyCsrfToken()) {
            $errorMessage = 'Your form expired. Please try again.';
        } elseif (!$paymentId || !in_array($nextStatus, ['paid', 'rejected', 'failed', 'refunded'], true)) {
            $errorMessage = 'Choose a valid payment status update.';
        } elseif ($nextStatus === 'rejected' && (mb_strlen($rejectionReason) < 3 || mb_strlen($rejectionReason) > 1000)) {
            $errorMessage = 'Provide a rejection reason (3–1,000 characters) when rejecting GCash proof.';
        } else {
            $pdo->beginTransaction();
            $payStmt = $pdo->prepare(
                'SELECT pay.payment_id, pay.payment_status, pay.payment_method, pay.amount,
                        pay.reference_number, e.customer_user_id, l.listing_name
                 FROM PAYMENT pay
                 INNER JOIN BOOKING b ON b.booking_id = pay.booking_id
                 INNER JOIN `EVENT` e ON e.event_id = b.event_id
                 INNER JOIN LISTING l ON l.listing_id = b.listing_id
                 WHERE pay.payment_id = :payment_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $payStmt->execute([':payment_id' => $paymentId]);
            $payRow = $payStmt->fetch();
            $allowed = [
                'cash_due' => ['paid', 'failed'],
                'proof_submitted' => ['paid', 'rejected'],
                'pending' => ['paid', 'failed'],
                'paid' => ['refunded'],
            ];
            $currentStatus = $payRow['payment_status'] ?? '';
            if (!$payRow || !in_array($nextStatus, $allowed[$currentStatus] ?? [], true)) {
                $pdo->rollBack();
                $errorMessage = 'That payment status transition is not allowed.';
            } else {
                $pdo->prepare(
                    'UPDATE PAYMENT
                     SET payment_status = :status,
                         payment_date = CASE WHEN :paid_flag = \'paid\' THEN COALESCE(payment_date, NOW()) ELSE payment_date END,
                         reviewed_by_admin_id = :admin_id,
                         reviewed_at = NOW(),
                         rejection_reason = CASE
                             WHEN :rej_flag = \'rejected\' THEN :rejection_reason
                             WHEN :clr_flag = \'paid\' THEN NULL
                             ELSE rejection_reason
                         END
                     WHERE payment_id = :payment_id'
                )->execute([
                    ':status' => $nextStatus,
                    ':paid_flag' => $nextStatus,
                    ':admin_id' => $adminId,
                    ':rej_flag' => $nextStatus,
                    ':rejection_reason' => $nextStatus === 'rejected' ? $rejectionReason : null,
                    ':clr_flag' => $nextStatus,
                    ':payment_id' => $paymentId,
                ]);

                $logAction = match (true) {
                    $currentStatus === 'proof_submitted' && $nextStatus === 'paid' => 'APPROVE_GCASH_PROOF',
                    $currentStatus === 'proof_submitted' && $nextStatus === 'rejected' => 'REJECT_GCASH_PROOF',
                    $currentStatus === 'cash_due' && $nextStatus === 'paid' => 'CONFIRM_CASH_PAYMENT',
                    default => 'UPDATE_PAYMENT_' . strtoupper($nextStatus),
                };
                $logDetails = sprintf(
                    'Updated %s payment #%d%s from %s to %s.%s',
                    $payRow['payment_method'] ?: 'manual',
                    $paymentId,
                    $payRow['reference_number'] ? ' (' . $payRow['reference_number'] . ')' : '',
                    $currentStatus,
                    $nextStatus,
                    $nextStatus === 'rejected' ? ' Reason: ' . $rejectionReason : ''
                );

                $pdo->prepare(
                    'INSERT INTO ADMIN_ACTIVITY_LOG (admin_id, action, target_type, target_id, details)
                     VALUES (:admin_id, :action, \'PAYMENT\', :target_id, :details)'
                )->execute([
                    ':admin_id' => $adminId,
                    ':action' => $logAction,
                    ':target_id' => $paymentId,
                    ':details' => $logDetails,
                ]);

                if ($currentStatus === 'proof_submitted' && $nextStatus === 'paid') {
                    $notifTitle = 'GCash payment approved';
                    $notifMsg = sprintf(
                        'Your GCash payment (%s, %s) for %s was verified and marked Paid.',
                        formatBookingPrice($payRow['amount'], 'fixed'),
                        $payRow['reference_number'] ?: ('#' . $paymentId),
                        $payRow['listing_name']
                    );
                } elseif ($currentStatus === 'cash_due' && $nextStatus === 'paid') {
                    $notifTitle = 'Cash payment confirmed';
                    $notifMsg = sprintf(
                        'Your cash on meetup payment (%s) for %s was confirmed as Paid.',
                        formatBookingPrice($payRow['amount'], 'fixed'),
                        $payRow['listing_name']
                    );
                } elseif ($nextStatus === 'rejected') {
                    $notifTitle = 'GCash proof rejected';
                    $notifMsg = sprintf(
                        'Your GCash proof (%s, %s) for %s was rejected. Reason: %s',
                        formatBookingPrice($payRow['amount'], 'fixed'),
                        $payRow['reference_number'] ?: ('#' . $paymentId),
                        $payRow['listing_name'],
                        $rejectionReason
                    );
                } else {
                    $notifTitle = 'Payment ' . paymentStatusLabel($nextStatus);
                    $notifMsg = sprintf(
                        'Your %s payment (%s) for %s was marked %s.',
                        formatBookingPrice($payRow['amount'], 'fixed'),
                        $payRow['reference_number'] ?: ('#' . $paymentId),
                        $payRow['listing_name'],
                        paymentStatusLabel($nextStatus)
                    );
                }

                createNotification(
                    $pdo,
                    (int) $payRow['customer_user_id'],
                    $notifTitle,
                    $notifMsg,
                    'payment',
                    '/customer/bookings.php'
                );
                $pdo->commit();
                setFlash('success', 'Payment #' . $paymentId . ' marked ' . paymentStatusLabel($nextStatus) . '.');
                redirect('payments.php');
            }
        }
    }

    $row = $pdo->query(
        'SELECT
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN payment_status = \'proof_submitted\' THEN 1 ELSE 0 END), 0) AS proof_submitted,
            COALESCE(SUM(CASE WHEN payment_status = \'cash_due\' THEN 1 ELSE 0 END), 0) AS cash_due,
            COALESCE(SUM(CASE WHEN payment_status = \'paid\' THEN 1 ELSE 0 END), 0) AS paid,
            COALESCE(SUM(CASE WHEN payment_status = \'paid\' THEN amount ELSE 0 END), 0) AS paid_total
         FROM PAYMENT'
    )->fetch();
    if ($row) {
        $counts = [
            'total' => (int) $row['total'],
            'proof_submitted' => (int) $row['proof_submitted'],
            'cash_due' => (int) $row['cash_due'],
            'paid' => (int) $row['paid'],
            'paid_total' => (float) $row['paid_total'],
        ];
    }

    $sql = 'SELECT pay.payment_id, pay.amount, pay.payment_date, pay.payment_method,
                   pay.payment_status, pay.reference_number, pay.proof_image_path,
                   pay.proof_submitted_at, pay.reviewed_at, pay.rejection_reason,
                   e.event_name, l.listing_name, u.first_name, u.last_name
            FROM PAYMENT pay
            INNER JOIN BOOKING b ON b.booking_id = pay.booking_id
            INNER JOIN `EVENT` e ON e.event_id = b.event_id
            INNER JOIN LISTING l ON l.listing_id = b.listing_id
            INNER JOIN `USER` u ON u.user_id = e.customer_user_id
            WHERE 1=1';
    $params = [];
    if ($statusFilter !== 'all') {
        $sql .= ' AND pay.payment_status = :status';
        $params[':status'] = $statusFilter;
    }
    if ($search !== '') {
        $sql .= ' AND (u.first_name LIKE :q_fn OR u.last_name LIKE :q_ln OR e.event_name LIKE :q_ev OR l.listing_name LIKE :q_list OR pay.reference_number LIKE :q_ref)';
        $needle = '%' . $search . '%';
        $params[':q_fn'] = $needle;
        $params[':q_ln'] = $needle;
        $params[':q_ev'] = $needle;
        $params[':q_list'] = $needle;
        $params[':q_ref'] = $needle;
    }
    $sql .= ' ORDER BY pay.created_at DESC LIMIT 100';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $payments = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Admin payments page error: ' . $e->getMessage());
    $errorMessage = $errorMessage ?: 'Payment records are temporarily unavailable.';
} catch (RuntimeException $e) {
    error_log('Admin profile error: ' . $e->getMessage());
    $errorMessage = 'This account has no administrator profile.';
}

$pageTitle = APP_NAME . ' | Payments';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page">
        <div class="container page-stack admin-main">
                <?php renderBreadcrumbs([['label' => 'Dashboard', 'href' => '/admin/admin.php'], ['label' => 'Payments']]); ?>
                <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
                <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

                <div class="dashboard-hero admin-hero">
                    <div>
                        <h2>Payments</h2>
                    </div>
                </div>

                <div class="stats-grid admin-stats-grid">
                    <a href="payments.php" class="stat-card"><span>Total records</span><strong><?= $counts['total'] ?></strong></a>
                    <a href="payments.php?status=proof_submitted" class="stat-card"><span>Needs GCash review</span><strong><?= $counts['proof_submitted'] ?></strong></a>
                    <a href="payments.php?status=cash_due" class="stat-card"><span>Due at meetup</span><strong><?= $counts['cash_due'] ?></strong></a>
                    <a href="payments.php?status=paid" class="stat-card"><span>Marked paid</span><strong><?= $counts['paid'] ?></strong></a>
                    <div class="stat-card"><span>Recorded paid total</span><strong><?= h(formatBookingPrice($counts['paid_total'], 'fixed')) ?></strong></div>
                </div>

                <section class="panel">
                    <div class="panel-header">
                        <h3>Payment records</h3>
                        <span>Manual verification only · Showing <?= count($payments) ?> record<?= count($payments) === 1 ? '' : 's' ?></span>
                    </div>
                    <form method="GET" class="admin-filter-bar">
                        <div class="field-group">
                            <label for="q">Search</label>
                            <input id="q" name="q" type="search" value="<?= h($search) ?>" placeholder="Customer, event, service, or reference">
                        </div>
                        <div class="field-group">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All statuses</option>
                                <option value="proof_submitted" <?= $statusFilter === 'proof_submitted' ? 'selected' : '' ?>>Proof submitted (awaiting review)</option>
                                <option value="cash_due" <?= $statusFilter === 'cash_due' ? 'selected' : '' ?>>Due at meetup</option>
                                <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Paid</option>
                                <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Proof rejected</option>
                                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending (legacy)</option>
                                <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>Failed</option>
                                <option value="refunded" <?= $statusFilter === 'refunded' ? 'selected' : '' ?>>Refunded</option>
                            </select>
                        </div>
                        <div class="admin-filter-actions">
                            <button class="btn btn-primary" type="submit">Apply</button>
                            <?php if ($search !== '' || $statusFilter !== 'all'): ?>
                                <a class="btn btn-outline" href="payments.php">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php if ($payments): ?>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Payment</th><th>Customer</th><th>Event</th><th>Service</th><th>Method</th><th>Amount</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
                            <tbody>
                                <?php foreach ($payments as $payment): ?>
                                    <tr>
                                        <td>
                                            #<?= (int) $payment['payment_id'] ?>
                                            <small><?= h($payment['reference_number'] ?: '—') ?></small>
                                            <?php if (!empty($payment['proof_image_path'])): ?>
                                                <small><a href="/payment-proof.php?payment_id=<?= (int) $payment['payment_id'] ?>" target="_blank" rel="noopener">View GCash proof</a></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= h($payment['first_name'] . ' ' . $payment['last_name']) ?></td>
                                        <td><?= h($payment['event_name']) ?></td>
                                        <td><?= h($payment['listing_name']) ?></td>
                                        <td><?= h(paymentMethodLabel($payment['payment_method'])) ?></td>
                                        <td><?= h(formatBookingPrice($payment['amount'], 'fixed')) ?></td>
                                        <td>
                                            <span class="status-badge status-<?= h(paymentStatusClass((string) $payment['payment_status'])) ?>"><?= h(paymentStatusLabel((string) $payment['payment_status'])) ?></span>
                                            <?php if ($payment['payment_status'] === 'rejected' && !empty($payment['rejection_reason'])): ?>
                                                <small class="payment-rejection-note">Reason: <?= h($payment['rejection_reason']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($payment['payment_date'])): ?>
                                                <?= h(date('M j, Y', strtotime($payment['payment_date']))) ?>
                                            <?php elseif ($payment['payment_status'] === 'proof_submitted' && !empty($payment['proof_submitted_at'])): ?>
                                                Submitted <?= h(date('M j, Y', strtotime($payment['proof_submitted_at']))) ?>
                                            <?php elseif ($payment['payment_status'] === 'cash_due'): ?>
                                                Due at meetup
                                            <?php else: ?>
                                                Not paid
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($payment['payment_status'] === 'proof_submitted'): ?>
                                                <form method="POST" class="inline-actions">
                                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="payment_status">
                                                    <input type="hidden" name="payment_id" value="<?= (int) $payment['payment_id'] ?>">
                                                    <button class="text-button" name="next_status" value="paid" type="submit">Approve &amp; Mark Paid</button>
                                                </form>
                                                <details class="booking-edit-details">
                                                    <summary class="text-button">Reject Proof</summary>
                                                    <form method="POST" class="inline-payment-form admin-reject-form">
                                                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                        <input type="hidden" name="action" value="payment_status">
                                                        <input type="hidden" name="payment_id" value="<?= (int) $payment['payment_id'] ?>">
                                                        <input type="hidden" name="next_status" value="rejected">
                                                        <label>Rejection reason
                                                            <input name="rejection_reason" type="text" minlength="3" maxlength="1000" placeholder="e.g. Blurry screenshot or wrong reference" required>
                                                        </label>
                                                        <button class="btn btn-outline btn-sm" type="submit">Confirm Reject</button>
                                                    </form>
                                                </details>
                                            <?php elseif ($payment['payment_status'] === 'cash_due'): ?>
                                                <form method="POST" class="inline-actions">
                                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="payment_status">
                                                    <input type="hidden" name="payment_id" value="<?= (int) $payment['payment_id'] ?>">
                                                    <button class="text-button" name="next_status" value="paid" type="submit">Confirm Cash Received</button>
                                                    <button class="text-button" name="next_status" value="failed" type="submit">Mark Failed</button>
                                                </form>
                                            <?php elseif (in_array($payment['payment_status'], ['pending', 'paid'], true)): ?>
                                                <form method="POST" class="inline-actions">
                                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="payment_status">
                                                    <input type="hidden" name="payment_id" value="<?= (int) $payment['payment_id'] ?>">
                                                    <?php if ($payment['payment_status'] === 'pending'): ?>
                                                        <button class="text-button" name="next_status" value="paid" type="submit">Mark Paid</button>
                                                        <button class="text-button" name="next_status" value="failed" type="submit">Mark Failed</button>
                                                    <?php elseif ($payment['payment_status'] === 'paid'): ?>
                                                        <button class="text-button" name="next_status" value="refunded" type="submit">Mark Refunded</button>
                                                    <?php endif; ?>
                                                </form>
                                            <?php else: ?>
                                                <span class="field-hint">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php else: ?>
                        <p class="empty-state">No payment records match your filters.</p>
                    <?php endif; ?>
                </section>
        </div>
    </main>
<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
