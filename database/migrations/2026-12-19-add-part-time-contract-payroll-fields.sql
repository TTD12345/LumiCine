-- Add hourly contract and payroll fields for Part-time employees.
-- Existing Full-time and Intern rows are preserved.

DROP PROCEDURE IF EXISTS _them_cot_parttime_hop_dong_luong;

DELIMITER //

CREATE PROCEDURE _them_cot_parttime_hop_dong_luong()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hop_dong'
          AND COLUMN_NAME = 'hourly_rate'
    ) THEN
        ALTER TABLE hop_dong ADD COLUMN hourly_rate DECIMAL(15,2) NULL AFTER basic_salary;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hop_dong'
          AND COLUMN_NAME = 'hours_per_day'
    ) THEN
        ALTER TABLE hop_dong ADD COLUMN hours_per_day DECIMAL(5,2) NULL AFTER hourly_rate;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hop_dong'
          AND COLUMN_NAME = 'hours_per_week'
    ) THEN
        ALTER TABLE hop_dong ADD COLUMN hours_per_week DECIMAL(5,2) NULL AFTER hours_per_day;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'luong'
          AND COLUMN_NAME = 'hourly_rate'
    ) THEN
        ALTER TABLE luong ADD COLUMN hourly_rate DECIMAL(15,2) NULL AFTER base_salary;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'luong'
          AND COLUMN_NAME = 'worked_hours'
    ) THEN
        ALTER TABLE luong ADD COLUMN worked_hours DECIMAL(12,8) NULL AFTER hourly_rate;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'luong'
          AND COLUMN_NAME = 'employee_type'
    ) THEN
        ALTER TABLE luong ADD COLUMN employee_type VARCHAR(20) NULL AFTER worked_hours;
    END IF;
END//

DELIMITER ;

CALL _them_cot_parttime_hop_dong_luong();
DROP PROCEDURE _them_cot_parttime_hop_dong_luong;

ALTER TABLE luong
    MODIFY COLUMN worked_hours DECIMAL(12,8) NULL;
