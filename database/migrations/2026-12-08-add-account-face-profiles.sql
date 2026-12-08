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

INSERT INTO lumicine_account_face_profiles
    (account_id, face_descriptor, enrolled_at, updated_at)
SELECT u.id, p.face_descriptor, p.enrolled_at, p.updated_at
FROM lumicine_face_profiles p
JOIN lumicine_users u
  ON u.employee_id = p.employee_id
  OR (
      u.employee_id IS NULL
      AND EXISTS (
          SELECT 1
          FROM employees e
          WHERE e.id = p.employee_id
            AND BINARY e.employee_code = BINARY u.employee_code
      )
  )
ON DUPLICATE KEY UPDATE
    face_descriptor = VALUES(face_descriptor),
    updated_at = VALUES(updated_at);
