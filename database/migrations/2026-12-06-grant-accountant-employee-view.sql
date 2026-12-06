-- Allow accountants to view employee records without granting edit access.
INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON p.code = 'employees.view'
WHERE r.code = 'accountant';
