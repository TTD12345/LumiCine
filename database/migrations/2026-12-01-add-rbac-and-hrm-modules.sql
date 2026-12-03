-- RBAC, data scope and additional HRM modules.
-- Run once after backing up the database.

ALTER TABLE lumicine_users
MODIFY COLUMN role ENUM(
    'employee',
    'accountant',
    'hr',
    'chairman',
    'deputy_chairman',
    'director',
    'deputy_director',
    'department_head',
    'department_deputy'
) NOT NULL DEFAULT 'employee';

CREATE TABLE IF NOT EXISTS lumicine_roles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(32) NOT NULL,
    name VARCHAR(100) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_lumicine_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_permissions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(100) NOT NULL,
    name VARCHAR(150) NOT NULL,
    module VARCHAR(50) NOT NULL,
    description VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_lumicine_permissions_code (code),
    KEY idx_lumicine_permissions_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_role_permissions (
    role_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id)
        REFERENCES lumicine_roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_role_permissions_permission FOREIGN KEY (permission_id)
        REFERENCES lumicine_permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_user_roles (
    user_id BIGINT UNSIGNED NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, role_id),
    CONSTRAINT fk_user_roles_user FOREIGN KEY (user_id)
        REFERENCES lumicine_users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_roles_role FOREIGN KEY (role_id)
        REFERENCES lumicine_roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_management_scopes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    department_id INT NULL,
    scope_type ENUM('company','department','employee') NOT NULL DEFAULT 'department',
    employee_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_management_scope_user_department (user_id, department_id),
    CONSTRAINT fk_management_scope_user FOREIGN KEY (user_id)
        REFERENCES lumicine_users(id) ON DELETE CASCADE,
    CONSTRAINT fk_management_scope_department FOREIGN KEY (department_id)
        REFERENCES phong_ban(id) ON DELETE CASCADE,
    CONSTRAINT fk_management_scope_employee FOREIGN KEY (employee_id)
        REFERENCES nhan_vien(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_activity_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(100) NOT NULL,
    entity_id VARCHAR(100) NULL,
    old_values JSON NULL,
    new_values JSON NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_activity_user_created (user_id, created_at),
    KEY idx_activity_entity (entity_type, entity_id),
    CONSTRAINT fk_activity_log_user FOREIGN KEY (user_id)
        REFERENCES lumicine_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_contracts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id INT NOT NULL,
    contract_type VARCHAR(100) NOT NULL,
    contract_number VARCHAR(100) NULL,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    basic_salary DECIMAL(15,2) NOT NULL DEFAULT 0,
    status ENUM('active','expired','terminated') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contract_number (contract_number),
    KEY idx_contract_employee_status (employee_id, status),
    CONSTRAINT fk_contract_employee FOREIGN KEY (employee_id)
        REFERENCES nhan_vien(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_salary (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id INT NOT NULL,
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    base_salary DECIMAL(15,2) NOT NULL DEFAULT 0,
    workday_salary DECIMAL(15,2) NOT NULL DEFAULT 0,
    overtime_salary DECIMAL(15,2) NOT NULL DEFAULT 0,
    allowance DECIMAL(15,2) NOT NULL DEFAULT 0,
    bonus DECIMAL(15,2) NOT NULL DEFAULT 0,
    deduction DECIMAL(15,2) NOT NULL DEFAULT 0,
    insurance DECIMAL(15,2) NOT NULL DEFAULT 0,
    tax DECIMAL(15,2) NOT NULL DEFAULT 0,
    gross_salary DECIMAL(15,2) NOT NULL DEFAULT 0,
    net_salary DECIMAL(15,2) NOT NULL DEFAULT 0,
    status ENUM('draft','reviewed','locked','paid') NOT NULL DEFAULT 'draft',
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    locked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_salary_employee_period (employee_id, period_start, period_end),
    KEY idx_salary_status_period (status, period_start, period_end),
    CONSTRAINT fk_salary_employee FOREIGN KEY (employee_id)
        REFERENCES nhan_vien(id) ON DELETE RESTRICT,
    CONSTRAINT fk_salary_approver FOREIGN KEY (approved_by)
        REFERENCES lumicine_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_salary_details (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    salary_id BIGINT UNSIGNED NOT NULL,
    item_type ENUM('base','workday','overtime','allowance','bonus','deduction','insurance','tax','net') NOT NULL,
    item_name VARCHAR(150) NOT NULL,
    amount DECIMAL(15,2) NOT NULL DEFAULT 0,
    quantity DECIMAL(12,4) NULL,
    note VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY idx_salary_detail_salary (salary_id),
    CONSTRAINT fk_salary_detail_salary FOREIGN KEY (salary_id)
        REFERENCES lumicine_salary(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_recruitment (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    position_name VARCHAR(150) NOT NULL,
    department_id INT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    description TEXT NULL,
    status ENUM('draft','open','closed','cancelled') NOT NULL DEFAULT 'draft',
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_recruitment_department_status (department_id, status),
    CONSTRAINT fk_recruitment_department FOREIGN KEY (department_id)
        REFERENCES phong_ban(id) ON DELETE SET NULL,
    CONSTRAINT fk_recruitment_creator FOREIGN KEY (created_by)
        REFERENCES lumicine_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_candidates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    recruitment_id BIGINT UNSIGNED NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(30) NULL,
    cv_url VARCHAR(255) NULL,
    status ENUM('new','screening','interview','offered','hired','rejected') NOT NULL DEFAULT 'new',
    interview_at DATETIME NULL,
    evaluation TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_candidate_recruitment_status (recruitment_id, status),
    CONSTRAINT fk_candidate_recruitment FOREIGN KEY (recruitment_id)
        REFERENCES lumicine_recruitment(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_rewards (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id INT NOT NULL,
    decision_title VARCHAR(200) NOT NULL,
    achievement TEXT NULL,
    reward_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
    decision_date DATE NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_reward_employee_date (employee_id, decision_date),
    CONSTRAINT fk_reward_employee FOREIGN KEY (employee_id)
        REFERENCES nhan_vien(id) ON DELETE RESTRICT,
    CONSTRAINT fk_reward_creator FOREIGN KEY (created_by)
        REFERENCES lumicine_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_disciplinary_records (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id INT NOT NULL,
    violation_title VARCHAR(200) NOT NULL,
    violation_description TEXT NULL,
    disciplinary_action VARCHAR(200) NOT NULL,
    decision_date DATE NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_disciplinary_employee_date (employee_id, decision_date),
    CONSTRAINT fk_disciplinary_employee FOREIGN KEY (employee_id)
        REFERENCES nhan_vien(id) ON DELETE RESTRICT,
    CONSTRAINT fk_disciplinary_creator FOREIGN KEY (created_by)
        REFERENCES lumicine_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO lumicine_roles (code, name) VALUES
    ('employee', 'Nhân viên'),
    ('department_deputy', 'Phó phòng'),
    ('department_head', 'Trưởng phòng'),
    ('deputy_director', 'Phó Giám đốc'),
    ('director', 'Giám đốc'),
    ('deputy_chairman', 'Phó Chủ tịch'),
    ('chairman', 'Chủ tịch'),
    ('hr', 'Nhân sự'),
    ('accountant', 'Kế toán')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO lumicine_permissions (code, name, module, description) VALUES
    ('dashboard.view', 'Xem dashboard', 'dashboard', 'Xem dashboard theo phạm vi'),
    ('employees.view', 'Xem nhân viên', 'employees', 'Xem hồ sơ nhân viên theo phạm vi'),
    ('employees.manage', 'Quản lý nhân viên', 'employees', 'Thêm, sửa và ngừng hoạt động nhân viên'),
    ('departments.manage', 'Quản lý phòng ban', 'departments', 'Tạo, sửa và ngừng phòng ban'),
    ('accounts.manage', 'Quản lý tài khoản', 'accounts', 'Tạo và quản lý tài khoản'),
    ('shifts.manage', 'Quản lý phân ca', 'shifts', 'Tạo ca và phân ca'),
    ('attendance.view', 'Xem chấm công', 'attendance', 'Xem dữ liệu chấm công'),
    ('attendance.manage', 'Quản lý chấm công', 'attendance', 'Điều chỉnh dữ liệu chấm công'),
    ('leave.review', 'Xét duyệt nghỉ phép', 'leave', 'Xác nhận hoặc phê duyệt đơn nghỉ phép'),
    ('overtime.review', 'Xét duyệt tăng ca', 'overtime', 'Xác nhận hoặc phê duyệt đơn tăng ca'),
    ('payroll.view', 'Xem bảng lương', 'payroll', 'Xem dữ liệu bảng lương theo phạm vi'),
    ('payroll.manage', 'Quản lý bảng lương', 'payroll', 'Tính toán và quản lý bảng lương'),
    ('payroll.lock', 'Khóa bảng lương', 'payroll', 'Khóa bảng lương sau khi duyệt'),
    ('recruitment.manage', 'Quản lý tuyển dụng', 'recruitment', 'Tạo tin và quản lý ứng viên'),
    ('rewards.manage', 'Quản lý khen thưởng', 'rewards', 'Tạo quyết định khen thưởng'),
    ('disciplinary.manage', 'Quản lý kỷ luật', 'disciplinary', 'Ghi nhận xử lý kỷ luật'),
    ('reports.view', 'Xem báo cáo', 'reports', 'Xem báo cáo nhân sự'),
    ('activity.view', 'Xem nhật ký', 'activity', 'Xem nhật ký hoạt động'),
    ('permissions.manage', 'Quản lý phân quyền', 'permissions', 'Cấp hoặc thu hồi quyền')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    module = VALUES(module),
    description = VALUES(description);

INSERT IGNORE INTO lumicine_user_roles (user_id, role_id)
SELECT u.id, r.id
FROM lumicine_users u
JOIN lumicine_roles r ON r.code = u.role;

-- Default permission matrix. Administrators may revoke or grant permissions later.
INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM lumicine_roles r
JOIN lumicine_permissions p ON (
    r.code = 'employee' AND p.code IN (
        'dashboard.view','attendance.view','payroll.view'
    )
);

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM lumicine_roles r
JOIN lumicine_permissions p ON (
    r.code = 'hr' AND p.code IN (
        'dashboard.view','employees.view','employees.manage','departments.manage','accounts.manage',
        'shifts.manage','attendance.view','attendance.manage','leave.review','overtime.review',
        'reports.view','activity.view','recruitment.manage','rewards.manage','disciplinary.manage'
    )
);

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM lumicine_roles r
JOIN lumicine_permissions p ON (
    r.code = 'accountant' AND p.code IN (
        'dashboard.view','attendance.view','payroll.view','payroll.manage','reports.view'
    )
);

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM lumicine_roles r
JOIN lumicine_permissions p ON (
    r.code IN ('chairman','director') AND p.code IN (
        'dashboard.view','employees.view','employees.manage','departments.manage','accounts.manage',
        'shifts.manage','attendance.view','attendance.manage','leave.review','overtime.review',
        'payroll.view','payroll.manage','payroll.lock','recruitment.manage','rewards.manage',
        'disciplinary.manage','reports.view','activity.view','permissions.manage'
    )
);

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM lumicine_roles r
JOIN lumicine_permissions p ON (
    r.code IN ('deputy_chairman','deputy_director') AND p.code IN (
        'dashboard.view','employees.view','shifts.manage','attendance.view','leave.review',
        'overtime.review','payroll.view','recruitment.manage','rewards.manage','reports.view'
    )
);

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM lumicine_roles r
JOIN lumicine_permissions p ON (
    r.code IN ('department_head','department_deputy') AND p.code IN (
        'dashboard.view','employees.view','shifts.manage','attendance.view','leave.review',
        'overtime.review','recruitment.manage','rewards.manage','disciplinary.manage','reports.view'
    )
);
