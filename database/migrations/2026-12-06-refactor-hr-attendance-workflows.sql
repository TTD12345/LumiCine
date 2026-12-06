-- Refactor HR, attendance, leave, overtime and scheduling identifiers.
-- Requires MySQL 8.0+ (RENAME COLUMN).
-- Review orphan/duplicate diagnostics before applying. This migration renames
-- existing tables/columns in place and does not delete business rows.

SET @refactor_table_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nhan_vien')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'),
    'RENAME TABLE nhan_vien TO employees',
    IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nhan_vien')
        AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'),
        'SELECT * FROM __resolve_nhan_vien_employees_table_conflict__',
        'SELECT 1'
    )
);
PREPARE refactor_table_statement FROM @refactor_table_sql;
EXECUTE refactor_table_statement;
DEALLOCATE PREPARE refactor_table_statement;

SET @refactor_table_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'phong_ban')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'departments'),
    'RENAME TABLE phong_ban TO departments',
    IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'phong_ban')
        AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'departments'),
        'SELECT * FROM __resolve_phong_ban_departments_table_conflict__',
        'SELECT 1'
    )
);
PREPARE refactor_table_statement FROM @refactor_table_sql;
EXECUTE refactor_table_statement;
DEALLOCATE PREPARE refactor_table_statement;

SET @refactor_table_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ca_lam_viec')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shifts'),
    'RENAME TABLE ca_lam_viec TO shifts',
    IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ca_lam_viec')
        AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shifts'),
        'SELECT * FROM __resolve_ca_lam_viec_shifts_table_conflict__',
        'SELECT 1'
    )
);
PREPARE refactor_table_statement FROM @refactor_table_sql;
EXECUTE refactor_table_statement;
DEALLOCATE PREPARE refactor_table_statement;

SET @refactor_table_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'phan_ca')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shift_assignments'),
    'RENAME TABLE phan_ca TO shift_assignments',
    IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'phan_ca')
        AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shift_assignments'),
        'SELECT * FROM __resolve_phan_ca_shift_assignments_table_conflict__',
        'SELECT 1'
    )
);
PREPARE refactor_table_statement FROM @refactor_table_sql;
EXECUTE refactor_table_statement;
DEALLOCATE PREPARE refactor_table_statement;

SET @refactor_table_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cham_cong')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_records'),
    'RENAME TABLE cham_cong TO attendance_records',
    IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cham_cong')
        AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_records'),
        'SELECT * FROM __resolve_cham_cong_attendance_records_table_conflict__',
        'SELECT 1'
    )
);
PREPARE refactor_table_statement FROM @refactor_table_sql;
EXECUTE refactor_table_statement;
DEALLOCATE PREPARE refactor_table_statement;

SET @refactor_table_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tang_ca')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_requests'),
    'RENAME TABLE tang_ca TO overtime_requests',
    IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tang_ca')
        AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_requests'),
        'SELECT * FROM __resolve_tang_ca_overtime_requests_table_conflict__',
        'SELECT 1'
    )
);
PREPARE refactor_table_statement FROM @refactor_table_sql;
EXECUTE refactor_table_statement;
DEALLOCATE PREPARE refactor_table_statement;

SET @refactor_table_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dieu_chinh_cham_cong')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_adjustments'),
    'RENAME TABLE dieu_chinh_cham_cong TO attendance_adjustments',
    IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dieu_chinh_cham_cong')
        AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_adjustments'),
        'SELECT * FROM __resolve_adjustment_table_conflict__',
        'SELECT 1'
    )
);
PREPARE refactor_table_statement FROM @refactor_table_sql;
EXECUTE refactor_table_statement;
DEALLOCATE PREPARE refactor_table_statement;

SET @refactor_table_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tong_hop_cong')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'timesheet_summaries'),
    'RENAME TABLE tong_hop_cong TO timesheet_summaries',
    IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tong_hop_cong')
        AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'timesheet_summaries'),
        'SELECT * FROM __resolve_timesheet_table_conflict__',
        'SELECT 1'
    )
);
PREPARE refactor_table_statement FROM @refactor_table_sql;
EXECUTE refactor_table_statement;
DEALLOCATE PREPARE refactor_table_statement;

-- Preserve the separate account-keyed history without treating it as canonical.
SET @refactor_table_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lumicine_attendance')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = 'lumicine_legacy_attendance_records'),
    'RENAME TABLE lumicine_attendance TO lumicine_legacy_attendance_records',
    IF(
        EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lumicine_attendance')
        AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = 'lumicine_legacy_attendance_records'),
        'SELECT * FROM __resolve_legacy_attendance_table_conflict__',
        'SELECT 1'
    )
);
PREPARE refactor_table_statement FROM @refactor_table_sql;
EXECUTE refactor_table_statement;
DEALLOCATE PREPARE refactor_table_statement;

DROP TEMPORARY TABLE IF EXISTS _hr_refactor_column_map;
CREATE TEMPORARY TABLE _hr_refactor_column_map (
    table_name VARCHAR(64) NOT NULL,
    old_name VARCHAR(64) NOT NULL,
    new_name VARCHAR(64) NOT NULL,
    PRIMARY KEY (table_name, old_name)
);

