<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/admin_helpers.php';

$user = requireRole(['admin']);
$successMessage = getFlash('success');
$errorMessage = getFlash('error');

$search = trim((string) ($_GET['q'] ?? ''));
$roleFilter = trim((string) ($_GET['role'] ?? 'all'));
if (!in_array($roleFilter, ['all', 'customer', 'provider', 'admin'], true)) {
    $roleFilter = 'all';
}
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
if (!in_array($statusFilter, ['all', 'active', 'suspended'], true)) {
    $statusFilter = 'all';
}

$counts = ['total' => 0, 'active' => 0, 'suspended' => 0, 'customers' => 0, 'providers' => 0];
$users = [];

try {
    $pdo = getDbConnection();
    $adminId = getCurrentAdminId($pdo, (int) $user['user_id']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCsrfToken()) {
            $errorMessage = 'Your form expired. Please try again.';
        } elseif (($_POST['action'] ?? '') === 'user_status') {
            $qs = http_build_query(array_filter([
                'q' => $search !== '' ? $search : null,
                'role' => $roleFilter !== 'all' ? $roleFilter : null,
                'status' => $statusFilter !== 'all' ? $statusFilter : null,
            ]));
            $actionError = handleUserStatusPost($pdo, $adminId, 'users.php' . ($qs !== '' ? '?' . $qs : ''));
            if ($actionError) {
                $errorMessage = $actionError;
            }
        }
    }

    $countsRow = $pdo->query(
        'SELECT
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN account_status = \'active\' THEN 1 ELSE 0 END), 0) AS active,
            COALESCE(SUM(CASE WHEN account_status = \'suspended\' THEN 1 ELSE 0 END), 0) AS suspended,
            COALESCE(SUM(CASE WHEN role = \'customer\' THEN 1 ELSE 0 END), 0) AS customers,
            COALESCE(SUM(CASE WHEN role = \'provider\' THEN 1 ELSE 0 END), 0) AS providers
         FROM ACCOUNT'
    )->fetch();
    if ($countsRow) {
        $counts = array_map('intval', $countsRow);
    }

    $sql = 'SELECT u.user_id, u.first_name, u.last_name, a.email, a.role,
                   a.account_status, a.created_at, a.last_login
            FROM ACCOUNT a
            INNER JOIN `USER` u ON u.user_id = a.user_id
            WHERE 1=1';
    $params = [];
    if ($roleFilter !== 'all') {
        $sql .= ' AND a.role = :role';
        $params[':role'] = $roleFilter;
    }
    if ($statusFilter !== 'all') {
        $sql .= ' AND a.account_status = :status';
        $params[':status'] = $statusFilter;
    }
    if ($search !== '') {
        $sql .= ' AND (u.first_name LIKE :q_fn OR u.last_name LIKE :q_ln OR a.email LIKE :q_em)';
        $needle = '%' . $search . '%';
        $params[':q_fn'] = $needle;
        $params[':q_ln'] = $needle;
        $params[':q_em'] = $needle;
    }
    $sql .= ' ORDER BY a.created_at DESC LIMIT 100';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Admin users page error: ' . $e->getMessage());
    $errorMessage = $errorMessage ?: 'User records are temporarily unavailable.';
} catch (RuntimeException $e) {
    error_log('Admin profile error: ' . $e->getMessage());
    $errorMessage = 'This account has no administrator profile.';
}

$pageTitle = APP_NAME . ' | Users';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page">
        <div class="container page-stack admin-main">
                <?php renderBreadcrumbs([['label' => 'Dashboard', 'href' => '/admin/admin.php'], ['label' => 'Users']]); ?>
                <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
                <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

                <div class="dashboard-hero admin-hero">
                    <div>
                        <h2>Users</h2>
                    </div>
                </div>

                <div class="stats-grid admin-stats-grid">
                    <a href="users.php" class="stat-card"><span>Total users</span><strong><?= $counts['total'] ?></strong></a>
                    <a href="users.php?status=active" class="stat-card"><span>Active</span><strong><?= $counts['active'] ?></strong></a>
                    <a href="users.php?status=suspended" class="stat-card"><span>Suspended</span><strong><?= $counts['suspended'] ?></strong></a>
                    <a href="users.php?role=customer" class="stat-card"><span>Customers / Providers</span><strong><?= $counts['customers'] ?> / <?= $counts['providers'] ?></strong></a>
                </div>

                <section class="panel">
                    <div class="panel-header">
                        <h3>Registered accounts</h3>
                        <span>Showing <?= count($users) ?> record<?= count($users) === 1 ? '' : 's' ?></span>
                    </div>
                    <form method="GET" class="admin-filter-bar">
                        <div class="field-group">
                            <label for="q">Search</label>
                            <input id="q" name="q" type="search" value="<?= h($search) ?>" placeholder="Name or email address">
                        </div>
                        <div class="field-group">
                            <label for="role">Role</label>
                            <select id="role" name="role">
                                <option value="all" <?= $roleFilter === 'all' ? 'selected' : '' ?>>All roles</option>
                                <option value="customer" <?= $roleFilter === 'customer' ? 'selected' : '' ?>>Customer</option>
                                <option value="provider" <?= $roleFilter === 'provider' ? 'selected' : '' ?>>Provider</option>
                                <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
                            </select>
                        </div>
                        <div class="field-group">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All statuses</option>
                                <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                            </select>
                        </div>
                        <div class="admin-filter-actions">
                            <button class="btn btn-primary" type="submit">Apply</button>
                            <?php if ($search !== '' || $roleFilter !== 'all' || $statusFilter !== 'all'): ?>
                                <a class="btn btn-outline" href="users.php">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php if ($users): ?>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Joined</th><th>Actions</th></tr></thead>
                            <tbody>
                                <?php foreach ($users as $account): ?>
                                    <tr>
                                        <td><?= h($account['first_name'] . ' ' . $account['last_name']) ?></td>
                                        <td><?= h($account['email']) ?></td>
                                        <td><?= h(ucfirst($account['role'])) ?></td>
                                        <td><span class="status-badge status-<?= h($account['account_status']) ?>"><?= h(ucfirst($account['account_status'])) ?></span></td>
                                        <td><?= h(date('M j, Y', strtotime($account['created_at']))) ?></td>
                                        <td>
                                            <?php if (in_array($account['role'], ['customer', 'provider'], true)): ?>
                                                <form method="POST" class="admin-table-actions">
                                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="user_status">
                                                    <input type="hidden" name="user_id" value="<?= (int) $account['user_id'] ?>">
                                                    <button class="btn <?= $account['account_status'] === 'active' ? 'btn-outline' : 'btn-primary' ?>"
                                                            type="submit" name="status"
                                                            value="<?= $account['account_status'] === 'active' ? 'suspended' : 'active' ?>">
                                                        <?= $account['account_status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="field-hint">Superadmin-managed</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php else: ?>
                        <p class="empty-state">No accounts match your filters.</p>
                    <?php endif; ?>
                </section>
        </div>
    </main>
<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
