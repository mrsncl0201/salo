<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');

$user = $_SESSION['user'] ?? null;
if (!$user || empty($user['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Authentication required.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = getDbConnection();
    $userId = (int) $user['user_id'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCsrfToken()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Invalid CSRF token.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'mark_read') {
            $nid = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
            if ($nid) {
                $pdo->prepare('UPDATE NOTIFICATION SET is_read = 1 WHERE notification_id = :id AND user_id = :uid')
                    ->execute([':id' => $nid, ':uid' => $userId]);
            }
        } elseif ($action === 'mark_all_read') {
            $pdo->prepare('UPDATE NOTIFICATION SET is_read = 1 WHERE user_id = :uid AND is_read = 0')
                ->execute([':uid' => $userId]);
        }
    }

    $unreadCount = getUnreadNotificationCount($pdo, $userId);
    $rows = getUserNotifications($pdo, $userId, 10);

    echo json_encode([
        'ok' => true,
        'unread_count' => $unreadCount,
        'notifications' => array_map(static fn (array $r): array => [
            'notification_id' => (int) $r['notification_id'],
            'title' => (string) $r['title'],
            'message' => (string) $r['message'],
            'notification_type' => (string) ($r['notification_type'] ?? 'system'),
            'link_url' => $r['link_url'],
            'is_read' => (bool) $r['is_read'],
            'created_at_formatted' => date('M j, Y g:i A', strtotime((string) $r['created_at'])),
        ], $rows),
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('Notifications API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Notifications unavailable.'], JSON_UNESCAPED_UNICODE);
}
