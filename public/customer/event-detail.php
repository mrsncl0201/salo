<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = $_SESSION['user'] ?? null;
$eventId = filter_var($_POST['event_id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
$inviteToken = trim((string) ($_POST['invite_token'] ?? $_GET['invite'] ?? ''));
$errorMessage = getFlash('error');
$successMessage = getFlash('success');
$warningMessage = getFlash('warning');
$replacePromptEventId = getFlash('replace_prompt_event_id');
$celebration = getFlash('celebration');
$event = null;
$isOwner = false;
$participantCount = 0;
$userParticipant = null;
$userInvite = null;
$tokenInvite = null;
$bookings = [];
$activeBookingCount = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = requireRole(['customer']);
    $postAction = (string) ($_POST['action'] ?? 'join_open');
    $redirectUrl = 'event-detail.php?id=' . (int) $eventId . ($inviteToken !== '' ? '&invite=' . rawurlencode($inviteToken) : '');

    if (!verifyCsrfToken()) {
        setFlash('error', 'Your form expired. Please try again.');
        redirect($redirectUrl);
    }

    if (!$eventId) {
        http_response_code(404);
        redirect('browse-events.php');
    }

    $pdo = getDbConnection();
    try {
        $pdo->beginTransaction();
        $lockEvent = $pdo->prepare(
            'SELECT event_id, customer_user_id, event_name, event_date, event_status, guest_count,
                    visibility, requires_approval
             FROM `EVENT` WHERE event_id = :event_id AND deleted_at IS NULL FOR UPDATE'
        );
        $lockEvent->execute([':event_id' => $eventId]);
        $lockedEvent = $lockEvent->fetch();

        if (
            !$lockedEvent
            || (int) $lockedEvent['customer_user_id'] === (int) $user['user_id']
            || !in_array($lockedEvent['event_status'], ['planning', 'booked'], true)
            || $lockedEvent['event_date'] < date('Y-m-d')
        ) {
            $pdo->rollBack();
            setFlash('error', 'This event is no longer accepting guests.');
            redirect('browse-events.php');
        }

        if ($postAction === 'accept_invite' || $postAction === 'decline_invite') {
            $invite = null;
            if ($inviteToken !== '') {
                $invite = findInviteByToken($pdo, $inviteToken, (int) $eventId);
            }
            if (!$invite) {
                $invStmt = $pdo->prepare(
                    'SELECT id, event_id, invited_user_id, invited_email, token, status, created_at, responded_at
                     FROM event_invites
                     WHERE event_id = :event_id
                       AND (invited_user_id = :user_id OR LOWER(invited_email) = :email)
                     LIMIT 1 FOR UPDATE'
                );
                $invStmt->execute([
                    ':event_id' => $eventId,
                    ':user_id' => $user['user_id'],
                    ':email' => strtolower(trim((string) ($user['email'] ?? ''))),
                ]);
                $invite = $invStmt->fetch() ?: null;
            }

            if (!$invite || $invite['status'] === 'revoked') {
                $pdo->rollBack();
                setFlash('error', 'This invitation is invalid or has been revoked.');
                redirect('browse-events.php');
            }

            if (!inviteMatchesUser($invite, $user)) {
                $pdo->rollBack();
                setFlash('error', 'This invitation was sent to a different email address.');
                redirect('browse-events.php');
            }

            if ($postAction === 'accept_invite') {
                $result = acceptInviteForUser($pdo, $invite, (int) $user['user_id'], (string) ($user['email'] ?? ''));
                if (!$result['ok']) {
                    $pdo->rollBack();
                    setFlash('error', $result['message']);
                    redirect($redirectUrl);
                }
                createNotification(
                    $pdo,
                    (int) $lockedEvent['customer_user_id'],
                    'Invitation accepted',
                    sprintf(
                        '%s accepted your invitation to %s.',
                        trim($user['first_name'] . ' ' . $user['last_name']),
                        $lockedEvent['event_name']
                    ),
                    'invitation',
                    '/customer/events.php?edit_id=' . (int) $eventId . '#event-guests'
                );
                $pdo->commit();
                setFlash('success', $result['message']);
                setFlash('celebration', 'event-joined');
                redirect('event-detail.php?id=' . (int) $eventId);
            }

            $pdo->prepare(
                'UPDATE event_invites
                 SET status = \'declined\', invited_user_id = :user_id, responded_at = CURRENT_TIMESTAMP
                 WHERE id = :id'
            )->execute([
                ':user_id' => $user['user_id'],
                ':id' => $invite['id'],
            ]);
            $pdo->prepare(
                'UPDATE event_participants
                 SET status = \'declined\'
                 WHERE event_id = :event_id AND user_id = :user_id'
            )->execute([
                ':event_id' => $eventId,
                ':user_id' => $user['user_id'],
            ]);
            createNotification(
                $pdo,
                (int) $lockedEvent['customer_user_id'],
                'Invitation declined',
                sprintf(
                    '%s declined your invitation to %s.',
                    trim($user['first_name'] . ' ' . $user['last_name']),
                    $lockedEvent['event_name']
                ),
                'invitation',
                '/customer/events.php?edit_id=' . (int) $eventId . '#event-guests'
            );
            $pdo->commit();
            setFlash('success', 'You declined the invitation.');
            redirect('browse-events.php');
        }

        // Open event join flow
        if ($lockedEvent['visibility'] !== 'open') {
            $pdo->rollBack();
            setFlash('error', 'This event is invitation only.');
            redirect('browse-events.php');
        }

        $existingPart = $pdo->prepare(
            'SELECT id, status FROM event_participants
             WHERE event_id = :event_id AND user_id = :user_id
             LIMIT 1 FOR UPDATE'
        );
        $existingPart->execute([
            ':event_id' => $eventId,
            ':user_id' => $user['user_id'],
        ]);
        $participant = $existingPart->fetch();

        if ($participant && in_array($participant['status'], ['going', 'pending_approval'], true)) {
            $pdo->rollBack();
            setFlash('error', $participant['status'] === 'going'
                ? 'You have already joined this event.'
                : 'Your request to join is already pending approval.');
            redirect('event-detail.php?id=' . (int) $eventId);
        }

        $goingCount = getEventGoingCount($pdo, (int) $eventId);
        if ($goingCount >= (int) $lockedEvent['guest_count']) {
            $pdo->rollBack();
            setFlash('error', 'This event has reached its guest capacity.');
            redirect('event-detail.php?id=' . (int) $eventId);
        }

        $newStatus = !empty($lockedEvent['requires_approval']) ? 'pending_approval' : 'going';
        if ($participant) {
            $pdo->prepare(
                'UPDATE event_participants
                 SET status = :status, joined_at = CURRENT_TIMESTAMP
                 WHERE id = :id'
            )->execute([
                ':status' => $newStatus,
                ':id' => $participant['id'],
            ]);
        } else {
            $pdo->prepare(
                'INSERT INTO event_participants (event_id, user_id, status)
                 VALUES (:event_id, :user_id, :status)'
            )->execute([
                ':event_id' => $eventId,
                ':user_id' => $user['user_id'],
                ':status' => $newStatus,
            ]);
        }

        $pdo->commit();
        if ($newStatus === 'pending_approval') {
            setFlash('success', 'Your request to join has been sent to the host for approval.');
        } else {
            setFlash('success', 'You have joined this event.');
            setFlash('celebration', 'event-joined');
        }
        redirect('event-detail.php?id=' . (int) $eventId);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Event participation database error: ' . $e->getMessage());
        setFlash('error', 'We could not process your request right now. Please try again.');
        redirect($redirectUrl);
    }
}

$isNotFound = false;
try {
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT e.event_id, e.customer_user_id, e.event_name, e.event_description,
                e.event_date, e.event_location, e.guest_count, e.event_status,
                e.visibility, e.requires_approval,
                et.type_name, u.first_name, u.last_name
         FROM `EVENT` e
         INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
         INNER JOIN `USER` u ON u.user_id = e.customer_user_id
         WHERE e.event_id = :event_id AND e.deleted_at IS NULL LIMIT 1'
    );
    $stmt->execute([':event_id' => $eventId ?: 0]);
    $candidate = $stmt->fetch() ?: null;

    if ($candidate) {
        $isOwner = $user && $user['role'] === 'customer'
            && (int) $candidate['customer_user_id'] === (int) $user['user_id'];

        if ($inviteToken !== '') {
            $foundToken = findInviteByToken($pdo, $inviteToken, (int) $candidate['event_id']);
            if ($foundToken && $foundToken['status'] !== 'revoked') {
                if ($user && $user['role'] === 'customer' && !inviteMatchesUser($foundToken, $user)) {
                    $errorMessage = $errorMessage ?: 'This invitation was sent to a different email address.';
                } else {
                    $tokenInvite = $foundToken;
                }
            }
        }

        if ($user && $user['role'] === 'customer') {
            $partStmt = $pdo->prepare(
                'SELECT id, status FROM event_participants
                 WHERE event_id = :event_id AND user_id = :user_id LIMIT 1'
            );
            $partStmt->execute([':event_id' => $candidate['event_id'], ':user_id' => $user['user_id']]);
            $userParticipant = $partStmt->fetch() ?: null;

            $invStmt = $pdo->prepare(
                'SELECT id, event_id, invited_user_id, invited_email, token, status
                 FROM event_invites
                 WHERE event_id = :event_id
                   AND status IN (\'pending\', \'accepted\')
                   AND (invited_user_id = :user_id OR LOWER(invited_email) = :email)
                 LIMIT 1'
            );
            $invStmt->execute([
                ':event_id' => $candidate['event_id'],
                ':user_id' => $user['user_id'],
                ':email' => strtolower(trim((string) ($user['email'] ?? ''))),
            ]);
            $userInvite = $invStmt->fetch() ?: null;
        }

        $hasInviteAccess = $tokenInvite !== null || $userInvite !== null
            || ($userParticipant && in_array($userParticipant['status'], ['going', 'pending_approval'], true));

        $isOpenAndActive = $candidate['visibility'] === 'open'
            && in_array($candidate['event_status'], ['planning', 'booked'], true)
            && $candidate['event_date'] >= date('Y-m-d');

        if ($isOwner || $isOpenAndActive || ($hasInviteAccess && $candidate['event_status'] !== 'cancelled')) {
            $event = $candidate;
        }
    }

    if (!$event) {
        $isNotFound = true;
        http_response_code(404);
    } else {
        $participantCount = getEventGoingCount($pdo, (int) $event['event_id']);

        if ($isOwner) {
            $bookingStmt = $pdo->prepare(
                'SELECT b.booking_id, b.booking_date, b.start_time, b.end_time,
                        b.agreed_price, b.booking_status, b.booking_notes,
                        l.listing_name, l.pricing_type, p.business_name,
                        COALESCE(SUM(CASE WHEN pay.payment_status = \'paid\' THEN pay.amount ELSE 0 END), 0) AS paid_amount,
                        GROUP_CONCAT(DISTINCT pay.payment_status ORDER BY pay.payment_status SEPARATOR \', \') AS payment_statuses
                 FROM BOOKING b
                 INNER JOIN LISTING l ON l.listing_id = b.listing_id
                 INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
                 LEFT JOIN PAYMENT pay ON pay.booking_id = b.booking_id
                 WHERE b.event_id = :event_id
                 GROUP BY b.booking_id, b.booking_date, b.start_time, b.end_time,
                          b.agreed_price, b.booking_status, b.booking_notes,
                          l.listing_name, l.pricing_type, p.business_name
                 ORDER BY b.created_at DESC'
            );
            $bookingStmt->execute([':event_id' => $event['event_id']]);
            $bookings = $bookingStmt->fetchAll();

            $activeCountStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM BOOKING
                 WHERE event_id = :event_id
                   AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')'
            );
            $activeCountStmt->execute([':event_id' => $event['event_id']]);
            $activeBookingCount = (int) $activeCountStmt->fetchColumn();
        }
    }
} catch (PDOException $e) {
    error_log('Event details database error: ' . $e->getMessage());
    $event = null;
    $isNotFound = true;
    http_response_code(404);
}

$activeInvite = $tokenInvite ?? $userInvite;
$isFull = $event && $participantCount >= (int) $event['guest_count'];
$canRespondInvite = $event && !$isOwner && $activeInvite && $activeInvite['status'] === 'pending'
    && in_array($event['event_status'], ['planning', 'booked'], true)
    && $event['event_date'] >= date('Y-m-d');
$canJoinOpen = $event && !$isOwner && $event['visibility'] === 'open'
    && (!$userParticipant || !in_array($userParticipant['status'], ['going', 'pending_approval'], true))
    && in_array($event['event_status'], ['planning', 'booked'], true)
    && $event['event_date'] >= date('Y-m-d');
$pageTitle = APP_NAME . ' | ' . ($isNotFound ? 'Page Not Found' : $event['event_name']);
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>
    <main class="dashboard-page"<?= $celebration === 'event-joined' ? ' data-celebration="event-joined"' : '' ?>>
        <div class="container page-stack">
            <?php if ($isNotFound): ?>
                <?php renderBreadcrumbs([['label' => 'Browse Events', 'href' => 'browse-events.php'], ['label' => 'Not found']]); ?>
                <section class="panel empty-state-block">
                    <h2>404 — Event not found</h2>
                    <p>The event you are looking for does not exist or is not accessible.</p>
                    <a class="btn btn-outline" href="browse-events.php">Browse Events</a>
                </section>
            <?php else: ?>
                <?php renderBreadcrumbs([['label' => 'Browse Events', 'href' => 'browse-events.php'], ['label' => $event['event_name']]]); ?>
                <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
                <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>
                <?php if ($warningMessage): ?><div class="flash-message warning" role="status"><?= h($warningMessage) ?></div><?php endif; ?>
                <?php if ($replacePromptEventId): ?>
                    <section class="panel event-context-banner">
                        <h3>Do you want to find another service for this event?</h3>
                        <a class="btn btn-primary" href="services.php?event_id=<?= (int) $replacePromptEventId ?>&amp;return_to_editor=1">Find another service</a>
                        <a class="btn btn-outline" href="bookings.php">Not now</a>
                    </section>
                <?php endif; ?>

                <section class="dashboard-hero">
                    <div>
                        <span class="listing-category"><?= h($event['type_name']) ?></span>
                        <h2><?= h($event['event_name']) ?></h2>
                        <p><?= h(date('F j, Y', strtotime($event['event_date']))) ?> · <?= h($event['event_location'] ?: 'Location not set') ?></p>
                        <?php if ($isOwner): ?>
                            <div class="event-page-actions">
                                <a class="btn btn-outline" href="#about-event">View event</a>
                                <?php if (in_array($event['event_status'], ['planning', 'booked'], true)): ?>
                                    <a class="btn btn-primary" href="events.php?edit_id=<?= (int) $event['event_id'] ?>#event-details">Edit event</a>
                                <?php else: ?>
                                    <button class="btn btn-primary" type="button" disabled>Edit event</button>
                                <?php endif; ?>
                                <button class="btn btn-destructive" type="button" data-open-dialog="#delete-event">Delete event</button>
                            </div>
                            <?php
                            require_once dirname(__DIR__, 2) . '/includes/components/confirm_modal.php';
                            renderConfirmModal([
                                'id' => 'delete-event',
                                'title' => 'Delete this event?',
                                'description' => $activeBookingCount > 0
                                    ? 'This will cancel ' . $activeBookingCount . ' active service request' . ($activeBookingCount === 1 ? '' : 's') . ' and remove the event.'
                                    : 'This will remove the event from your events list.',
                                'confirm_label' => 'Delete event',
                                'cancel_label' => 'Keep event',
                                'action' => 'event-actions.php',
                                'hidden_fields' => [
                                    'csrf_token' => csrfToken(),
                                    'action' => 'archive',
                                    'event_id' => (int) $event['event_id'],
                                ],
                            ]);
                            ?>
                        <?php endif; ?>
                    </div>
                    <div class="event-card-badges">
                        <span class="status-badge status-visibility-<?= h($event['visibility']) ?>"><?= $event['visibility'] === 'open' ? 'Open' : 'Private' ?></span>
                        <span class="status-badge status-<?= h($event['event_status']) ?>"><?= h(ucfirst($event['event_status'])) ?></span>
                    </div>
                </section>

                <?php if ($eventImage = eventImagePath($event['type_name'], (int) $event['event_id'])): ?>
                    <img class="listing-image event-detail-banner" src="<?= h($eventImage) ?>" alt="<?= h(eventImageAlt($event['type_name'])) ?>">
                <?php endif; ?>

                <section class="panel" id="about-event">
                    <h3>About this event</h3>
                    <p><?= nl2br(h($event['event_description'] ?: 'The organizer has not added more details yet.')) ?></p>
                    <p><?= $participantCount ?> / <?= (int) $event['guest_count'] ?> guests going</p>
                    <?php if ($isOwner):
                        $pendingCount = count(array_filter(
                            $bookings,
                            static fn (array $booking): bool => in_array(
                                $booking['booking_status'],
                                ['pending', 'pending_changes_requested'],
                                true
                            )
                        ));
                        $confirmedCount = count(array_filter(
                            $bookings,
                            static fn (array $booking): bool => $booking['booking_status'] === 'confirmed'
                        ));
                    ?>
                        <p class="event-services">
                            <?= $activeBookingCount > 0
                                ? $activeBookingCount . ' services: ' . $pendingCount . ' pending, ' . $confirmedCount . ' confirmed'
                                : 'No services yet' ?>
                        </p>
                        <?php if (in_array($event['event_status'], ['planning', 'booked'], true)): ?>
                            <div class="event-page-actions">
                                <a class="btn btn-primary" href="services.php?event_id=<?= (int) $event['event_id'] ?>">Find services</a>
                            </div>
                        <?php endif; ?>
                        <?php
                        $draftServiceCount = count($_SESSION['service_selection'][(string) $event['event_id']] ?? []);
                        if ($draftServiceCount > 0):
                        ?>
                            <p class="form-help">
                                You have <?= $draftServiceCount ?> saved service selection<?= $draftServiceCount === 1 ? '' : 's' ?> (not sent to providers yet).
                                <a class="view-link" href="events.php?edit_id=<?= (int) $event['event_id'] ?>#event-services">Complete booking details</a>
                            </p>
                        <?php endif; ?>
                        <p>Created by you</p>
                    <?php elseif ($user && $user['role'] === 'customer'): ?>
                        <p>Hosted by <?= h(trim($event['first_name'] . ' ' . $event['last_name'])) ?></p>
                        <?php if ($userParticipant && $userParticipant['status'] === 'going'): ?>
                            <p class="status-badge status-confirmed">You are going to this event</p>
                        <?php elseif ($userParticipant && $userParticipant['status'] === 'pending_approval'): ?>
                            <p class="status-badge status-pending">Your request to join is pending host approval</p>
                        <?php elseif ($canRespondInvite): ?>
                            <p class="form-help">You have been invited to this event. Choose whether to accept or decline:</p>
                            <div class="event-page-actions">
                                <?php if (!$isFull): ?>
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="accept_invite">
                                        <input type="hidden" name="event_id" value="<?= (int) $event['event_id'] ?>">
                                        <input type="hidden" name="invite_token" value="<?= h($activeInvite['token']) ?>">
                                        <button class="btn btn-primary" type="submit">Accept invitation</button>
                                    </form>
                                <?php else: ?>
                                    <button class="btn btn-primary" type="button" disabled>Event is full</button>
                                <?php endif; ?>
                                <form method="POST" class="inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="decline_invite">
                                    <input type="hidden" name="event_id" value="<?= (int) $event['event_id'] ?>">
                                    <input type="hidden" name="invite_token" value="<?= h($activeInvite['token']) ?>">
                                    <button class="btn btn-outline" type="submit">Decline invitation</button>
                                </form>
                            </div>
                        <?php elseif ($canJoinOpen): ?>
                            <?php if ($isFull): ?>
                                <p class="form-help">This event has reached its guest capacity.</p>
                                <button class="btn btn-primary" type="button" disabled>Event full</button>
                            <?php else: ?>
                                <form method="POST" class="event-page-actions">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="join_open">
                                    <input type="hidden" name="event_id" value="<?= (int) $event['event_id'] ?>">
                                    <button class="btn btn-primary" type="submit">
                                        <?= !empty($event['requires_approval']) ? 'Request to join' : 'Join event' ?>
                                    </button>
                                </form>
                                <?php if (!empty($event['requires_approval'])): ?>
                                    <p class="form-help">The host reviews and approves each guest before you are added.</p>
                                <?php endif; ?>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php elseif (!$user && ($canRespondInvite || $canJoinOpen)): ?>
                        <p>Hosted by <?= h(trim($event['first_name'] . ' ' . $event['last_name'])) ?></p>
                        <p class="form-help">
                            <?= $inviteToken !== ''
                                ? 'You’ve been invited to this event. Sign in or create a customer account to accept or decline.'
                                : 'Sign in or create a customer account to join this event.' ?>
                        </p>
                        <?php $nextPreviewUrl = '/customer/event-detail.php?id=' . (int) $event['event_id'] . ($inviteToken !== '' ? '&invite=' . rawurlencode($inviteToken) : ''); ?>
                        <div class="event-page-actions">
                            <a class="btn btn-primary" href="../auth/login.html?<?= $inviteToken !== '' ? 'invite=' . rawurlencode($inviteToken) . '&amp;' : '' ?>next=<?= rawurlencode($nextPreviewUrl) ?>">
                                <?= $inviteToken !== '' ? 'Sign in to respond' : 'Sign in to join' ?>
                            </a>
                            <?php if ($inviteToken !== ''): ?>
                                <a class="btn btn-outline" href="../auth/register.html?invite=<?= rawurlencode($inviteToken) ?>&amp;next=<?= rawurlencode($nextPreviewUrl) ?>">Create account to respond</a>
                            <?php else: ?>
                                <a class="btn btn-outline" href="../auth/register.html?next=<?= rawurlencode($nextPreviewUrl) ?>">Create account</a>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($user): ?>
                        <p>Joining events is available to customer accounts.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    </main>

<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
