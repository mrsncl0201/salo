USE salo;

-- 1. Idempotently add visibility and requires_approval columns to EVENT
SET @has_visibility := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'EVENT' AND COLUMN_NAME = 'visibility'
);
SET @sql_visibility := IF(
    @has_visibility = 0,
    'ALTER TABLE `EVENT` ADD COLUMN visibility ENUM(\'private\', \'open\') NOT NULL DEFAULT \'private\' AFTER event_status',
    'SELECT 1'
);
PREPARE stmt_vis FROM @sql_visibility;
EXECUTE stmt_vis;
DEALLOCATE PREPARE stmt_vis;

SET @has_approval := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'EVENT' AND COLUMN_NAME = 'requires_approval'
);
SET @sql_approval := IF(
    @has_approval = 0,
    'ALTER TABLE `EVENT` ADD COLUMN requires_approval TINYINT(1) NOT NULL DEFAULT 0 AFTER visibility',
    'SELECT 1'
);
PREPARE stmt_app FROM @sql_approval;
EXECUTE stmt_app;
DEALLOCATE PREPARE stmt_app;

SET @has_deleted_at := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'EVENT' AND COLUMN_NAME = 'deleted_at'
);
SET @sql_deleted_at := IF(
    @has_deleted_at = 0,
    'ALTER TABLE `EVENT` ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL AFTER requires_approval',
    'SELECT 1'
);
PREPARE stmt_del FROM @sql_deleted_at;
EXECUTE stmt_del;
DEALLOCATE PREPARE stmt_del;

-- 2. Create event_invites table
CREATE TABLE IF NOT EXISTS event_invites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    invited_user_id INT NULL,
    invited_email VARCHAR(255) NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    status ENUM('pending', 'accepted', 'declined', 'revoked') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at DATETIME NULL,
    UNIQUE KEY uq_event_invite_email (event_id, invited_email),
    CONSTRAINT fk_event_invites_event FOREIGN KEY (event_id) REFERENCES `EVENT`(event_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_event_invites_user FOREIGN KEY (invited_user_id) REFERENCES `USER`(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 3. Create event_participants table
CREATE TABLE IF NOT EXISTS event_participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    user_id INT NOT NULL,
    status ENUM('going', 'pending_approval', 'declined', 'removed') NOT NULL DEFAULT 'going',
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_event_participant (event_id, user_id),
    CONSTRAINT fk_event_participants_event FOREIGN KEY (event_id) REFERENCES `EVENT`(event_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_event_participants_user FOREIGN KEY (user_id) REFERENCES `USER`(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
