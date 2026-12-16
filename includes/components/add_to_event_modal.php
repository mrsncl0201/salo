<?php

if (!function_exists('renderAddToEventModal')) {
    /**
     * Render the shared "Add to event" <dialog> modal.
     *
     * @param array{
     *   action_url: string,
     *   events_endpoint: string,
     *   plan_event_url: string,
     *   return_page: string,
     *   return_query?: string
     * } $config
     */
    function renderAddToEventModal(array $config): void
    {
        ?>
        <dialog id="add-to-event-modal"
                class="confirm-dialog add-to-event-dialog"
                aria-labelledby="add-to-event-title"
                data-add-to-event-modal
                data-events-endpoint="<?= h($config['events_endpoint']) ?>"
                data-plan-event-url="<?= h($config['plan_event_url']) ?>">
            <div class="confirm-dialog-inner">
                <div class="edit-service-header">
                    <div>
                        <h3 id="add-to-event-title" class="confirm-dialog-title" data-add-modal-title>Save selection to an event</h3>
                    </div>
                    <button type="button" class="edit-service-close" aria-label="Close" data-close-dialog>&times;</button>
                </div>
                <div class="flash-message error" role="alert" data-add-modal-error hidden></div>

                <form method="POST" action="<?= h($config['action_url']) ?>" class="add-to-event-form" data-add-modal-form>
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="listing_id" value="" data-add-modal-listing-id>
                    <input type="hidden" name="return_page" value="<?= h($config['return_page']) ?>">
                    <input type="hidden" name="return_query" value="<?= h($config['return_query'] ?? '') ?>">

                    <div class="event-radio-list" data-add-modal-list role="radiogroup" aria-label="Your available events"></div>

                    <div class="empty-state-block add-modal-empty" data-add-modal-empty hidden>
                        <p class="empty-state">You have no events yet. Plan one to add this service.</p>
                        <a href="<?= h($config['plan_event_url']) ?>" class="btn btn-primary" data-add-modal-plan-btn>Plan an event</a>
                    </div>

                    <div class="field-group field-full add-modal-note-group" data-add-modal-note-group>
                        <label for="add-modal-booking-notes">Note for the provider <span class="form-help">(optional)</span></label>
                        <textarea id="add-modal-booking-notes" name="booking_notes" rows="2" maxlength="5000" placeholder="Example: Garden setup by 3:00 PM, pastel floral theme"></textarea>
                    </div>

                    <div class="edit-service-footer" data-add-modal-actions>
                        <div class="add-modal-footer-link" data-add-modal-footer-link>
                            <a href="<?= h($config['plan_event_url']) ?>" class="view-link" data-add-modal-plan-link>Plan a new event</a>
                        </div>
                        <button class="btn btn-primary" type="submit" disabled data-add-modal-submit>Save selection</button>
                    </div>
                    <p class="form-help edit-service-reapprove-note">Saves this service as a draft selection on your event. Providers will not receive a booking request until you submit date &amp; time.</p>
                </form>
            </div>
        </dialog>
        <?php
    }
}
