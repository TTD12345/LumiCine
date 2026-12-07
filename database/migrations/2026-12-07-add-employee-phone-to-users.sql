SET @employee_phone_column_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_users'
          AND COLUMN_NAME = 'phone'
    ),
    'SELECT 1',
    'ALTER TABLE lumicine_users ADD COLUMN phone VARCHAR(30) NULL AFTER employee_id'
);
PREPARE employee_phone_column_statement FROM @employee_phone_column_sql;
EXECUTE employee_phone_column_statement;
DEALLOCATE PREPARE employee_phone_column_statement;

SET @copy_employee_phone_sql = IF(
    EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_employee_profiles'
    ),
    'UPDATE lumicine_users u
     INNER JOIN lumicine_employee_profiles p ON p.employee_id = u.employee_id
     SET u.phone = p.phone
     WHERE (u.phone IS NULL OR u.phone = '''')
       AND p.phone IS NOT NULL
       AND p.phone <> ''''',
    'SELECT 1'
);
PREPARE copy_employee_phone_statement FROM @copy_employee_phone_sql;
EXECUTE copy_employee_phone_statement;
DEALLOCATE PREPARE copy_employee_phone_statement;
