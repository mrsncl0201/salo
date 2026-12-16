<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/admin_helpers.php';

$user = requireRole(['admin']);
$successMessage = getFlash('success');
$errorMessage = getFlash('error');

$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
if (!in_array($statusFilter, ['all', 'pending', 'paid', 'failed', 'refunded'], true)) {
    $statusFilter = 'all';
}

$counts = ['total' => 0, 'paid' => 0, 'pending' => 0, 'paid_total' => 0.0];
$payments = [];

try {
    $pdo = getDbConnection();
    $adminId = getCurrentAdminId($pdo, (int) $user['user_id']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'payment_status') {
        $paymentId = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT);
        $nextStatus = (string) ($_POST['next_status'] ?? '');
        if (!verifyCsrfToken()) {
            $errorMessage = 'Your form expired. Please try again.';
        } elseif (!$paymentId || !in_array($nextStatus, ['paid', 'failed', 'refunded'], true)) {
            $errorMessage = 'Choose a valid payment status update.';
        } else {
            $pdo->beginTransaction();
            $payStmt = $pdo->prepare(
                'SELECT pay.payment_id, pay.payment_status, pay.amount, pay.reference_number,
                        e.customer_user_id, l.listing_name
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
            $allowed = ['pending' => ['paid', 'failed'], 'paid' => ['refunded']];
            if (!$payRow || !in_array($nextStatus, $allowed[$payRow['payment_status']] ?? [], true)) {
                $pdo->rollBack();
                $errorMessage = 'That payment status transition is not allowed.';
            } else {
                $pdo->prepare(
                    'UPDATE PAYMENT
                     SET payment_status = :status,
                         payment_date = CASE WHEN :paid_flag = \'paid\' THEN COALESCE(payment_date, NOW()) ELSE payment_date END
                     WHERE payment_id = :payment_id'
                )->execute([
                    ':status' => $nextStatus,
                    ':paid_flag' => $nextStatus,
                    ':payment_id' => $paymentId,
                ]);
                $pdo->prepare(
                    'INSERT INTO ADMIN_ACTIVITY_LOG (admin_id, action, target_type, target_id, details)
                     VALUES (:admin_id, :action, \'PAYMENT\', :target_id, :details)'
                )->execute([
                    ':admin_id' => $adminId,
                    ':action' => 'UPDATE_PAYMENT_' . strtoupper($nextStatus),
                    ':target_id' => $paymentId,
                    ':details' => 'Updated payment #' . $paymentId . ' to ' . $nextStatus . '.',
                ]);
                createNotification(
                    $pdo,
                    (int) $payRow['customer_user_id'],
                    'Payment ' . paymentStatusLabel($nextStatus),
                    sprintf(
                        'Your %s payment (%s) for %s was marked %s.',
                        formatBookingPrice($payRow['amount'], 'fixed'),
                        $payRow['reference_number'] ?: ('#' . $paymentId),
                        $payRow['listing_name'],
                        paymentStatusLabel($nextStatus)
                    ),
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
            COALESCE(SUM(CASE WHEN payment_status = \'paid\' THEN 1 ELSE 0 END), 0) AS paid,
            COALESCE(SUM(CASE WHEN payment_status = \'pending\' THEN 1 ELSE 0 END), 0) AS pending,
            COALESCE(SUM(CASE WHEN payment_status = \'paid\' THEN amount ELSE 0 END), 0) AS paid_total
         FROM PAYMENT'
    )->fetch();
    if ($row) {
        $counts = [
            'total' => (int) $row['total'],
            'paid' => (int) $row['paid'],
            'pending' => (int) $row['pending'],
            'paid_total' => (float) $row['paid_total'],
        ];
    }

    $sql = 'SELECT pay.payment_id, pay.amount, pay.payment_date, pay.payment_method,
                   pay.payment_status, pay.reference_number, e.event_name, l.listing_name,
                   u.first_name, u.last_name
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
                    <a href="payments.php?status=paid" class="stat-card"><span>Marked paid</span><strong><?= $counts['paid'] ?></strong></a>
                    <a href="payments.php?status=pending" class="stat-card"><span>Pending</span><strong><?= $counts['pending'] ?></strong></a>
                    <div class="stat-card"><span>Recorded paid total</span><strong><?= h(formatBookingPrice($counts['paid_total'], 'fixed')) ?></strong></div>
                </div>

                <section class="panel">
                    <div class="panel-header">
                        <h3>Payment records</h3>
                        <span>Showing <?= count($payments) ?> record<?= count($payments) === 1 ? '' : 's' ?></span>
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
                                <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Paid</option>
                                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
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
                                        <td>#<?= (int) $payment['payment_id'] ?><small><?= h($payment['reference_number'] ?: '—') ?></small></td>
                                        <td><?= h($payment['first_name'] . ' ' . $payment['last_name']) ?></td>
                                        <td><?= h($payment['event_name']) ?></td>
                                        <td><?= h($payment['listing_name']) ?></td>
                                        <td><?= h($payment['payment_method'] ?: '—') ?></td>
                                        <td><?= h(formatBookingPrice($payment['amount'], 'fixed')) ?></td>
                                        <td><span class="status-badge status-<?= h(paymentStatusClass((string) $payment['payment_status'])) ?>"><?= h(paymentStatusLabel((string) $payment['payment_status'])) ?></span></td>
                                        <td><?= $payment['payment_date'] ? h(date('M j, Y', strtotime($payment['payment_date']))) : 'Not paid' ?></td>
                                        <td>
                                            <?php if (in_array($payment['payment_status'], ['pending', 'paid'], true)): ?>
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