INSERT INTO _hr_refactor_column_map (table_name, old_name, new_name) VALUES
    ('employees', 'ma_nhan_vien', 'employee_code'),
    ('employees', 'ho_ten', 'full_name'),
    ('employees', 'chuc_vu', 'position_title'),
    ('employees', 'loai_nhan_vien', 'employee_type'),
    ('employees', 'ma_phong_ban', 'department_id'),
    ('employees', 'so_dien_thoai', 'phone_number'),
    ('employees', 'ngay_nghi_viec', 'termination_date'),
    ('employees', 'trang_thai', 'status'),
    ('departments', 'ten_phong_ban', 'department_name'),
    ('departments', 'mo_ta', 'description'),
    ('departments', 'trang_thai', 'status'),
    ('shifts', 'ten_ca', 'shift_name'),
    ('shifts', 'gio_bat_dau', 'start_at'),
    ('shifts', 'gio_ket_thuc', 'end_at'),
    ('shifts', 'gio_nghi_bat_dau', 'break_start_at'),
    ('shifts', 'gio_nghi_ket_thuc', 'break_end_at'),
    ('shifts', 'so_phut_cho_di_muon', 'late_grace_minutes'),
    ('shifts', 'trang_thai', 'status'),
    ('shift_assignments', 'nhan_vien_id', 'employee_id'),
    ('shift_assignments', 'ca_lam_viec_id', 'shift_id'),
    ('shift_assignments', 'ngay_lam', 'work_date'),
    ('shift_assignments', 'dia_diem', 'location'),
    ('shift_assignments', 'trang_thai', 'status'),
    ('attendance_records', 'nhan_vien_id', 'employee_id'),
    ('attendance_records', 'phan_ca_id', 'shift_assignment_id'),
    ('attendance_records', 'ngay_lam', 'work_date'),
    ('attendance_records', 'thoi_gian_vao', 'check_in_at'),
    ('attendance_records', 'thoi_gian_ra', 'check_out_at'),
    ('attendance_records', 'tong_phut_lam', 'worked_minutes'),
    ('attendance_records', 'so_phut_di_muon', 'late_minutes'),
    ('attendance_records', 'so_phut_ve_som', 'early_minutes'),
    ('attendance_records', 'trang_thai', 'status'),
    ('attendance_adjustments', 'cham_cong_id', 'attendance_record_id'),
    ('attendance_adjustments', 'gio_vao_cu', 'check_in_before_at'),
    ('attendance_adjustments', 'gio_vao_moi', 'check_in_after_at'),
    ('attendance_adjustments', 'gio_ra_cu', 'check_out_before_at'),
    ('attendance_adjustments', 'gio_ra_moi', 'check_out_after_at'),
    ('attendance_adjustments', 'ly_do', 'reason'),
    ('attendance_adjustments', 'nguoi_dieu_chinh_id', 'adjusted_by_employee_id'),
    ('attendance_adjustments', 'ngay_dieu_chinh', 'adjusted_at'),
    ('timesheet_summaries', 'nhan_vien_id', 'employee_id'),
    ('timesheet_summaries', 'thang', 'summary_month'),
    ('timesheet_summaries', 'nam', 'summary_year'),
    ('timesheet_summaries', 'tong_ngay_cong', 'total_work_days'),
    ('timesheet_summaries', 'tong_phut_lam', 'total_worked_minutes'),
    ('timesheet_summaries', 'tong_phut_di_muon', 'total_late_minutes'),
    ('timesheet_summaries', 'tong_phut_ve_som', 'total_early_minutes'),
    ('timesheet_summaries', 'tong_phut_tang_ca', 'total_overtime_minutes'),
    ('timesheet_summaries', 'ngay_tong_hop', 'summarized_at'),
    ('overtime_requests', 'nhan_vien_id', 'employee_id'),
    ('overtime_requests', 'cham_cong_id', 'attendance_record_id'),
    ('overtime_requests', 'gio_bat_dau', 'start_at'),
    ('overtime_requests', 'gio_ket_thuc', 'end_at'),
    ('overtime_requests', 'tong_phut_tang_ca', 'overtime_minutes'),
    ('overtime_requests', 'ly_do', 'reason'),
    ('overtime_requests', 'trang_thai', 'status'),
    ('overtime_requests', 'nguoi_duyet_id', 'reviewer_employee_id'),
    ('lumicine_leave_requests', 'nhan_vien_id', 'employee_id'),
    ('lumicine_leave_requests', 'gio_bat_dau', 'start_at'),
    ('lumicine_leave_requests', 'gio_ket_thuc', 'end_at'),
    ('lumicine_leave_requests', 'loai_nghi', 'leave_type'),
    ('lumicine_leave_requests', 'ly_do', 'reason'),
    ('lumicine_leave_requests', 'trang_thai', 'status'),
    ('lumicine_leave_requests', 'nguoi_duyet_id', 'reviewer_employee_id'),
    ('lumicine_schedule_requirements', 'ca_lam_viec_id', 'shift_id'),
    ('lumicine_schedule_requirements', 'phong_ban_id', 'department_id'),
    ('lumicine_schedule_requirements', 'trang_thai', 'status'),
    ('lumicine_schedule_requirement_positions', 'chuc_vu', 'position_title'),
    ('lumicine_schedule_rule_settings', 'ma_quy_tac', 'rule_code'),
    ('lumicine_schedule_rule_settings', 'trang_thai', 'status'),
    ('lumicine_schedule_rule_settings', 'thu_tu_uu_tien', 'priority_order'),
    ('lumicine_holidays', 'ngay', 'holiday_date'),
    ('lumicine_holidays', 'ten_ngay', 'holiday_name'),
    ('lumicine_holidays', 'loai_ngay', 'day_type');

SET @refactor_column_conflicts = (
    SELECT COUNT(*)
    FROM _hr_refactor_column_map mapping
    INNER JOIN INFORMATION_SCHEMA.COLUMNS old_column
        ON old_column.TABLE_SCHEMA = DATABASE()
       AND old_column.TABLE_NAME = mapping.table_name
       AND old_column.COLUMN_NAME = mapping.old_name
    INNER JOIN INFORMATION_SCHEMA.COLUMNS new_column
        ON new_column.TABLE_SCHEMA = DATABASE()
       AND new_column.TABLE_NAME = mapping.table_name
       AND new_column.COLUMN_NAME = mapping.new_name
);
SET @refactor_column_conflict_sql = IF(
    @refactor_column_conflicts > 0,
    'SELECT * FROM __resolve_column_name_conflict__',
    'SELECT 1'
);
PREPARE refactor_column_conflict_statement FROM @refactor_column_conflict_sql;
EXECUTE refactor_column_conflict_statement;
DEALLOCATE PREPARE refactor_column_conflict_statement;

SET @refactor_table_name = 'employees';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(
        CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
        ORDER BY mapping.old_name SEPARATOR ', '
    )
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (
          SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
          WHERE old_column.TABLE_SCHEMA = DATABASE()
            AND old_column.TABLE_NAME = mapping.table_name
            AND old_column.COLUMN_NAME = mapping.old_name
      )
      AND NOT EXISTS (
          SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
          WHERE new_column.TABLE_SCHEMA = DATABASE()
            AND new_column.TABLE_NAME = mapping.table_name
            AND new_column.COLUMN_NAME = mapping.new_name
      )
);
SET @refactor_sql = IF(
    @refactor_column_clauses IS NULL,
    'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses)
);
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'departments';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'shifts';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'shift_assignments';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'attendance_records';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'attendance_adjustments';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'timesheet_summaries';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'overtime_requests';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'lumicine_leave_requests';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'lumicine_schedule_requirements';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'lumicine_schedule_requirement_positions';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'lumicine_schedule_rule_settings';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

