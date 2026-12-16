<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/admin_helpers.php';

$user = requireRole(['admin']);
$successMessage = getFlash('success');
$errorMessage = getFlash('error');

$pendingProvidersCount = 0;
$pendingListingsCount = 0;
$dashboardTotals = [
    'users' => 0, 'customers' => 0, 'providers' => 0,
    'events' => 0, 'events_active' => 0,
    'bookings' => 0, 'bookings_pending' => 0, 'bookings_confirmed' => 0, 'bookings_completed' => 0, 'bookings_cancelled' => 0,
    'listings_total' => 0, 'listings_active' => 0,
    'payments' => 0, 'payments_paid' => 0,
    'reviews' => 0, 'avg_rating' => 0.0,
];
$recentActivity = [];

try {
    $pdo = getDbConnection();
    getCurrentAdminId($pdo, (int) $user['user_id']);

    $pendingProvidersCount = (int) $pdo->query('SELECT COUNT(*) FROM PROVIDER WHERE registration_status = \'pending\'')->fetchColumn();
    $pendingListingsCount = (int) $pdo->query('SELECT COUNT(*) FROM LISTING WHERE listing_status = \'pending\'')->fetchColumn();
    $dashboardTotals = fetchAdminDashboardTotals($pdo);
    $recentActivity = $pdo->query(
        'SELECT log.action, log.target_type, log.target_id, log.details, log.created_at,
                u.first_name, u.last_name
         FROM ADMIN_ACTIVITY_LOG log
         INNER JOIN ADMIN a ON a.admin_id = log.admin_id
         INNER JOIN `USER` u ON u.user_id = a.user_id
         ORDER BY log.created_at DESC LIMIT 6'
    )->fetchAll();
} catch (PDOException $e) {
    error_log('Admin overview database error: ' . $e->getMessage());
    $errorMessage = $errorMessage ?: 'Admin records are temporarily unavailable.';
} catch (RuntimeException $e) {
    error_log('Admin profile error: ' . $e->getMessage());
    $errorMessage = 'This account has no administrator profile.';
}

$pageTitle = APP_NAME . ' | Dashboard';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page">
        <div class="container page-stack admin-main">
                <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
                <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

                <div class="dashboard-hero admin-hero">
                    <div>
                        <h2>Dashboard</h2>
                    </div>
                    <?php if (($user['admin_level'] ?? '') === 'superadmin'): ?>
                        <a href="/admin/admin-management.php" class="btn btn-outline">Manage Administrators</a>
                    <?php endif; ?>
                </div>

                <div class="stats-grid admin-stats-grid">
                    <a href="/admin/providers.php?status=pending" class="stat-card">
                        <span>Pending providers</span>
                        <strong><?= $pendingProvidersCount ?></strong>
                    </a>
                    <a href="/admin/listings.php?status=pending" class="stat-card">
                        <span>Pending listings</span>
                        <strong><?= $pendingListingsCount ?></strong>
                    </a>
                    <a href="/admin/users.php" class="stat-card">
                        <span>Total users</span>
                        <strong><?= $dashboardTotals['users'] ?></strong>
                    </a>
                    <a href="/admin/events-bookings.php" class="stat-card">
                        <span>Events</span>
                        <strong><?= $dashboardTotals['events'] ?></strong>
                    </a>
                    <a href="/admin/events-bookings.php#bookings" class="stat-card">
                        <span>Bookings</span>
                        <strong><?= $dashboardTotals['bookings'] ?></strong>
                    </a>
                    <a href="/admin/payments.php" class="stat-card">
                        <span>Payments</span>
                        <strong><?= $dashboardTotals['payments'] ?></strong>
                    </a>
                    <a href="/admin/reviews.php" class="stat-card">
                        <span>Reviews</span>
                        <strong><?= $dashboardTotals['reviews'] ?></strong>
                    </a>
                </div>

                <section class="panel admin-breakdown-panel" aria-label="Platform status overview">
                    <div class="panel-header">
                        <h3>Platform summary</h3>
                    </div>
                    <div class="admin-breakdown-grid">
                        <div class="admin-breakdown-card">
                            <h4>Booking statuses</h4>
                            <?php
                            $bTotal = max(1, $dashboardTotals['bookings']);
                            $bookingBars = [
                                ['label' => 'Pending', 'count' => $dashboardTotals['bookings_pending'], 'tone' => 'pending'],
                                ['label' => 'Confirmed', 'count' => $dashboardTotals['bookings_confirmed'], 'tone' => 'confirmed'],
                                ['label' => 'Completed', 'count' => $dashboardTotals['bookings_completed'], 'tone' => 'active'],
                                ['label' => 'Cancelled / Declined', 'count' => $dashboardTotals['bookings_cancelled'], 'tone' => 'cancelled'],
                            ];
                            ?>
                            <div class="admin-bar-list">
                                <?php foreach ($bookingBars as $bar):
                                    $pct = $dashboardTotals['bookings'] > 0 ? round(($bar['count'] / $bTotal) * 100) : 0;
                                ?>
                                    <div class="admin-bar-row">
                                        <div class="admin-bar-meta">
                                            <span><?= h($bar['label']) ?></span>
                                            <strong><?= (int) $bar['count'] ?></strong>
                                        </div>
                                        <div class="admin-bar-track" aria-hidden="true">
                                            <div class="admin-bar-fill admin-bar-fill--<?= h($bar['tone']) ?>" style="width: <?= $pct ?>%"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="admin-breakdown-card">
                            <h4>Marketplace snapshot</h4>
                            <dl class="admin-snapshot-list">
                                <div><dt>Customers / Providers</dt><dd><?= $dashboardTotals['customers'] ?> / <?= $dashboardTotals['providers'] ?></dd></div>
                                <div><dt>Active listings</dt><dd><?= $dashboardTotals['listings_active'] ?> of <?= $dashboardTotals['listings_total'] ?></dd></div>
                                <div><dt>Active events (planning/booked)</dt><dd><?= $dashboardTotals['events_active'] ?> of <?= $dashboardTotals['events'] ?></dd></div>
                                <div><dt>Paid payment records</dt><dd><?= $dashboardTotals['payments_paid'] ?> of <?= $dashboardTotals['payments'] ?></dd></div>
                                <div><dt>Average review rating</dt><dd><?= $dashboardTotals['reviews'] > 0 ? number_format($dashboardTotals['avg_rating'], 1) . ' / 5' : 'No reviews yet' ?></dd></div>
                            </dl>
                        </div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-header">
                        <h3>Recent admin activity</h3>
                        <a class="view-link" href="/admin/activity.php">View full log →</a>
                    </div>
                    <?php if ($recentActivity): ?>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Administrator</th><th>Action</th><th>Target</th><th>Details</th><th>Date</th></tr></thead>
                            <tbody>
                                <?php foreach ($recentActivity as $activity): ?>
                                    <tr>
                                        <td><?= h($activity['first_name'] . ' ' . $activity['last_name']) ?></td>
                                        <td><?= h(str_replace('_', ' ', $activity['action'])) ?></td>
                                        <td><?= h($activity['target_type'] ?: '—') ?><?= $activity['target_id'] ? ' #' . (int) $activity['target_id'] : '' ?></td>
                                        <td><?= h($activity['details'] ?: '—') ?></td>
                                        <td><?= h(date('M j, Y g:i A', strtotime($activity['created_at']))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php else: ?>
                        <p class="empty-state">There are no administrator actions recorded yet.</p>
                    <?php endif; ?>
                </section>
        </div>
    </main>
<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
