<?php

/**
 * Fetch active listings from approved providers for featured sections.
 */
function getFeaturedListings(PDO $pdo, int $limit = 8): array
{
    $stmt = $pdo->prepare(
        'SELECT l.listing_id, l.listing_name, l.description, l.price, l.pricing_type,
                l.location, l.image_path, c.category_name, p.business_name
         FROM LISTING l
         INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
         INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
         INNER JOIN ACCOUNT a ON a.user_id = p.user_id
         WHERE l.listing_status = \'active\'
           AND p.registration_status = \'approved\'
           AND a.account_status = \'active\'
         ORDER BY l.created_at DESC, l.listing_id DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}