SET @refactor_table_name = 'lumicine_holidays';
SET @refactor_column_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME COLUMN `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_column_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS old_column
                  WHERE old_column.TABLE_SCHEMA = DATABASE()
                    AND old_column.TABLE_NAME = mapping.table_name
                    AND old_column.COLUMN_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS new_column
                      WHERE new_column.TABLE_SCHEMA = DATABASE()
                        AND new_column.TABLE_NAME = mapping.table_name
                        AND new_column.COLUMN_NAME = mapping.new_name)
);
SET @refactor_sql = IF(@refactor_column_clauses IS NULL, 'SELECT 1',
                       CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_column_clauses));
PREPARE refactor_columns_statement FROM @refactor_sql;
EXECUTE refactor_columns_statement;
DEALLOCATE PREPARE refactor_columns_statement;

DROP TEMPORARY TABLE _hr_refactor_column_map;

-- Normalize legacy index names where their definitions are known.
SET @refactor_index_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_records'
              AND INDEX_NAME = 'idx_cham_cong_employee_date')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_records'
                      AND INDEX_NAME = 'idx_attendance_records_employee_work_date'),
    'ALTER TABLE attendance_records
       RENAME INDEX idx_cham_cong_employee_date TO idx_attendance_records_employee_work_date',
    'SELECT 1'
);
PREPARE refactor_index_statement FROM @refactor_index_sql;
EXECUTE refactor_index_statement;
DEALLOCATE PREPARE refactor_index_statement;

SET @refactor_index_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lumicine_leave_requests'
              AND INDEX_NAME = 'idx_leave_employee_period')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lumicine_leave_requests'
                      AND INDEX_NAME = 'idx_lumicine_leave_requests_employee_period'),
    'ALTER TABLE lumicine_leave_requests
       RENAME INDEX idx_leave_employee_period TO idx_lumicine_leave_requests_employee_period',
    'SELECT 1'
);
PREPARE refactor_index_statement FROM @refactor_index_sql;
EXECUTE refactor_index_statement;
DEALLOCATE PREPARE refactor_index_statement;

SET @refactor_index_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_requests'
              AND INDEX_NAME = 'fk_tangca_nhanvien')
    AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_requests'
                      AND INDEX_NAME = 'idx_overtime_requests_employee_id'),
    'ALTER TABLE overtime_requests
       RENAME INDEX fk_tangca_nhanvien TO idx_overtime_requests_employee_id',
    'SELECT 1'
);
PREPARE refactor_index_statement FROM @refactor_index_sql;
EXECUTE refactor_index_statement;
DEALLOCATE PREPARE refactor_index_statement;

DROP TEMPORARY TABLE IF EXISTS _hr_refactor_index_map;
CREATE TEMPORARY TABLE _hr_refactor_index_map (
    table_name VARCHAR(64) NOT NULL,
    old_name VARCHAR(64) NOT NULL,
    new_name VARCHAR(64) NOT NULL,
    PRIMARY KEY (table_name, old_name)
);
INSERT INTO _hr_refactor_index_map (table_name, old_name, new_name) VALUES
    ('employees', 'email', 'uq_employees_email'),
    ('employees', 'fk_nhanvien_phongban', 'idx_employees_department_id'),
    ('shift_assignments', 'fk_phanca_nhanvien', 'idx_shift_assignments_employee_id'),
    ('shift_assignments', 'fk_phanca_calam', 'idx_shift_assignments_shift_id'),
    ('shift_assignments', 'uk_phan_ca', 'uq_shift_assignments_employee_shift_work_date'),
    ('attendance_records', 'fk_chamcong_nhanvien', 'idx_attendance_records_employee_id'),
    ('attendance_records', 'phan_ca_id', 'uq_attendance_records_shift_assignment'),
    ('attendance_adjustments', 'fk_dieuchinh_chamcong', 'idx_attendance_adjustments_attendance_record_id'),
    ('attendance_adjustments', 'fk_dieuchinh_nhanvien', 'idx_attendance_adjustments_adjusted_by_employee_id'),
    ('overtime_requests', 'fk_tangca_chamcong', 'idx_overtime_requests_attendance_record_id'),
    ('overtime_requests', 'fk_tangca_nguoiduyet', 'idx_overtime_requests_reviewer_employee_id'),
    ('lumicine_leave_requests', 'fk_leave_reviewer', 'idx_lumicine_leave_requests_reviewer_employee_id'),
    ('timesheet_summaries', 'uk_tonghop_thang', 'uq_timesheet_summaries_employee_month_year');

SET @refactor_index_conflicts = (
    SELECT COUNT(*)
    FROM _hr_refactor_index_map mapping
    INNER JOIN INFORMATION_SCHEMA.STATISTICS old_index
        ON old_index.TABLE_SCHEMA = DATABASE()
       AND old_index.TABLE_NAME = mapping.table_name
       AND old_index.INDEX_NAME = mapping.old_name
    INNER JOIN INFORMATION_SCHEMA.STATISTICS new_index
        ON new_index.TABLE_SCHEMA = DATABASE()
       AND new_index.TABLE_NAME = mapping.table_name
       AND new_index.INDEX_NAME = mapping.new_name
);
SET @refactor_index_conflict_sql = IF(
    @refactor_index_conflicts > 0,
    'SELECT * FROM __resolve_index_name_conflict__',
    'SELECT 1'
);
PREPARE refactor_index_conflict_statement FROM @refactor_index_conflict_sql;
EXECUTE refactor_index_conflict_statement;
DEALLOCATE PREPARE refactor_index_conflict_statement;

SET @refactor_table_name = 'employees';
SET @refactor_index_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME INDEX `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_index_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS old_index
                  WHERE old_index.TABLE_SCHEMA = DATABASE()
                    AND old_index.TABLE_NAME = mapping.table_name
                    AND old_index.INDEX_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS new_index
                      WHERE new_index.TABLE_SCHEMA = DATABASE()
                        AND new_index.TABLE_NAME = mapping.table_name
                        AND new_index.INDEX_NAME = mapping.new_name)
);
SET @refactor_index_sql = IF(@refactor_index_clauses IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_index_clauses));
PREPARE refactor_index_statement FROM @refactor_index_sql;
EXECUTE refactor_index_statement;
DEALLOCATE PREPARE refactor_index_statement;

SET @refactor_table_name = 'shift_assignments';
SET @refactor_index_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME INDEX `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_index_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS old_index
                  WHERE old_index.TABLE_SCHEMA = DATABASE()
                    AND old_index.TABLE_NAME = mapping.table_name
                    AND old_index.INDEX_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS new_index
                      WHERE new_index.TABLE_SCHEMA = DATABASE()
                        AND new_index.TABLE_NAME = mapping.table_name
                        AND new_index.INDEX_NAME = mapping.new_name)
);
SET @refactor_index_sql = IF(@refactor_index_clauses IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_index_clauses));
PREPARE refactor_index_statement FROM @refactor_index_sql;
EXECUTE refactor_index_statement;
DEALLOCATE PREPARE refactor_index_statement;

SET @refactor_table_name = 'attendance_records';
SET @refactor_index_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME INDEX `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_index_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS old_index
                  WHERE old_index.TABLE_SCHEMA = DATABASE()
                    AND old_index.TABLE_NAME = mapping.table_name
                    AND old_index.INDEX_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS new_index
                      WHERE new_index.TABLE_SCHEMA = DATABASE()
                        AND new_index.TABLE_NAME = mapping.table_name
                        AND new_index.INDEX_NAME = mapping.new_name)
);
SET @refactor_index_sql = IF(@refactor_index_clauses IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_index_clauses));
PREPARE refactor_index_statement FROM @refactor_index_sql;
EXECUTE refactor_index_statement;
DEALLOCATE PREPARE refactor_index_statement;

SET @refactor_table_name = 'attendance_adjustments';
SET @refactor_index_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME INDEX `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_index_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS old_index
                  WHERE old_index.TABLE_SCHEMA = DATABASE()
                    AND old_index.TABLE_NAME = mapping.table_name
                    AND old_index.INDEX_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS new_index
                      WHERE new_index.TABLE_SCHEMA = DATABASE()
                        AND new_index.TABLE_NAME = mapping.table_name
                        AND new_index.INDEX_NAME = mapping.new_name)
);
SET @refactor_index_sql = IF(@refactor_index_clauses IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_index_clauses));
PREPARE refactor_index_statement FROM @refactor_index_sql;
EXECUTE refactor_index_statement;
DEALLOCATE PREPARE refactor_index_statement;

SET @refactor_table_name = 'overtime_requests';
SET @refactor_index_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME INDEX `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_index_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS old_index
                  WHERE old_index.TABLE_SCHEMA = DATABASE()
                    AND old_index.TABLE_NAME = mapping.table_name
                    AND old_index.INDEX_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS new_index
                      WHERE new_index.TABLE_SCHEMA = DATABASE()
                        AND new_index.TABLE_NAME = mapping.table_name
                        AND new_index.INDEX_NAME = mapping.new_name)
);
SET @refactor_index_sql = IF(@refactor_index_clauses IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_index_clauses));
PREPARE refactor_index_statement FROM @refactor_index_sql;
EXECUTE refactor_index_statement;
DEALLOCATE PREPARE refactor_index_statement;

