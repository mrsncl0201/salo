<?php

/**
 * Shared helpers and moderation actions for Salo admin pages.
 */

function fetchAdminDashboardTotals(PDO $pdo): array
{
    return [
        'users' => (int) $pdo->query('SELECT COUNT(*) FROM ACCOUNT')->fetchColumn(),
        'customers' => (int) $pdo->query('SELECT COUNT(*) FROM ACCOUNT WHERE role = \'customer\'')->fetchColumn(),
        'providers' => (int) $pdo->query('SELECT COUNT(*) FROM ACCOUNT WHERE role = \'provider\'')->fetchColumn(),
        'events' => (int) $pdo->query('SELECT COUNT(*) FROM `EVENT` WHERE deleted_at IS NULL')->fetchColumn(),
        'events_active' => (int) $pdo->query('SELECT COUNT(*) FROM `EVENT` WHERE deleted_at IS NULL AND event_status IN (\'planning\', \'booked\')')->fetchColumn(),
        'bookings' => (int) $pdo->query('SELECT COUNT(*) FROM BOOKING')->fetchColumn(),
        'bookings_pending' => (int) $pdo->query('SELECT COUNT(*) FROM BOOKING WHERE booking_status IN (\'pending\', \'pending_changes_requested\')')->fetchColumn(),
        'bookings_confirmed' => (int) $pdo->query('SELECT COUNT(*) FROM BOOKING WHERE booking_status = \'confirmed\'')->fetchColumn(),
        'bookings_completed' => (int) $pdo->query('SELECT COUNT(*) FROM BOOKING WHERE booking_status = \'completed\'')->fetchColumn(),
        'bookings_cancelled' => (int) $pdo->query('SELECT COUNT(*) FROM BOOKING WHERE booking_status IN (\'cancelled\', \'rejected\')')->fetchColumn(),
        'listings_total' => (int) $pdo->query('SELECT COUNT(*) FROM LISTING')->fetchColumn(),
        'listings_active' => (int) $pdo->query('SELECT COUNT(*) FROM LISTING WHERE listing_status = \'active\'')->fetchColumn(),
        'payments' => (int) $pdo->query('SELECT COUNT(*) FROM PAYMENT')->fetchColumn(),
        'payments_paid' => (int) $pdo->query('SELECT COUNT(*) FROM PAYMENT WHERE payment_status = \'paid\'')->fetchColumn(),
        'reviews' => (int) $pdo->query('SELECT COUNT(*) FROM REVIEW')->fetchColumn(),
        'avg_rating' => (float) ($pdo->query('SELECT COALESCE(AVG(rating), 0) FROM REVIEW')->fetchColumn() ?: 0),
    ];
}

function getCurrentAdminId(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT admin_id FROM ADMIN WHERE user_id = :user_id LIMIT 1');
    $stmt->execute([':user_id' => $userId]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Admin account is missing its ADMIN record.');
    }

    return (int) $row['admin_id'];
}

