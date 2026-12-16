<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/admin_helpers.php';

$user = requireRole(['admin']);
$errorMessage = getFlash('error');

$search = trim((string) ($_GET['q'] ?? ''));
$ratingFilter = filter_var($_GET['rating'] ?? null, FILTER_VALIDATE_INT) ?: 0;
if ($ratingFilter < 1 || $ratingFilter > 5) {
    $ratingFilter = 0;
}

$counts = ['total' => 0, 'five_star' => 0, 'avg_rating' => 0.0];
$reviews = [];

try {
    $pdo = getDbConnection();
    getCurrentAdminId($pdo, (int) $user['user_id']);

    $row = $pdo->query(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END), 0) AS five_star,
                COALESCE(AVG(rating), 0) AS avg_rating
         FROM REVIEW'
    )->fetch();
    if ($row) {
        $counts = [
            'total' => (int) $row['total'],
            'five_star' => (int) $row['five_star'],
            'avg_rating' => (float) $row['avg_rating'],
        ];
    }

    $sql = 'SELECT r.review_id, r.rating, r.comment, r.created_at,
                   u.first_name, u.last_name, l.listing_name, p.business_name
            FROM REVIEW r
            INNER JOIN BOOKING b ON b.booking_id = r.booking_id
            INNER JOIN LISTING l ON l.listing_id = b.listing_id
            INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
            INNER JOIN `USER` u ON u.user_id = r.customer_user_id
            WHERE 1=1';
    $params = [];
    if ($ratingFilter > 0) {
        $sql .= ' AND r.rating = :rating';
        $params[':rating'] = $ratingFilter;
    }
    if ($search !== '') {
        $sql .= ' AND (u.first_name LIKE :q_fn OR u.last_name LIKE :q_ln OR l.listing_name LIKE :q_list OR p.business_name LIKE :q_biz OR r.comment LIKE :q_com)';
        $needle = '%' . $search . '%';
        $params[':q_fn'] = $needle;
        $params[':q_ln'] = $needle;
        $params[':q_list'] = $needle;
        $params[':q_biz'] = $needle;
        $params[':q_com'] = $needle;
    }
    $sql .= ' ORDER BY r.created_at DESC LIMIT 100';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $reviews = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Admin reviews page error: ' . $e->getMessage());
    $errorMessage = $errorMessage ?: 'Customer reviews are temporarily unavailable.';
} catch (RuntimeException $e) {
    error_log('Admin profile error: ' . $e->getMessage());
    $errorMessage = 'This account has no administrator profile.';
}

$pageTitle = APP_NAME . ' | Reviews';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page">
        <div class="container page-stack admin-main">
                <?php renderBreadcrumbs([['label' => 'Dashboard', 'href' => '/admin/admin.php'], ['label' => 'Reviews']]); ?>
                <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

                <div class="dashboard-hero admin-hero">
                    <div>
                        <h2>Reviews</h2>
                    </div>
                </div>

                <div class="stats-grid admin-stats-grid">
                    <a href="reviews.php" class="stat-card"><span>Total reviews</span><strong><?= $counts['total'] ?></strong></a>
                    <div class="stat-card"><span>Average rating</span><strong><?= $counts['total'] > 0 ? number_format($counts['avg_rating'], 1) . ' / 5' : '—' ?></strong></div>
                    <a href="reviews.php?rating=5" class="stat-card"><span>5-star reviews</span><strong><?= $counts['five_star'] ?></strong></a>
                </div>

                <section class="panel">
                    <div class="panel-header">
                        <h3>Customer feedback</h3>
                        <span>Showing <?= count($reviews) ?> review<?= count($reviews) === 1 ? '' : 's' ?></span>
                    </div>
                    <form method="GET" class="admin-filter-bar">
                        <div class="field-group">
                            <label for="q">Search</label>
                            <input id="q" name="q" type="search" value="<?= h($search) ?>" placeholder="Customer, service, provider, or comment">
                        </div>
                        <div class="field-group">
                            <label for="rating">Rating</label>
                            <select id="rating" name="rating">
                                <option value="0">All ratings</option>
                                <?php for ($r = 5; $r >= 1; $r--): ?>
                                    <option value="<?= $r ?>" <?= $ratingFilter === $r ? 'selected' : '' ?>><?= $r ?> star<?= $r === 1 ? '' : 's' ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="admin-filter-actions">
                            <button class="btn btn-primary" type="submit">Apply</button>
                            <?php if ($search !== '' || $ratingFilter > 0): ?>
                                <a class="btn btn-outline" href="reviews.php">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php if ($reviews): ?>
                        <?php foreach ($reviews as $review): ?>
                            <article class="review-row">
                                <div>
                                    <span class="listing-category"><?= (int) $review['rating'] ?>/5 · <?= h($review['listing_name']) ?> · <?= h($review['business_name']) ?></span>
                                    <p><?= h($review['first_name'] . ' ' . $review['last_name']) ?> · <?= h(date('M j, Y', strtotime($review['created_at']))) ?></p>
                                    <p><?= h($review['comment'] ?: 'No written comment.') ?></p>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="empty-state">No reviews match your filters.</p>
                    <?php endif; ?>
                </section>
        </div>
    </main>
<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