SET @refactor_table_name = 'lumicine_leave_requests';
SET @refactor_index_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME INDEX `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_index_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS old_index
                  WHERE old_index.TABLE_SCHEMA = DATABASE()
                    AND old_index.TABLE_NAME = mapping.table_name
                    AND old_index.INDEX_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS new_index
                      WHERE new_index.TABLE_SCHEMA = DATABASE()
                        AND new_index.TABLE_NAME = mapping.table_name
                        AND new_index.INDEX_NAME = mapping.new_name)
);
SET @refactor_index_sql = IF(@refactor_index_clauses IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_index_clauses));
PREPARE refactor_index_statement FROM @refactor_index_sql;
EXECUTE refactor_index_statement;
DEALLOCATE PREPARE refactor_index_statement;

SET @refactor_table_name = 'timesheet_summaries';
SET @refactor_index_clauses = (
    SELECT GROUP_CONCAT(CONCAT('RENAME INDEX `', mapping.old_name, '` TO `', mapping.new_name, '`')
                        ORDER BY mapping.old_name SEPARATOR ', ')
    FROM _hr_refactor_index_map mapping
    WHERE mapping.table_name = @refactor_table_name
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS old_index
                  WHERE old_index.TABLE_SCHEMA = DATABASE()
                    AND old_index.TABLE_NAME = mapping.table_name
                    AND old_index.INDEX_NAME = mapping.old_name)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS new_index
                      WHERE new_index.TABLE_SCHEMA = DATABASE()
                        AND new_index.TABLE_NAME = mapping.table_name
                        AND new_index.INDEX_NAME = mapping.new_name)
);
SET @refactor_index_sql = IF(@refactor_index_clauses IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_table_name, '` ', @refactor_index_clauses));
PREPARE refactor_index_statement FROM @refactor_index_sql;
EXECUTE refactor_index_statement;
DEALLOCATE PREPARE refactor_index_statement;
DROP TEMPORARY TABLE _hr_refactor_index_map;

SELECT employee_code, COUNT(*) AS duplicate_count
FROM employees
GROUP BY employee_code
HAVING COUNT(*) > 1;

SET @employee_code_index_name = (
    SELECT INDEX_NAME
    FROM INFORMATION_SCHEMA.STATISTICS current_index
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'employees'
      AND COLUMN_NAME = 'employee_code'
      AND NON_UNIQUE = 0
      AND SEQ_IN_INDEX = 1
      AND (
          SELECT COUNT(*)
          FROM INFORMATION_SCHEMA.STATISTICS same_index
          WHERE same_index.TABLE_SCHEMA = DATABASE()
            AND same_index.TABLE_NAME = 'employees'
            AND same_index.INDEX_NAME = current_index.INDEX_NAME
      ) = 1
    LIMIT 1
);
SET @employee_code_index_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'employees'
              AND INDEX_NAME = 'uq_employees_employee_code'
              AND COLUMN_NAME = 'employee_code'
              AND NON_UNIQUE = 0
              AND SEQ_IN_INDEX = 1
              AND (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS target_index
                   WHERE target_index.TABLE_SCHEMA = DATABASE()
                     AND target_index.TABLE_NAME = 'employees'
                     AND target_index.INDEX_NAME = 'uq_employees_employee_code') = 1),
    'SELECT 1',
    IF(
        @employee_code_index_name IS NOT NULL,
        CONCAT('ALTER TABLE employees RENAME INDEX `',
               @employee_code_index_name, '` TO uq_employees_employee_code'),
        'CREATE UNIQUE INDEX uq_employees_employee_code ON employees (employee_code)'
    )
);
PREPARE employee_code_index_statement FROM @employee_code_index_sql;
EXECUTE employee_code_index_statement;
DEALLOCATE PREPARE employee_code_index_statement;

SET @employee_department_index_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
              AND INDEX_NAME = 'idx_employees_department_status'),
    'SELECT 1',
    'CREATE INDEX idx_employees_department_status
       ON employees (department_id, status)'
);
PREPARE employee_department_index_statement FROM @employee_department_index_sql;
EXECUTE employee_department_index_statement;
DEALLOCATE PREPARE employee_department_index_statement;

-- Preserve the employee key's exact type and signedness for the self-reference.
SET @manager_column_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'employees'
              AND COLUMN_NAME = 'manager_employee_id'),
    'SELECT 1',
    CONCAT(
        'ALTER TABLE employees ADD COLUMN manager_employee_id ',
        (SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'id'),
        ' NULL'
    )
);
PREPARE manager_column_statement FROM @manager_column_sql;
EXECUTE manager_column_statement;
DEALLOCATE PREPARE manager_column_statement;

SET @manager_index_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
              AND INDEX_NAME = 'idx_employees_manager_employee_id'),
    'SELECT 1',
    'CREATE INDEX idx_employees_manager_employee_id ON employees (manager_employee_id)'
);
PREPARE manager_index_statement FROM @manager_index_sql;
EXECUTE manager_index_statement;
DEALLOCATE PREPARE manager_index_statement;

-- Replace legacy FK names/policies with the canonical domain relationships.
DROP TEMPORARY TABLE IF EXISTS _hr_refactor_fk_map;
CREATE TEMPORARY TABLE _hr_refactor_fk_map (
    table_name VARCHAR(64) NOT NULL,
    column_name VARCHAR(64) NOT NULL,
    referenced_table VARCHAR(64) NOT NULL,
    referenced_column VARCHAR(64) NOT NULL,
    constraint_name VARCHAR(64) NOT NULL,
    delete_rule VARCHAR(16) NOT NULL,
    PRIMARY KEY (table_name, column_name)
);
INSERT INTO _hr_refactor_fk_map
    (table_name, column_name, referenced_table, referenced_column, constraint_name, delete_rule)
VALUES
    ('employees', 'department_id', 'departments', 'id', 'fk_employees_department_id', 'RESTRICT'),
    ('shift_assignments', 'employee_id', 'employees', 'id', 'fk_shift_assignments_employee_id', 'RESTRICT'),
    ('shift_assignments', 'shift_id', 'shifts', 'id', 'fk_shift_assignments_shift_id', 'RESTRICT'),
    ('attendance_records', 'employee_id', 'employees', 'id', 'fk_attendance_records_employee_id', 'RESTRICT'),
    ('attendance_records', 'shift_assignment_id', 'shift_assignments', 'id', 'fk_attendance_records_shift_assignment_id', 'RESTRICT'),
    ('attendance_adjustments', 'attendance_record_id', 'attendance_records', 'id', 'fk_attendance_adjustments_attendance_record_id', 'RESTRICT'),
    ('attendance_adjustments', 'adjusted_by_employee_id', 'employees', 'id', 'fk_attendance_adjustments_adjusted_by_employee_id', 'RESTRICT'),
    ('overtime_requests', 'employee_id', 'employees', 'id', 'fk_overtime_requests_employee_id', 'RESTRICT'),
    ('overtime_requests', 'attendance_record_id', 'attendance_records', 'id', 'fk_overtime_requests_attendance_record_id', 'RESTRICT'),
    ('overtime_requests', 'reviewer_employee_id', 'employees', 'id', 'fk_overtime_requests_reviewer_employee_id', 'SET NULL'),
    ('lumicine_leave_requests', 'employee_id', 'employees', 'id', 'fk_lumicine_leave_requests_employee_id', 'RESTRICT'),
    ('lumicine_leave_requests', 'reviewer_employee_id', 'employees', 'id', 'fk_lumicine_leave_requests_reviewer_employee_id', 'SET NULL'),
    ('timesheet_summaries', 'employee_id', 'employees', 'id', 'fk_timesheet_summaries_employee_id', 'RESTRICT'),
    ('lumicine_schedule_requirements', 'shift_id', 'shifts', 'id', 'fk_lumicine_schedule_requirements_shift_id', 'RESTRICT'),
    ('lumicine_schedule_requirements', 'department_id', 'departments', 'id', 'fk_lumicine_schedule_requirements_department_id', 'RESTRICT'),
    ('lumicine_users', 'employee_id', 'employees', 'id', 'fk_lumicine_users_employee_id', 'SET NULL');

