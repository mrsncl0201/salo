<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/admin_helpers.php';

$user = requireRole(['admin']);
$successMessage = getFlash('success');
$errorMessage = getFlash('error');

$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
if (!in_array($statusFilter, ['all', 'pending', 'active', 'rejected', 'inactive'], true)) {
    $statusFilter = 'all';
}
$categoryFilter = filter_var($_GET['category_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;

$counts = ['total' => 0, 'pending' => 0, 'active' => 0, 'rejected' => 0];
$pendingListings = [];
$listings = [];
$categories = [];

try {
    $pdo = getDbConnection();
    $adminId = getCurrentAdminId($pdo, (int) $user['user_id']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCsrfToken()) {
            $errorMessage = 'Your form expired. Please try again.';
        } elseif (($_POST['action'] ?? '') === 'listing_review') {
            $actionError = handleListingReviewPost($pdo, $adminId, 'listings.php' . ($statusFilter !== 'all' ? '?status=' . rawurlencode($statusFilter) : ''));
            if ($actionError) {
                $errorMessage = $actionError;
            }
        }
    }

    $countsRow = $pdo->query(
        'SELECT
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN listing_status = \'pending\' THEN 1 ELSE 0 END), 0) AS pending,
            COALESCE(SUM(CASE WHEN listing_status = \'active\' THEN 1 ELSE 0 END), 0) AS active,
            COALESCE(SUM(CASE WHEN listing_status IN (\'rejected\', \'inactive\') THEN 1 ELSE 0 END), 0) AS rejected
         FROM LISTING'
    )->fetch();
    if ($countsRow) {
        $counts = array_map('intval', $countsRow);
    }

    $categories = $pdo->query('SELECT category_id, category_name FROM LISTING_CATEGORY ORDER BY category_name')->fetchAll();

    $pendingListings = $pdo->query(
        'SELECT l.listing_id, l.listing_name, l.description, l.price, l.pricing_type,
                l.location, l.created_at, c.category_name, p.business_name
         FROM LISTING l
         INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
         INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
         WHERE l.listing_status = \'pending\'
         ORDER BY l.created_at ASC'
    )->fetchAll();

    $sql = 'SELECT l.listing_id, l.listing_name, l.price, l.pricing_type, l.location,
                   l.listing_status, l.created_at, c.category_name, p.business_name
            FROM LISTING l
            INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
            INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
            WHERE 1=1';
    $params = [];
    if ($statusFilter !== 'all') {
        $sql .= ' AND l.listing_status = :status';
        $params[':status'] = $statusFilter;
    }
    if ($categoryFilter > 0) {
        $sql .= ' AND l.category_id = :category_id';
        $params[':category_id'] = $categoryFilter;
    }
    if ($search !== '') {
        $sql .= ' AND (l.listing_name LIKE :q_name OR p.business_name LIKE :q_biz OR l.location LIKE :q_loc OR c.category_name LIKE :q_cat)';
        $needle = '%' . $search . '%';
        $params[':q_name'] = $needle;
        $params[':q_biz'] = $needle;
        $params[':q_loc'] = $needle;
        $params[':q_cat'] = $needle;
    }
    $sql .= ' ORDER BY l.created_at DESC LIMIT 100';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $listings = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Admin listings page error: ' . $e->getMessage());
    $errorMessage = $errorMessage ?: 'Listing records are temporarily unavailable.';
} catch (RuntimeException $e) {
    error_log('Admin profile error: ' . $e->getMessage());
    $errorMessage = 'This account has no administrator profile.';
}

$pageTitle = APP_NAME . ' | Listings';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page">
        <div class="container page-stack admin-main">
                <?php renderBreadcrumbs([['label' => 'Dashboard', 'href' => '/admin/admin.php'], ['label' => 'Listings']]); ?>
                <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
                <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

                <div class="dashboard-hero admin-hero">
                    <div>
                        <h2>Listings</h2>
                    </div>
                </div>

                <div class="stats-grid admin-stats-grid">
                    <a href="listings.php" class="stat-card"><span>Total listings</span><strong><?= $counts['total'] ?></strong></a>
                    <a href="listings.php?status=pending" class="stat-card"><span>Pending review</span><strong><?= $counts['pending'] ?></strong></a>
                    <a href="listings.php?status=active" class="stat-card"><span>Active</span><strong><?= $counts['active'] ?></strong></a>
                    <a href="listings.php?status=rejected" class="stat-card"><span>Rejected / Inactive</span><strong><?= $counts['rejected'] ?></strong></a>
                </div>

                <section class="panel">
                    <div class="panel-header"><h3>Pending service listings</h3><span><?= count($pendingListings) ?></span></div>
                    <?php if ($pendingListings): ?>
                        <?php foreach ($pendingListings as $listing): ?>
                            <article class="review-row">
                                <div>
                                    <span class="listing-category"><?= h($listing['category_name']) ?> · <?= h($listing['business_name']) ?></span>
                                    <h4><?= h($listing['listing_name']) ?></h4>
                                    <p><?= h($listing['description'] ?: 'No description provided.') ?></p>
                                    <p><?= h($listing['location'] ?: 'Location not set') ?> · <?= h(formatPrice($listing['price'], $listing['pricing_type'])) ?></p>
                                </div>
                                <div class="inline-actions">
                                    <form method="POST"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="listing_review"><input type="hidden" name="listing_id" value="<?= (int) $listing['listing_id'] ?>"><button class="btn btn-primary" name="decision" value="active" type="submit">Publish</button></form>
                                    <form method="POST"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><input type="hidden" name="action" value="listing_review"><input type="hidden" name="listing_id" value="<?= (int) $listing['listing_id'] ?>"><button class="btn btn-outline" name="decision" value="rejected" type="submit">Reject</button></form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="empty-state">There are no service listings awaiting review.</p>
                    <?php endif; ?>
                </section>

                <section class="panel">
                    <div class="panel-header">
                        <h3>All service listings</h3>
                        <span>Showing <?= count($listings) ?> record<?= count($listings) === 1 ? '' : 's' ?></span>
                    </div>
                    <form method="GET" class="admin-filter-bar">
                        <div class="field-group">
                            <label for="q">Search</label>
                            <input id="q" name="q" type="search" value="<?= h($search) ?>" placeholder="Service, provider, or location">
                        </div>
                        <div class="field-group">
                            <label for="category_id">Category</label>
                            <select id="category_id" name="category_id">
                                <option value="0">All categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['category_id'] ?>" <?= $categoryFilter === (int) $cat['category_id'] ? 'selected' : '' ?>><?= h($cat['category_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field-group">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All statuses</option>
                                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="admin-filter-actions">
                            <button class="btn btn-primary" type="submit">Apply</button>
                            <?php if ($search !== '' || $statusFilter !== 'all' || $categoryFilter > 0): ?>
                                <a class="btn btn-outline" href="listings.php">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php if ($listings): ?>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Service</th><th>Category</th><th>Provider</th><th>Rate</th><th>Status</th><th>Submitted</th></tr></thead>
                            <tbody>
                                <?php foreach ($listings as $item): ?>
                                    <tr>
                                        <td><?= h($item['listing_name']) ?><small><?= h($item['location'] ?: 'Location not set') ?></small></td>
                                        <td><?= h($item['category_name']) ?></td>
                                        <td><?= h($item['business_name']) ?></td>
                                        <td><?= h(formatPrice($item['price'], $item['pricing_type'])) ?></td>
                                        <td><span class="status-badge status-<?= h($item['listing_status']) ?>"><?= h(ucfirst($item['listing_status'])) ?></span></td>
                                        <td><?= h(date('M j, Y', strtotime($item['created_at']))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php else: ?>
                        <p class="empty-state">No service listings match your filters.</p>
                    <?php endif; ?>
                </section>
        </div>
    </main>
<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
