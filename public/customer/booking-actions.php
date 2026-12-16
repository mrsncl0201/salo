<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireRole(['customer']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken()) {
    setFlash('error', 'Your form expired. Please try again.');
    redirect('bookings.php');
}

$bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
$action = (string) ($_POST['action'] ?? '');
$returnTo = in_array($_POST['return_to'] ?? '', ['event', 'editor'], true)
    ? (string) $_POST['return_to']
    : 'bookings';

if (!$bookingId || !in_array($action, ['edit', 'cancel'], true)) {
    setFlash('error', 'Choose a valid booking action.');
    redirect('bookings.php');
}

try {
    $pdo = getDbConnection();
    $pdo->beginTransaction();
    $bookingStmt = $pdo->prepare(
        'SELECT b.booking_id, b.event_id, b.listing_id, b.booking_status,
                e.event_name, l.listing_name, p.user_id AS provider_user_id
         FROM BOOKING b
         INNER JOIN `EVENT` e ON e.event_id = b.event_id
         INNER JOIN LISTING l ON l.listing_id = b.listing_id
         INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
         WHERE b.booking_id = :booking_id AND e.customer_user_id = :user_id
         FOR UPDATE'
    );
    $bookingStmt->execute([
        ':booking_id' => $bookingId,
        ':user_id' => $user['user_id'],
    ]);
    $booking = $bookingStmt->fetch();
    if (!$booking) {
        throw new RuntimeException('That booking does not belong to your account.');
    }
    if (!in_array($booking['booking_status'], ['pending', 'pending_changes_requested', 'confirmed'], true)) {
        throw new RuntimeException('Cancelled or declined bookings cannot be edited or cancelled.');
    }

    if ($action === 'cancel') {
        $pdo->prepare(
            'UPDATE BOOKING
             SET booking_status = \'cancelled\', cancelled_at = CURRENT_TIMESTAMP
             WHERE booking_id = :booking_id'
        )->execute([':booking_id' => $bookingId]);
        createNotification(
            $pdo,
            (int) $booking['provider_user_id'],
            'Booking cancelled by customer',
            sprintf(
                '%s cancelled their booking for %s (%s).',
                trim($user['first_name'] . ' ' . $user['last_name']),
                $booking['listing_name'],
                $booking['event_name']
            ),
            'booking',
            '/provider/provider.php#provider-bookings'
        );
        $pdo->commit();
        setFlash('replace_prompt_event_id', (string) $booking['event_id']);
        setFlash('success', 'Your booking was cancelled.');
        redirect(match ($returnTo) {
            'event' => 'event-detail.php?id=' . (int) $booking['event_id'],
            'editor' => 'events.php?edit_id=' . (int) $booking['event_id'] . '#event-services',
            default => 'bookings.php',
        });
    }

    $eventId = filter_var($_POST['event_id'] ?? null, FILTER_VALIDATE_INT);
    $noteValue = $_POST['booking_notes'] ?? '';
    $rawStartTime = trim((string) ($_POST['start_time'] ?? ''));
    $rawEndTime = trim((string) ($_POST['end_time'] ?? ''));
    if (!is_string($noteValue)) {
        throw new RuntimeException('Enter a valid note for the provider.');
    }
    $note = trim($noteValue);
    if (!$eventId || strlen($note) > 5000) {
        throw new RuntimeException('Choose an event and keep the note within 5,000 characters.');
    }
    $startTime = null;
    if ($rawStartTime !== '') {
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $rawStartTime)) {
            throw new RuntimeException('Enter a valid start time.');
        }
        $startTime = substr($rawStartTime, 0, 5) . ':00';
    }
    $endTime = null;
    if ($rawEndTime !== '') {
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $rawEndTime)) {
            throw new RuntimeException('Enter a valid end time.');
        }
        $endTime = substr($rawEndTime, 0, 5) . ':00';
    }
    if ($startTime !== null && $endTime !== null && $endTime <= $startTime) {
        throw new RuntimeException('End time must be after start time.');
    }
    $updateTimeColumns = array_key_exists('start_time', $_POST) || array_key_exists('end_time', $_POST);
    $eventStmt = $pdo->prepare(
        'SELECT event_id, event_name, event_date, event_status
         FROM `EVENT`
         WHERE event_id = :event_id AND customer_user_id = :user_id
         FOR UPDATE'
    );
    $eventStmt->execute([
        ':event_id' => $eventId,
        ':user_id' => $user['user_id'],
    ]);
    $event = $eventStmt->fetch();
    if (!$event || !in_array($event['event_status'], ['planning', 'booked'], true) || $event['event_date'] < date('Y-m-d')) {
        throw new RuntimeException('That event is not available for service bookings.');
    }
    $duplicateStmt = $pdo->prepare(
        'SELECT booking_id FROM BOOKING
         WHERE event_id = :event_id AND listing_id = :listing_id
           AND booking_id <> :booking_id
           AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')
         LIMIT 1'
    );
    $duplicateStmt->execute([
        ':event_id' => $eventId,
        ':listing_id' => $booking['listing_id'],
        ':booking_id' => $bookingId,
    ]);
    if ($duplicateStmt->fetchColumn()) {
        throw new RuntimeException('This service is already requested for that event.');
    }

    $nextStatus = $booking['booking_status'] === 'confirmed'
        ? 'pending_changes_requested'
        : $booking['booking_status'];
    if ($nextStatus === 'pending') {
        $nextStatus = 'pending';
    }
    if ($updateTimeColumns) {
        $pdo->prepare(
            'UPDATE BOOKING
             SET event_id = :event_id, booking_date = :booking_date,
                 start_time = :start_time, end_time = :end_time,
                 booking_notes = :booking_notes, booking_status = :booking_status
             WHERE booking_id = :booking_id'
        )->execute([
            ':event_id' => $eventId,
            ':booking_date' => $event['event_date'],
            ':start_time' => $startTime,
            ':end_time' => $endTime,
            ':booking_notes' => $note !== '' ? $note : null,
            ':booking_status' => $nextStatus,
            ':booking_id' => $bookingId,
        ]);
    } else {
        $pdo->prepare(
            'UPDATE BOOKING
             SET event_id = :event_id, booking_date = :booking_date,
                 booking_notes = :booking_notes, booking_status = :booking_status
             WHERE booking_id = :booking_id'
        )->execute([
            ':event_id' => $eventId,
            ':booking_date' => $event['event_date'],
            ':booking_notes' => $note !== '' ? $note : null,
            ':booking_status' => $nextStatus,
            ':booking_id' => $bookingId,
        ]);
    }
    createNotification(
        $pdo,
        (int) $booking['provider_user_id'],
        'Booking updated by customer',
        sprintf(
            '%s updated booking details for %s (%s).',
            trim($user['first_name'] . ' ' . $user['last_name']),
            $booking['listing_name'],
            $event['event_name']
        ),
        'booking',
        '/provider/provider.php#provider-bookings'
    );
    $pdo->commit();
    setFlash('success', $nextStatus === 'pending_changes_requested'
        ? 'Your changes were sent to the provider for re-approval.'
        : 'Your booking was updated.');
    redirect(match ($returnTo) {
        'event' => 'event-detail.php?id=' . (int) $eventId,
        'editor' => 'events.php?edit_id=' . (int) $eventId . '#event-services',
        default => 'bookings.php',
    });
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    setFlash('error', $e->getMessage());
    $failedEventId = is_array($booking ?? null)
        ? (int) $booking['event_id']
        : (int) ($_POST['event_id'] ?? 0);
    redirect(match ($returnTo) {
        'event' => 'event-detail.php?id=' . $failedEventId,
        'editor' => 'events.php?edit_id=' . $failedEventId . '#event-services',
        default => 'bookings.php',
    });
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Customer booking action database error: ' . $e->getMessage());
    setFlash('error', 'We could not update this booking. Please try again.');
    $failedEventId = is_array($booking ?? null) ? (int) $booking['event_id'] : 0;
    redirect($returnTo === 'editor' && $failedEventId
        ? 'events.php?edit_id=' . $failedEventId . '#event-services'
        : 'bookings.php');
}