SET @refactor_fk_table = 'employees';
SET @refactor_fk_drops = (
    SELECT GROUP_CONCAT(DISTINCT CONCAT('DROP FOREIGN KEY `', key_usage.CONSTRAINT_NAME, '`')
                        ORDER BY key_usage.CONSTRAINT_NAME SEPARATOR ', ')
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE key_usage
    INNER JOIN _hr_refactor_fk_map mapping
        ON mapping.table_name = key_usage.TABLE_NAME
       AND mapping.column_name = key_usage.COLUMN_NAME
       AND mapping.referenced_table = key_usage.REFERENCED_TABLE_NAME
       AND mapping.referenced_column = key_usage.REFERENCED_COLUMN_NAME
    WHERE key_usage.TABLE_SCHEMA = DATABASE()
      AND mapping.table_name = @refactor_fk_table
      AND key_usage.CONSTRAINT_NAME <> mapping.constraint_name
);
SET @refactor_fk_adds = (
    SELECT GROUP_CONCAT(
        CONCAT('ADD CONSTRAINT `', mapping.constraint_name, '` FOREIGN KEY (`',
               mapping.column_name, '`) REFERENCES `', mapping.referenced_table,
               '` (`', mapping.referenced_column, '`) ON UPDATE CASCADE ON DELETE ',
               mapping.delete_rule)
        ORDER BY mapping.constraint_name SEPARATOR ', '
    )
    FROM _hr_refactor_fk_map mapping
    WHERE mapping.table_name = @refactor_fk_table
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS source_column
                  WHERE source_column.TABLE_SCHEMA = DATABASE()
                    AND source_column.TABLE_NAME = mapping.table_name
                    AND source_column.COLUMN_NAME = mapping.column_name)
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS target_column
                  WHERE target_column.TABLE_SCHEMA = DATABASE()
                    AND target_column.TABLE_NAME = mapping.referenced_table
                    AND target_column.COLUMN_NAME = mapping.referenced_column)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE existing_fk
                      WHERE existing_fk.TABLE_SCHEMA = DATABASE()
                        AND existing_fk.TABLE_NAME = mapping.table_name
                        AND existing_fk.COLUMN_NAME = mapping.column_name
                        AND existing_fk.REFERENCED_TABLE_NAME = mapping.referenced_table
                        AND existing_fk.REFERENCED_COLUMN_NAME = mapping.referenced_column
                        AND existing_fk.CONSTRAINT_NAME = mapping.constraint_name)
);
SET @refactor_fk_sql = IF(
    @refactor_fk_drops IS NULL AND @refactor_fk_adds IS NULL,
    'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_fk_table, '` ',
           COALESCE(@refactor_fk_drops, ''),
           IF(@refactor_fk_drops IS NOT NULL AND @refactor_fk_adds IS NOT NULL, ', ', ''),
           COALESCE(@refactor_fk_adds, ''))
);
PREPARE refactor_fk_statement FROM @refactor_fk_sql;
EXECUTE refactor_fk_statement;
DEALLOCATE PREPARE refactor_fk_statement;

SET @refactor_fk_table = 'shift_assignments';
SET @refactor_fk_drops = (
    SELECT GROUP_CONCAT(DISTINCT CONCAT('DROP FOREIGN KEY `', key_usage.CONSTRAINT_NAME, '`')
                        ORDER BY key_usage.CONSTRAINT_NAME SEPARATOR ', ')
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE key_usage
    INNER JOIN _hr_refactor_fk_map mapping
        ON mapping.table_name = key_usage.TABLE_NAME
       AND mapping.column_name = key_usage.COLUMN_NAME
       AND mapping.referenced_table = key_usage.REFERENCED_TABLE_NAME
       AND mapping.referenced_column = key_usage.REFERENCED_COLUMN_NAME
    WHERE key_usage.TABLE_SCHEMA = DATABASE()
      AND mapping.table_name = @refactor_fk_table
      AND key_usage.CONSTRAINT_NAME <> mapping.constraint_name
);
SET @refactor_fk_adds = (
    SELECT GROUP_CONCAT(CONCAT('ADD CONSTRAINT `', mapping.constraint_name, '` FOREIGN KEY (`',
                               mapping.column_name, '`) REFERENCES `', mapping.referenced_table,
                               '` (`', mapping.referenced_column,
                               '`) ON UPDATE CASCADE ON DELETE ', mapping.delete_rule)
                        ORDER BY mapping.constraint_name SEPARATOR ', ')
    FROM _hr_refactor_fk_map mapping
    WHERE mapping.table_name = @refactor_fk_table
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS source_column
                  WHERE source_column.TABLE_SCHEMA = DATABASE()
                    AND source_column.TABLE_NAME = mapping.table_name
                    AND source_column.COLUMN_NAME = mapping.column_name)
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS target_column
                  WHERE target_column.TABLE_SCHEMA = DATABASE()
                    AND target_column.TABLE_NAME = mapping.referenced_table
                    AND target_column.COLUMN_NAME = mapping.referenced_column)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE existing_fk
                      WHERE existing_fk.TABLE_SCHEMA = DATABASE()
                        AND existing_fk.TABLE_NAME = mapping.table_name
                        AND existing_fk.COLUMN_NAME = mapping.column_name
                        AND existing_fk.REFERENCED_TABLE_NAME = mapping.referenced_table
                        AND existing_fk.REFERENCED_COLUMN_NAME = mapping.referenced_column
                        AND existing_fk.CONSTRAINT_NAME = mapping.constraint_name)
);
SET @refactor_fk_sql = IF(@refactor_fk_drops IS NULL AND @refactor_fk_adds IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_fk_table, '` ', COALESCE(@refactor_fk_drops, ''),
           IF(@refactor_fk_drops IS NOT NULL AND @refactor_fk_adds IS NOT NULL, ', ', ''),
           COALESCE(@refactor_fk_adds, '')));
PREPARE refactor_fk_statement FROM @refactor_fk_sql;
EXECUTE refactor_fk_statement;
DEALLOCATE PREPARE refactor_fk_statement;

