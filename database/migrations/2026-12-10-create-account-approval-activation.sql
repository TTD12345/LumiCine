-- HR account changes require Director approval; new accounts activate through a one-time link.
-- Back up the database before applying this migration.

INSERT INTO lumicine_permissions (code, name, module, description) VALUES
    ('accounts.propose', 'Đề xuất thay đổi tài khoản', 'accounts', 'Lập và theo dõi đề xuất tài khoản nhân viên'),
    ('accounts.approve', 'Phê duyệt thay đổi tài khoản', 'accounts', 'Phê duyệt hoặc từ chối đề xuất tài khoản nhân viên')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    module = VALUES(module),
    description = VALUES(description);

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON p.code = 'accounts.propose'
WHERE r.code = 'hr';

INSERT IGNORE INTO lumicine_role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM lumicine_roles r
JOIN lumicine_permissions p ON p.code = 'accounts.approve'
WHERE r.code = 'director';

CREATE TABLE IF NOT EXISTS lumicine_account_proposals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    proposal_type ENUM('create', 'update') NOT NULL,
    status ENUM('draft', 'pending', 'approved', 'rejected', 'cancelled') NOT NULL DEFAULT 'draft',
    employee_id INT NOT NULL,
    target_user_id BIGINT UNSIGNED NULL,
    proposed_by BIGINT UNSIGNED NOT NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    proposed_changes JSON NOT NULL,
    decision_note VARCHAR(1000) NULL,
    submitted_at DATETIME NULL,
    decided_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_account_proposals_status_submitted (status, submitted_at, id),
    KEY idx_account_proposals_proposer (proposed_by, created_at),
    KEY idx_account_proposals_target (target_user_id, status),
    CONSTRAINT fk_account_proposal_employee FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE RESTRICT,
    CONSTRAINT fk_account_proposal_target FOREIGN KEY (target_user_id)
        REFERENCES lumicine_users(id) ON DELETE SET NULL,
    CONSTRAINT fk_account_proposal_creator FOREIGN KEY (proposed_by)
        REFERENCES lumicine_users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_account_proposal_reviewer FOREIGN KEY (reviewed_by)
        REFERENCES lumicine_users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_account_proposal_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    proposal_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(32) NOT NULL,
    status_from VARCHAR(16) NULL,
    status_to VARCHAR(16) NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    details JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_account_proposal_events_proposal (proposal_id, id),
    KEY idx_account_proposal_events_actor (actor_user_id, created_at),
    CONSTRAINT fk_account_proposal_event_proposal FOREIGN KEY (proposal_id)
        REFERENCES lumicine_account_proposals(id) ON DELETE CASCADE,
    CONSTRAINT fk_account_proposal_event_actor FOREIGN KEY (actor_user_id)
        REFERENCES lumicine_users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_account_activation_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    proposal_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_account_activation_token_hash (token_hash),
    KEY idx_account_activation_user_expiry (user_id, expires_at, used_at),
    CONSTRAINT fk_account_activation_user FOREIGN KEY (user_id)
        REFERENCES lumicine_users(id) ON DELETE CASCADE,
    CONSTRAINT fk_account_activation_proposal FOREIGN KEY (proposal_id)
        REFERENCES lumicine_account_proposals(id) ON DELETE CASCADE,
    CONSTRAINT fk_account_activation_creator FOREIGN KEY (created_by)
        REFERENCES lumicine_users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
