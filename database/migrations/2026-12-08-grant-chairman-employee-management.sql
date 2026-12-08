-- Allow chairman accounts to manage employee records while retaining the
-- view-only restriction for other company-wide modules.
INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON p.code = 'employees.manage'
WHERE r.code = 'chairman';
