-- Add notification links and workflow references without changing existing rows.

SET @notification_column_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_notifications'
          AND COLUMN_NAME = 'url'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_notifications ADD COLUMN url VARCHAR(255) NULL AFTER type'
);
PREPARE notification_column_statement FROM @notification_column_sql;
EXECUTE notification_column_statement;
DEALLOCATE PREPARE notification_column_statement;

SET @notification_column_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_notifications'
          AND COLUMN_NAME = 'entity_type'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_notifications ADD COLUMN entity_type VARCHAR(32) NULL AFTER url'
);
PREPARE notification_column_statement FROM @notification_column_sql;
EXECUTE notification_column_statement;
DEALLOCATE PREPARE notification_column_statement;

SET @notification_column_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_notifications'
          AND COLUMN_NAME = 'entity_id'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_notifications ADD COLUMN entity_id BIGINT UNSIGNED NULL AFTER entity_type'
);
PREPARE notification_column_statement FROM @notification_column_sql;
EXECUTE notification_column_statement;
DEALLOCATE PREPARE notification_column_statement;

SET @notification_index_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_notifications'
          AND INDEX_NAME = 'idx_notifications_user_type_created'
    ),
    'SELECT 1',
    'CREATE INDEX idx_notifications_user_type_created
     ON lumicine_notifications (user_id, type, created_at, id)'
);
PREPARE notification_index_statement FROM @notification_index_sql;
EXECUTE notification_index_statement;
DEALLOCATE PREPARE notification_index_statement;

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON p.code = 'notifications.self';
