-- Add account-linked employee profile fields without rewriting existing records.

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'work_email'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN work_email VARCHAR(190) NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'gender'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN gender VARCHAR(32) NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'permanent_address'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN permanent_address VARCHAR(500) NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'current_address'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN current_address VARCHAR(500) NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'national_id_number'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN national_id_number VARCHAR(32) NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'national_id_issue_date'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN national_id_issue_date DATE NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'national_id_issue_place'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN national_id_issue_place VARCHAR(190) NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'emergency_phone'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN emergency_phone VARCHAR(30) NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

INSERT IGNORE INTO lumicine_permissions (code, name, module, description)
VALUES (
    'employees.sensitive.view',
    'Xem thông tin nhân viên nhạy cảm',
    'employees',
    'Xem thông tin cá nhân nhạy cảm của nhân viên trong phạm vi được cấp'
);

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON p.code = 'employees.sensitive.view'
WHERE r.code IN ('hr', 'director');
