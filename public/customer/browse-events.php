<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = $_SESSION['user'] ?? null;
$events = [];
$errorMessage = null;
try {
    $sql = 'SELECT e.event_id, e.event_name, e.event_description, e.event_date,
                   e.event_location, e.guest_count, e.event_status, e.visibility, e.requires_approval,
                   et.type_name, CONCAT(u.first_name, \' \', u.last_name) AS host_name,
                   (SELECT COUNT(*) FROM event_participants ep
                    WHERE ep.event_id = e.event_id AND ep.status = \'going\') AS going_count';
    $params = [];
    if ($user && $user['role'] === 'customer') {
        $uid = (int) $user['user_id'];
        $uEmail = strtolower(trim((string) ($user['email'] ?? '')));
        $sql .= ',
                   (SELECT ei.status FROM event_invites ei
                    WHERE ei.event_id = e.event_id
                      AND (ei.invited_user_id = :inv_uid OR LOWER(ei.invited_email) = :inv_email)
                    LIMIT 1) AS invite_status,
                   (SELECT ep2.status FROM event_participants ep2
                    WHERE ep2.event_id = e.event_id AND ep2.user_id = :part_uid
                    LIMIT 1) AS participant_status
                FROM `EVENT` e
                INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
                INNER JOIN `USER` u ON u.user_id = e.customer_user_id
                WHERE e.event_status IN (\'planning\', \'booked\')
                  AND e.deleted_at IS NULL
                  AND e.event_date >= CURDATE()
                  AND e.customer_user_id <> :owner_uid
                  AND (
                      e.visibility = \'open\'
                      OR EXISTS (
                          SELECT 1 FROM event_invites ei2
                          WHERE ei2.event_id = e.event_id
                            AND ei2.status IN (\'pending\', \'accepted\')
                            AND (ei2.invited_user_id = :chk_uid OR LOWER(ei2.invited_email) = :chk_email)
                      )
                      OR EXISTS (
                          SELECT 1 FROM event_participants ep3
                          WHERE ep3.event_id = e.event_id
                            AND ep3.user_id = :chk_part_uid
                            AND ep3.status IN (\'going\', \'pending_approval\')
                      )
                  )
                ORDER BY (invite_status = \'pending\') DESC, e.event_date ASC';
        $params = [
            ':inv_uid' => $uid,
            ':inv_email' => $uEmail,
            ':part_uid' => $uid,
            ':owner_uid' => $uid,
            ':chk_uid' => $uid,
            ':chk_email' => $uEmail,
            ':chk_part_uid' => $uid,
        ];
    } else {
        $sql .= ',
                   NULL AS invite_status,
                   NULL AS participant_status
                FROM `EVENT` e
                INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
                INNER JOIN `USER` u ON u.user_id = e.customer_user_id
                WHERE e.event_status IN (\'planning\', \'booked\')
                  AND e.deleted_at IS NULL
                  AND e.event_date >= CURDATE()
                  AND e.visibility = \'open\'
                ORDER BY e.event_date ASC';
    }
    $stmt = getDbConnection()->prepare($sql);
    $stmt->execute($params);
    $events = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Event discovery database error: ' . $e->getMessage());
    $errorMessage = 'Events are temporarily unavailable. Please try again.';
}
$pageTitle = APP_NAME . ' | Browse Events';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page">
        <div class="container page-stack">
            <?php renderBreadcrumbs([['label' => 'Home', 'href' => '../index.html'], ['label' => 'Browse Events']]); ?>
            <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>
            <div class="dashboard-hero"><div><h2>Browse Events</h2></div></div>
            <section class="panel">
                <?php if ($events): ?>
                    <div class="event-card-grid">
                        <?php foreach ($events as $cardEvent):
                            $cardMode = 'discover';
                            $cardBasePath = '';
                            require dirname(__DIR__, 2) . '/includes/components/event_card.php';
                        endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state-block"><h3>No upcoming events to discover</h3><p>Open events and your invitations will appear here.</p><?php if ($user && $user['role'] === 'customer'): ?><a class="btn btn-subtle" href="events.php#create-event">Plan an event →</a><?php endif; ?></div>
                <?php endif; ?>
            </section>
        </div>
    </main>

<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
