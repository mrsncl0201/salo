<?php

if (!function_exists('renderRequestServiceModal')) {
    /**
     * Render the shared "Choose an event for your booking request" <dialog> modal.
     *
     * @param array{
     *   book_url?: string,
     *   events_endpoint: string,
     *   plan_event_url: string
     * } $config
     */
    function renderRequestServiceModal(array $config): void
    {
        ?>
        <dialog id="request-service-modal"
                class="confirm-dialog add-to-event-dialog"
                aria-labelledby="request-service-title"
                data-request-service-modal
                data-book-url="<?= h($config['book_url'] ?? '/customer/book.php') ?>"
                data-save-url="<?= h($config['save_url'] ?? '/customer/service-selection.php') ?>"
                data-csrf="<?= h(csrfToken()) ?>"
                data-events-endpoint="<?= h($config['events_endpoint']) ?>"
                data-plan-event-url="<?= h($config['plan_event_url']) ?>">
            <div class="confirm-dialog-inner">
                <div class="edit-service-header">
                    <div>
                        <h3 id="request-service-title" class="confirm-dialog-title" data-request-modal-title>Choose an event</h3>
                        <p class="form-help" data-request-modal-subtitle>Select which event this service request is for.</p>
                    </div>
                    <button type="button" class="edit-service-close" aria-label="Close" data-close-dialog>&times;</button>
                </div>
                <div class="flash-message error" role="alert" data-request-modal-error hidden></div>

                <form method="GET" action="<?= h($config['book_url'] ?? '/customer/book.php') ?>" class="add-to-event-form" data-request-modal-form>
                    <input type="hidden" name="listing_id" value="" data-request-modal-listing-id>

                    <div class="event-radio-list" data-request-modal-list role="radiogroup" aria-label="Your upcoming events"></div>

                    <div class="empty-state-block add-modal-empty" data-request-modal-empty hidden>
                        <p class="empty-state">You don’t have any upcoming events yet. Create an event first to attach this request.</p>
                        <a href="<?= h($config['plan_event_url']) ?>" class="btn btn-primary" data-request-modal-plan-btn>Create an event</a>
                    </div>

                    <div class="edit-service-footer" data-request-modal-actions>
                        <div class="add-modal-footer-link" data-request-modal-footer-link>
                            <a href="<?= h($config['plan_event_url']) ?>" class="view-link" data-request-modal-plan-link>Create an event</a>
                        </div>
                        <div class="edit-service-footer-actions">
                            <button class="btn btn-outline" type="button" disabled data-request-modal-save>Save selection</button>
                            <button class="btn btn-primary" type="submit" disabled data-request-modal-submit>Continue to request</button>
                        </div>
                    </div>
                </form>
            </div>
        </dialog>
        <?php
    }
}
