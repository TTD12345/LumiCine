-- Create 30 Part-time contracts, 150 assignments, 150 attendance records,
-- and 30 monthly salary records without creating login accounts.

INSERT IGNORE INTO hop_dong (
    employee_id, contract_type, contract_number, start_date, end_date,
    basic_salary, hourly_rate, hours_per_day, hours_per_week, status
)
SELECT id, 'Part-time', contract_number, '2026-10-01', '2027-03-31',
       hourly_rate, hourly_rate, 7, 35, 'active'
FROM (
    SELECT 1 AS sequence, 'PT001' AS employee_code, 'HDPT001' AS contract_number, 42000 AS hourly_rate
    UNION ALL SELECT 2, 'PT002', 'HDPT002', 45000
    UNION ALL SELECT 3, 'PT003', 'HDPT003', 47000
    UNION ALL SELECT 4, 'PT004', 'HDPT004', 49000
    UNION ALL SELECT 5, 'PT005', 'HDPT005', 51000
    UNION ALL SELECT 6, 'PT006', 'HDPT006', 43000
    UNION ALL SELECT 7, 'PT007', 'HDPT007', 46000
    UNION ALL SELECT 8, 'PT008', 'HDPT008', 48000
    UNION ALL SELECT 9, 'PT009', 'HDPT009', 50000
    UNION ALL SELECT 10, 'PT010', 'HDPT010', 52000
    UNION ALL SELECT 11, 'PT011', 'HDPT011', 44000
    UNION ALL SELECT 12, 'PT012', 'HDPT012', 47000
    UNION ALL SELECT 13, 'PT013', 'HDPT013', 49000
    UNION ALL SELECT 14, 'PT014', 'HDPT014', 53000
    UNION ALL SELECT 15, 'PT015', 'HDPT015', 55000
    UNION ALL SELECT 16, 'PT016', 'HDPT016', 45000
    UNION ALL SELECT 17, 'PT017', 'HDPT017', 48000
    UNION ALL SELECT 18, 'PT018', 'HDPT018', 51000
    UNION ALL SELECT 19, 'PT019', 'HDPT019', 54000
    UNION ALL SELECT 20, 'PT020', 'HDPT020', 56000
    UNION ALL SELECT 21, 'PT021', 'HDPT021', 46000
    UNION ALL SELECT 22, 'PT022', 'HDPT022', 49000
    UNION ALL SELECT 23, 'PT023', 'HDPT023', 52000
    UNION ALL SELECT 24, 'PT024', 'HDPT024', 55000
    UNION ALL SELECT 25, 'PT025', 'HDPT025', 58000
    UNION ALL SELECT 26, 'PT026', 'HDPT026', 50000
    UNION ALL SELECT 27, 'PT027', 'HDPT027', 53000
    UNION ALL SELECT 28, 'PT028', 'HDPT028', 56000
    UNION ALL SELECT 29, 'PT029', 'HDPT029', 59000
    UNION ALL SELECT 30, 'PT030', 'HDPT030', 62000
) contract_data
JOIN nhan_vien e ON e.employee_code = contract_data.employee_code
WHERE e.employee_type = 'PARTTIME';

INSERT IGNORE INTO phan_ca (
    employee_id, shift_id, work_date, location, status
)
SELECT e.id,
       schedule.shift_id,
       schedule.work_date,
       CONCAT('Cơ sở demo ', MOD(e.id, 3) + 1),
       'DA_PHAN'
FROM nhan_vien e
CROSS JOIN (
    SELECT 2 AS shift_id, DATE '2026-12-01' AS work_date
    UNION ALL SELECT 3, DATE '2026-12-02'
    UNION ALL SELECT 4, DATE '2026-12-03'
    UNION ALL SELECT 2, DATE '2026-12-04'
    UNION ALL SELECT 3, DATE '2026-12-05'
) schedule
WHERE e.employee_type = 'PARTTIME'
  AND e.employee_code BETWEEN 'PT001' AND 'PT030';

