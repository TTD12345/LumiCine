-- Preserve existing role assignments while allowing multiple roles per user.
-- Back up the database before applying this migration.

SET @user_role_indexes_to_drop = (
    SELECT GROUP_CONCAT(
        CONCAT('DROP INDEX `', REPLACE(index_name, '`', '``'), '`')
        SEPARATOR ', '
    )
    FROM (
        SELECT index_name
        FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_user_roles'
          AND NON_UNIQUE = 0
          AND INDEX_NAME <> 'PRIMARY'
        GROUP BY index_name
        HAVING COUNT(*) = 1
           AND MAX(COLUMN_NAME = 'user_id') = 1
    ) AS single_user_indexes
);
SET @user_role_index_sql = IF(
    @user_role_indexes_to_drop IS NULL,
    'SELECT 1',
    CONCAT('ALTER TABLE lumicine_user_roles ', @user_role_indexes_to_drop)
);
PREPARE user_role_index_statement FROM @user_role_index_sql;
EXECUTE user_role_index_statement;
DEALLOCATE PREPARE user_role_index_statement;

SET @has_user_role_pair_unique = (
    SELECT COUNT(*)
    FROM (
        SELECT INDEX_NAME
        FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'lumicine_user_roles'
          AND NON_UNIQUE = 0
        GROUP BY INDEX_NAME
        HAVING COUNT(*) = 2
           AND SUM(COLUMN_NAME = 'user_id') = 1
           AND SUM(COLUMN_NAME = 'role_id') = 1
    ) AS user_role_pair_indexes
);
SET @user_role_pair_sql = IF(
    @has_user_role_pair_unique > 0,
    'SELECT 1',
    'ALTER TABLE lumicine_user_roles ADD UNIQUE KEY uq_lumicine_user_roles_user_role (user_id, role_id)'
);
PREPARE user_role_pair_statement FROM @user_role_pair_sql;
EXECUTE user_role_pair_statement;
DEALLOCATE PREPARE user_role_pair_statement;

-- Existing accounts keep their primary role and gain it in the pivot if absent.
INSERT IGNORE INTO lumicine_user_roles (user_id, role_id)
SELECT u.id, r.id
FROM lumicine_users u
JOIN lumicine_roles r ON r.code = u.role;
