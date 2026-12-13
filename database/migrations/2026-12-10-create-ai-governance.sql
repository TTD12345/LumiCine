-- AI governance foundation. Back up the database before applying.

CREATE TABLE IF NOT EXISTS lumicine_ai_permissions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(100) NOT NULL,
    name VARCHAR(150) NOT NULL,
    module VARCHAR(50) NOT NULL,
    description VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_lumicine_ai_permissions_code (code),
    KEY idx_lumicine_ai_permissions_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_ai_role_permissions (
    role_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_ai_role_permissions_role FOREIGN KEY (role_id)
        REFERENCES lumicine_roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_role_permissions_permission FOREIGN KEY (permission_id)
        REFERENCES lumicine_ai_permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_ai_user_permissions (
    user_id BIGINT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    effect ENUM('grant','deny') NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, permission_id),
    CONSTRAINT fk_ai_user_permissions_user FOREIGN KEY (user_id)
        REFERENCES lumicine_users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_user_permissions_permission FOREIGN KEY (permission_id)
        REFERENCES lumicine_ai_permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_ai_data_scopes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    scope_type ENUM('self','department','company','employee') NOT NULL,
    department_id INT NULL,
    employee_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lumicine_ai_data_scope_user (user_id, scope_type),
    CONSTRAINT fk_ai_data_scope_user FOREIGN KEY (user_id)
        REFERENCES lumicine_users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_data_scope_department FOREIGN KEY (department_id)
        REFERENCES departments(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_data_scope_employee FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_ai_field_policies (
    field_key VARCHAR(100) NOT NULL,
    name VARCHAR(150) NOT NULL,
    policy ENUM('allow','mask','deny') NOT NULL DEFAULT 'deny',
    description VARCHAR(255) NULL,
    PRIMARY KEY (field_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_ai_consent_records (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    purpose VARCHAR(100) NOT NULL,
    granted TINYINT(1) NOT NULL DEFAULT 0,
    granted_at DATETIME NULL,
    revoked_at DATETIME NULL,
    source VARCHAR(50) NOT NULL DEFAULT 'website',
    PRIMARY KEY (id),
    UNIQUE KEY uq_lumicine_ai_consent_user_purpose (user_id, purpose),
    KEY idx_lumicine_ai_consent_user_granted (user_id, granted),
    CONSTRAINT fk_ai_consent_user FOREIGN KEY (user_id)
        REFERENCES lumicine_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_ai_access_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    module VARCHAR(50) NOT NULL,
    action VARCHAR(50) NOT NULL,
    data_scope VARCHAR(100) NOT NULL,
    permission_result ENUM('allow','deny') NOT NULL,
    reason VARCHAR(255) NULL,
    question_hash CHAR(64) NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lumicine_ai_access_user_created (user_id, created_at),
    CONSTRAINT fk_ai_access_log_user FOREIGN KEY (user_id)
        REFERENCES lumicine_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO lumicine_ai_permissions (code, name, module, description) VALUES
    ('ai.chat.use', 'Sử dụng AI Assistant', 'ai', 'Sử dụng cổng AI có kiểm soát'),
    ('ai.permissions.manage', 'Quản lý quyền AI', 'ai', 'Cấu hình quyền AI và scope AI'),
    ('ai.attendance.own.read', 'Xem chấm công cá nhân qua AI', 'attendance', 'Tra cứu dữ liệu công cá nhân'),
    ('ai.attendance.department.read', 'Xem chấm công phòng ban qua AI', 'attendance', 'Xem tổng hợp công trong phạm vi phòng ban'),
    ('ai.attendance.company.read', 'Xem chấm công công ty qua AI', 'attendance', 'Xem thống kê công toàn công ty đã tối thiểu hóa'),
    ('ai.leave.own.read', 'Xem nghỉ phép cá nhân qua AI', 'leave', 'Tra cứu quỹ phép và đơn cá nhân'),
    ('ai.leave.department.read', 'Xem nghỉ phép phòng ban qua AI', 'leave', 'Xem tổng hợp nghỉ phép trong phạm vi phòng ban'),
    ('ai.leave.company.read', 'Xem nghỉ phép công ty qua AI', 'leave', 'Xem thống kê nghỉ phép toàn công ty đã tối thiểu hóa'),
    ('ai.overtime.own.read', 'Xem tăng ca cá nhân qua AI', 'overtime', 'Tra cứu lịch sử tăng ca cá nhân'),
    ('ai.overtime.department.read', 'Xem tăng ca phòng ban qua AI', 'overtime', 'Xem tổng hợp tăng ca trong phạm vi phòng ban'),
    ('ai.overtime.company.read', 'Xem tăng ca công ty qua AI', 'overtime', 'Xem thống kê tăng ca toàn công ty đã tối thiểu hóa'),
    ('ai.analytics.attendance', 'Phân tích chấm công qua AI', 'analytics', 'Tạo thống kê tổng hợp chấm công'),
    ('ai.analytics.leave', 'Phân tích nghỉ phép qua AI', 'analytics', 'Tạo thống kê tổng hợp nghỉ phép'),
    ('ai.analytics.overtime', 'Phân tích tăng ca qua AI', 'analytics', 'Tạo thống kê tổng hợp tăng ca'),
    ('ai.documents.read', 'Đọc tài liệu AI đã phê duyệt', 'documents', 'Truy xuất tài liệu nội bộ qua RAG'),
    ('ai.personal.summary', 'Tóm tắt dữ liệu cá nhân qua AI', 'personal', 'Yêu cầu trực tiếp dữ liệu cá nhân đã được đồng ý')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    module = VALUES(module),
    description = VALUES(description),
    is_active = 1;

INSERT IGNORE INTO lumicine_ai_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_ai_permissions p ON
    (r.code = 'employee' AND p.code IN (
        'ai.chat.use','ai.attendance.own.read','ai.leave.own.read','ai.overtime.own.read'
    ))
    OR (r.code = 'department_head' AND p.code IN (
        'ai.chat.use','ai.attendance.own.read','ai.attendance.department.read',
        'ai.leave.own.read','ai.leave.department.read','ai.overtime.own.read','ai.overtime.department.read',
        'ai.analytics.attendance','ai.analytics.leave','ai.analytics.overtime'
    ))
    OR (r.code = 'department_deputy' AND p.code IN (
        'ai.chat.use','ai.attendance.own.read','ai.leave.own.read','ai.overtime.own.read'
    ))
    OR (r.code = 'hr' AND p.code IN (
        'ai.chat.use','ai.permissions.manage','ai.attendance.department.read','ai.attendance.company.read',
        'ai.leave.department.read','ai.leave.company.read','ai.overtime.department.read','ai.overtime.company.read',
        'ai.analytics.attendance','ai.analytics.leave','ai.analytics.overtime','ai.documents.read'
    ))
    OR (r.code = 'director' AND p.code IN (
        'ai.chat.use','ai.permissions.manage','ai.attendance.company.read','ai.leave.company.read',
        'ai.overtime.company.read','ai.analytics.attendance','ai.analytics.leave','ai.analytics.overtime',
        'ai.documents.read'
    ))
    OR (r.code = 'chairman' AND p.code IN (
        'ai.chat.use','ai.attendance.company.read','ai.leave.company.read','ai.overtime.company.read',
        'ai.analytics.attendance','ai.analytics.leave','ai.analytics.overtime','ai.documents.read'
    ))
    OR (r.code = 'accountant' AND p.code IN (
        'ai.chat.use','ai.analytics.attendance','ai.analytics.leave','ai.analytics.overtime'
    ))
    OR (r.code = 'deputy_director' AND p.code IN (
        'ai.chat.use','ai.attendance.department.read','ai.leave.department.read','ai.overtime.department.read',
        'ai.analytics.attendance','ai.analytics.leave','ai.analytics.overtime','ai.documents.read'
    ))
    OR (r.code = 'deputy_chairman' AND p.code IN (
        'ai.chat.use','ai.attendance.company.read','ai.leave.company.read','ai.overtime.company.read',
        'ai.analytics.attendance','ai.analytics.leave','ai.analytics.overtime','ai.documents.read'
    ));

INSERT INTO lumicine_ai_field_policies (field_key, name, policy, description) VALUES
    ('attendance_summary', 'Tổng giờ công', 'allow', 'Tổng hợp công có thể gửi AI'),
    ('leave_balance', 'Quỹ phép còn lại', 'allow', 'Số ngày phép tổng hợp'),
    ('overtime_summary', 'Tổng giờ tăng ca', 'allow', 'Thống kê tăng ca đã tối thiểu hóa'),
    ('full_name', 'Họ tên', 'deny', 'Không gửi PII ra mô hình'),
    ('national_id', 'CCCD/định danh', 'deny', 'Không gửi dữ liệu định danh'),
    ('personal_phone', 'Số điện thoại cá nhân', 'deny', 'Không gửi PII'),
    ('bank_account', 'Tài khoản ngân hàng', 'deny', 'Không gửi dữ liệu tài chính nhạy cảm'),
    ('salary_detail', 'Bảng lương chi tiết', 'deny', 'Không gửi dữ liệu lương chi tiết'),
    ('health_record', 'Hồ sơ sức khỏe', 'deny', 'Không gửi PHI'),
    ('face_image', 'Ảnh khuôn mặt', 'deny', 'Không gửi dữ liệu sinh trắc'),
    ('fingerprint', 'Vân tay', 'deny', 'Không gửi dữ liệu sinh trắc'),
    ('gps_location', 'Tọa độ GPS', 'deny', 'Không gửi vị trí')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    policy = VALUES(policy),
    description = VALUES(description);

DELETE rp
FROM lumicine_ai_role_permissions rp
JOIN lumicine_roles r ON r.id = rp.role_id
JOIN lumicine_ai_permissions p ON p.id = rp.permission_id
WHERE r.code = 'department_head'
  AND p.code IN (
      'ai.attendance.company.read',
      'ai.leave.company.read',
      'ai.overtime.company.read'
  );
