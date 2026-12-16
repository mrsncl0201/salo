<?php
/**
 * Reusable event card component.
 *
 * Expected variables:
 * - $cardEvent (array): event row with event_id, event_name, event_date, event_location,
 *   guest_count, event_status, type_name, visibility, optional participant_count,
 *   optional invite_status, optional participant_status.
 * - $cardMode (string): 'owner' | 'discover' (default 'owner')
 * - $cardServicesSummary (string): optional one-line services summary for owner cards
 * - $cardActiveBookingCount (int): optional active booking count for delete dialog
 * - $cardBasePath (string): URL prefix for links (e.g., '' in /customer/ or '/customer/' in /public/index.html)
 */

$cardMode = $cardMode ?? 'owner';
$cardBasePath = $cardBasePath ?? '';
$cardEventId = (int) $cardEvent['event_id'];
$cardVisibility = ($cardEvent['visibility'] ?? 'private') === 'open' ? 'open' : 'private';
$cardImage = eventImagePath((string) $cardEvent['type_name'], $cardEventId);
$cardLocation = trim((string) ($cardEvent['event_location'] ?? ''));
$cardStatus = (string) ($cardEvent['event_status'] ?? 'planning');
$cardInviteStatus = (string) ($cardEvent['invite_status'] ?? '');
$cardParticipantStatus = (string) ($cardEvent['participant_status'] ?? '');
$cardGoingCount = (int) ($cardEvent['going_count'] ?? $cardEvent['participant_count'] ?? 0);
$cardGuestCount = (int) ($cardEvent['guest_count'] ?? 1);
$cardIsCancelled = $cardStatus === 'cancelled';
$cardIsFull = $cardGoingCount >= $cardGuestCount;
?>
<article class="event-card-v2" id="event-<?= $cardEventId ?>" data-event-card
         data-name="<?= h(strtolower((string) $cardEvent['event_name'])) ?>"
         data-status="<?= h($cardStatus) ?>"
         data-visibility="<?= h($cardVisibility) ?>">
    <div class="event-card-media">
        <?php if ($cardImage): ?>
            <img src="<?= h($cardImage) ?>" alt="<?= h(eventImageAlt((string) $cardEvent['type_name'])) ?>">
        <?php else: ?>
            <div class="image-placeholder" aria-hidden="true"></div>
        <?php endif; ?>
    </div>

    <div class="event-card-body">
        <div class="event-card-top">
            <span class="listing-category"><?= h($cardEvent['type_name']) ?></span>
            <div class="event-card-badges">
                <span class="status-badge status-visibility-<?= h($cardVisibility) ?>">
                    <?= $cardVisibility === 'open' ? 'Open' : 'Private' ?>
                </span>
                <?php if ($cardMode === 'discover' && $cardInviteStatus === 'pending'): ?>
                    <span class="status-badge status-invited">Invited</span>
                <?php elseif ($cardMode === 'discover' && $cardParticipantStatus === 'going'): ?>
                    <span class="status-badge status-confirmed">Going</span>
                <?php elseif ($cardMode === 'discover' && $cardParticipantStatus === 'pending_approval'): ?>
                    <span class="status-badge status-pending">Pending approval</span>
                <?php else: ?>
                    <span class="status-badge status-<?= h($cardStatus) ?>"><?= h(ucfirst($cardStatus)) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <h4 class="event-card-title">
            <a href="<?= h($cardBasePath) ?>event-detail.php?id=<?= $cardEventId ?>"><?= h($cardEvent['event_name']) ?></a>
        </h4>

        <ul class="event-card-meta">
            <li>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="18" rx="2"/>
                    <path d="M16 2v4M8 2v4M3 10h18"/>
                </svg>
                <span><?= h(date('M j, Y', strtotime((string) $cardEvent['event_date']))) ?></span>
            </li>
            <li class="<?= $cardLocation === '' ? 'is-muted' : '' ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/>
                    <circle cx="12" cy="10" r="2.5"/>
                </svg>
                <span><?= h($cardLocation !== '' ? $cardLocation : 'Location not set') ?></span>
            </li>
            <li>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                    <circle cx="9" cy="7" r="4"/>
                    <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
                <span>
                    <?php if ($cardMode === 'discover'): ?>
                        <?= $cardGoingCount ?> / <?= $cardGuestCount ?> guests
                    <?php else: ?>
                        <?= $cardGuestCount ?> guests
                    <?php endif; ?>
                </span>
            </li>
        </ul>

        <p class="event-card-summary">
            <?php if ($cardMode === 'owner'): ?>
                <?= h($cardServicesSummary ?? 'No services yet') ?>
            <?php else: ?>
                <?= h(!empty($cardEvent['host_name']) ? 'Hosted by ' . $cardEvent['host_name'] : 'Open for guests') ?>
            <?php endif; ?>
        </p>

        <div class="event-card-divider"></div>

        <div class="event-card-footer <?= $cardMode === 'discover' ? 'is-single' : '' ?>">
            <?php if ($cardMode === 'owner'): ?>
                <a class="btn btn-outline" href="<?= h($cardBasePath) ?>event-detail.php?id=<?= $cardEventId ?>">View</a>
                <?php if (!$cardIsCancelled): ?>
                    <a class="btn btn-primary" href="<?= h($cardBasePath) ?>events.php?edit_id=<?= $cardEventId ?>#event-details">Edit</a>
                <?php else: ?>
                    <button class="btn btn-primary" type="button" disabled>Edit</button>
                <?php endif; ?>
                <button class="btn btn-destructive" type="button" data-open-dialog="#delete-event-<?= $cardEventId ?>">Delete</button>
            <?php else: ?>
                <?php
                $canQuickJoin = $cardVisibility === 'open'
                    && $cardParticipantStatus === ''
                    && $cardInviteStatus !== 'pending'
                    && !$cardIsFull
                    && !empty($_SESSION['user'])
                    && ($_SESSION['user']['role'] ?? '') === 'customer';
                ?>
                <?php if ($canQuickJoin): ?>
                    <form method="POST" action="<?= h($cardBasePath) ?>event-detail.php?id=<?= $cardEventId ?>" class="event-card-join-form">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="join_open">
                        <input type="hidden" name="event_id" value="<?= $cardEventId ?>">
                        <button class="btn btn-primary" type="submit">
                            <?= !empty($cardEvent['requires_approval']) ? 'Request to join' : 'Join event' ?>
                        </button>
                    </form>
                <?php else: ?>
                    <a class="btn btn-outline" href="<?= h($cardBasePath) ?>event-detail.php?id=<?= $cardEventId ?>">
                        <?= $cardInviteStatus === 'pending' ? 'Respond' : 'View event' ?>
                    </a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($cardMode === 'owner'):
        require_once __DIR__ . '/confirm_modal.php';
        $activeCnt = (int) ($cardActiveBookingCount ?? 0);
        renderConfirmModal([
            'id' => 'delete-event-' . $cardEventId,
            'title' => 'Delete this event?',
            'description' => $activeCnt > 0
                ? 'This will cancel ' . $activeCnt . ' active service request' . ($activeCnt === 1 ? '' : 's') . ' and remove the event.'
                : 'This will remove the event from your events list.',
            'confirm_label' => 'Delete event',
            'cancel_label' => 'Keep event',
            'action' => $cardBasePath . 'event-actions.php',
            'hidden_fields' => [
                'csrf_token' => csrfToken(),
                'action' => 'archive',
                'event_id' => $cardEventId,
            ],
        ]);
    endif; ?>
</article>
<?php
unset($cardEvent, $cardMode, $cardServicesSummary, $cardActiveBookingCount, $cardBasePath);
?>
