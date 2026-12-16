<?php

require_once __DIR__ . '/../models/EventModel.php';
require_once __DIR__ . '/../models/BookingModel.php';

function buildCustomerDashboardData(array $user): array
{
    $errorMessage = getFlash('error');
    $successMessage = getFlash('success');
    $stats = [
        'event_count' => 0,
        'booking_count' => 0,
        'pending_count' => 0,
        'confirmed_count' => 0,
    ];
    $upcomingEvents = [];
    $eventBookingsMap = [];
    $recentBookings = [];

    try {
        $pdo = getDbConnection();
        $userId = (int) $user['user_id'];
        $stats = getCustomerDashboardStats($pdo, $userId);
        $upcomingEvents = getCustomerUpcomingEvents($pdo, $userId, 5);
        $eventIds = array_map(
            static fn (array $event): int => (int) $event['event_id'],
            $upcomingEvents
        );
        $eventBookingsMap = getCustomerEventBookingsMap($pdo, $eventIds);
        $recentBookings = getCustomerRecentBookings($pdo, $userId, 6);
    } catch (PDOException $e) {
        error_log('Customer planning hub database error: ' . $e->getMessage());
        $errorMessage = $errorMessage ?: 'Your planning overview is temporarily unavailable.';
    }

    return [
        'errorMessage' => $errorMessage,
        'successMessage' => $successMessage,
        'stats' => $stats,
        'upcomingEvents' => $upcomingEvents,
        'eventBookingsMap' => $eventBookingsMap,
        'recentBookings' => $recentBookings,
    ];
}
