-- Replace the initial RBAC seed with the enforceable permission matrix.
-- Back up the database before applying. Existing employee/business data is retained.

ALTER TABLE lumicine_management_scopes
    MODIFY COLUMN scope_type ENUM(
        'self',
        'department',
        'managed_departments',
        'company',
        'employee',
        'view_only'
    ) NOT NULL DEFAULT 'department';

CREATE TABLE IF NOT EXISTS lumicine_user_permissions (
    user_id BIGINT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    effect ENUM('grant','deny') NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, permission_id),
    CONSTRAINT fk_user_permissions_user FOREIGN KEY (user_id)
        REFERENCES lumicine_users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_permissions_permission FOREIGN KEY (permission_id)
        REFERENCES lumicine_permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO lumicine_permissions (code, name, module, description) VALUES
    ('departments.view', 'Xem phòng ban', 'departments', 'Xem phòng ban trong phạm vi được cấp'),
    ('positions.view', 'Xem chức vụ', 'positions', 'Xem danh mục chức vụ'),
    ('positions.manage', 'Quản lý chức vụ', 'positions', 'Quản lý danh mục chức vụ'),
    ('employees.view', 'Xem nhân viên', 'employees', 'Xem nhân viên theo phạm vi dữ liệu'),
    ('employees.manage', 'Quản lý nhân viên', 'employees', 'Quản lý hồ sơ trong phạm vi'),
    ('accounts.view', 'Xem tài khoản', 'accounts', 'Xem tài khoản trong phạm vi được cấp'),
    ('accounts.manage', 'Quản lý tài khoản', 'accounts', 'Quản lý tài khoản nhân viên'),
    ('shifts.view', 'Xem ca và lịch', 'shifts', 'Xem ca và phân ca theo phạm vi'),
    ('shifts.manage', 'Quản lý ca', 'shifts', 'Quản lý danh mục ca và quy tắc'),
    ('shift.assign', 'Phân ca', 'shifts', 'Phân, sửa và hủy ca trong phạm vi'),
    ('attendance.self', 'Chấm công cá nhân', 'attendance', 'Chấm công và xác thực cá nhân'),
    ('attendance.self.view', 'Xem chấm công cá nhân', 'attendance', 'Xem công cá nhân'),
    ('attendance.view', 'Xem chấm công', 'attendance', 'Xem chấm công trong phạm vi'),
    ('attendance.manage', 'Điều chỉnh chấm công', 'attendance', 'Điều chỉnh công theo quy trình được cấp'),
    ('timesheet.self.view', 'Xem bảng công cá nhân', 'timesheet', 'Xem bảng công của bản thân'),
    ('timesheet.view', 'Xem bảng công', 'timesheet', 'Xem bảng công trong phạm vi'),
    ('leave.submit', 'Gửi đơn nghỉ phép', 'leave', 'Gửi và hủy đơn của bản thân'),
    ('leave.self.view', 'Xem đơn nghỉ phép cá nhân', 'leave', 'Xem đơn nghỉ của bản thân'),
    ('leave.view', 'Xem đơn nghỉ phép', 'leave', 'Xem đơn trong phạm vi'),
    ('leave.review', 'Xét duyệt nghỉ phép', 'leave', 'Xét duyệt đơn trong phạm vi'),
    ('overtime.submit', 'Gửi đơn tăng ca', 'overtime', 'Gửi và hủy đơn của bản thân'),
    ('overtime.self.view', 'Xem đơn tăng ca cá nhân', 'overtime', 'Xem đơn tăng ca của bản thân'),
    ('overtime.view', 'Xem đơn tăng ca', 'overtime', 'Xem đơn trong phạm vi'),
    ('overtime.review', 'Xét duyệt tăng ca', 'overtime', 'Xét duyệt đơn trong phạm vi'),
    ('profile.self.view', 'Xem hồ sơ cá nhân', 'profile', 'Xem hồ sơ cá nhân'),
    ('profile.self.update', 'Cập nhật liên hệ cá nhân', 'profile', 'Cập nhật thông tin liên hệ cho phép'),
    ('notifications.self', 'Quản lý thông báo cá nhân', 'notifications', 'Xem và đánh dấu thông báo cá nhân'),
    ('contracts.view', 'Xem hợp đồng', 'contracts', 'Xem hợp đồng trong phạm vi'),
    ('contracts.manage', 'Quản lý hợp đồng', 'contracts', 'Quản lý hợp đồng nhân viên'),
    ('salary.self.view', 'Xem phiếu lương cá nhân', 'payroll', 'Chỉ xem phiếu lương đã chốt của bản thân'),
    ('salary.view', 'Xem bảng lương', 'payroll', 'Xem lương trong phạm vi'),
    ('salary.manage', 'Quản lý bảng lương', 'payroll', 'Tính và quản lý bảng lương'),
    ('salary.lock', 'Khóa bảng lương', 'payroll', 'Duyệt và khóa bảng lương'),
    ('salary.export', 'Xuất bảng lương', 'payroll', 'Xuất bảng lương được phép xem'),
    ('recruitment.view', 'Xem tuyển dụng', 'recruitment', 'Xem tin tuyển dụng và ứng viên'),
    ('recruitment.manage', 'Quản lý tuyển dụng', 'recruitment', 'Quản lý tin tuyển dụng và ứng viên'),
    ('rewards.view', 'Xem khen thưởng', 'rewards', 'Xem khen thưởng trong phạm vi'),
    ('rewards.manage', 'Quản lý khen thưởng', 'rewards', 'Ghi nhận quyết định khen thưởng'),
    ('disciplinary.view', 'Xem kỷ luật', 'disciplinary', 'Xem hồ sơ kỷ luật trong phạm vi'),
    ('disciplinary.manage', 'Quản lý kỷ luật', 'disciplinary', 'Ghi nhận xử lý kỷ luật'),
    ('reports.view', 'Xem báo cáo', 'reports', 'Xem báo cáo trong phạm vi'),
    ('reports.payroll.view', 'Xem báo cáo quỹ lương', 'reports', 'Xem số liệu lương trong phạm vi'),
    ('settings.manage', 'Quản lý cài đặt', 'settings', 'Quản lý thiết lập toàn hệ thống'),
    ('schedule.rules.manage', 'Quản lý quy tắc phân ca', 'schedule', 'Quản lý quy tắc toàn công ty'),
    ('scopes.manage', 'Quản lý phạm vi quản lý', 'permissions', 'Gán và thu hồi phạm vi quản lý'),
    ('permissions.manage', 'Quản lý quyền', 'permissions', 'Cấp và thu hồi quyền cho người dùng')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    module = VALUES(module),
    description = VALUES(description);

