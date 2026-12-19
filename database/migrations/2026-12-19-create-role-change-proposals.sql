-- Protected role-change proposals for the 9-role Multi-Role RBAC system.
-- HR proposes; Director approves employee/HR changes; Chairman approves
-- Director/Chairman changes. A reviewer cannot approve their own account.

INSERT INTO quyen (code, name, module, description) VALUES
    ('role_changes.propose', 'Đề xuất thay đổi vai trò', 'accounts', 'HR lập đề xuất thêm, sửa hoặc xóa vai trò'),
    ('role_changes.approve', 'Phê duyệt thay đổi vai trò', 'accounts', 'Giám đốc phê duyệt thay đổi vai trò nhân viên và HR'),
    ('role_changes.approve_chairman', 'Phê duyệt thay đổi vai trò quản trị', 'accounts', 'Chủ tịch phê duyệt thay đổi vai trò Giám đốc hoặc Chủ tịch khác')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    module = VALUES(module),
    description = VALUES(description);

INSERT IGNORE INTO quyen_theo_vai_tro (role_id, permission_id)
SELECT r.id, p.id
FROM vai_tro r
JOIN quyen p ON p.code = 'role_changes.propose'
WHERE r.code = 'hr';

INSERT IGNORE INTO quyen_theo_vai_tro (role_id, permission_id)
SELECT r.id, p.id
FROM vai_tro r
JOIN quyen p ON p.code = 'role_changes.approve'
WHERE r.code = 'director';

INSERT IGNORE INTO quyen_theo_vai_tro (role_id, permission_id)
SELECT r.id, p.id
FROM vai_tro r
JOIN quyen p ON p.code = 'role_changes.approve_chairman'
WHERE r.code = 'chairman';

CREATE TABLE IF NOT EXISTS lumicine_role_change_proposals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    target_user_id BIGINT UNSIGNED NOT NULL,
    proposal_type ENUM('add','update','remove') NOT NULL,
    status ENUM('draft','pending','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    old_roles JSON NOT NULL,
    new_roles JSON NOT NULL,
    old_scope_role VARCHAR(32) NOT NULL,
    new_scope_role VARCHAR(32) NOT NULL,
    proposed_by BIGINT UNSIGNED NOT NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    decision_note VARCHAR(1000) NULL,
    submitted_at DATETIME NULL,
    decided_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_role_change_status_submitted (status, submitted_at, id),
    KEY idx_role_change_target_status (target_user_id, status),
    KEY idx_role_change_proposer (proposed_by, created_at),
    CONSTRAINT fk_role_change_target FOREIGN KEY (target_user_id)
        REFERENCES nguoi_dung(id) ON DELETE RESTRICT,
    CONSTRAINT fk_role_change_creator FOREIGN KEY (proposed_by)
        REFERENCES nguoi_dung(id) ON DELETE RESTRICT,
    CONSTRAINT fk_role_change_reviewer FOREIGN KEY (reviewed_by)
        REFERENCES nguoi_dung(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_role_change_proposal_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    proposal_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(32) NOT NULL,
    status_from VARCHAR(16) NULL,
    status_to VARCHAR(16) NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    details JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_role_change_event_proposal (proposal_id, id),
    KEY idx_role_change_event_actor (actor_user_id, created_at),
    CONSTRAINT fk_role_change_event_proposal FOREIGN KEY (proposal_id)
        REFERENCES lumicine_role_change_proposals(id) ON DELETE CASCADE,
    CONSTRAINT fk_role_change_event_actor FOREIGN KEY (actor_user_id)
        REFERENCES nguoi_dung(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
