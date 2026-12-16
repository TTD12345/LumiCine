-- Rename all database tables to Vietnamese names without diacritics.
-- This migration changes identifiers only; columns and business rows are preserved.
-- It is safe to rerun: existing target tables are accepted and conflicting
-- old/target pairs stop the migration with an explicit error.

DROP PROCEDURE IF EXISTS _doi_ten_bang_vietnam;

CREATE TEMPORARY TABLE _doi_ten_bang_vietnam_map (
    old_name VARCHAR(64) NOT NULL,
    new_name VARCHAR(64) NOT NULL,
    PRIMARY KEY (old_name),
    UNIQUE KEY uq_doi_ten_bang_vietnam_target (new_name)
);

INSERT INTO _doi_ten_bang_vietnam_map (old_name, new_name) VALUES
    ('employees', 'nhan_vien'),
    ('departments', 'phong_ban'),
    ('shifts', 'ca_lam_viec'),
    ('shift_assignments', 'phan_ca'),
    ('attendance_records', 'cham_cong'),
    ('lumicine_attendance', 'cham_cong_tai_khoan_cu'),
    ('attendance_adjustments', 'dieu_chinh_cham_cong'),
    ('timesheet_summaries', 'tong_hop_cong'),
    ('overtime_requests', 'don_tang_ca'),
    ('lumicine_leave_requests', 'don_nghi_phep'),
    ('lumicine_users', 'nguoi_dung'),
    ('lumicine_roles', 'vai_tro'),
    ('lumicine_permissions', 'quyen'),
    ('lumicine_user_roles', 'vai_tro_theo_nguoi_dung'),
    ('lumicine_role_permissions', 'quyen_theo_vai_tro'),
    ('lumicine_user_permissions', 'quyen_theo_nguoi_dung'),
    ('lumicine_management_scopes', 'pham_vi_quan_ly'),
    ('lumicine_notifications', 'thong_bao'),
    ('lumicine_workflow_events', 'su_kien_quy_trinh'),
    ('lumicine_activity_logs', 'nhat_ky_hoat_dong'),
    ('lumicine_salary', 'luong'),
    ('lumicine_salary_details', 'chi_tiet_luong'),
    ('lumicine_contracts', 'hop_dong'),
    ('lumicine_recruitment', 'tuyen_dung'),
    ('lumicine_candidates', 'ung_vien'),
    ('lumicine_rewards', 'khen_thuong'),
    ('lumicine_disciplinary_records', 'ky_luat'),
    ('lumicine_face_profiles', 'ho_so_khuon_mat'),
    ('lumicine_schedule_requirements', 'yeu_cau_ca'),
    ('lumicine_schedule_requirement_positions', 'vi_tri_yeu_cau_ca'),
    ('lumicine_schedule_policy', 'chinh_sach_ca_lam_viec'),
    ('lumicine_schedule_rule_settings', 'cau_hinh_quy_tac_ca'),
    ('lumicine_holidays', 'ngay_nghi'),
    ('lumicine_settings', 'cau_hinh'),
    ('lumicine_ai_permissions', 'quyen_ai'),
    ('lumicine_ai_role_permissions', 'quyen_ai_theo_vai_tro'),
    ('lumicine_ai_user_permissions', 'quyen_ai_theo_nguoi_dung'),
    ('lumicine_ai_data_scopes', 'pham_vi_du_lieu_ai'),
    ('lumicine_ai_field_policies', 'chinh_sach_truong_ai'),
    ('lumicine_ai_consent_records', 'ghi_nhan_dong_y_ai'),
    ('lumicine_ai_access_logs', 'nhat_ky_truy_cap_ai'),
    ('lumicine_ai_system_settings', 'cau_hinh_he_thong_ai');

DELIMITER //

CREATE PROCEDURE _doi_ten_bang_vietnam()
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE old_name VARCHAR(64);
    DECLARE new_name VARCHAR(64);
    DECLARE table_cursor CURSOR FOR
        SELECT mapping.old_name, mapping.new_name
        FROM _doi_ten_bang_vietnam_map mapping
        ORDER BY mapping.old_name;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

    OPEN table_cursor;

    rename_loop: LOOP
        FETCH table_cursor INTO old_name, new_name;
        IF done THEN
            LEAVE rename_loop;
        END IF;

        IF EXISTS (
            SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = old_name
        ) AND EXISTS (
            SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = new_name
        ) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Xung dot ten bang: ca bang cu va bang moi cung ton tai';
        END IF;

        IF EXISTS (
            SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = old_name
        ) THEN
            SET @rename_sql = CONCAT(
                'RENAME TABLE `', old_name, '` TO `', new_name, '`'
            );
            PREPARE rename_statement FROM @rename_sql;
            EXECUTE rename_statement;
            DEALLOCATE PREPARE rename_statement;
        END IF;
    END LOOP;

    CLOSE table_cursor;
END//

DELIMITER ;

CALL _doi_ten_bang_vietnam();

DROP PROCEDURE _doi_ten_bang_vietnam;
DROP TEMPORARY TABLE _doi_ten_bang_vietnam_map;