function handleProviderReviewPost(PDO $pdo, int $adminId, string $redirectTo): ?string
{
    $providerId = filter_var($_POST['provider_id'] ?? null, FILTER_VALIDATE_INT);
    $decision = (string) ($_POST['decision'] ?? '');
    if (!$providerId || !in_array($decision, ['approved', 'rejected'], true)) {
        return 'Choose a valid provider review action.';
    }

    $update = $pdo->prepare(
        'UPDATE PROVIDER
         SET registration_status = :status,
             approved_by_admin_id = :admin_id,
             approval_date = CASE WHEN :approved_status = \'approved\' THEN NOW() ELSE NULL END
         WHERE provider_id = :provider_id AND registration_status = \'pending\''
    );
    $update->execute([
        ':status' => $decision,
        ':admin_id' => $adminId,
        ':approved_status' => $decision,
        ':provider_id' => $providerId,
    ]);

    if ($update->rowCount() === 1) {
        $pdo->prepare(
            'INSERT INTO ADMIN_ACTIVITY_LOG (admin_id, action, target_type, target_id, details)
             VALUES (:admin_id, :action, \'PROVIDER\', :target_id, :details)'
        )->execute([
            ':admin_id' => $adminId,
            ':action' => $decision === 'approved' ? 'APPROVE_PROVIDER' : 'REJECT_PROVIDER',
            ':target_id' => $providerId,
            ':details' => 'Updated provider application #' . $providerId . ' to ' . $decision . '.',
        ]);
        setFlash('success', 'Provider application ' . $decision . '.');
        redirect($redirectTo);
    }

    return 'That provider application has already been reviewed.';
}

function handleListingReviewPost(PDO $pdo, int $adminId, string $redirectTo): ?string
{
    $listingId = filter_var($_POST['listing_id'] ?? null, FILTER_VALIDATE_INT);
    $decision = (string) ($_POST['decision'] ?? '');
    if (!$listingId || !in_array($decision, ['active', 'rejected'], true)) {
        return 'Choose a valid listing review action.';
    }

    $listingCheck = $pdo->prepare(
        'SELECT p.registration_status FROM LISTING l
         INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
         WHERE l.listing_id = :listing_id AND l.listing_status = \'pending\''
    );
    $listingCheck->execute([':listing_id' => $listingId]);
    $providerStatus = $listingCheck->fetchColumn();

    if ($providerStatus === false) {
        return 'That listing has already been reviewed.';
    }
    if ($decision === 'active' && $providerStatus !== 'approved') {
        return 'Approve the provider before activating this listing.';
    }

    $update = $pdo->prepare(
        'UPDATE LISTING
         SET listing_status = :status, moderated_by_admin_id = :admin_id,
             moderation_date = NOW()
         WHERE listing_id = :listing_id AND listing_status = \'pending\''
    );
    $update->execute([
        ':status' => $decision,
        ':admin_id' => $adminId,
        ':listing_id' => $listingId,
    ]);

    $pdo->prepare(
        'INSERT INTO ADMIN_ACTIVITY_LOG (admin_id, action, target_type, target_id, details)
         VALUES (:admin_id, :action, \'LISTING\', :target_id, :details)'
    )->execute([
        ':admin_id' => $adminId,
        ':action' => $decision === 'active' ? 'APPROVE_LISTING' : 'REJECT_LISTING',
        ':target_id' => $listingId,
        ':details' => 'Updated listing #' . $listingId . ' status to ' . $decision . '.',
    ]);

    setFlash('success', 'Service listing ' . ($decision === 'active' ? 'approved and published' : 'rejected') . '.');
    redirect($redirectTo);
}

function handleUserStatusPost(PDO $pdo, int $adminId, string $redirectTo): ?string
{
    $targetUserId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $newStatus = (string) ($_POST['status'] ?? '');
    if (!$targetUserId || !in_array($newStatus, ['active', 'suspended'], true)) {
        return 'Choose a valid user account action.';
    }

    try {
        $pdo->beginTransaction();
        $targetStmt = $pdo->prepare(
            'SELECT a.account_status, a.role, u.first_name, u.last_name, a.email
             FROM ACCOUNT a
             INNER JOIN `USER` u ON u.user_id = a.user_id
             WHERE a.user_id = :user_id
             LIMIT 1
             FOR UPDATE'
        );
        $targetStmt->execute([':user_id' => $targetUserId]);
        $targetAccount = $targetStmt->fetch();

        if (!$targetAccount || !in_array($targetAccount['role'], ['customer', 'provider'], true)) {
            $pdo->rollBack();
            return 'Only customer and provider accounts can be managed here.';
        }
        if ($targetAccount['account_status'] === $newStatus) {
            $pdo->rollBack();
            return 'That account already has this status.';
        }

        $pdo->prepare('UPDATE ACCOUNT SET account_status = :status WHERE user_id = :user_id')
            ->execute([
                ':status' => $newStatus,
                ':user_id' => $targetUserId,
            ]);

        $pdo->prepare(
            'INSERT INTO ADMIN_ACTIVITY_LOG (admin_id, action, target_type, target_id, details)
             VALUES (:admin_id, :action, \'USER\', :target_id, :details)'
        )->execute([
            ':admin_id' => $adminId,
            ':action' => $newStatus === 'active' ? 'ACTIVATE_USER' : 'DEACTIVATE_USER',
            ':target_id' => $targetUserId,
            ':details' => sprintf(
                'Changed %s account %s (%s) status to %s.',
                $targetAccount['role'],
                $targetAccount['first_name'] . ' ' . $targetAccount['last_name'],
                $targetAccount['email'],
                $newStatus
            ),
        ]);

        $pdo->commit();
        setFlash('success', 'User account ' . ($newStatus === 'active' ? 'activated.' : 'deactivated.'));
        redirect($redirectTo);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Admin user-management database error: ' . $e->getMessage());
        return 'We could not update that user account. Please try again.';
    }
}
