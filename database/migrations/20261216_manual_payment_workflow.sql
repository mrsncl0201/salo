USE salo;

ALTER TABLE PAYMENT
    MODIFY COLUMN payment_status ENUM(
        'pending', 'cash_due', 'proof_submitted', 'paid', 'rejected', 'failed', 'refunded'
    ) NOT NULL DEFAULT 'pending';

SET @has_proof_image_path := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'PAYMENT' AND COLUMN_NAME = 'proof_image_path'
);
SET @sql_proof_image_path := IF(
    @has_proof_image_path = 0,
    'ALTER TABLE PAYMENT ADD COLUMN proof_image_path VARCHAR(255) NULL AFTER reference_number',
    'SELECT 1'
);
PREPARE stmt_proof_image_path FROM @sql_proof_image_path;
EXECUTE stmt_proof_image_path;
DEALLOCATE PREPARE stmt_proof_image_path;

SET @has_proof_submitted_at := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'PAYMENT' AND COLUMN_NAME = 'proof_submitted_at'
);
SET @sql_proof_submitted_at := IF(
    @has_proof_submitted_at = 0,
    'ALTER TABLE PAYMENT ADD COLUMN proof_submitted_at DATETIME NULL AFTER proof_image_path',
    'SELECT 1'
);
PREPARE stmt_proof_submitted_at FROM @sql_proof_submitted_at;
EXECUTE stmt_proof_submitted_at;
DEALLOCATE PREPARE stmt_proof_submitted_at;

SET @has_reviewed_by_admin_id := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'PAYMENT' AND COLUMN_NAME = 'reviewed_by_admin_id'
);
SET @sql_reviewed_by_admin_id := IF(
    @has_reviewed_by_admin_id = 0,
    'ALTER TABLE PAYMENT ADD COLUMN reviewed_by_admin_id INT NULL AFTER proof_submitted_at',
    'SELECT 1'
);
PREPARE stmt_reviewed_by_admin_id FROM @sql_reviewed_by_admin_id;
EXECUTE stmt_reviewed_by_admin_id;
DEALLOCATE PREPARE stmt_reviewed_by_admin_id;

SET @has_reviewed_at := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'PAYMENT' AND COLUMN_NAME = 'reviewed_at'
);
SET @sql_reviewed_at := IF(
    @has_reviewed_at = 0,
    'ALTER TABLE PAYMENT ADD COLUMN reviewed_at DATETIME NULL AFTER reviewed_by_admin_id',
    'SELECT 1'
);
PREPARE stmt_reviewed_at FROM @sql_reviewed_at;
EXECUTE stmt_reviewed_at;
DEALLOCATE PREPARE stmt_reviewed_at;

SET @has_rejection_reason := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'PAYMENT' AND COLUMN_NAME = 'rejection_reason'
);
SET @sql_rejection_reason := IF(
    @has_rejection_reason = 0,
    'ALTER TABLE PAYMENT ADD COLUMN rejection_reason TEXT NULL AFTER reviewed_at',
    'SELECT 1'
);
PREPARE stmt_rejection_reason FROM @sql_rejection_reason;
EXECUTE stmt_rejection_reason;
DEALLOCATE PREPARE stmt_rejection_reason;

SET @has_updated_at := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'PAYMENT' AND COLUMN_NAME = 'updated_at'
);
SET @sql_updated_at := IF(
    @has_updated_at = 0,
    'ALTER TABLE PAYMENT ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at',
    'SELECT 1'
);
PREPARE stmt_updated_at FROM @sql_updated_at;
EXECUTE stmt_updated_at;
DEALLOCATE PREPARE stmt_updated_at;

SET @has_fk_payment_admin := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'PAYMENT'
      AND CONSTRAINT_NAME = 'fk_payment_reviewed_by_admin'
);
SET @sql_fk_payment_admin := IF(
    @has_fk_payment_admin = 0,
    'ALTER TABLE PAYMENT ADD CONSTRAINT fk_payment_reviewed_by_admin FOREIGN KEY (reviewed_by_admin_id) REFERENCES ADMIN(admin_id) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT 1'
);
PREPARE stmt_fk_payment_admin FROM @sql_fk_payment_admin;
EXECUTE stmt_fk_payment_admin;
DEALLOCATE PREPARE stmt_fk_payment_admin;
