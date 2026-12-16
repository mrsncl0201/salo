<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');

$user = $_SESSION['user'] ?? null;
if (!$user || ($user['role'] ?? '') !== 'customer') {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'message' => 'Please sign in as a customer to add services to an event.',
        'events' => [],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$listingId = filter_var($_GET['listing_id'] ?? null, FILTER_VALIDATE_INT);

try {
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT e.event_id, e.event_name, e.event_date, e.event_location, et.type_name
         FROM `EVENT` e
         INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
         WHERE e.customer_user_id = :user_id
           AND e.deleted_at IS NULL
           AND e.event_status IN (\'planning\', \'booked\')
           AND e.event_date >= :today
         ORDER BY e.event_date ASC, e.event_id ASC'
    );
    $stmt->execute([
        ':user_id' => (int) $user['user_id'],
        ':today' => date('Y-m-d'),
    ]);
    $events = $stmt->fetchAll();

    $bookedEventIds = [];
    if ($listingId && $events) {
        $bookedStmt = $pdo->prepare(
            'SELECT DISTINCT b.event_id
             FROM BOOKING b
             INNER JOIN `EVENT` e ON e.event_id = b.event_id
             WHERE e.customer_user_id = :user_id
               AND e.deleted_at IS NULL
               AND b.listing_id = :listing_id
               AND b.booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')'
        );
        $bookedStmt->execute([
            ':user_id' => (int) $user['user_id'],
            ':listing_id' => (int) $listingId,
        ]);
        $bookedEventIds = array_map('intval', $bookedStmt->fetchAll(PDO::FETCH_COLUMN));
    }

    $result = [];
    foreach ($events as $row) {
        $eid = (int) $row['event_id'];
        $result[] = [
            'event_id' => $eid,
            'event_name' => (string) $row['event_name'],
            'type_name' => (string) $row['type_name'],
            'event_date' => (string) $row['event_date'],
            'date_formatted' => date('M j, Y', strtotime((string) $row['event_date'])),
            'event_location' => (string) ($row['event_location'] ?: 'Location not set'),
            'already_added' => in_array($eid, $bookedEventIds, true),
        ];
    }

    echo json_encode([
        'ok' => true,
        'events' => $result,
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('Available events fetch error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'message' => 'Could not load your events right now. Please try again.',
        'events' => [],
    ], JSON_UNESCAPED_UNICODE);
}
