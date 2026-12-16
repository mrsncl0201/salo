<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireRole(['customer']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken()) {
    setFlash('error', 'Your form expired. Please try again.');
    redirect('events.php');
}

$eventId = filter_var($_POST['event_id'] ?? null, FILTER_VALIDATE_INT);
$action = (string) ($_POST['action'] ?? '');
$allowedActions = ['update', 'archive', 'delete', 'add_invites', 'revoke_invite', 'approve_participant', 'decline_participant'];
if (!$eventId || !in_array($action, $allowedActions, true)) {
    setFlash('error', 'Choose a valid event action.');
    redirect('events.php');
}

try {
    $pdo = getDbConnection();
    $pdo->beginTransaction();
    $lock = $pdo->prepare(
        'SELECT event_id, event_name, event_status, guest_count FROM `EVENT`
         WHERE event_id = :event_id AND customer_user_id = :user_id AND deleted_at IS NULL
         FOR UPDATE'
    );
    $lock->execute([':event_id' => $eventId, ':user_id' => $user['user_id']]);
    $event = $lock->fetch();
    if (!$event) {
        throw new RuntimeException('That event does not belong to your account.');
    }

    if ($action === 'archive' || $action === 'delete') {
        $pdo->prepare(
            'UPDATE BOOKING
             SET booking_status = \'cancelled\', cancelled_at = CURRENT_TIMESTAMP
             WHERE event_id = :event_id
               AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')'
        )->execute([':event_id' => $eventId]);
        $pdo->prepare(
            'UPDATE `EVENT`
             SET event_status = \'cancelled\', deleted_at = CURRENT_TIMESTAMP
             WHERE event_id = :event_id'
        )->execute([':event_id' => $eventId]);
        $pdo->commit();
        setFlash('success', 'The event was deleted.');
        redirect('events.php');
    }

    if (!in_array($event['event_status'], ['planning', 'booked'], true)) {
        throw new RuntimeException('Only active events can be edited.');
    }

    if ($action === 'add_invites') {
        $rawEmails = (string) ($_POST['invite_emails'] ?? '');
        $parts = array_filter(array_map('trim', explode(',', $rawEmails)), static fn (string $v): bool => $v !== '');
        if (!$parts) {
            throw new RuntimeException('Enter at least one email address to invite.');
        }

        $added = 0;
        $skipped = [];
        $userLookup = $pdo->prepare('SELECT user_id FROM ACCOUNT WHERE LOWER(email) = :email LIMIT 1');
        $existingInvite = $pdo->prepare(
            'SELECT id, status FROM event_invites WHERE event_id = :event_id AND LOWER(invited_email) = :email LIMIT 1'
        );
        $insertInvite = $pdo->prepare(
            'INSERT INTO event_invites (event_id, invited_user_id, invited_email, token, status)
             VALUES (:event_id, :invited_user_id, :invited_email, :token, \'pending\')'
        );
        $reinvite = $pdo->prepare(
            'UPDATE event_invites
             SET invited_user_id = :invited_user_id, token = :token, status = \'pending\', responded_at = NULL
             WHERE id = :id'
        );

        foreach ($parts as $rawEmail) {
            $email = strtolower($rawEmail);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
                $skipped[] = $rawEmail;
                continue;
            }
            if ($email === strtolower((string) ($user['email'] ?? ''))) {
                $skipped[] = $rawEmail;
                continue;
            }
            $userLookup->execute([':email' => $email]);
            $invitedUserId = $userLookup->fetchColumn();
            $invitedUserId = $invitedUserId ? (int) $invitedUserId : null;

            $existingInvite->execute([':event_id' => $eventId, ':email' => $email]);
            $existing = $existingInvite->fetch();
            $token = bin2hex(random_bytes(32));

            if ($existing) {
                if (in_array($existing['status'], ['accepted', 'pending'], true)) {
                    continue;
                }
                $reinvite->execute([
                    ':invited_user_id' => $invitedUserId,
                    ':token' => $token,
                    ':id' => $existing['id'],
                ]);
                $added++;
            } else {
                $insertInvite->execute([
                    ':event_id' => $eventId,
                    ':invited_user_id' => $invitedUserId,
                    ':invited_email' => $email,
                    ':token' => $token,
                ]);
                $added++;
            }

            if ($invitedUserId) {
                createNotification(
                    $pdo,
                    $invitedUserId,
                    'Event invitation',
                    sprintf(
                        '%s invited you to %s.',
                        trim($user['first_name'] . ' ' . $user['last_name']),
                        $event['event_name']
                    ),
                    'invitation',
                    '/customer/event-detail.php?id=' . (int) $eventId . '&invite=' . rawurlencode($token)
                );
            }
        }

        $pdo->commit();
        if ($added > 0) {
            setFlash('success', sprintf('Created %d invite link%s. Copy and share each link with your guest.', $added, $added === 1 ? '' : 's'));
        }
        if ($skipped) {
            setFlash('warning', 'Skipped invalid or self email(s): ' . implode(', ', $skipped));
        }
        redirect('events.php?edit_id=' . (int) $eventId . '#event-guests');
    }

    if ($action === 'revoke_invite') {
        $inviteId = filter_var($_POST['invite_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$inviteId) {
            throw new RuntimeException('Select a valid invitation to revoke.');
        }
        $invStmt = $pdo->prepare(
            'SELECT id, invited_user_id FROM event_invites WHERE id = :id AND event_id = :event_id LIMIT 1'
        );
        $invStmt->execute([':id' => $inviteId, ':event_id' => $eventId]);
        $inv = $invStmt->fetch();
        if (!$inv) {
            throw new RuntimeException('Invitation not found.');
        }
        $pdo->prepare(
            'UPDATE event_invites SET status = \'revoked\', responded_at = CURRENT_TIMESTAMP WHERE id = :id'
        )->execute([':id' => $inviteId]);
        if (!empty($inv['invited_user_id'])) {
            $pdo->prepare(
                'UPDATE event_participants SET status = \'removed\' WHERE event_id = :event_id AND user_id = :user_id'
            )->execute([':event_id' => $eventId, ':user_id' => $inv['invited_user_id']]);
            createNotification(
                $pdo,
                (int) $inv['invited_user_id'],
                'Invitation revoked',
                sprintf('Your invitation to %s was revoked by the organizer.', $event['event_name']),
                'invitation',
                '/customer/browse-events.php'
            );
        }
        $pdo->commit();
        setFlash('success', 'Invitation revoked.');
        redirect('events.php?edit_id=' . (int) $eventId . '#event-guests');
    }

    if ($action === 'approve_participant' || $action === 'decline_participant') {
        $participantId = filter_var($_POST['participant_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$participantId) {
            throw new RuntimeException('Select a valid guest request.');
        }
        $partStmt = $pdo->prepare(
            'SELECT id, status FROM event_participants WHERE id = :id AND event_id = :event_id LIMIT 1 FOR UPDATE'
        );
        $partStmt->execute([':id' => $participantId, ':event_id' => $eventId]);
        $part = $partStmt->fetch();
        if (!$part) {
            throw new RuntimeException('Guest request not found.');
        }
        if ($action === 'approve_participant') {
            if ($part['status'] !== 'going' && getEventGoingCount($pdo, $eventId) >= (int) $event['guest_count']) {
                throw new RuntimeException('Guest capacity has been reached for this event.');
            }
            $pdo->prepare(
                'UPDATE event_participants SET status = \'going\' WHERE id = :id'
            )->execute([':id' => $participantId]);
            $pdo->commit();
            setFlash('success', 'Guest approved.');
        } else {
            $pdo->prepare(
                'UPDATE event_participants SET status = \'declined\' WHERE id = :id'
            )->execute([':id' => $participantId]);
            $pdo->commit();
            setFlash('success', 'Guest request declined.');
        }
        redirect('events.php?edit_id=' . (int) $eventId . '#event-guests');
    }

    $nameValue = $_POST['event_name'] ?? null;
    $dateValue = $_POST['event_date'] ?? null;
    $locationValue = $_POST['event_location'] ?? '';
    $descriptionValue = $_POST['event_description'] ?? '';
    $visibility = (string) ($_POST['visibility'] ?? 'private');
    $requiresApproval = $visibility === 'open' && !empty($_POST['requires_approval']) ? 1 : 0;
    if (!in_array($visibility, ['private', 'open'], true)) {
        $visibility = 'private';
    }
    if (
        !is_string($nameValue) || !is_string($dateValue)
        || !is_string($locationValue) || !is_string($descriptionValue)
    ) {
        throw new RuntimeException('Enter valid event details.');
    }
    $name = trim($nameValue);
    $typeId = filter_var($_POST['event_type_id'] ?? null, FILTER_VALIDATE_INT);
    $date = trim($dateValue);
    $guests = filter_var($_POST['guest_count'] ?? null, FILTER_VALIDATE_INT);
    $location = trim($locationValue);
    $description = trim($descriptionValue);
    $parsedDate = DateTime::createFromFormat('!Y-m-d', $date);
    if (
        $name === '' || strlen($name) > 150 || !$typeId || !$parsedDate
        || $parsedDate->format('Y-m-d') !== $date || $date < date('Y-m-d')
        || $guests === false || $guests < 1 || $guests > 10000
        || strlen($location) > 255 || strlen($description) > 10000
    ) {
        throw new RuntimeException('Enter a valid event name, type, future date, guest count, and details.');
    }
    $typeCheck = $pdo->prepare('SELECT 1 FROM EVENT_TYPE WHERE event_type_id = :type_id');
    $typeCheck->execute([':type_id' => $typeId]);
    if (!$typeCheck->fetchColumn()) {
        throw new RuntimeException('Choose a valid event type.');
    }
    $pdo->prepare(
        'UPDATE `EVENT`
         SET event_type_id = :type_id, event_name = :name, event_date = :event_date,
             event_location = :location, guest_count = :guest_count,
             event_description = :description,
             visibility = :visibility, requires_approval = :requires_approval
         WHERE event_id = :event_id'
    )->execute([
        ':type_id' => $typeId,
        ':name' => $name,
        ':event_date' => $date,
        ':location' => $location !== '' ? $location : null,
        ':guest_count' => $guests,
        ':description' => $description !== '' ? $description : null,
        ':visibility' => $visibility,
        ':requires_approval' => $requiresApproval,
        ':event_id' => $eventId,
    ]);
    $pdo->prepare(
        'UPDATE BOOKING SET booking_date = :event_date
         WHERE event_id = :event_id
           AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')'
    )->execute([':event_date' => $date, ':event_id' => $eventId]);

    $postedServices = $_POST['services'] ?? [];
    $addedServiceCount = 0;
    if (is_array($postedServices) && $postedServices) {
        $seenIds = [];
        $_SESSION['service_selection'][(string) $eventId] ??= [];
        foreach ($postedServices as $serviceEntry) {
            if (!is_array($serviceEntry)) {
                continue;
            }
            $serviceId = filter_var($serviceEntry['listing_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$serviceId || in_array($serviceId, $seenIds, true)) {
                throw new RuntimeException('Remove duplicate or invalid services and try again.');
            }
            $note = trim((string) ($serviceEntry['booking_notes'] ?? ''));
            if (strlen($note) > 5000) {
                throw new RuntimeException('Service notes must be 5,000 characters or fewer.');
            }
            $seenIds[] = (int) $serviceId;

            $alreadyBooked = $pdo->prepare(
                'SELECT booking_id FROM BOOKING
                 WHERE event_id = :event_id
                   AND listing_id = :listing_id
                   AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')
                 LIMIT 1'
            );
            $alreadyBooked->execute([':event_id' => $eventId, ':listing_id' => $serviceId]);
            if ($alreadyBooked->fetchColumn()) {
                continue;
            }

            $serviceStmt = $pdo->prepare(
                'SELECT l.listing_id
                 FROM LISTING l
                 INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
                 INNER JOIN ACCOUNT a ON a.user_id = p.user_id
                 WHERE l.listing_id = :listing_id
                   AND l.listing_status = \'active\'
                   AND p.registration_status = \'approved\'
                   AND a.account_status = \'active\'
                 LIMIT 1'
            );
            $serviceStmt->execute([':listing_id' => $serviceId]);
            if (!$serviceStmt->fetchColumn()) {
                throw new RuntimeException('A selected service is no longer available.');
            }

            $_SESSION['service_selection'][(string) $eventId][(int) $serviceId] = [
                'notes' => $note,
            ];
            $addedServiceCount++;
        }
    }

    $pdo->commit();
    setFlash(
        'success',
        $addedServiceCount > 0
            ? sprintf(
                'Your event was updated and %d draft service%s saved. Complete booking details to send requests.',
                $addedServiceCount,
                $addedServiceCount === 1 ? '' : 's'
            )
            : 'Your event was updated.'
    );
    redirect('events.php?edit_id=' . (int) $eventId . ($addedServiceCount > 0 ? '#event-services' : '#event-details'));
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    setFlash('error', $e->getMessage());
    $editRedirectActions = ['update', 'add_invites', 'revoke_invite', 'approve_participant', 'decline_participant'];
    redirect(in_array($action, $editRedirectActions, true) ? 'events.php?edit_id=' . (int) $eventId : 'events.php');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Customer event action database error: ' . $e->getMessage());
    setFlash('error', 'We could not update this event. Please try again.');
    redirect('events.php');
}
