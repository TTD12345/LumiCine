-- Align role grants with the approved business matrix and add auditable workflow stages.
-- Back up the database before applying this migration.

INSERT INTO lumicine_permissions (code, name, module, description) VALUES
    ('leave.receive', 'Tiếp nhận đơn nghỉ phép', 'leave', 'Tiếp nhận và chuyển đơn nghỉ phép sang bước xác nhận'),
    ('leave.confirm', 'Xác nhận đơn nghỉ phép', 'leave', 'Xác nhận đơn nghỉ phép trong phạm vi được giao'),
    ('leave.approve', 'Phê duyệt đơn nghỉ phép', 'leave', 'Phê duyệt cuối đơn nghỉ phép trong phạm vi được giao'),
    ('overtime.receive', 'Tiếp nhận đơn tăng ca', 'overtime', 'Tiếp nhận và chuyển đơn tăng ca sang bước xác nhận'),
    ('overtime.confirm', 'Xác nhận đơn tăng ca', 'overtime', 'Xác nhận đơn tăng ca trong phạm vi được giao'),
    ('overtime.approve', 'Phê duyệt đơn tăng ca', 'overtime', 'Phê duyệt cuối đơn tăng ca trong phạm vi được giao'),
    ('recruitment.propose', 'Đề xuất tuyển dụng', 'recruitment', 'Đề xuất vị trí tuyển dụng cho phòng ban thuộc phạm vi'),
    ('recruitment.review', 'Xem xét đề xuất tuyển dụng', 'recruitment', 'Xem xét đề xuất tuyển dụng trong phạm vi được giao'),
    ('recruitment.approve', 'Phê duyệt tuyển dụng', 'recruitment', 'Phê duyệt và mở vị trí tuyển dụng')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    module = VALUES(module),
    description = VALUES(description);

SET @workflow_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'lumicine_leave_requests'
       AND COLUMN_NAME = 'workflow_stage') = 0,
    'ALTER TABLE lumicine_leave_requests
       ADD COLUMN workflow_stage ENUM(
           ''hr_intake'',
           ''department_confirmation'',
           ''executive_approval'',
           ''completed''
       ) NOT NULL DEFAULT ''hr_intake''',
    'SELECT 1'
);
PREPARE workflow_statement FROM @workflow_sql;
EXECUTE workflow_statement;
DEALLOCATE PREPARE workflow_statement;

SET @workflow_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'tang_ca'
       AND COLUMN_NAME = 'workflow_stage') = 0,
    'ALTER TABLE tang_ca
       ADD COLUMN workflow_stage ENUM(
           ''hr_intake'',
           ''department_confirmation'',
           ''executive_approval'',
           ''completed''
       ) NOT NULL DEFAULT ''hr_intake''',
    'SELECT 1'
);
PREPARE workflow_statement FROM @workflow_sql;
EXECUTE workflow_statement;
DEALLOCATE PREPARE workflow_statement;

UPDATE lumicine_leave_requests
SET workflow_stage = 'completed'
WHERE trang_thai IN ('DA_DUYET', 'TU_CHOI')
  AND workflow_stage <> 'completed';

UPDATE tang_ca
SET workflow_stage = 'completed'
WHERE trang_thai IN ('DA_DUYET', 'TU_CHOI')
  AND workflow_stage <> 'completed';

CREATE TABLE IF NOT EXISTS lumicine_workflow_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    workflow_type ENUM('leave', 'overtime', 'recruitment') NOT NULL,
    workflow_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(32) NOT NULL,
    stage_from VARCHAR(32) NULL,
    stage_to VARCHAR(32) NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_workflow_events_resource (workflow_type, workflow_id, id),
    KEY idx_workflow_events_actor (actor_user_id, created_at),
    CONSTRAINT fk_workflow_events_actor FOREIGN KEY (actor_user_id)
        REFERENCES lumicine_users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @workflow_sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'lumicine_recruitment'
       AND COLUMN_NAME = 'status') > 0,
    'ALTER TABLE lumicine_recruitment
       MODIFY COLUMN status ENUM(
           ''draft'',
           ''proposed'',
           ''reviewed'',
           ''open'',
           ''closed'',
           ''cancelled'',
           ''rejected''
       ) NOT NULL DEFAULT ''draft''',
    'SELECT 1'
);
PREPARE workflow_statement FROM @workflow_sql;
EXECUTE workflow_statement;
DEALLOCATE PREPARE workflow_statement;

DELETE rp
FROM lumicine_role_permissions rp
JOIN lumicine_roles r ON r.id = rp.role_id
WHERE r.code IN (
    'accountant',
    'hr',
    'chairman',
    'director',
    'deputy_director',
    'department_head',
    'department_deputy'
);

INSERT INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON
    (r.code = 'accountant' AND p.code IN (
        'dashboard.view','attendance.view','timesheet.view',
        'salary.view','salary.manage','salary.export',
        'reports.view','reports.payroll.view'
    ))
    OR (r.code = 'hr' AND p.code IN (
        'dashboard.view','employees.view','employees.manage','departments.view','departments.manage',
        'positions.view','positions.manage','accounts.view','accounts.manage',
        'shifts.view','shifts.manage','shift.assign','attendance.view','attendance.manage',
        'timesheet.view','leave.view','leave.receive','overtime.view','overtime.receive',
        'contracts.view','contracts.manage','recruitment.view','recruitment.manage',
        'rewards.view','rewards.manage','disciplinary.view','disciplinary.manage',
        'reports.view','schedule.rules.manage'
    ))
    OR (r.code = 'chairman' AND p.code IN (
        'dashboard.view','employees.view','departments.view',
        'reports.view','reports.payroll.view','recruitment.view',
        'rewards.view','disciplinary.view'
    ))
    OR (r.code = 'director' AND p.code IN (
        'dashboard.view','employees.view','employees.manage','departments.view','departments.manage',
        'positions.view','positions.manage','accounts.view','accounts.manage',
        'shifts.view','shifts.manage','shift.assign','attendance.view','attendance.manage',
        'timesheet.view','leave.view','leave.approve','overtime.view','overtime.approve',
        'contracts.view','contracts.manage','salary.view','salary.lock','salary.export',
        'recruitment.view','recruitment.approve','rewards.view','rewards.manage',
        'disciplinary.view','disciplinary.manage','reports.view','reports.payroll.view',
        'settings.manage','schedule.rules.manage','scopes.manage','permissions.manage'
    ))
    OR (r.code = 'deputy_director' AND p.code IN (
        'dashboard.view','employees.view','employees.manage','departments.view','shifts.view','shift.assign',
        'attendance.view','timesheet.view','leave.view','overtime.view',
        'recruitment.view','recruitment.review','reports.view'
    ))
    OR (r.code = 'department_head' AND p.code IN (
        'dashboard.view','employees.view','employees.manage','departments.view',
        'shifts.view','shift.assign','attendance.view','timesheet.view',
        'leave.view','leave.confirm','overtime.view','overtime.confirm',
        'recruitment.view','recruitment.propose',
        'rewards.view','rewards.manage','disciplinary.view','disciplinary.manage','reports.view'
    ))
    OR (r.code = 'department_deputy' AND p.code IN (
        'dashboard.view','employees.view','departments.view','shifts.view',
        'attendance.view','timesheet.view','leave.view','overtime.view','reports.view'
    ));

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON p.code = 'notifications.self';
