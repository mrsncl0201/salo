<?php

/**
 * Fetch upcoming active/planning events owned by a customer.
 */
function getCustomerUpcomingEvents(PDO $pdo, int $userId, int $limit = 3): array
{
    $stmt = $pdo->prepare(
        'SELECT e.event_id, e.event_name, e.event_date, e.event_location,
                e.guest_count, e.event_status, e.visibility, et.type_name
         FROM `EVENT` e
         INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
         WHERE e.customer_user_id = :user_id
           AND e.deleted_at IS NULL
           AND e.event_status IN (\'planning\', \'booked\')
           AND e.event_date >= CURDATE()
         ORDER BY e.event_date ASC
         LIMIT :limit'
    );
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Group active/pending bookings by event_id for a list of event IDs.
 */
function getCustomerEventBookingsMap(PDO $pdo, array $eventIds): array
{
    if (!$eventIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($eventIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT booking_id, event_id, booking_status
         FROM BOOKING
         WHERE event_id IN ($placeholders)
           AND booking_status IN ('pending', 'pending_changes_requested', 'confirmed')"
    );
    $stmt->execute(array_values($eventIds));

    $map = [];
    foreach ($stmt->fetchAll() as $booking) {
        $map[(int) $booking['event_id']][] = $booking;
    }

    return $map;
}

/**
 * Fetch open or invited upcoming events a customer can join.
 */
function getJoinableEvents(PDO $pdo, int $userId, string $email, int $limit = 6): array
{
    $stmt = $pdo->prepare(
        'SELECT e.event_id, e.event_name, e.event_date, e.event_location,
                e.guest_count, e.event_status, e.visibility, e.requires_approval,
                et.type_name, CONCAT(u.first_name, \' \', u.last_name) AS host_name,
                (SELECT COUNT(*) FROM event_participants ep
                 WHERE ep.event_id = e.event_id AND ep.status = \'going\') AS going_count,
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
         WHERE e.customer_user_id <> :owner_uid
           AND e.deleted_at IS NULL
           AND e.event_status IN (\'planning\', \'booked\')
           AND e.event_date >= CURDATE()
           AND (
               e.visibility = \'open\'
               OR EXISTS (
                   SELECT 1 FROM event_invites ei2
                   WHERE ei2.event_id = e.event_id
                     AND ei2.status = \'pending\'
                     AND (ei2.invited_user_id = :chk_uid OR LOWER(ei2.invited_email) = :chk_email)
               )
           )
         ORDER BY (invite_status = \'pending\') DESC, e.event_date ASC
         LIMIT :limit'
    );
    $stmt->bindValue(':inv_uid', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':inv_email', $email, PDO::PARAM_STR);
    $stmt->bindValue(':part_uid', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':owner_uid', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':chk_uid', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':chk_email', $email, PDO::PARAM_STR);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Fetch summary counts for a customer's planning hub.
 */
function getCustomerDashboardStats(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT
            (SELECT COUNT(*) FROM `EVENT`
             WHERE customer_user_id = :events_user
               AND event_status <> \'cancelled\'
               AND deleted_at IS NULL) AS event_count,
            COALESCE(SUM(CASE WHEN b.booking_status <> \'cancelled\' THEN 1 ELSE 0 END), 0) AS booking_count,
            COALESCE(SUM(CASE WHEN b.booking_status IN (\'pending\', \'pending_changes_requested\') THEN 1 ELSE 0 END), 0) AS pending_count,
            COALESCE(SUM(CASE WHEN b.booking_status = \'confirmed\' THEN 1 ELSE 0 END), 0) AS confirmed_count
         FROM `EVENT` e
         LEFT JOIN BOOKING b ON b.event_id = e.event_id
         WHERE e.customer_user_id = :bookings_user
           AND e.deleted_at IS NULL'
    );
    $stmt->execute([
        ':events_user' => $userId,
        ':bookings_user' => $userId,
    ]);

    return $stmt->fetch() ?: [
        'event_count' => 0,
        'booking_count' => 0,
        'pending_count' => 0,
        'confirmed_count' => 0,
    ];
}
