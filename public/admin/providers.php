<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/admin_helpers.php';

$user = requireRole(['admin']);
$successMessage = getFlash('success');
$errorMessage = getFlash('error');

$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
if (!in_array($statusFilter, ['all', 'pending', 'approved', 'rejected', 'suspended'], true)) {
    $statusFilter = 'all';
}

$counts = ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
$pendingProviders = [];
$providers = [];

try {
    $pdo = getDbConnection();
    $adminId = getCurrentAdminId($pdo, (int) $user['user_id']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCsrfToken()) {
            $errorMessage = 'Your form expired. Please try again.';
        } elseif (($_POST['action'] ?? '') === 'provider_review') {
            $actionError = handleProviderReviewPost($pdo, $adminId, 'providers.php' . ($statusFilter !== 'all' ? '?status=' . rawurlencode($statusFilter) : ''));
            if ($actionError) {
                $errorMessage = $actionError;
            }
        }
    }

    $countsRow = $pdo->query(
        'SELECT
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN registration_status = \'pending\' THEN 1 ELSE 0 END), 0) AS pending,
            COALESCE(SUM(CASE WHEN registration_status = \'approved\' THEN 1 ELSE 0 END), 0) AS approved,
            COALESCE(SUM(CASE WHEN registration_status = \'rejected\' THEN 1 ELSE 0 END), 0) AS rejected
         FROM PROVIDER'
    )->fetch();
    if ($countsRow) {
        $counts = array_map('intval', $countsRow);
    }

    $pendingProviders = $pdo->query(
        'SELECT p.provider_id, p.business_name, p.business_email, p.business_phone,
                p.business_address, p.business_description, p.created_at,
                u.first_name, u.last_name
         FROM PROVIDER p
         INNER JOIN `USER` u ON u.user_id = p.user_id
         WHERE p.registration_status = \'pending\'
         ORDER BY p.created_at ASC'
    )->fetchAll();

    $sql = 'SELECT p.provider_id, p.business_name, p.business_email, p.business_address,
                   p.registration_status, p.created_at, p.approval_date,
                   u.first_name, u.last_name, a.account_status,
                   COUNT(l.listing_id) AS listing_count
            FROM PROVIDER p
            INNER JOIN `USER` u ON u.user_id = p.user_id
            INNER JOIN ACCOUNT a ON a.user_id = p.user_id
            LEFT JOIN LISTING l ON l.provider_id = p.provider_id
            WHERE 1=1';
    $params = [];
    if ($statusFilter !== 'all') {
        $sql .= ' AND p.registration_status = :status';
        $params[':status'] = $statusFilter;
    }
    if ($search !== '') {
        $sql .= ' AND (p.business_name LIKE :q_biz OR u.first_name LIKE :q_fn OR u.last_name LIKE :q_ln OR p.business_email LIKE :q_em OR p.business_address LIKE :q_addr)';
        $needle = '%' . $search . '%';
        $params[':q_biz'] = $needle;
        $params[':q_fn'] = $needle;
        $params[':q_ln'] = $needle;
        $params[':q_em'] = $needle;
        $params[':q_addr'] = $needle;
    }
    $sql .= ' GROUP BY p.provider_id, p.business_name, p.business_email, p.business_address,
                       p.registration_status, p.created_at, p.approval_date,
                       u.first_name, u.last_name, a.account_status
              ORDER BY p.created_at DESC LIMIT 100';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $providers = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Admin providers page error: ' . $e->getMessage());
    $errorMessage = $errorMessage ?: 'Provider records are temporarily unavailable.';
} catch (RuntimeException $e) {
    error_log('Admin profile error: ' . $e->getMessage());
    $errorMessage = 'This account has no administrator profile.';
}

$pageTitle = APP_NAME . ' | Providers';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page">
        <div class="container page-stack admin-main">
                <?php renderBreadcrumbs([['label' => 'Dashboard', 'href' => '/admin/admin.php'], ['label' => 'Providers']]); ?>
                <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
                <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

                <div class="dashboard-hero admin-hero">
                    <div>
                        <h2>Providers</h2>
                    </div>
                </div>

                <div class="stats-grid admin-stats-grid">
                    <a href="providers.php" class="stat-card"><span>Total providers</span><strong><?= $counts['total'] ?></strong></a>
                    <a href="providers.php?status=pending" class="stat-card"><span>Pending review</span><strong><?= $counts['pending'] ?></strong></a>
                    <a href="providers.php?status=approved" class="stat-card"><span>Approved</span><strong><?= $counts['approved'] ?></strong></a>
                    <a href="providers.php?status=rejected" class="stat-card"><span>Rejected</span><strong><?= $counts['rejected'] ?></strong></a>
                </div>

                <section class="panel">
                    <div class="panel-header"><h3>Pending provider applications</h3><span><?= count($pendingProviders) ?></span></div>
                    <?php if ($pendingProviders): ?>
                        <?php foreach ($pendingProviders as $provider): ?>
                            <article class="review-row">
                                <div>
                                    <h4><?= h($provider['business_name']) ?></h4>
                                    <p><?= h($provider['first_name'] . ' ' . $provider['last_name']) ?> · <?= h($provider['business_email']) ?></p>
                                    <p><?= h($provider['business_address'] ?: 'No location provided') ?></p>
                                    <?php if ($provider['business_description']): ?><p><?= h($provider['business_description']) ?></p><?php endif; ?>
                                </div>
                                <div class="inline-actions">
                                    <form method="POST"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="provider_review"><input type="hidden" name="provider_id" value="<?= (int) $provider['provider_id'] ?>"><button class="btn btn-primary" name="decision" value="approved" type="submit">Approve</button></form>
                                    <form method="POST"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="provider_review"><input type="hidden" name="provider_id" value="<?= (int) $provider['provider_id'] ?>"><button class="btn btn-outline" name="decision" value="rejected" type="submit">Reject</button></form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="empty-state">There are no provider applications awaiting review.</p>
                    <?php endif; ?>
                </section>

                <section class="panel">
                    <div class="panel-header">
                        <h3>Provider directory</h3>
                        <span>Showing <?= count($providers) ?> record<?= count($providers) === 1 ? '' : 's' ?></span>
                    </div>
                    <form method="GET" class="admin-filter-bar">
                        <div class="field-group">
                            <label for="q">Search</label>
                            <input id="q" name="q" type="search" value="<?= h($search) ?>" placeholder="Business, owner, email, or location">
                        </div>
                        <div class="field-group">
                            <label for="status">Registration status</label>
                            <select id="status" name="status">
                                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All statuses</option>
                                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Approved</option>
                                <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                            </select>
                        </div>
                        <div class="admin-filter-actions">
                            <button class="btn btn-primary" type="submit">Apply</button>
                            <?php if ($search !== '' || $statusFilter !== 'all'): ?>
                                <a class="btn btn-outline" href="providers.php">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php if ($providers): ?>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Business</th><th>Owner</th><th>Location</th><th>Listings</th><th>Approval</th><th>Account</th></tr></thead>
                            <tbody>
                                <?php foreach ($providers as $p): ?>
                                    <tr>
                                        <td><?= h($p['business_name']) ?><small><?= h($p['business_email']) ?></small></td>
                                        <td><?= h($p['first_name'] . ' ' . $p['last_name']) ?></td>
                                        <td><?= h($p['business_address'] ?: 'Not set') ?></td>
                                        <td><?= (int) $p['listing_count'] ?></td>
                                        <td><span class="status-badge status-<?= h($p['registration_status']) ?>"><?= h(ucfirst($p['registration_status'])) ?></span></td>
                                        <td><span class="status-badge status-<?= h($p['account_status']) ?>"><?= h(ucfirst($p['account_status'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php else: ?>
                        <p class="empty-state">No providers match your filters.</p>
                    <?php endif; ?>
                </section>
        </div>
    </main>
<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