SET @refactor_fk_table = 'attendance_records';
SET @refactor_fk_drops = (
    SELECT GROUP_CONCAT(DISTINCT CONCAT('DROP FOREIGN KEY `', key_usage.CONSTRAINT_NAME, '`')
                        ORDER BY key_usage.CONSTRAINT_NAME SEPARATOR ', ')
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE key_usage
    INNER JOIN _hr_refactor_fk_map mapping
        ON mapping.table_name = key_usage.TABLE_NAME
       AND mapping.column_name = key_usage.COLUMN_NAME
       AND mapping.referenced_table = key_usage.REFERENCED_TABLE_NAME
       AND mapping.referenced_column = key_usage.REFERENCED_COLUMN_NAME
    WHERE key_usage.TABLE_SCHEMA = DATABASE()
      AND mapping.table_name = @refactor_fk_table
      AND key_usage.CONSTRAINT_NAME <> mapping.constraint_name
);
SET @refactor_fk_adds = (
    SELECT GROUP_CONCAT(CONCAT('ADD CONSTRAINT `', mapping.constraint_name, '` FOREIGN KEY (`',
                               mapping.column_name, '`) REFERENCES `', mapping.referenced_table,
                               '` (`', mapping.referenced_column,
                               '`) ON UPDATE CASCADE ON DELETE ', mapping.delete_rule)
                        ORDER BY mapping.constraint_name SEPARATOR ', ')
    FROM _hr_refactor_fk_map mapping
    WHERE mapping.table_name = @refactor_fk_table
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS source_column
                  WHERE source_column.TABLE_SCHEMA = DATABASE()
                    AND source_column.TABLE_NAME = mapping.table_name
                    AND source_column.COLUMN_NAME = mapping.column_name)
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS target_column
                  WHERE target_column.TABLE_SCHEMA = DATABASE()
                    AND target_column.TABLE_NAME = mapping.referenced_table
                    AND target_column.COLUMN_NAME = mapping.referenced_column)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE existing_fk
                      WHERE existing_fk.TABLE_SCHEMA = DATABASE()
                        AND existing_fk.TABLE_NAME = mapping.table_name
                        AND existing_fk.COLUMN_NAME = mapping.column_name
                        AND existing_fk.REFERENCED_TABLE_NAME = mapping.referenced_table
                        AND existing_fk.REFERENCED_COLUMN_NAME = mapping.referenced_column
                        AND existing_fk.CONSTRAINT_NAME = mapping.constraint_name)
);
SET @refactor_fk_sql = IF(@refactor_fk_drops IS NULL AND @refactor_fk_adds IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_fk_table, '` ', COALESCE(@refactor_fk_drops, ''),
           IF(@refactor_fk_drops IS NOT NULL AND @refactor_fk_adds IS NOT NULL, ', ', ''),
           COALESCE(@refactor_fk_adds, '')));
PREPARE refactor_fk_statement FROM @refactor_fk_sql;
EXECUTE refactor_fk_statement;
DEALLOCATE PREPARE refactor_fk_statement;

SET @refactor_fk_table = 'attendance_adjustments';
SET @refactor_fk_drops = (
    SELECT GROUP_CONCAT(DISTINCT CONCAT('DROP FOREIGN KEY `', key_usage.CONSTRAINT_NAME, '`')
                        ORDER BY key_usage.CONSTRAINT_NAME SEPARATOR ', ')
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE key_usage
    INNER JOIN _hr_refactor_fk_map mapping
        ON mapping.table_name = key_usage.TABLE_NAME
       AND mapping.column_name = key_usage.COLUMN_NAME
       AND mapping.referenced_table = key_usage.REFERENCED_TABLE_NAME
       AND mapping.referenced_column = key_usage.REFERENCED_COLUMN_NAME
    WHERE key_usage.TABLE_SCHEMA = DATABASE()
      AND mapping.table_name = @refactor_fk_table
      AND key_usage.CONSTRAINT_NAME <> mapping.constraint_name
);
SET @refactor_fk_adds = (
    SELECT GROUP_CONCAT(CONCAT('ADD CONSTRAINT `', mapping.constraint_name, '` FOREIGN KEY (`',
                               mapping.column_name, '`) REFERENCES `', mapping.referenced_table,
                               '` (`', mapping.referenced_column,
                               '`) ON UPDATE CASCADE ON DELETE ', mapping.delete_rule)
                        ORDER BY mapping.constraint_name SEPARATOR ', ')
    FROM _hr_refactor_fk_map mapping
    WHERE mapping.table_name = @refactor_fk_table
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS source_column
                  WHERE source_column.TABLE_SCHEMA = DATABASE()
                    AND source_column.TABLE_NAME = mapping.table_name
                    AND source_column.COLUMN_NAME = mapping.column_name)
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS target_column
                  WHERE target_column.TABLE_SCHEMA = DATABASE()
                    AND target_column.TABLE_NAME = mapping.referenced_table
                    AND target_column.COLUMN_NAME = mapping.referenced_column)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE existing_fk
                      WHERE existing_fk.TABLE_SCHEMA = DATABASE()
                        AND existing_fk.TABLE_NAME = mapping.table_name
                        AND existing_fk.COLUMN_NAME = mapping.column_name
                        AND existing_fk.REFERENCED_TABLE_NAME = mapping.referenced_table
                        AND existing_fk.REFERENCED_COLUMN_NAME = mapping.referenced_column
                        AND existing_fk.CONSTRAINT_NAME = mapping.constraint_name)
);
SET @refactor_fk_sql = IF(@refactor_fk_drops IS NULL AND @refactor_fk_adds IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_fk_table, '` ', COALESCE(@refactor_fk_drops, ''),
           IF(@refactor_fk_drops IS NOT NULL AND @refactor_fk_adds IS NOT NULL, ', ', ''),
           COALESCE(@refactor_fk_adds, '')));
PREPARE refactor_fk_statement FROM @refactor_fk_sql;
EXECUTE refactor_fk_statement;
DEALLOCATE PREPARE refactor_fk_statement;

SET @refactor_fk_table = 'overtime_requests';
SET @refactor_fk_drops = (
    SELECT GROUP_CONCAT(DISTINCT CONCAT('DROP FOREIGN KEY `', key_usage.CONSTRAINT_NAME, '`')
                        ORDER BY key_usage.CONSTRAINT_NAME SEPARATOR ', ')
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE key_usage
    INNER JOIN _hr_refactor_fk_map mapping
        ON mapping.table_name = key_usage.TABLE_NAME
       AND mapping.column_name = key_usage.COLUMN_NAME
       AND mapping.referenced_table = key_usage.REFERENCED_TABLE_NAME
       AND mapping.referenced_column = key_usage.REFERENCED_COLUMN_NAME
    WHERE key_usage.TABLE_SCHEMA = DATABASE()
      AND mapping.table_name = @refactor_fk_table
      AND key_usage.CONSTRAINT_NAME <> mapping.constraint_name
);
SET @refactor_fk_adds = (
    SELECT GROUP_CONCAT(CONCAT('ADD CONSTRAINT `', mapping.constraint_name, '` FOREIGN KEY (`',
                               mapping.column_name, '`) REFERENCES `', mapping.referenced_table,
                               '` (`', mapping.referenced_column,
                               '`) ON UPDATE CASCADE ON DELETE ', mapping.delete_rule)
                        ORDER BY mapping.constraint_name SEPARATOR ', ')
    FROM _hr_refactor_fk_map mapping
    WHERE mapping.table_name = @refactor_fk_table
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS source_column
                  WHERE source_column.TABLE_SCHEMA = DATABASE()
                    AND source_column.TABLE_NAME = mapping.table_name
                    AND source_column.COLUMN_NAME = mapping.column_name)
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS target_column
                  WHERE target_column.TABLE_SCHEMA = DATABASE()
                    AND target_column.TABLE_NAME = mapping.referenced_table
                    AND target_column.COLUMN_NAME = mapping.referenced_column)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE existing_fk
                      WHERE existing_fk.TABLE_SCHEMA = DATABASE()
                        AND existing_fk.TABLE_NAME = mapping.table_name
                        AND existing_fk.COLUMN_NAME = mapping.column_name
                        AND existing_fk.REFERENCED_TABLE_NAME = mapping.referenced_table
                        AND existing_fk.REFERENCED_COLUMN_NAME = mapping.referenced_column
                        AND existing_fk.CONSTRAINT_NAME = mapping.constraint_name)
);
SET @refactor_fk_sql = IF(@refactor_fk_drops IS NULL AND @refactor_fk_adds IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_fk_table, '` ', COALESCE(@refactor_fk_drops, ''),
           IF(@refactor_fk_drops IS NOT NULL AND @refactor_fk_adds IS NOT NULL, ', ', ''),
           COALESCE(@refactor_fk_adds, '')));
