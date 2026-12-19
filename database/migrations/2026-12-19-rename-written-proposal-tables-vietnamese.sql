-- Rename proposal tables created by recent LumiCine work to Vietnamese names.
-- Existing rows and foreign keys are preserved. Safe to rerun.

DROP PROCEDURE IF EXISTS _doi_ten_bang_de_xuat_vietnam;

CREATE TEMPORARY TABLE _doi_ten_bang_de_xuat_vietnam_map (
    old_name VARCHAR(64) NOT NULL,
    new_name VARCHAR(64) NOT NULL,
    PRIMARY KEY (old_name),
    UNIQUE KEY uq_doi_ten_bang_de_xuat_vietnam_target (new_name)
);

INSERT INTO _doi_ten_bang_de_xuat_vietnam_map (old_name, new_name) VALUES
    ('lumicine_account_proposals', 'de_xuat_tai_khoan'),
    ('lumicine_account_proposal_events', 'lich_su_de_xuat_tai_khoan'),
    ('lumicine_account_activation_tokens', 'ma_kich_hoat_tai_khoan'),
    ('lumicine_schedule_proposals', 'de_xuat_phan_ca'),
    ('lumicine_schedule_proposal_events', 'lich_su_de_xuat_phan_ca'),
    ('lumicine_role_change_proposals', 'de_xuat_thay_doi_vai_tro'),
    ('lumicine_role_change_proposal_events', 'lich_su_de_xuat_thay_doi_vai_tro');

DELIMITER //

CREATE PROCEDURE _doi_ten_bang_de_xuat_vietnam()
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE old_name VARCHAR(64);
    DECLARE new_name VARCHAR(64);
    DECLARE table_cursor CURSOR FOR
        SELECT mapping.old_name, mapping.new_name
        FROM _doi_ten_bang_de_xuat_vietnam_map mapping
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
                SET MESSAGE_TEXT = 'Xung dot ten bang de xuat';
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

CALL _doi_ten_bang_de_xuat_vietnam();

DROP PROCEDURE _doi_ten_bang_de_xuat_vietnam;
DROP TEMPORARY TABLE _doi_ten_bang_de_xuat_vietnam_map;
