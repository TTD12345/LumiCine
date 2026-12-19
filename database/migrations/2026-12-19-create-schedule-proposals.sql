-- Add HR-to-director schedule proposal workflow.
-- Existing direct assignments remain unchanged.

INSERT INTO quyen (code, name, module, description) VALUES
    ('schedule.propose', 'Đề xuất phân ca', 'schedule', 'HR lập và theo dõi đề xuất phân ca'),
    ('schedule.approve', 'Phê duyệt phân ca', 'schedule', 'Giám đốc xem và xử lý đề xuất phân ca')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    module = VALUES(module),
    description = VALUES(description);

INSERT IGNORE INTO quyen_theo_vai_tro (role_id, permission_id)
SELECT r.id, p.id
FROM vai_tro r
JOIN quyen p ON p.code = 'schedule.propose'
WHERE r.code = 'hr';

INSERT IGNORE INTO quyen_theo_vai_tro (role_id, permission_id)
SELECT r.id, p.id
FROM vai_tro r
JOIN quyen p ON p.code = 'schedule.approve'
WHERE r.code = 'director';

CREATE TABLE IF NOT EXISTS lumicine_schedule_proposals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    proposal_type ENUM('create','update','cancel') NOT NULL,
    status ENUM('draft','pending','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    employee_id INT NOT NULL,
    target_assignment_id INT NULL,
    proposed_by BIGINT UNSIGNED NOT NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    proposed_changes JSON NOT NULL,
    decision_note VARCHAR(1000) NULL,
    submitted_at DATETIME NULL,
    decided_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_schedule_proposals_status_submitted (status, submitted_at, id),
    KEY idx_schedule_proposals_proposer (proposed_by, created_at),
    KEY idx_schedule_proposals_employee (employee_id, status),
    CONSTRAINT fk_schedule_proposal_employee FOREIGN KEY (employee_id)
        REFERENCES nhan_vien(id) ON DELETE RESTRICT,
    CONSTRAINT fk_schedule_proposal_assignment FOREIGN KEY (target_assignment_id)
        REFERENCES phan_ca(id) ON DELETE SET NULL,
    CONSTRAINT fk_schedule_proposal_creator FOREIGN KEY (proposed_by)
        REFERENCES nguoi_dung(id) ON DELETE RESTRICT,
    CONSTRAINT fk_schedule_proposal_reviewer FOREIGN KEY (reviewed_by)
        REFERENCES nguoi_dung(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lumicine_schedule_proposal_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    proposal_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(32) NOT NULL,
    status_from VARCHAR(16) NULL,
    status_to VARCHAR(16) NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    details JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_schedule_proposal_events_proposal (proposal_id, id),
    KEY idx_schedule_proposal_events_actor (actor_user_id, created_at),
    CONSTRAINT fk_schedule_proposal_event_proposal FOREIGN KEY (proposal_id)
        REFERENCES lumicine_schedule_proposals(id) ON DELETE CASCADE,
    CONSTRAINT fk_schedule_proposal_event_actor FOREIGN KEY (actor_user_id)
        REFERENCES nguoi_dung(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