PREPARE refactor_fk_statement FROM @refactor_fk_sql;
EXECUTE refactor_fk_statement;
DEALLOCATE PREPARE refactor_fk_statement;

SET @refactor_fk_table = 'lumicine_leave_requests';
SET @refactor_fk_drops = (
    SELECT GROUP_CONCAT(DISTINCT CONCAT('DROP FOREIGN KEY `', key_usage.CONSTRAINT_NAME, '`')
                        ORDER BY key_usage.CONSTRAINT_NAME SEPARATOR ', ')
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE key_usage
    INNER JOIN _hr_refactor_fk_map mapping
        ON mapping.table_name = key_usage.TABLE_NAME
       AND mapping.column_name = key_usage.COLUMN_NAME
       AND mapping.referenced_table = key_usage.REFERENCED_TABLE_NAME
       AND mapping.referenced_column = key_usage.REFERENCED_COLUMN_NAME
    WHERE key_usage.TABLE_SCHEMA = DATABASE()
      AND mapping.table_name = @refactor_fk_table
      AND key_usage.CONSTRAINT_NAME <> mapping.constraint_name
);
SET @refactor_fk_adds = (
    SELECT GROUP_CONCAT(CONCAT('ADD CONSTRAINT `', mapping.constraint_name, '` FOREIGN KEY (`',
                               mapping.column_name, '`) REFERENCES `', mapping.referenced_table,
                               '` (`', mapping.referenced_column,
                               '`) ON UPDATE CASCADE ON DELETE ', mapping.delete_rule)
                        ORDER BY mapping.constraint_name SEPARATOR ', ')
    FROM _hr_refactor_fk_map mapping
    WHERE mapping.table_name = @refactor_fk_table
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS source_column
                  WHERE source_column.TABLE_SCHEMA = DATABASE()
                    AND source_column.TABLE_NAME = mapping.table_name
                    AND source_column.COLUMN_NAME = mapping.column_name)
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS target_column
                  WHERE target_column.TABLE_SCHEMA = DATABASE()
                    AND target_column.TABLE_NAME = mapping.referenced_table
                    AND target_column.COLUMN_NAME = mapping.referenced_column)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE existing_fk
                      WHERE existing_fk.TABLE_SCHEMA = DATABASE()
                        AND existing_fk.TABLE_NAME = mapping.table_name
                        AND existing_fk.COLUMN_NAME = mapping.column_name
                        AND existing_fk.REFERENCED_TABLE_NAME = mapping.referenced_table
                        AND existing_fk.REFERENCED_COLUMN_NAME = mapping.referenced_column
                        AND existing_fk.CONSTRAINT_NAME = mapping.constraint_name)
);
SET @refactor_fk_sql = IF(@refactor_fk_drops IS NULL AND @refactor_fk_adds IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_fk_table, '` ', COALESCE(@refactor_fk_drops, ''),
           IF(@refactor_fk_drops IS NOT NULL AND @refactor_fk_adds IS NOT NULL, ', ', ''),
           COALESCE(@refactor_fk_adds, '')));
PREPARE refactor_fk_statement FROM @refactor_fk_sql;
EXECUTE refactor_fk_statement;
DEALLOCATE PREPARE refactor_fk_statement;

SET @refactor_fk_table = 'timesheet_summaries';
SET @refactor_fk_drops = (
    SELECT GROUP_CONCAT(DISTINCT CONCAT('DROP FOREIGN KEY `', key_usage.CONSTRAINT_NAME, '`')
                        ORDER BY key_usage.CONSTRAINT_NAME SEPARATOR ', ')
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE key_usage
    INNER JOIN _hr_refactor_fk_map mapping
        ON mapping.table_name = key_usage.TABLE_NAME
       AND mapping.column_name = key_usage.COLUMN_NAME
       AND mapping.referenced_table = key_usage.REFERENCED_TABLE_NAME
       AND mapping.referenced_column = key_usage.REFERENCED_COLUMN_NAME
    WHERE key_usage.TABLE_SCHEMA = DATABASE()
      AND mapping.table_name = @refactor_fk_table
      AND key_usage.CONSTRAINT_NAME <> mapping.constraint_name
);
SET @refactor_fk_adds = (
    SELECT GROUP_CONCAT(CONCAT('ADD CONSTRAINT `', mapping.constraint_name, '` FOREIGN KEY (`',
                               mapping.column_name, '`) REFERENCES `', mapping.referenced_table,
                               '` (`', mapping.referenced_column,
                               '`) ON UPDATE CASCADE ON DELETE ', mapping.delete_rule)
                        ORDER BY mapping.constraint_name SEPARATOR ', ')
    FROM _hr_refactor_fk_map mapping
    WHERE mapping.table_name = @refactor_fk_table
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS source_column
                  WHERE source_column.TABLE_SCHEMA = DATABASE()
                    AND source_column.TABLE_NAME = mapping.table_name
                    AND source_column.COLUMN_NAME = mapping.column_name)
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS target_column
                  WHERE target_column.TABLE_SCHEMA = DATABASE()
                    AND target_column.TABLE_NAME = mapping.referenced_table
                    AND target_column.COLUMN_NAME = mapping.referenced_column)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE existing_fk
                      WHERE existing_fk.TABLE_SCHEMA = DATABASE()
                        AND existing_fk.TABLE_NAME = mapping.table_name
                        AND existing_fk.COLUMN_NAME = mapping.column_name
                        AND existing_fk.REFERENCED_TABLE_NAME = mapping.referenced_table
                        AND existing_fk.REFERENCED_COLUMN_NAME = mapping.referenced_column
                        AND existing_fk.CONSTRAINT_NAME = mapping.constraint_name)
);
SET @refactor_fk_sql = IF(@refactor_fk_drops IS NULL AND @refactor_fk_adds IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_fk_table, '` ', COALESCE(@refactor_fk_drops, ''),
           IF(@refactor_fk_drops IS NOT NULL AND @refactor_fk_adds IS NOT NULL, ', ', ''),
           COALESCE(@refactor_fk_adds, '')));
PREPARE refactor_fk_statement FROM @refactor_fk_sql;
EXECUTE refactor_fk_statement;
DEALLOCATE PREPARE refactor_fk_statement;

