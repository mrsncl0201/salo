<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/admin_helpers.php';

$user = requireRole(['admin']);
$errorMessage = getFlash('error');

$search = trim((string) ($_GET['q'] ?? ''));
$eventStatus = trim((string) ($_GET['event_status'] ?? 'all'));
if (!in_array($eventStatus, ['all', 'planning', 'booked', 'completed', 'cancelled'], true)) {
    $eventStatus = 'all';
}
$bookingStatus = trim((string) ($_GET['booking_status'] ?? 'all'));
if (!in_array($bookingStatus, ['all', 'pending', 'pending_changes_requested', 'confirmed', 'completed', 'cancelled', 'rejected'], true)) {
    $bookingStatus = 'all';
}

$counts = ['events' => 0, 'events_active' => 0, 'bookings' => 0, 'bookings_pending' => 0, 'bookings_confirmed' => 0];
$events = [];
$bookings = [];

try {
    $pdo = getDbConnection();
    getCurrentAdminId($pdo, (int) $user['user_id']);

    $evRow = $pdo->query(
        'SELECT COUNT(*) AS events,
                COALESCE(SUM(CASE WHEN event_status IN (\'planning\', \'booked\') THEN 1 ELSE 0 END), 0) AS events_active
         FROM `EVENT` WHERE deleted_at IS NULL'
    )->fetch();
    $bkRow = $pdo->query(
        'SELECT COUNT(*) AS bookings,
                COALESCE(SUM(CASE WHEN booking_status IN (\'pending\', \'pending_changes_requested\') THEN 1 ELSE 0 END), 0) AS bookings_pending,
                COALESCE(SUM(CASE WHEN booking_status = \'confirmed\' THEN 1 ELSE 0 END), 0) AS bookings_confirmed
         FROM BOOKING'
    )->fetch();
    $counts = [
        'events' => (int) ($evRow['events'] ?? 0),
        'events_active' => (int) ($evRow['events_active'] ?? 0),
        'bookings' => (int) ($bkRow['bookings'] ?? 0),
        'bookings_pending' => (int) ($bkRow['bookings_pending'] ?? 0),
        'bookings_confirmed' => (int) ($bkRow['bookings_confirmed'] ?? 0),
    ];

    $evSql = 'SELECT e.event_id, e.event_name, e.event_date, e.event_status, e.guest_count, e.visibility,
                     u.first_name, u.last_name, et.type_name
              FROM `EVENT` e
              INNER JOIN `USER` u ON u.user_id = e.customer_user_id
              INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
              WHERE e.deleted_at IS NULL';
    $evParams = [];
    if ($eventStatus !== 'all') {
        $evSql .= ' AND e.event_status = :status';
        $evParams[':status'] = $eventStatus;
    }
    if ($search !== '') {
        $evSql .= ' AND (e.event_name LIKE :q_ev OR u.first_name LIKE :q_fn OR u.last_name LIKE :q_ln OR et.type_name LIKE :q_type)';
        $needle = '%' . $search . '%';
        $evParams[':q_ev'] = $needle;
        $evParams[':q_fn'] = $needle;
        $evParams[':q_ln'] = $needle;
        $evParams[':q_type'] = $needle;
    }
    $evSql .= ' ORDER BY e.created_at DESC LIMIT 100';
    $evStmt = $pdo->prepare($evSql);
    $evStmt->execute($evParams);
    $events = $evStmt->fetchAll();

    $bkSql = 'SELECT b.booking_id, b.booking_date, b.agreed_price, b.booking_status,
                     e.event_name, l.listing_name, l.pricing_type, p.business_name
              FROM BOOKING b
              INNER JOIN `EVENT` e ON e.event_id = b.event_id
              INNER JOIN LISTING l ON l.listing_id = b.listing_id
              INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
              WHERE 1=1';
    $bkParams = [];
    if ($bookingStatus !== 'all') {
        $bkSql .= ' AND b.booking_status = :status';
        $bkParams[':status'] = $bookingStatus;
    }
    if ($search !== '') {
        $bkSql .= ' AND (e.event_name LIKE :q_ev OR l.listing_name LIKE :q_list OR p.business_name LIKE :q_biz)';
        $needle = '%' . $search . '%';
        $bkParams[':q_ev'] = $needle;
        $bkParams[':q_list'] = $needle;
        $bkParams[':q_biz'] = $needle;
    }
    $bkSql .= ' ORDER BY b.created_at DESC LIMIT 100';
    $bkStmt = $pdo->prepare($bkSql);
    $bkStmt->execute($bkParams);
    $bookings = $bkStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Admin events/bookings page error: ' . $e->getMessage());
    $errorMessage = $errorMessage ?: 'Event and booking records are temporarily unavailable.';
} catch (RuntimeException $e) {
    error_log('Admin profile error: ' . $e->getMessage());
    $errorMessage = 'This account has no administrator profile.';
}

$pageTitle = APP_NAME . ' | Events & Bookings';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page">
        <div class="container page-stack admin-main">
                <?php renderBreadcrumbs([['label' => 'Dashboard', 'href' => '/admin/admin.php'], ['label' => 'Events & Bookings']]); ?>
                <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

                <div class="dashboard-hero admin-hero">
                    <div>
                        <h2>Events &amp; Bookings</h2>
                    </div>
                </div>

                <div class="stats-grid admin-stats-grid">
                    <div class="stat-card"><span>Total events</span><strong><?= $counts['events'] ?></strong></div>
                    <div class="stat-card"><span>Active events</span><strong><?= $counts['events_active'] ?></strong></div>
                    <div class="stat-card"><span>Total bookings</span><strong><?= $counts['bookings'] ?></strong></div>
                    <div class="stat-card"><span>Pending / Confirmed</span><strong><?= $counts['bookings_pending'] ?> / <?= $counts['bookings_confirmed'] ?></strong></div>
                </div>

                <section class="panel">
                    <div class="panel-header"><h3>Filter events &amp; bookings</h3></div>
                    <form method="GET" class="admin-filter-bar">
                        <div class="field-group">
                            <label for="q">Search</label>
                            <input id="q" name="q" type="search" value="<?= h($search) ?>" placeholder="Event, customer, service, or provider">
                        </div>
                        <div class="field-group">
                            <label for="event_status">Event status</label>
                            <select id="event_status" name="event_status">
                                <option value="all" <?= $eventStatus === 'all' ? 'selected' : '' ?>>All statuses</option>
                                <option value="planning" <?= $eventStatus === 'planning' ? 'selected' : '' ?>>Planning</option>
                                <option value="booked" <?= $eventStatus === 'booked' ? 'selected' : '' ?>>Booked</option>
                                <option value="completed" <?= $eventStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
                                <option value="cancelled" <?= $eventStatus === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="field-group">
                            <label for="booking_status">Booking status</label>
                            <select id="booking_status" name="booking_status">
                                <option value="all" <?= $bookingStatus === 'all' ? 'selected' : '' ?>>All statuses</option>
                                <option value="pending" <?= $bookingStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="pending_changes_requested" <?= $bookingStatus === 'pending_changes_requested' ? 'selected' : '' ?>>Changes requested</option>
                                <option value="confirmed" <?= $bookingStatus === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                                <option value="completed" <?= $bookingStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
                                <option value="cancelled" <?= $bookingStatus === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                <option value="rejected" <?= $bookingStatus === 'rejected' ? 'selected' : '' ?>>Declined</option>
                            </select>
                        </div>
                        <div class="admin-filter-actions">
                            <button class="btn btn-primary" type="submit">Apply</button>
                            <?php if ($search !== '' || $eventStatus !== 'all' || $bookingStatus !== 'all'): ?>
                                <a class="btn btn-outline" href="events-bookings.php">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </section>

                <section class="panel" id="events">
                    <div class="panel-header"><h3>Events</h3><span><?= count($events) ?> shown</span></div>
                    <?php if ($events): ?>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Event</th><th>Customer</th><th>Type</th><th>Date</th><th>Guests</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($events as $event): ?>
                                    <tr>
                                        <td><?= h($event['event_name']) ?></td>
                                        <td><?= h($event['first_name'] . ' ' . $event['last_name']) ?></td>
                                        <td><?= h($event['type_name']) ?></td>
                                        <td><?= h(date('M j, Y', strtotime($event['event_date']))) ?></td>
                                        <td><?= (int) $event['guest_count'] ?></td>
                                        <td><span class="status-badge status-<?= h($event['event_status']) ?>"><?= h(ucfirst($event['event_status'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php else: ?>
                        <p class="empty-state">No events match your filters.</p>
                    <?php endif; ?>
                </section>

                <section class="panel" id="bookings">
                    <div class="panel-header"><h3>Bookings</h3><span><?= count($bookings) ?> shown</span></div>
                    <?php if ($bookings): ?>
                        <div class="table-wrap"><table class="data-table">
                            <thead><tr><th>Service</th><th>Provider</th><th>Event</th><th>Date</th><th>Price</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($bookings as $booking): ?>
                                    <tr>
                                        <td><?= h($booking['listing_name']) ?></td>
                                        <td><?= h($booking['business_name']) ?></td>
                                        <td><?= h($booking['event_name']) ?></td>
                                        <td><?= h(date('M j, Y', strtotime($booking['booking_date']))) ?></td>
                                        <td><?= h(formatBookingPrice($booking['agreed_price'], $booking['pricing_type'])) ?></td>
                                        <td><span class="status-badge status-<?= h(bookingStatusClass($booking['booking_status'])) ?>"><?= h(bookingStatusLabel($booking['booking_status'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php else: ?>
                        <p class="empty-state">No bookings match your filters.</p>
                    <?php endif; ?>
                </section>
        </div>
    </main>
<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