INSERT IGNORE INTO cham_cong (
    employee_id, shift_assignment_id, work_date,
    check_in_at, check_out_at, worked_minutes,
    late_minutes, early_minutes, status
)
SELECT
    a.employee_id,
    a.id,
    a.work_date,
    TIMESTAMPADD(
        MINUTE,
        MOD(a.employee_id + DAYOFMONTH(a.work_date), 5) * 5,
        TIMESTAMP(a.work_date, s.start_at)
    ),
    TIMESTAMPADD(
        MINUTE,
        -MOD(a.employee_id + DAYOFMONTH(a.work_date), 4) * 5,
        TIMESTAMP(
            CASE WHEN s.end_at <= s.start_at THEN DATE_ADD(a.work_date, INTERVAL 1 DAY) ELSE a.work_date END,
            s.end_at
        )
    ),
    TIMESTAMPDIFF(
        MINUTE,
        TIMESTAMPADD(
            MINUTE,
            MOD(a.employee_id + DAYOFMONTH(a.work_date), 5) * 5,
            TIMESTAMP(a.work_date, s.start_at)
        ),
        TIMESTAMPADD(
            MINUTE,
            -MOD(a.employee_id + DAYOFMONTH(a.work_date), 4) * 5,
            TIMESTAMP(
                CASE WHEN s.end_at <= s.start_at THEN DATE_ADD(a.work_date, INTERVAL 1 DAY) ELSE a.work_date END,
                s.end_at
            )
        )
    ),
    MOD(a.employee_id + DAYOFMONTH(a.work_date), 5) * 5,
    MOD(a.employee_id + DAYOFMONTH(a.work_date), 4) * 5,
    'DA_HOAN_THANH'
FROM phan_ca a
JOIN ca_lam_viec s ON s.id = a.shift_id
JOIN nhan_vien e ON e.id = a.employee_id
WHERE e.employee_type = 'PARTTIME'
  AND e.employee_code BETWEEN 'PT001' AND 'PT030'
  AND a.work_date BETWEEN '2026-12-01' AND '2026-12-05';

INSERT IGNORE INTO luong (
    employee_id, period_start, period_end,
    base_salary, hourly_rate, worked_hours, employee_type,
    workday_salary, overtime_salary, allowance, bonus,
    deduction, insurance, tax, gross_salary, net_salary, status
)
SELECT
    e.id,
    '2026-12-01',
    '2026-12-31',
    c.hourly_rate,
    c.hourly_rate,
    COALESCE(worked.worked_minutes, 0) / 60,
    'PARTTIME',
    COALESCE(worked.worked_minutes, 0) / 60 * c.hourly_rate,
    0,
    0,
    0,
    0,
    0,
    0,
    COALESCE(worked.worked_minutes, 0) / 60 * c.hourly_rate,
    COALESCE(worked.worked_minutes, 0) / 60 * c.hourly_rate,
    'draft'
FROM nhan_vien e
JOIN hop_dong c
  ON c.employee_id = e.id
 AND c.status = 'active'
 AND c.contract_number BETWEEN 'HDPT001' AND 'HDPT030'
LEFT JOIN (
    SELECT employee_id, SUM(worked_minutes) AS worked_minutes
    FROM cham_cong
    WHERE work_date BETWEEN '2026-12-01' AND '2026-12-31'
      AND status = 'DA_HOAN_THANH'
      AND check_in_at IS NOT NULL
      AND check_out_at IS NOT NULL
    GROUP BY employee_id
) worked ON worked.employee_id = e.id
WHERE e.employee_type = 'PARTTIME'
  AND e.employee_code BETWEEN 'PT001' AND 'PT030';

UPDATE luong l
JOIN nhan_vien e ON e.id = l.employee_id
JOIN hop_dong c
  ON c.employee_id = e.id
 AND c.status = 'active'
 AND c.contract_number BETWEEN 'HDPT001' AND 'HDPT030'
LEFT JOIN (
    SELECT employee_id, SUM(worked_minutes) AS worked_minutes
    FROM cham_cong
    WHERE work_date BETWEEN '2026-12-01' AND '2026-12-31'
      AND status = 'DA_HOAN_THANH'
      AND check_in_at IS NOT NULL
      AND check_out_at IS NOT NULL
    GROUP BY employee_id
) worked ON worked.employee_id = e.id
SET l.base_salary = c.hourly_rate,
    l.hourly_rate = c.hourly_rate,
    l.worked_hours = COALESCE(worked.worked_minutes, 0) / 60,
    l.employee_type = 'PARTTIME',
    l.workday_salary = COALESCE(worked.worked_minutes, 0) / 60 * c.hourly_rate,
    l.gross_salary = COALESCE(worked.worked_minutes, 0) / 60 * c.hourly_rate,
    l.net_salary = COALESCE(worked.worked_minutes, 0) / 60 * c.hourly_rate
WHERE e.employee_type = 'PARTTIME'
  AND e.employee_code BETWEEN 'PT001' AND 'PT030'
  AND l.period_start = '2026-12-01'
  AND l.period_end = '2026-12-31';