SET @refactor_fk_table = 'lumicine_schedule_requirements';
SET @refactor_fk_drops = (
    SELECT GROUP_CONCAT(DISTINCT CONCAT('DROP FOREIGN KEY `', key_usage.CONSTRAINT_NAME, '`')
                        ORDER BY key_usage.CONSTRAINT_NAME SEPARATOR ', ')
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE key_usage
    INNER JOIN _hr_refactor_fk_map mapping
        ON mapping.table_name = key_usage.TABLE_NAME
       AND mapping.column_name = key_usage.COLUMN_NAME
       AND mapping.referenced_table = key_usage.REFERENCED_TABLE_NAME
       AND mapping.referenced_column = key_usage.REFERENCED_COLUMN_NAME
    WHERE key_usage.TABLE_SCHEMA = DATABASE()
      AND mapping.table_name = @refactor_fk_table
      AND key_usage.CONSTRAINT_NAME <> mapping.constraint_name
);
SET @refactor_fk_adds = (
    SELECT GROUP_CONCAT(CONCAT('ADD CONSTRAINT `', mapping.constraint_name, '` FOREIGN KEY (`',
                               mapping.column_name, '`) REFERENCES `', mapping.referenced_table,
                               '` (`', mapping.referenced_column,
                               '`) ON UPDATE CASCADE ON DELETE ', mapping.delete_rule)
                        ORDER BY mapping.constraint_name SEPARATOR ', ')
    FROM _hr_refactor_fk_map mapping
    WHERE mapping.table_name = @refactor_fk_table
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS source_column
                  WHERE source_column.TABLE_SCHEMA = DATABASE()
                    AND source_column.TABLE_NAME = mapping.table_name
                    AND source_column.COLUMN_NAME = mapping.column_name)
      AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS target_column
                  WHERE target_column.TABLE_SCHEMA = DATABASE()
                    AND target_column.TABLE_NAME = mapping.referenced_table
                    AND target_column.COLUMN_NAME = mapping.referenced_column)
      AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE existing_fk
                      WHERE existing_fk.TABLE_SCHEMA = DATABASE()
                        AND existing_fk.TABLE_NAME = mapping.table_name
                        AND existing_fk.COLUMN_NAME = mapping.column_name
                        AND existing_fk.REFERENCED_TABLE_NAME = mapping.referenced_table
                        AND existing_fk.REFERENCED_COLUMN_NAME = mapping.referenced_column
                        AND existing_fk.CONSTRAINT_NAME = mapping.constraint_name)
);
SET @refactor_fk_sql = IF(@refactor_fk_drops IS NULL AND @refactor_fk_adds IS NULL, 'SELECT 1',
    CONCAT('ALTER TABLE `', @refactor_fk_table, '` ', COALESCE(@refactor_fk_drops, ''),
           IF(@refactor_fk_drops IS NOT NULL AND @refactor_fk_adds IS NOT NULL, ', ', ''),
           COALESCE(@refactor_fk_adds, '')));
PREPARE refactor_fk_statement FROM @refactor_fk_sql;
EXECUTE refactor_fk_statement;
DEALLOCATE PREPARE refactor_fk_statement;
DROP TEMPORARY TABLE _hr_refactor_fk_map;

SET @manager_fk_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
              AND COLUMN_NAME = 'manager_employee_id'
              AND REFERENCED_TABLE_NAME = 'employees'
              AND REFERENCED_COLUMN_NAME = 'id'),
    'SELECT 1',
    'ALTER TABLE employees
       ADD CONSTRAINT fk_employees_manager_employee_id
       FOREIGN KEY (manager_employee_id) REFERENCES employees(id)
       ON UPDATE CASCADE ON DELETE SET NULL'
);
PREPARE manager_fk_statement FROM @manager_fk_sql;
EXECUTE manager_fk_statement;
DEALLOCATE PREPARE manager_fk_statement;

-- Validate attendance identity before enforcing one record per assignment.
SET @refactor_diagnostics_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_records'),
    'SELECT shift_assignment_id, COUNT(*) AS duplicate_count
     FROM attendance_records
     WHERE shift_assignment_id IS NOT NULL
     GROUP BY shift_assignment_id
     HAVING COUNT(*) > 1',
    'SELECT 1'
);
PREPARE refactor_diagnostics_statement FROM @refactor_diagnostics_sql;
EXECUTE refactor_diagnostics_statement;
DEALLOCATE PREPARE refactor_diagnostics_statement;

SET @refactor_diagnostics_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_records'),
    'SELECT employee_id, work_date, COUNT(*) AS duplicate_count
     FROM attendance_records
     WHERE shift_assignment_id IS NULL
     GROUP BY employee_id, work_date
     HAVING COUNT(*) > 1',
    'SELECT 1'
);
PREPARE refactor_diagnostics_statement FROM @refactor_diagnostics_sql;
EXECUTE refactor_diagnostics_statement;
DEALLOCATE PREPARE refactor_diagnostics_statement;

SET @attendance_assignment_index_sql = IF(
    NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_records')
    OR EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_records'
                 AND INDEX_NAME = 'uq_attendance_records_shift_assignment'),
    'SELECT 1',
    'CREATE UNIQUE INDEX uq_attendance_records_shift_assignment
       ON attendance_records (shift_assignment_id)'
);
PREPARE attendance_assignment_index_statement FROM @attendance_assignment_index_sql;
EXECUTE attendance_assignment_index_statement;
DEALLOCATE PREPARE attendance_assignment_index_statement;

SET @assignment_employee_date_index_sql = IF(
    NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shift_assignments')
    OR EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shift_assignments'
                 AND INDEX_NAME = 'idx_shift_assignments_employee_work_date'),
    'SELECT 1',
    'CREATE INDEX idx_shift_assignments_employee_work_date
       ON shift_assignments (employee_id, work_date)'
);
PREPARE assignment_employee_date_index_statement FROM @assignment_employee_date_index_sql;
EXECUTE assignment_employee_date_index_statement;
DEALLOCATE PREPARE assignment_employee_date_index_statement;

SET @overtime_employee_status_index_sql = IF(
    NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_requests')
    OR EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_requests'
                 AND INDEX_NAME = 'idx_overtime_requests_employee_status_start'),
    'SELECT 1',
    'CREATE INDEX idx_overtime_requests_employee_status_start
       ON overtime_requests (employee_id, status, start_at)'
);
PREPARE overtime_employee_status_index_statement FROM @overtime_employee_status_index_sql;
EXECUTE overtime_employee_status_index_statement;
DEALLOCATE PREPARE overtime_employee_status_index_statement;

-- Diagnostic output is empty when all employee and attendance references resolve.
SET @refactor_diagnostics_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_records'),
    'SELECT ''attendance_records.employee_id'' AS relation, a.id AS source_id
     FROM attendance_records a
     LEFT JOIN employees e ON e.id = a.employee_id
     WHERE e.id IS NULL',
    'SELECT 1'
);
PREPARE refactor_diagnostics_statement FROM @refactor_diagnostics_sql;
EXECUTE refactor_diagnostics_statement;
DEALLOCATE PREPARE refactor_diagnostics_statement;

SET @refactor_diagnostics_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance_records')
    AND EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shift_assignments'),
    'SELECT ''attendance_records.shift_assignment_id'' AS relation, a.id AS source_id
     FROM attendance_records a
     LEFT JOIN shift_assignments s ON s.id = a.shift_assignment_id
     WHERE a.shift_assignment_id IS NOT NULL AND s.id IS NULL',
    'SELECT 1'
);
PREPARE refactor_diagnostics_statement FROM @refactor_diagnostics_sql;
EXECUTE refactor_diagnostics_statement;
DEALLOCATE PREPARE refactor_diagnostics_statement;

SET @refactor_diagnostics_sql = IF(
    EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_requests'),
    'SELECT ''overtime_requests.employee_id'' AS relation, o.id AS source_id
     FROM overtime_requests o
     LEFT JOIN employees e ON e.id = o.employee_id
     WHERE o.employee_id IS NOT NULL AND e.id IS NULL',
    'SELECT 1'
);
PREPARE refactor_diagnostics_statement FROM @refactor_diagnostics_sql;
EXECUTE refactor_diagnostics_statement;
DEALLOCATE PREPARE refactor_diagnostics_statement;
