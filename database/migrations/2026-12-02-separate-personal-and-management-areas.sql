-- Grant existing personal-area permissions to every role except chairman.
-- No permission definitions or management grants are changed by this migration.
INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON p.code IN (
    'attendance.self',
    'attendance.self.view',
    'timesheet.self.view',
    'leave.submit',
    'leave.self.view',
    'overtime.submit',
    'overtime.self.view',
    'profile.self.view'
)
WHERE r.code <> 'chairman';
