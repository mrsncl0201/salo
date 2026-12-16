<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireAuth();
$successMessage = getFlash('success');
$errorMessage = getFlash('error');
$notifications = [];
$unreadCount = 0;

try {
    $pdo = getDbConnection();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCsrfToken()) {
            setFlash('error', 'Your form expired. Please try again.');
            redirect('/account/notifications.php');
        }

        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'mark_read') {
            $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
            if ($notificationId) {
                $pdo->prepare(
                    'UPDATE NOTIFICATION SET is_read = 1
                     WHERE notification_id = :id AND user_id = :user_id'
                )->execute([
                    ':id' => $notificationId,
                    ':user_id' => (int) $user['user_id'],
                ]);
                setFlash('success', 'Notification marked as read.');
            }
            redirect('/account/notifications.php');
        }

        if ($action === 'mark_all_read') {
            $pdo->prepare(
                'UPDATE NOTIFICATION SET is_read = 1
                 WHERE user_id = :user_id AND is_read = 0'
            )->execute([
                ':user_id' => (int) $user['user_id'],
            ]);
            setFlash('success', 'All notifications marked as read.');
            redirect('/account/notifications.php');
        }
    }

    $unreadCount = getUnreadNotificationCount($pdo, (int) $user['user_id']);
    $notifications = getUserNotifications($pdo, (int) $user['user_id'], 50);
} catch (PDOException $e) {
    error_log('Notifications page database error: ' . $e->getMessage());
    $errorMessage = $errorMessage ?: 'Notifications are temporarily unavailable.';
}

$homeLabel = match ($user['role'] ?? 'customer') {
    'admin' => 'Dashboard',
    'provider' => 'Provider Portal',
    default => 'Home',
};
$homeHref = roleHome((string) ($user['role'] ?? 'customer'));
$notifIsAdmin = ($user['role'] ?? '') === 'admin';
$pageTitle = APP_NAME . ' | Notifications';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page">
        <div class="container page-stack<?= $notifIsAdmin ? ' admin-main' : '' ?>">
            <?php renderBreadcrumbs([['label' => $homeLabel, 'href' => $homeHref], ['label' => 'Notifications']]); ?>
            <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
            <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

            <div class="dashboard-hero">
                <div>
                    <h2>Notifications</h2>
                    <p><?= $unreadCount > 0 ? $unreadCount . ' unread notification' . ($unreadCount === 1 ? '' : 's') : 'All caught up.' ?></p>
                </div>
                <?php if ($unreadCount > 0): ?>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="mark_all_read">
                        <button type="submit" class="btn btn-outline">Mark all as read</button>
                    </form>
                <?php endif; ?>
            </div>

            <section class="panel">
                <?php if ($notifications): ?>
                    <div class="notification-list">
                        <?php foreach ($notifications as $notif):
                            $isRead = !empty($notif['is_read']);
                        ?>
                            <article class="notification-item<?= $isRead ? ' is-read' : ' is-unread' ?>">
                                <div class="notification-body">
                                    <div class="notification-head">
                                        <strong><?= h($notif['title']) ?></strong>
                                        <?php if (!$isRead): ?>
                                            <span class="status-badge status-pending">Unread</span>
                                        <?php endif; ?>
                                        <span class="notification-time"><?= h(date('M j, Y g:i A', strtotime($notif['created_at']))) ?></span>
                                    </div>
                                    <p><?= h($notif['message']) ?></p>
                                    <?php if (!empty($notif['link_url']) && str_starts_with((string) $notif['link_url'], '/')): ?>
                                        <a class="view-link" href="<?= h($notif['link_url']) ?>">View details →</a>
                                    <?php endif; ?>
                                </div>
                                <?php if (!$isRead): ?>
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="notification_id" value="<?= (int) $notif['notification_id'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">Mark read</button>
                                    </form>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="empty-state">You have no notifications yet.</p>
                <?php endif; ?>
            </section>
        </div>
    </main>
<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
