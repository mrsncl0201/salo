<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/admin_helpers.php';

$user = requireRole(['admin']);
$errorMessage = getFlash('error');

$search = trim((string) ($_GET['q'] ?? ''));
$actionFilter = trim((string) ($_GET['action_type'] ?? 'all'));

$counts = ['total' => 0, 'recent_7d' => 0, 'active_admins' => 0];
$actionTypes = [];
$activityLogs = [];

try {
    $pdo = getDbConnection();
    getCurrentAdminId($pdo, (int) $user['user_id']);

    $row = $pdo->query(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END), 0) AS recent_7d,
                COUNT(DISTINCT admin_id) AS active_admins
         FROM ADMIN_ACTIVITY_LOG'
    )->fetch();
    if ($row) {
        $counts = array_map('intval', $row);
    }

    $actionTypes = $pdo->query('SELECT DISTINCT action FROM ADMIN_ACTIVITY_LOG ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

    $sql = 'SELECT log.action, log.target_type, log.target_id, log.details, log.created_at,
                   u.first_name, u.last_name
            FROM ADMIN_ACTIVITY_LOG log
            INNER JOIN ADMIN a ON a.admin_id = log.admin_id
            INNER JOIN `USER` u ON u.user_id = a.user_id
            WHERE 1=1';
    $params = [];
    if ($actionFilter !== '' && $actionFilter !== 'all') {
        $sql .= ' AND log.action = :action';
        $params[':action'] = $actionFilter;
    }
    if ($search !== '') {
        $sql .= ' AND (u.first_name LIKE :q_fn OR u.last_name LIKE :q_ln OR log.details LIKE :q_det OR log.target_type LIKE :q_tgt)';
        $needle = '%' . $search . '%';
        $params[':q_fn'] = $needle;
        $params[':q_ln'] = $needle;
        $params[':q_det'] = $needle;
        $params[':q_tgt'] = $needle;
    }
    $sql .= ' ORDER BY log.created_at DESC LIMIT 100';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $activityLogs = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Admin activity page error: ' . $e->getMessage());
    $errorMessage = $errorMessage ?: 'Activity log records are temporarily unavailable.';
} catch (RuntimeException $e) {
    error_log('Admin profile error: ' . $e->getMessage());
    $errorMessage = 'This account has no administrator profile.';
}

$pageTitle = APP_NAME . ' | Activity Log';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page">
        <div class="container page-stack admin-main">
                <?php renderBreadcrumbs([['label' => 'Dashboard', 'href' => '/admin/admin.php'], ['label' => 'Activity Log']]); ?>
                <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

                <div class="dashboard-hero admin-hero">
                    <div>
                        <h2>Activity Log</h2>
                    </div>
                </div>

                <div class="stats-grid admin-stats-grid">
                    <div class="stat-card"><span>Total logged actions</span><strong><?= $counts['total'] ?></strong></div>
                    <div class="stat-card"><span>Last 7 days</span><strong><?= $counts['recent_7d'] ?></strong></div>
                    <div class="stat-card"><span>Admins with activity</span><strong><?= $counts['active_admins'] ?></strong></div>
                </div>

                <section class="panel">
                    <div class="panel-header">
                        <h3>Administrator actions</h3>
                        <span>Showing <?= count($activityLogs) ?> record<?= count($activityLogs) === 1 ? '' : 's' ?></span>
                    </div>
                    <form method="GET" class="admin-filter-bar">
                        <div class="field-group">
                            <label for="q">Search</label>
                            <input id="q" name="q" type="search" value="<?= h($search) ?>" placeholder="Admin name, target, or details">
                        </div>
                        <div class="field-group">
                            <label for="action_type">Action</label>
                            <select id="action_type" name="action_type">
                                <option value="all">All actions</option>
                                <?php foreach ($actionTypes as $act): ?>
                                    <option value="<?= h($act) ?>" <?= $actionFilter === $act ? 'selected' : '' ?>><?= h(str_replace('_', ' ', $act)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="admin-filter-actions">
                            <button class="btn btn-primary" type="submit">Apply</button>
                            <?php if ($search !== '' || $actionFilter !== 'all'): ?>
                                <a class="btn btn-outline" href="activity.php">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php if ($activityLogs): ?>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Administrator</th><th>Action</th><th>Target</th><th>Details</th><th>Date</th></tr></thead>
                            <tbody>
                                <?php foreach ($activityLogs as $activity): ?>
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
                        <p class="empty-state">No administrator actions match your filters.</p>
                    <?php endif; ?>
                </section>
        </div>
    </main>
<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
