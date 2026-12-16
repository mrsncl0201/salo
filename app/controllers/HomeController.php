<?php

require_once __DIR__ . '/../models/ListingModel.php';
require_once __DIR__ . '/../models/EventModel.php';

function buildHomePageData(?array $currentUser): array
{
    $role = (string) ($currentUser['role'] ?? '');
    $isLoggedInCustomer = $currentUser && $role === 'customer';
    $isLoggedInProvider = $currentUser && $role === 'provider';
    $isLoggedInAdmin = $currentUser && $role === 'admin';
    $featuredListings = [];
    $customerUpcomingEvents = [];
    $customerEventBookings = [];
    $customerStats = null;
    $joinableEvents = [];
    $providerSummary = null;
    $adminSummary = null;

    try {
        $pdo = getDbConnection();
        if (!$isLoggedInProvider && !$isLoggedInAdmin) {
            $featuredListings = getFeaturedListings($pdo, 8);
        }

        if ($isLoggedInCustomer) {
            $uid = (int) $currentUser['user_id'];
            $uEmail = strtolower(trim((string) ($currentUser['email'] ?? '')));

            $customerStats = getCustomerDashboardStats($pdo, $uid);
            $customerUpcomingEvents = getCustomerUpcomingEvents($pdo, $uid, 3);
            $eventIds = array_map(
                static fn (array $event): int => (int) $event['event_id'],
                $customerUpcomingEvents
            );
            $customerEventBookings = getCustomerEventBookingsMap($pdo, $eventIds);
            $joinableEvents = getJoinableEvents($pdo, $uid, $uEmail, 6);
        } elseif ($isLoggedInProvider) {
            $uid = (int) $currentUser['user_id'];
            $provStmt = $pdo->prepare(
                'SELECT provider_id, business_name, registration_status
                 FROM PROVIDER WHERE user_id = :user_id LIMIT 1'
            );
            $provStmt->execute([':user_id' => $uid]);
            $prov = $provStmt->fetch();
            if ($prov) {
                $pid = (int) $prov['provider_id'];
                $listStmt = $pdo->prepare(
                    'SELECT
                        COALESCE(SUM(CASE WHEN listing_status = \'pending\' THEN 1 ELSE 0 END), 0) AS pending_listings,
                        COALESCE(SUM(CASE WHEN listing_status = \'active\' THEN 1 ELSE 0 END), 0) AS active_listings,
                        COALESCE(SUM(CASE WHEN listing_status = \'rejected\' THEN 1 ELSE 0 END), 0) AS rejected_listings
                     FROM LISTING WHERE provider_id = :pid'
                );
                $listStmt->execute([':pid' => $pid]);
                $lCounts = $listStmt->fetch() ?: [];

                $bookStmt = $pdo->prepare(
                    'SELECT
                        COALESCE(SUM(CASE WHEN b.booking_status IN (\'pending\', \'pending_changes_requested\') THEN 1 ELSE 0 END), 0) AS pending_bookings,
                        COALESCE(SUM(CASE WHEN b.booking_status = \'confirmed\' THEN 1 ELSE 0 END), 0) AS confirmed_bookings
                     FROM BOOKING b
                     INNER JOIN LISTING l ON l.listing_id = b.listing_id
                     WHERE l.provider_id = :pid'
                );
                $bookStmt->execute([':pid' => $pid]);
                $bCounts = $bookStmt->fetch() ?: [];

                $providerSummary = [
                    'business_name' => (string) $prov['business_name'],
                    'registration_status' => (string) $prov['registration_status'],
                    'pending_listings' => (int) ($lCounts['pending_listings'] ?? 0),
                    'active_listings' => (int) ($lCounts['active_listings'] ?? 0),
                    'rejected_listings' => (int) ($lCounts['rejected_listings'] ?? 0),
                    'pending_bookings' => (int) ($bCounts['pending_bookings'] ?? 0),
                    'confirmed_bookings' => (int) ($bCounts['confirmed_bookings'] ?? 0),
                ];
            }
        } elseif ($isLoggedInAdmin) {
            $adminSummary = [
                'pending_providers' => (int) $pdo->query('SELECT COUNT(*) FROM PROVIDER WHERE registration_status = \'pending\'')->fetchColumn(),
                'pending_listings' => (int) $pdo->query('SELECT COUNT(*) FROM LISTING WHERE listing_status = \'pending\'')->fetchColumn(),
                'user_count' => (int) $pdo->query('SELECT COUNT(*) FROM ACCOUNT')->fetchColumn(),
                'event_count' => (int) $pdo->query('SELECT COUNT(*) FROM `EVENT` WHERE deleted_at IS NULL')->fetchColumn(),
                'booking_count' => (int) $pdo->query('SELECT COUNT(*) FROM BOOKING')->fetchColumn(),
                'payment_count' => (int) $pdo->query('SELECT COUNT(*) FROM PAYMENT')->fetchColumn(),
                'review_count' => (int) $pdo->query('SELECT COUNT(*) FROM REVIEW')->fetchColumn(),
            ];
        }
    } catch (PDOException $e) {
        error_log('Homepage database error: ' . $e->getMessage());
    }

    return [
        'isLoggedInCustomer' => $isLoggedInCustomer,
        'featuredListings' => $featuredListings,
        'customerStats' => $customerStats,
        'customerUpcomingEvents' => $customerUpcomingEvents,
        'customerEventBookings' => $customerEventBookings,
        'joinableEvents' => $joinableEvents,
        'providerSummary' => $providerSummary,
        'adminSummary' => $adminSummary,
    ];
}
