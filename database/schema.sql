CREATE TABLE IF NOT EXISTS nguoi_dung (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(190) NOT NULL,
    display_name VARCHAR(120) NOT NULL,
    employee_code VARCHAR(32) NULL,
    phone VARCHAR(30) NULL,
    birth_date DATE NULL,
    email VARCHAR(190) NULL,
    hire_date DATE NULL,
    avatar_path VARCHAR(255) NULL,
    profile_updated_at TIMESTAMP NULL DEFAULT NULL,
    work_email VARCHAR(190) NULL,
    gender VARCHAR(32) NULL,
    permanent_address VARCHAR(500) NULL,
    current_address VARCHAR(500) NULL,
    national_id_number VARCHAR(32) NULL,
    national_id_issue_date DATE NULL,
    national_id_issue_place VARCHAR(190) NULL,
    emergency_phone VARCHAR(30) NULL,
    password_hash VARCHAR(255) NOT NULL,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    role ENUM('employee', 'accountant', 'hr', 'chairman') NOT NULL DEFAULT 'employee',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY lumicine_users_username_unique (username),
    UNIQUE KEY lumicine_users_employee_code_unique (employee_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cham_cong_tai_khoan_cu (
CREATE TABLE IF NOT EXISTS lumicine_face_profiles (
    employee_id INT NOT NULL,
    face_descriptor JSON NOT NULL,
    enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (employee_id),
    CONSTRAINT fk_lumicine_face_profile_employee
        FOREIGN KEY (employee_id) REFERENCES nhan_vien(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_account_face_profiles (
    account_id BIGINT UNSIGNED NOT NULL,
    face_descriptor JSON NOT NULL,
    enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (account_id),
    CONSTRAINT fk_lumicine_account_face_profile_user
        FOREIGN KEY (account_id) REFERENCES lumicine_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_attendance (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    attendance_date DATE NOT NULL,
    check_in_at DATETIME NULL,
    check_out_at DATETIME NULL,
    last_punch_type ENUM('check_in', 'check_out') NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY cham_cong_tai_khoan_cu_user_date_unique (user_id, attendance_date),
    CONSTRAINT cham_cong_tai_khoan_cu_user_fk
        FOREIGN KEY (user_id) REFERENCES nguoi_dung (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE nhan_vien
ADD COLUMN loai_nhan_vien ENUM('FULLTIME', 'INTERN')
NOT NULL DEFAULT 'FULLTIME'
AFTER chuc_vu;

CREATE TABLE IF NOT EXISTS thong_bao (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    message VARCHAR(1000) NOT NULL,
    type VARCHAR(32) NOT NULL,
    url VARCHAR(255) NULL,
    entity_type VARCHAR(32) NULL,
    entity_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_notifications_user_read_created (user_id, read_at, created_at),
    KEY idx_notifications_user_type_created (user_id, type, created_at, id),
    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES nguoi_dung(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



