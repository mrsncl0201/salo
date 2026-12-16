<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/app/controllers/HomeController.php';

header('Content-Type: application/json; charset=UTF-8');

$currentUser = $_SESSION['user'] ?? null;
$data = buildHomePageData($currentUser);
$unreadNotifications = 0;
if ($currentUser && !empty($currentUser['user_id'])) {
    try {
        $unreadNotifications = getUnreadNotificationCount(getDbConnection(), (int) $currentUser['user_id']);
    } catch (PDOException $e) {
        $unreadNotifications = 0;
    }
}

$listings = array_map(static function (array $listing): array {
    $listingId = (int) $listing['listing_id'];
    $categoryName = (string) $listing['category_name'];

    return [
        'listing_id' => $listingId,
        'listing_name' => $listing['listing_name'],
        'category_name' => $categoryName,
        'business_name' => $listing['business_name'],
        'location' => $listing['location'] ?: 'Location available on request',
        'price_formatted' => formatPrice($listing['price'], (string) $listing['pricing_type']),
        'image_path' => categoryImagePath($categoryName, $listing['image_path'], $listingId),
        'image_alt' => categoryImageAlt($categoryName),
    ];
}, $data['featuredListings']);

$upcomingEvents = array_map(static function (array $event) use ($data): array {
    $eventId = (int) $event['event_id'];
    $evBookings = $data['customerEventBookings'][$eventId] ?? [];
    $pendingCnt = count(array_filter(
        $evBookings,
        static fn (array $b): bool => in_array($b['booking_status'], ['pending', 'pending_changes_requested'], true)
    ));
    $confirmedCnt = count(array_filter(
        $evBookings,
        static fn (array $b): bool => $b['booking_status'] === 'confirmed'
    ));

    return [
        'event_id' => $eventId,
        'event_name' => $event['event_name'],
        'type_name' => $event['type_name'],
        'event_date_formatted' => date('M j, Y', strtotime((string) $event['event_date'])),
        'event_location' => $event['event_location'] ?: 'Location not set',
        'visibility' => $event['visibility'],
        'image_path' => eventImagePath((string) $event['type_name'], $eventId),
        'image_alt' => eventImageAlt((string) $event['type_name']),
        'pending_count' => $pendingCnt,
        'services_summary' => $evBookings
            ? count($evBookings) . ' services: ' . $pendingCnt . ' pending, ' . $confirmedCnt . ' confirmed'
            : 'No services yet',
    ];
}, $data['customerUpcomingEvents']);

$joinableEvents = array_map(static function (array $event): array {
    $eventId = (int) $event['event_id'];

    return [
        'event_id' => $eventId,
        'event_name' => $event['event_name'],
        'type_name' => $event['type_name'],
        'host_name' => $event['host_name'],
        'event_date_formatted' => date('M j, Y', strtotime((string) $event['event_date'])),
        'event_location' => $event['event_location'] ?: 'Location not set',
        'going_count' => (int) ($event['going_count'] ?? 0),
        'guest_count' => (int) ($event['guest_count'] ?? 0),
        'invite_status' => $event['invite_status'] ?? null,
        'participant_status' => $event['participant_status'] ?? null,
        'image_path' => eventImagePath((string) $event['type_name'], $eventId),
        'image_alt' => eventImageAlt((string) $event['type_name']),
    ];
}, $data['joinableEvents']);

echo json_encode([
    'ok' => true,
    'csrf_token' => csrfToken(),
    'unread_notifications' => $unreadNotifications,
    'user' => $currentUser ? [
        'user_id' => (int) $currentUser['user_id'],
        'first_name' => $currentUser['first_name'],
        'last_name' => $currentUser['last_name'],
        'email' => $currentUser['email'],
        'role' => $currentUser['role'],
        'actual_role' => getActualRole($currentUser),
        'admin_level' => $currentUser['admin_level'] ?? null,
        'can_switch_view' => canSwitchToRegularView($currentUser),
        'is_regular_view' => isViewingAsRegular($currentUser),
        'is_first_time' => !empty($currentUser['is_first_time']),
    ] : null,
    'is_logged_in_customer' => $data['isLoggedInCustomer'],
    'customer_stats' => $data['customerStats'] ? [
        'event_count' => (int) $data['customerStats']['event_count'],
        'booking_count' => (int) $data['customerStats']['booking_count'],
        'pending_count' => (int) $data['customerStats']['pending_count'],
        'confirmed_count' => (int) $data['customerStats']['confirmed_count'],
    ] : null,
    'provider_summary' => $data['providerSummary'],
    'admin_summary' => $data['adminSummary'],
    'featured_listings' => $listings,
    'upcoming_events' => $upcomingEvents,
    'joinable_events' => $joinableEvents,
], JSON_UNESCAPED_UNICODE);