DELETE rp
FROM lumicine_role_permissions rp
JOIN lumicine_roles r ON r.id = rp.role_id;

INSERT INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON
    (r.code = 'employee' AND p.code IN (
        'dashboard.view','attendance.self','attendance.self.view','timesheet.self.view',
        'leave.submit','leave.self.view','overtime.submit','overtime.self.view',
        'profile.self.view','profile.self.update','notifications.self','salary.self.view'
    ))
    OR (r.code = 'accountant' AND p.code IN (
        'dashboard.view','departments.view','attendance.view','timesheet.view',
        'salary.view','salary.manage','salary.lock','salary.export',
        'reports.view','reports.payroll.view'
    ))
    OR (r.code = 'hr' AND p.code IN (
        'dashboard.view','employees.view','employees.manage','departments.view','departments.manage',
        'positions.view','positions.manage','accounts.view','accounts.manage',
        'shifts.view','shifts.manage','shift.assign','attendance.view','attendance.manage',
        'timesheet.view','leave.view','leave.review','overtime.view','overtime.review',
        'contracts.view','contracts.manage','recruitment.view','recruitment.manage',
        'rewards.view','rewards.manage','disciplinary.view','disciplinary.manage',
        'reports.view','schedule.rules.manage'
    ))
    OR (r.code = 'chairman' AND p.code IN (
        'dashboard.view','employees.view','departments.view','attendance.view','timesheet.view',
        'leave.view','leave.review','overtime.view','overtime.review',
        'salary.view','reports.view','reports.payroll.view','recruitment.view',
        'rewards.view','disciplinary.view'
    ))
    OR (r.code = 'deputy_chairman' AND p.code IN (
        'dashboard.view','employees.view','departments.view','attendance.view','timesheet.view',
        'leave.view','overtime.view','salary.view','reports.view','recruitment.view'
    ))
    OR (r.code = 'director' AND p.code IN (
        'dashboard.view','employees.view','employees.manage','departments.view','departments.manage',
        'positions.view','positions.manage','accounts.view','accounts.manage',
        'shifts.view','shifts.manage','shift.assign','attendance.view','attendance.manage',
        'timesheet.view','leave.view','leave.review','overtime.view','overtime.review',
        'contracts.view','contracts.manage','salary.view','salary.manage','salary.lock','salary.export',
        'recruitment.view','recruitment.manage','rewards.view','rewards.manage',
        'disciplinary.view','disciplinary.manage','reports.view','reports.payroll.view',
        'settings.manage','schedule.rules.manage','scopes.manage','permissions.manage'
    ))
    OR (r.code = 'deputy_director' AND p.code IN (
        'dashboard.view','employees.view','departments.view','shifts.view','shift.assign',
        'attendance.view','timesheet.view','leave.view','leave.review',
        'overtime.view','overtime.review','reports.view'
    ))
    OR (r.code = 'department_head' AND p.code IN (
        'dashboard.view','employees.view','employees.manage','departments.view',
        'shifts.view','shift.assign','attendance.view','timesheet.view',
        'leave.view','leave.review','overtime.view','overtime.review',
        'rewards.view','rewards.manage','disciplinary.view','disciplinary.manage','reports.view'
    ))
    OR (r.code = 'department_deputy' AND p.code IN (
        'dashboard.view','employees.view','departments.view','shifts.view',
        'attendance.view','timesheet.view','leave.view','overtime.view','reports.view'
    ));

INSERT IGNORE INTO lumicine_user_roles (user_id, role_id)
SELECT u.id, r.id
FROM lumicine_users u
JOIN lumicine_roles r ON r.code = u.role;

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON p.code = 'notifications.self';
