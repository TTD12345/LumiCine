SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'birth_date'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN birth_date DATE NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'email'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN email VARCHAR(190) NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'hire_date'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN hire_date DATE NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'avatar_path'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN avatar_path VARCHAR(255) NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @profile_field_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'profile_updated_at'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN profile_updated_at TIMESTAMP NULL DEFAULT NULL'
);
PREPARE profile_field_statement FROM @profile_field_sql;
EXECUTE profile_field_statement;
DEALLOCATE PREPARE profile_field_statement;

SET @copy_profile_fields_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_employee_profiles'
    ),
    'UPDATE lumicine_users u
     INNER JOIN lumicine_employee_profiles p ON p.employee_id = u.employee_id
     SET u.phone = COALESCE(NULLIF(u.phone, ''''), p.phone),
         u.birth_date = COALESCE(u.birth_date, p.birth_date),
         u.email = COALESCE(NULLIF(u.email, ''''), p.email),
         u.hire_date = COALESCE(u.hire_date, p.hire_date),
         u.avatar_path = COALESCE(NULLIF(u.avatar_path, ''''), p.avatar_path),
         u.profile_updated_at = COALESCE(u.profile_updated_at, p.updated_at)',
    'SELECT 1'
);
PREPARE copy_profile_fields_statement FROM @copy_profile_fields_sql;
EXECUTE copy_profile_fields_statement;
DEALLOCATE PREPARE copy_profile_fields_statement;

SET @profile_table_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'lumicine_employee_profiles'
);
SET @profile_orphan_count_sql = IF(
    @profile_table_exists > 0,
    'SELECT COUNT(*) INTO @profile_orphan_count
     FROM lumicine_employee_profiles p
     LEFT JOIN lumicine_users u ON u.employee_id = p.employee_id
     WHERE u.id IS NULL',
    'SELECT 0 INTO @profile_orphan_count'
);
PREPARE profile_orphan_count_statement FROM @profile_orphan_count_sql;
EXECUTE profile_orphan_count_statement;
DEALLOCATE PREPARE profile_orphan_count_statement;

SET @drop_profile_table_sql = IF(
    @profile_table_exists > 0 AND @profile_orphan_count = 0,
    'DROP TABLE lumicine_employee_profiles',
    'SELECT 1'
);
PREPARE drop_profile_table_statement FROM @drop_profile_table_sql;
EXECUTE drop_profile_table_statement;
DEALLOCATE PREPARE drop_profile_table_statement;
