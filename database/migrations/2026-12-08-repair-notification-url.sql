-- Repair notification tables created before the URL column was applied.

SET @notification_url_column_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_notifications'
          AND COLUMN_NAME = 'url'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_notifications ADD COLUMN url VARCHAR(255) NULL AFTER type'
);
PREPARE notification_url_column_statement FROM @notification_url_column_sql;
EXECUTE notification_url_column_statement;
DEALLOCATE PREPARE notification_url_column_statement;
