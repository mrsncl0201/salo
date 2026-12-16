<?php

/**
 * Fetch recent booking activity for a customer's events.
 */
function getCustomerRecentBookings(PDO $pdo, int $userId, int $limit = 6): array
{
    $stmt = $pdo->prepare(
        'SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.agreed_price,
                b.booking_status, e.event_id, e.event_name, l.listing_name, p.business_name
         FROM BOOKING b
         INNER JOIN `EVENT` e ON e.event_id = b.event_id
         INNER JOIN LISTING l ON l.listing_id = b.listing_id
         INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
         WHERE e.customer_user_id = :user_id
           AND e.deleted_at IS NULL
         ORDER BY b.created_at DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}
