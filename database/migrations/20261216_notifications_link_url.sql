USE salo;

SET @has_link_url := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'NOTIFICATION' AND COLUMN_NAME = 'link_url'
);
SET @sql_link_url := IF(
    @has_link_url = 0,
    'ALTER TABLE NOTIFICATION ADD COLUMN link_url VARCHAR(255) NULL AFTER notification_type',
    'SELECT 1'
);
PREPARE stmt_link_url FROM @sql_link_url;
EXECUTE stmt_link_url;
DEALLOCATE PREPARE stmt_link_url;
