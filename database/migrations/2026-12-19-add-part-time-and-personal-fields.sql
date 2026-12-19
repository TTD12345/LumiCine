-- Add Part-time support and personal fields to the existing employee table.
-- Existing rows are preserved and the migration can be rerun.

ALTER TABLE nhan_vien
    MODIFY COLUMN employee_type ENUM('FULLTIME', 'INTERN', 'PARTTIME')
        NOT NULL DEFAULT 'FULLTIME';

DROP PROCEDURE IF EXISTS _them_cot_nhan_vien_parttime;

DELIMITER //

CREATE PROCEDURE _them_cot_nhan_vien_parttime()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nhan_vien'
          AND COLUMN_NAME = 'birth_date'
    ) THEN
        ALTER TABLE nhan_vien ADD COLUMN birth_date DATE NULL AFTER phone_number;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nhan_vien'
          AND COLUMN_NAME = 'gender'
    ) THEN
        ALTER TABLE nhan_vien ADD COLUMN gender VARCHAR(32) NULL AFTER birth_date;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nhan_vien'
          AND COLUMN_NAME = 'permanent_address'
    ) THEN
        ALTER TABLE nhan_vien ADD COLUMN permanent_address VARCHAR(500) NULL AFTER gender;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nhan_vien'
          AND COLUMN_NAME = 'current_address'
    ) THEN
        ALTER TABLE nhan_vien ADD COLUMN current_address VARCHAR(500) NULL AFTER permanent_address;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nhan_vien'
          AND COLUMN_NAME = 'hire_date'
    ) THEN
        ALTER TABLE nhan_vien ADD COLUMN hire_date DATE NULL AFTER current_address;
    END IF;
END//

DELIMITER ;

CALL _them_cot_nhan_vien_parttime();
DROP PROCEDURE _them_cot_nhan_vien_parttime;
