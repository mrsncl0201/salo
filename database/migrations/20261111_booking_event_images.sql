ALTER TABLE LISTING
    ADD COLUMN image_path VARCHAR(255) NULL AFTER location;

ALTER TABLE BOOKING
    MODIFY booking_status ENUM(
        'pending',
        'pending_changes_requested',
        'confirmed',
        'rejected',
        'cancelled',
        'completed'
    ) NOT NULL DEFAULT 'pending',
    ADD COLUMN cancelled_at DATETIME NULL,
    ADD COLUMN replaced_by_booking_id INT NULL,
    ADD INDEX idx_booking_replaced_by_booking_id (replaced_by_booking_id),
    ADD CONSTRAINT fk_booking_replaced_by_booking
        FOREIGN KEY (replaced_by_booking_id) REFERENCES BOOKING (booking_id)
        ON DELETE SET NULL ON UPDATE CASCADE;
