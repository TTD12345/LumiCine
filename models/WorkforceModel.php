<?php

require_once __DIR__ . '/SchedulePlanningEngine.php';
require_once __DIR__ . '/WorkSchedule.php';
require_once __DIR__ . '/NotificationModel.php';

class WorkforceModel extends BaseModel
{
    private const LEAVE_TYPES = [
        'PHEP_NAM' => 'Phép năm',
        'NGHI_OM' => 'Nghỉ ốm',
        'KHONG_LUONG' => 'Nghỉ không lương',
        'VIEC_RIENG' => 'Việc riêng',
        'KHAC' => 'Khác',
    ];

    public function __construct()
    {
        parent::__construct();
    }

    public function unreadNotificationsCount(int $userId): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM lumicine_notifications
             WHERE user_id = :user_id AND read_at IS NULL'
        );
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    public function listNotifications(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, title, message, type, url,
                    DATE_FORMAT(created_at, \'%Y-%m-%d %H:%i:%s\') AS created_at,
                    read_at IS NULL AS unread
             FROM lumicine_notifications
             WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC
             LIMIT 50'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function searchNotifications(int $userId, array $filters): array
    {
        $categoryTypes = [
            'schedule' => ['schedule', 'schedule_updated', 'schedule_cancelled'],
            'overtime' => ['overtime', 'overtime_pending', 'overtime_approved', 'overtime_rejected'],
            'leave' => ['leave', 'leave_approved', 'leave_rejected'],
            'attendance' => ['attendance', 'attendance_late', 'attendance_missing'],
            'system' => ['system'],
        ];
        $category = $filters['type'] ?? 'all';
        $status = $filters['status'] ?? 'all';
        $search = trim((string) ($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(50, max(1, (int) ($filters['perPage'] ?? 20)));
        if ($category !== 'all' && !isset($categoryTypes[$category])) {
            throw new InvalidArgumentException('Loại thông báo không hợp lệ.');
        }
        if (!in_array($status, ['all', 'unread', 'read'], true)) {
            throw new InvalidArgumentException('Trạng thái thông báo không hợp lệ.');
        }
        if (lumicineUtf8Length($search) > 100) {
            throw new InvalidArgumentException('Từ khóa tìm kiếm quá dài.');
        }

        $conditions = ['user_id = :user_id'];
        $parameters = ['user_id' => $userId];
        if ($category !== 'all') {
            $placeholders = [];
            foreach ($categoryTypes[$category] as $index => $type) {
                $placeholder = 'type_' . $index;
                $placeholders[] = ':' . $placeholder;
                $parameters[$placeholder] = $type;
            }
            $conditions[] = 'type IN (' . implode(', ', $placeholders) . ')';
        }
        if ($status === 'unread') {
            $conditions[] = 'read_at IS NULL';
        } elseif ($status === 'read') {
            $conditions[] = 'read_at IS NOT NULL';
        }
        if ($search !== '') {
            $conditions[] = '(title LIKE :title_search OR message LIKE :message_search)';
            $parameters['title_search'] = '%' . $search . '%';
            $parameters['message_search'] = '%' . $search . '%';
        }
        $where = implode(' AND ', $conditions);
        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM lumicine_notifications WHERE ' . $where
        );
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $offset = ($page - 1) * $perPage;
        $statement = $this->pdo->prepare(
            'SELECT id, title, message, type, url, entity_type, entity_id,
                    DATE_FORMAT(created_at, \'%Y-%m-%d %H:%i:%s\') AS created_at,
                    read_at IS NULL AS unread
             FROM lumicine_notifications
             WHERE ' . $where . '
             ORDER BY created_at DESC, id DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset
        );
        $statement->execute($parameters);

        return [
            'notifications' => $statement->fetchAll(),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    public function markNotificationsRead(int $userId): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE lumicine_notifications
             SET read_at = CURRENT_TIMESTAMP
             WHERE user_id = :user_id AND read_at IS NULL'
        );
        $statement->execute(['user_id' => $userId]);
    }

    public function markNotificationRead(int $userId, int $notificationId): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE lumicine_notifications
             SET read_at = COALESCE(read_at, CURRENT_TIMESTAMP)
             WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute(['id' => $notificationId, 'user_id' => $userId]);
        if ($statement->rowCount() > 0) {
            return true;
        }

        $check = $this->pdo->prepare(
            'SELECT 1 FROM lumicine_notifications WHERE id = :id AND user_id = :user_id'
        );
        $check->execute(['id' => $notificationId, 'user_id' => $userId]);

        return $check->fetchColumn() !== false;
    }

    public function deleteNotification(int $userId, int $notificationId): bool
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM lumicine_notifications WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute(['id' => $notificationId, 'user_id' => $userId]);

        return $statement->rowCount() > 0;
    }

    public function employeeProfile(int $employeeId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT e.ma_nhan_vien AS employee_code, e.ho_ten AS name,
                    COALESCE(e.chuc_vu, \'\') AS position,
                    COALESCE(d.ten_phong_ban, \'\') AS department,
                    p.birth_date, p.phone, p.email, p.hire_date
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.ma_phong_ban
             LEFT JOIN lumicine_employee_profiles p ON p.employee_id = e.id
             WHERE e.id = :employee_id
             LIMIT 1'
        );
        $statement->execute(['employee_id' => $employeeId]);
        $profile = $statement->fetch();
        if ($profile === false) {
            throw new InvalidArgumentException('Không tìm thấy hồ sơ nhân viên.');
        }

        return $profile;
    }

    public function saveEmployeeProfile(int $employeeId, string $phone, string $email): void
    {
        $phone = trim($phone);
        $email = trim($email);
        if (
            lumicineUtf8Length($phone) > 30
            || ($phone !== '' && preg_match('/^[0-9+().\\s-]+$/', $phone) !== 1)
            || lumicineUtf8Length($email) > 190
            || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)
        ) {
            throw new InvalidArgumentException('Số điện thoại hoặc email không hợp lệ.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_employee_profiles (employee_id, phone, email)
             VALUES (:employee_id, :phone, :email)
             ON DUPLICATE KEY UPDATE phone = VALUES(phone), email = VALUES(email)'
        );
        $statement->execute([
            'employee_id' => $employeeId,
            'phone' => $phone !== '' ? $phone : null,
            'email' => $email !== '' ? $email : null,
        ]);
    }

    public function employeeTimesheet(int $employeeId, int $month, int $year, int $periodStartDay = 1): array
    {
        if (
            $month < 1 || $month > 12 || $year < 2020 || $year > 2100
            || $periodStartDay < 1 || $periodStartDay > 31
        ) {
            throw new InvalidArgumentException('Tháng bảng công không hợp lệ.');
        }

        $periodStart = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $periodStart = $periodStart->setDate(
            $year,
            $month,
            min($periodStartDay, (int) $periodStart->format('t'))
        );
        $nextPeriodStart = $periodStart->modify('first day of next month');
        $nextPeriodStart = $nextPeriodStart->setDate(
            (int) $nextPeriodStart->format('Y'),
            (int) $nextPeriodStart->format('n'),
            min($periodStartDay, (int) $nextPeriodStart->format('t'))
        );
        $periodEnd = $nextPeriodStart->modify('-1 day');

        $employee = $this->employeeScheduleIdentity($employeeId);
        if ($employee !== null && $employee['employee_type'] === WorkSchedule::FULLTIME) {
            return $this->fulltimeEmployeeTimesheet(
                $employeeId,
                $periodStart,
                $nextPeriodStart,
                $periodEnd,
                $employee['termination_date']
            );
        }

        $statement = $this->pdo->prepare(
            'SELECT a.ngay_lam AS date,
                    MIN(s.gio_bat_dau) AS shift_start, MAX(s.gio_ket_thuc) AS shift_end,
                    DATE_FORMAT(MIN(c.thoi_gian_vao), \'%H:%i\') AS check_in,
                    DATE_FORMAT(MAX(c.thoi_gian_ra), \'%H:%i\') AS check_out,
                    COALESCE(SUM(c.tong_phut_lam), 0) AS worked_minutes,
                    COALESCE(MAX(c.so_phut_di_muon), 0) AS late_minutes,
                    COALESCE(MAX(c.so_phut_ve_som), 0) AS early_minutes,
                    MAX(c.trang_thai = \'VANG_MAT\') AS is_absent,
                    EXISTS (
                        SELECT 1 FROM lumicine_leave_requests l
                        WHERE l.nhan_vien_id = a.nhan_vien_id
                          AND l.trang_thai = \'DA_DUYET\'
                          AND DATE(l.gio_bat_dau) <= a.ngay_lam
                          AND DATE(l.gio_ket_thuc) >= a.ngay_lam
                    ) AS approved_leave,
                    COALESCE((
                        SELECT SUM(t.tong_phut_tang_ca)
                        FROM tang_ca t
                        WHERE t.nhan_vien_id = a.nhan_vien_id
                          AND t.trang_thai = \'DA_DUYET\'
                          AND DATE(t.gio_bat_dau) = a.ngay_lam
                    ), 0) AS overtime_minutes
             FROM phan_ca a
             INNER JOIN ca_lam_viec s ON s.id = a.ca_lam_viec_id
             INNER JOIN nhan_vien e ON e.id = a.nhan_vien_id
             LEFT JOIN cham_cong c ON c.phan_ca_id = a.id
             WHERE a.nhan_vien_id = :employee_id
               AND a.trang_thai = \'DA_PHAN\'
               AND e.loai_nhan_vien = \'INTERN\'
               AND a.ngay_lam >= :month_start
               AND a.ngay_lam < :next_month
               AND (e.ngay_nghi_viec IS NULL OR a.ngay_lam < e.ngay_nghi_viec)
             GROUP BY a.nhan_vien_id, a.ngay_lam
             ORDER BY a.ngay_lam DESC'
        );
        $statement->execute([
            'employee_id' => $employeeId,
            'month_start' => $periodStart->format('Y-m-d'),
            'next_month' => $nextPeriodStart->format('Y-m-d'),
        ]);

        $records = $statement->fetchAll();
        $summary = ['work_days' => 0, 'overtime_minutes' => 0, 'leave_days' => 0];
        $today = date('Y-m-d');
        foreach ($records as &$record) {
            $date = (string) $record['date'];
            $record['worked_minutes'] = (int) $record['worked_minutes'];
            $record['late_minutes'] = (int) $record['late_minutes'];
            $record['early_minutes'] = (int) $record['early_minutes'];
            $record['overtime_minutes'] = (int) $record['overtime_minutes'];
            $hasCheckIn = !empty($record['check_in']);
            $hasCheckOut = !empty($record['check_out']);
            if ($hasCheckIn && $hasCheckOut && $record['worked_minutes'] === 0) {
                $checkInTimestamp = strtotime($date . ' ' . $record['check_in']);
                $checkOutTimestamp = strtotime($date . ' ' . $record['check_out']);
                if ($checkOutTimestamp <= $checkInTimestamp) {
                    $checkOutTimestamp += 86400;
                }
                $record['worked_minutes'] = max(
                    0,
                    (int) (($checkOutTimestamp - $checkInTimestamp) / 60)
                );
            }

            if ($record['approved_leave'] && !$hasCheckIn) {
                $record['status'] = 'leave';
                $summary['leave_days']++;
            } elseif (!$hasCheckIn && (int) $record['is_absent'] === 1) {
                $record['status'] = 'absent';
            } elseif ($hasCheckIn && $hasCheckOut) {
                $record['status'] = $record['late_minutes'] > 0
                    ? 'late'
                    : ($record['early_minutes'] > 0 ? 'early' : 'complete');
                $summary['work_days']++;
            } elseif ($hasCheckIn) {
                $record['status'] = $date < $today ? 'incomplete' : 'working';
            } else {
                $record['status'] = 'not_started';
            }
            $summary['overtime_minutes'] += $record['overtime_minutes'];
            $record['shift_start'] = substr((string) $record['shift_start'], 0, 5);
            $record['shift_end'] = substr((string) $record['shift_end'], 0, 5);
            unset($record['approved_leave'], $record['is_absent']);
        }
        unset($record);

        return [
            'records' => $records,
            'summary' => $summary,
            'period' => [
                'start' => $periodStart->format('Y-m-d'),
                'end' => $periodEnd->format('Y-m-d'),
            ],
        ];
    }

    private function fulltimeEmployeeTimesheet(
        int $employeeId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $nextPeriodStart,
        DateTimeImmutable $periodEnd,
        ?string $terminationDate
    ): array {
        $start = $periodStart->format('Y-m-d');
        $end = $periodEnd->format('Y-m-d');
        $attendance = $this->fulltimeAttendanceRecords($start, $end, [$employeeId])[$employeeId] ?? [];
        $leavePeriods = $this->approvedLeavePeriods($start, $end, [$employeeId])[$employeeId] ?? [];
        $overtimeMinutes = $this->overtimeMinutesByDate($employeeId, $start, $end);
        $records = [];
        $summary = ['work_days' => 0, 'overtime_minutes' => 0, 'leave_days' => 0];

        for ($date = $periodStart; $date < $nextPeriodStart; $date = $date->modify('+1 day')) {
            $workDate = $date->format('Y-m-d');
            if ($terminationDate !== null && $workDate >= $terminationDate) {
                continue;
            }
            $record = $this->fulltimeDayRecord(
                $workDate,
                $attendance[$workDate] ?? null,
                $leavePeriods
            );
            if ($record === null) {
                continue;
            }
            $record['overtime_minutes'] = $overtimeMinutes[$workDate] ?? 0;
            if ($record['has_approved_leave'] && !$record['has_check_in']) {
                $summary['leave_days']++;
            }
            if ($record['has_completed_shift']) {
                $summary['work_days']++;
            }
            $summary['overtime_minutes'] += $record['overtime_minutes'];
            $record['status'] = $record['state'];
            $record['approved_leave'] = $record['has_approved_leave'];
            $record['shift_start'] = substr($record['shift_start'], 0, 5);
            $record['shift_end'] = substr($record['shift_end'], 0, 5);
            unset(
                $record['state'],
                $record['is_absent'],
                $record['attendance_status'],
                $record['has_check_in'],
                $record['has_completed_shift'],
                $record['has_approved_leave'],
                $record['full_leave_types']
            );
            $records[] = $record;
        }

        usort($records, static fn (array $left, array $right): int => $right['date'] <=> $left['date']);

        return [
            'records' => $records,
            'summary' => $summary,
            'period' => [
                'start' => $start,
                'end' => $end,
            ],
        ];
    }

    public function findEmployeeIdByCode(?string $employeeCode): ?int
    {
        if ($employeeCode === null || $employeeCode === '') {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT id FROM nhan_vien
             WHERE ma_nhan_vien = :employee_code
               AND trang_thai = 1
             LIMIT 1'
        );
        $statement->execute(['employee_code' => $employeeCode]);
        $employeeId = $statement->fetchColumn();

        return $employeeId === false ? null : (int) $employeeId;
    }

    public function findEmployeeIdByUserEmployeeId(?int $employeeId): ?int
    {
        if ($employeeId === null || $employeeId < 1) {
            return null;
        }
        $statement = $this->pdo->prepare(
            'SELECT id FROM nhan_vien
             WHERE id = :id
               AND trang_thai = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $employeeId]);
        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    public function listEmployees(?array $departmentIds = null, ?array $employeeIds = null): array
    {
        $sql =
            'SELECT e.id, e.ma_nhan_vien AS code, e.ho_ten AS name,
                    COALESCE(e.chuc_vu, \'\') AS position,
                    e.loai_nhan_vien AS employee_type,
                    COALESCE(d.ten_phong_ban, \'\') AS department
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.ma_phong_ban
             WHERE e.trang_thai = 1
               AND (e.ngay_nghi_viec IS NULL OR e.ngay_nghi_viec > CURDATE())';
        $parameters = [];
        if ($departmentIds !== null || $employeeIds !== null) {
            $sql .= $this->employeeScopeClause('e', $departmentIds ?? [], $employeeIds ?? [], $parameters);
        }
        $sql .= ' ORDER BY e.ho_ten';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function listPositions(
        ?array $departmentIds = null,
        ?array $employeeIds = null
    ): array {
        $sql = 'SELECT DISTINCT TRIM(e.chuc_vu) AS position
                FROM nhan_vien e
                WHERE e.chuc_vu IS NOT NULL AND TRIM(e.chuc_vu) <> \'\'';
        $parameters = [];
        if ($departmentIds !== null || $employeeIds !== null) {
            $sql .= $this->employeeScopeClause(
                'e',
                $departmentIds ?? [],
                $employeeIds ?? [],
                $parameters
            );
        }
        $sql .= ' ORDER BY position';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return array_column($statement->fetchAll(), 'position');
    }

    public function employeePosition(int $employeeId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT COALESCE(chuc_vu, \'\') FROM nhan_vien WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $employeeId]);
        $position = $statement->fetchColumn();

        return $position === false ? null : (string) $position;
    }

    public function listManagedEmployees(?array $departmentIds = null, ?array $employeeIds = null): array
    {
        $sql =
            'SELECT e.id, e.ma_nhan_vien AS code, e.ho_ten AS name,
                    COALESCE(e.chuc_vu, \'\') AS position,
                    e.loai_nhan_vien AS employee_type,
                    e.ma_phong_ban AS department_id,
                    COALESCE(d.ten_phong_ban, \'\') AS department,
                    e.ngay_nghi_viec AS termination_date,
                    (e.trang_thai = 1 AND (e.ngay_nghi_viec IS NULL OR e.ngay_nghi_viec > CURDATE())) AS active
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.ma_phong_ban
             WHERE 1=1';
        $parameters = [];
        if ($departmentIds !== null || $employeeIds !== null) {
            $sql .= $this->employeeScopeClause('e', $departmentIds ?? [], $employeeIds ?? [], $parameters);
        }
        $sql .= ' ORDER BY e.trang_thai DESC, e.ma_nhan_vien ASC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function listDepartments(?array $departmentIds = null): array
    {
        $sql =
            'SELECT d.id, d.ten_phong_ban AS name, COUNT(e.id) AS employee_count
             FROM phong_ban d
             LEFT JOIN nhan_vien e ON e.ma_phong_ban = d.id
             WHERE 1=1';
        $parameters = [];
        if ($departmentIds !== null) {
            if ($departmentIds === []) {
                return [];
            }
            $sql .= ' AND d.id IN (' . $this->placeholders('department_scope', $departmentIds, $parameters) . ')';
        }
        $sql .= ' GROUP BY d.id, d.ten_phong_ban ORDER BY d.ten_phong_ban ASC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function saveEmployee(array $data): int
    {
        $id = isset($data['id']) ? filter_var($data['id'], FILTER_VALIDATE_INT) : null;
        $code = $data['code'] ?? null;
        $name = $data['name'] ?? null;
        $position = $data['position'] ?? '';
        $departmentId = $data['departmentId'] ?? null;
        $terminationDate = $data['terminationDate'] ?? null;
        $employeeType = $data['employeeType'] ?? null;

        if (
            ($id !== null && (!$id || $id < 1))
            || !is_string($code)
            || !is_string($name)
            || !is_string($position)
            || ($employeeType !== null && (
                !is_string($employeeType) || !WorkSchedule::isValidEmployeeType($employeeType)
            ))
            || ($terminationDate !== null && !is_string($terminationDate))
            || ($departmentId !== null && $departmentId !== '' && !is_string($departmentId) && !is_int($departmentId))
        ) {
            throw new InvalidArgumentException('Thông tin nhân viên không hợp lệ.');
        }

        $terminationDate = $terminationDate !== null ? trim($terminationDate) : '';
        if ($terminationDate !== '') {
            $this->validateDate($terminationDate);
        }
        $terminationDate = $terminationDate !== '' ? $terminationDate : null;
        $code = trim($code);
        $name = trim($name);
        $position = trim($position);
        if (
            $code === ''
            || lumicineUtf8Length($code) > 32
            || $name === ''
            || lumicineUtf8Length($name) > 100
            || lumicineUtf8Length($position) > 100
        ) {
            throw new InvalidArgumentException('Mã nhân viên, họ tên hoặc chức vụ không hợp lệ.');
        }

        $department = null;
        if ($departmentId !== null && $departmentId !== '') {
            $department = filter_var($departmentId, FILTER_VALIDATE_INT);
            if (!$department || $department < 1) {
                throw new InvalidArgumentException('Phòng ban không hợp lệ.');
            }
            $departmentCheck = $this->pdo->prepare('SELECT id FROM phong_ban WHERE id = :id LIMIT 1');
            $departmentCheck->execute(['id' => $department]);
            if ($departmentCheck->fetchColumn() === false) {
                throw new InvalidArgumentException('Phòng ban không tồn tại.');
            }
        }

        $duplicateSql = 'SELECT id FROM nhan_vien WHERE ma_nhan_vien = :code';
        $duplicateParameters = ['code' => $code];
        if ($id !== null) {
            $duplicateSql .= ' AND id <> :id';
            $duplicateParameters['id'] = $id;
        }
        $duplicate = $this->pdo->prepare($duplicateSql . ' LIMIT 1');
        $duplicate->execute($duplicateParameters);
        if ($duplicate->fetchColumn() !== false) {
            throw new InvalidArgumentException('Mã nhân viên đã được sử dụng.');
        }

        if ($id === null) {
            $employeeType = $employeeType ?? WorkSchedule::FULLTIME;
            $statement = $this->pdo->prepare(
                'INSERT INTO nhan_vien
                    (ma_nhan_vien, ho_ten, chuc_vu, loai_nhan_vien,
                     ma_phong_ban, ngay_nghi_viec, trang_thai)
                 VALUES (:code, :name, :position, :employee_type,
                         :department_id, :termination_date, 1)'
            );
            $statement->execute([
                'code' => $code,
                'name' => $name,
                'position' => $position !== '' ? $position : null,
                'employee_type' => $employeeType,
                'department_id' => $department,
                'termination_date' => $terminationDate,
            ]);

            return (int) $this->pdo->lastInsertId();
        }

        $this->pdo->beginTransaction();
        try {
            $current = $this->pdo->prepare(
                'SELECT ma_nhan_vien, loai_nhan_vien
                 FROM nhan_vien WHERE id = :id LIMIT 1 FOR UPDATE'
            );
            $current->execute(['id' => $id]);
            $currentEmployee = $current->fetch();
            if ($currentEmployee === false) {
                throw new InvalidArgumentException('Không tìm thấy hồ sơ nhân viên.');
            }
            $currentCode = (string) $currentEmployee['ma_nhan_vien'];
            $employeeType = $employeeType ?? (string) $currentEmployee['loai_nhan_vien'];

            if ((string) $currentCode !== $code) {
                $mappedAccount = $this->pdo->prepare(
                    'SELECT id FROM lumicine_users
                     WHERE BINARY employee_code = BINARY :old_code LIMIT 1'
                );
                $mappedAccount->execute(['old_code' => $currentCode]);
                if ($mappedAccount->fetchColumn() !== false) {
                    $codeInUse = $this->pdo->prepare(
                        'SELECT id FROM lumicine_users
                         WHERE employee_code = :new_code LIMIT 1'
                    );
                    $codeInUse->execute(['new_code' => $code]);
                    if ($codeInUse->fetchColumn() !== false) {
                        throw new InvalidArgumentException('Mã nhân viên mới đã được liên kết với tài khoản khác.');
                    }
                    $updateMapping = $this->pdo->prepare(
                        'UPDATE lumicine_users
                         SET employee_code = :new_code,
                             employee_id = :employee_id
                         WHERE BINARY employee_code = BINARY :old_code'
                    );
                    $updateMapping->execute([
                        'new_code' => $code,
                        'employee_id' => $id,
                        'old_code' => $currentCode,
                    ]);
                }
            }

            $statement = $this->pdo->prepare(
                'UPDATE nhan_vien
                 SET ma_nhan_vien = :code, ho_ten = :name, chuc_vu = :position,
                     loai_nhan_vien = :employee_type,
                     ma_phong_ban = :department_id, ngay_nghi_viec = :termination_date
                 WHERE id = :id'
            );
            $statement->execute([
                'code' => $code,
                'name' => $name,
                'position' => $position !== '' ? $position : null,
                'employee_type' => $employeeType,
                'department_id' => $department,
                'termination_date' => $terminationDate,
                'id' => $id,
            ]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return $id;
    }

    public function setEmployeeActive(int $employeeId, bool $active): void
    {
        if ($employeeId < 1) {
            throw new InvalidArgumentException('Nhân viên không hợp lệ.');
        }
        if ($active) {
            $termination = $this->pdo->prepare(
                'SELECT ngay_nghi_viec FROM nhan_vien WHERE id = :id LIMIT 1'
            );
            $termination->execute(['id' => $employeeId]);
            $terminationDate = $termination->fetchColumn();
            if ($terminationDate === false) {
                throw new InvalidArgumentException('Không tìm thấy hồ sơ nhân viên.');
            }
            if ($terminationDate !== null && $terminationDate <= date('Y-m-d')) {
                throw new InvalidArgumentException('Hãy xóa hoặc cập nhật ngày nghỉ việc trước khi kích hoạt nhân viên.');
            }
        }
        $statement = $this->pdo->prepare(
            'UPDATE nhan_vien SET trang_thai = :active WHERE id = :id'
        );
        $statement->execute(['active' => $active ? 1 : 0, 'id' => $employeeId]);
        if ($statement->rowCount() === 0) {
            $exists = $this->pdo->prepare('SELECT id FROM nhan_vien WHERE id = :id LIMIT 1');
            $exists->execute(['id' => $employeeId]);
            if ($exists->fetchColumn() === false) {
                throw new InvalidArgumentException('Không tìm thấy hồ sơ nhân viên.');
            }
        }
    }

    public function saveDepartment(array $data): int
    {
        $id = isset($data['id']) ? filter_var($data['id'], FILTER_VALIDATE_INT) : null;
        $name = $data['name'] ?? null;
        if (($id !== null && (!$id || $id < 1)) || !is_string($name)) {
            throw new InvalidArgumentException('Thông tin phòng ban không hợp lệ.');
        }
        $name = trim($name);
        if ($name === '' || lumicineUtf8Length($name) > 100) {
            throw new InvalidArgumentException('Tên phòng ban phải có tối đa 100 ký tự.');
        }

        $duplicateSql = 'SELECT id FROM phong_ban WHERE ten_phong_ban = :name';
        $duplicateParameters = ['name' => $name];
        if ($id !== null) {
            $duplicateSql .= ' AND id <> :id';
            $duplicateParameters['id'] = $id;
        }
        $duplicate = $this->pdo->prepare($duplicateSql . ' LIMIT 1');
        $duplicate->execute($duplicateParameters);
        if ($duplicate->fetchColumn() !== false) {
            throw new InvalidArgumentException('Tên phòng ban đã được sử dụng.');
        }

        if ($id === null) {
            $statement = $this->pdo->prepare(
                'INSERT INTO phong_ban (ten_phong_ban) VALUES (:name)'
            );
            $statement->execute(['name' => $name]);

            return (int) $this->pdo->lastInsertId();
        }

        $statement = $this->pdo->prepare(
            'UPDATE phong_ban SET ten_phong_ban = :name WHERE id = :id'
        );
        $statement->execute(['name' => $name, 'id' => $id]);
        if ($statement->rowCount() === 0) {
            $exists = $this->pdo->prepare('SELECT id FROM phong_ban WHERE id = :id LIMIT 1');
            $exists->execute(['id' => $id]);
            if ($exists->fetchColumn() === false) {
                throw new InvalidArgumentException('Không tìm thấy phòng ban.');
            }
        }

        return $id;
    }

    public function deleteDepartment(int $departmentId): void
    {
        if ($departmentId < 1) {
            throw new InvalidArgumentException('Phòng ban không hợp lệ.');
        }

        $usage = $this->pdo->prepare(
            'SELECT COUNT(*) FROM nhan_vien WHERE ma_phong_ban = :id'
        );
        $usage->execute(['id' => $departmentId]);
        if ((int) $usage->fetchColumn() > 0) {
            throw new InvalidArgumentException('Không thể xóa phòng ban đang được gán cho nhân viên.');
        }

        $statement = $this->pdo->prepare('DELETE FROM phong_ban WHERE id = :id');
        $statement->execute(['id' => $departmentId]);
        if ($statement->rowCount() === 0) {
            throw new InvalidArgumentException('Không tìm thấy phòng ban.');
        }
    }

    public function listEmployeeAccountMappings(): array
    {
        return $this->pdo->query(
            'SELECT u.id, u.username, u.display_name, u.employee_code, u.employee_id, u.role,
                    COALESCE(direct.ho_ten, legacy.ho_ten) AS employee_name
             FROM lumicine_users u
             LEFT JOIN nhan_vien direct ON direct.id = u.employee_id
             LEFT JOIN nhan_vien legacy ON BINARY legacy.ma_nhan_vien = BINARY u.employee_code
             ORDER BY u.username'
        )->fetchAll();
    }

    public function updateEmployeeAccountMapping(int $userId, ?string $employeeCode): void
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('Tài khoản không hợp lệ.');
        }

        if ($employeeCode !== null) {
            $employeeCode = trim($employeeCode);
            if ($employeeCode === '' || mb_strlen($employeeCode) > 32) {
                throw new InvalidArgumentException('Mã nhân viên không hợp lệ.');
            }

            $employee = $this->pdo->prepare(
                'SELECT id FROM nhan_vien
                 WHERE ma_nhan_vien = :employee_code AND trang_thai = 1
                 LIMIT 1'
            );
            $employee->execute(['employee_code' => $employeeCode]);
            $employeeId = $employee->fetchColumn();
            if ($employeeId === false) {
                throw new InvalidArgumentException('Không tìm thấy nhân viên đang hoạt động với mã này.');
            }
        } else {
            $employeeId = null;
        }

        $account = $this->pdo->prepare(
            'SELECT id FROM lumicine_users
             WHERE id = :user_id
               AND role IN (\'employee\', \'accountant\', \'hr\', \'chairman\')
             LIMIT 1'
        );
        $account->execute(['user_id' => $userId]);
        if ($account->fetchColumn() === false) {
            throw new InvalidArgumentException('Không tìm thấy tài khoản nhân viên.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE lumicine_users
             SET employee_code = :employee_code, employee_id = :employee_id
             WHERE id = :user_id'
        );
        try {
            $statement->execute([
                'employee_code' => $employeeCode,
                'employee_id' => $employeeId !== null ? (int) $employeeId : null,
                'user_id' => $userId,
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new InvalidArgumentException('Mã nhân viên này đã được liên kết với một tài khoản khác.');
            }
            throw $exception;
        }
    }

    private function employeeScheduleIdentity(int $employeeId, bool $forUpdate = false): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT e.id AS employee_id, e.ma_nhan_vien AS employee_code,
                    e.ho_ten AS name, COALESCE(e.chuc_vu, \'\') AS role,
                    COALESCE(d.ten_phong_ban, \'\') AS department,
                    e.loai_nhan_vien AS employee_type, e.trang_thai AS active,
                    e.ngay_nghi_viec AS termination_date
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.ma_phong_ban
             WHERE e.id = :employee_id'
             . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $statement->execute(['employee_id' => $employeeId]);
        $employee = $statement->fetch();

        return $employee === false ? null : $employee;
    }

    private function resolveWorkSchedule(int $employeeId, string $date, bool $forUpdate = false): ?array
    {
        $employee = $this->employeeScheduleIdentity($employeeId, $forUpdate);
        if (
            $employee === null
            || (int) $employee['active'] !== 1
            || ($employee['termination_date'] !== null && $date >= $employee['termination_date'])
        ) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT a.id AS assignment_id, s.ten_ca AS shift_name,
                    s.gio_bat_dau AS shift_start, s.gio_ket_thuc AS shift_end,
                    COALESCE(a.dia_diem, \'\') AS location
             FROM phan_ca a
             INNER JOIN ca_lam_viec s ON s.id = a.ca_lam_viec_id
             LEFT JOIN cham_cong attendance ON attendance.phan_ca_id = a.id
             WHERE a.nhan_vien_id = :employee_id
               AND a.ngay_lam = :work_date
               AND a.trang_thai = \'DA_PHAN\'
             ORDER BY CASE
                          WHEN attendance.thoi_gian_vao IS NOT NULL AND attendance.thoi_gian_ra IS NULL THEN 0
                          WHEN attendance.trang_thai = \'VANG_MAT\' THEN 2
                          WHEN attendance.id IS NULL OR attendance.thoi_gian_vao IS NULL THEN 1
                          ELSE 2
                      END,
                      s.gio_bat_dau, a.id
             LIMIT 1'
             . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $statement->execute(['employee_id' => $employeeId, 'work_date' => $date]);
        $schedule = $statement->fetch();

        if ($schedule !== false) {
            return $schedule;
        }

        if ($employee['employee_type'] === WorkSchedule::FULLTIME) {
            $schedule = WorkSchedule::fixedSchedule(WorkSchedule::FULLTIME, $date);
            return $schedule === null
                ? null
                : $schedule + ['assignment_id' => null, 'location' => ''];
        }

        return null;
    }

    private function fulltimeAttendanceRecords(
        string $fromDate,
        string $toDate,
        array $employeeIds = []
    ): array {
        $sql = 'SELECT c.nhan_vien_id AS employee_id, c.ngay_lam AS work_date,
                       MIN(DATE_FORMAT(c.thoi_gian_vao, \'%H:%i\')) AS check_in,
                       MAX(DATE_FORMAT(c.thoi_gian_ra, \'%H:%i\')) AS check_out,
                       COALESCE(SUM(c.tong_phut_lam), 0) AS worked_minutes,
                       MAX(c.trang_thai = \'VANG_MAT\') AS is_absent,
                       MAX(c.trang_thai) AS attendance_status
                FROM cham_cong c
                INNER JOIN nhan_vien e ON e.id = c.nhan_vien_id
                WHERE e.loai_nhan_vien = \'FULLTIME\'
                  AND c.ngay_lam BETWEEN :from_date AND :to_date';
        $parameters = ['from_date' => $fromDate, 'to_date' => $toDate];
        if ($employeeIds !== []) {
            $placeholders = [];
            foreach (array_values($employeeIds) as $index => $employeeId) {
                $placeholder = 'employee_' . $index;
                $placeholders[] = ':' . $placeholder;
                $parameters[$placeholder] = (int) $employeeId;
            }
            $sql .= ' AND e.id IN (' . implode(', ', $placeholders) . ')';
        }
        $sql .= ' GROUP BY c.nhan_vien_id, c.ngay_lam';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        $records = [];
        foreach ($statement->fetchAll() as $record) {
            $records[(int) $record['employee_id']][(string) $record['work_date']] = $record;
        }

        $assignmentSql = 'SELECT a.nhan_vien_id AS employee_id, a.ngay_lam AS work_date,
                                 s.gio_bat_dau AS shift_start, s.gio_ket_thuc AS shift_end,
                                 DATE_FORMAT(c.thoi_gian_vao, \'%H:%i\') AS check_in,
                                 DATE_FORMAT(c.thoi_gian_ra, \'%H:%i\') AS check_out,
                                 COALESCE(c.tong_phut_lam, 0) AS worked_minutes,
                                 (c.trang_thai = \'VANG_MAT\') AS is_absent,
                                 c.trang_thai AS attendance_status
                          FROM phan_ca a
                          INNER JOIN nhan_vien e ON e.id = a.nhan_vien_id
                          INNER JOIN ca_lam_viec s ON s.id = a.ca_lam_viec_id
                          LEFT JOIN cham_cong c ON c.phan_ca_id = a.id
                          WHERE e.loai_nhan_vien = \'FULLTIME\'
                            AND a.trang_thai = \'DA_PHAN\'
                            AND a.ngay_lam BETWEEN :from_date AND :to_date';
        $assignmentParameters = ['from_date' => $fromDate, 'to_date' => $toDate];
        if ($employeeIds !== []) {
            $placeholders = [];
            foreach (array_values($employeeIds) as $index => $employeeId) {
                $placeholder = 'assigned_employee_' . $index;
                $placeholders[] = ':' . $placeholder;
                $assignmentParameters[$placeholder] = (int) $employeeId;
            }
            $assignmentSql .= ' AND e.id IN (' . implode(', ', $placeholders) . ')';
        }
        $assignmentStatement = $this->pdo->prepare($assignmentSql);
        $assignmentStatement->execute($assignmentParameters);
        foreach ($assignmentStatement->fetchAll() as $assignment) {
            $records[(int) $assignment['employee_id']][(string) $assignment['work_date']] = $assignment;
        }

        return $records;
    }

    private function approvedLeavePeriods(string $fromDate, string $toDate, array $employeeIds = []): array
    {
        $sql = 'SELECT nhan_vien_id AS employee_id, gio_bat_dau AS start_at,
                       gio_ket_thuc AS end_at, loai_nghi AS leave_type
                FROM lumicine_leave_requests
                WHERE trang_thai = \'DA_DUYET\'
                  AND gio_bat_dau < :range_end
                  AND gio_ket_thuc > :range_start';
        $parameters = [
            'range_start' => $fromDate . ' 00:00:00',
            'range_end' => $toDate . ' 23:59:59',
        ];
        if ($employeeIds !== []) {
            $placeholders = [];
            foreach (array_values($employeeIds) as $index => $employeeId) {
                $placeholder = 'leave_employee_' . $index;
                $placeholders[] = ':' . $placeholder;
                $parameters[$placeholder] = (int) $employeeId;
            }
            $sql .= ' AND nhan_vien_id IN (' . implode(', ', $placeholders) . ')';
        }
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        $periods = [];
        foreach ($statement->fetchAll() as $period) {
            $periods[(int) $period['employee_id']][] = $period;
        }

        return $periods;
    }

    private function leaveCoverage(
        array $employeeLeavePeriods,
        string $date,
        string $startTime,
        string $endTime
    ): array {
        $shiftStart = new DateTimeImmutable($date . ' ' . $startTime);
        $shiftEnd = new DateTimeImmutable($date . ' ' . $endTime);
        if ($shiftEnd <= $shiftStart) {
            $shiftEnd = $shiftEnd->modify('+1 day');
        }
        $fullLeaveTypes = [];
        $hasApprovedLeave = false;
        foreach ($employeeLeavePeriods as $leave) {
            $leaveStart = new DateTimeImmutable($leave['start_at']);
            $leaveEnd = new DateTimeImmutable($leave['end_at']);
            if ($leaveStart < $shiftEnd && $leaveEnd > $shiftStart) {
                $hasApprovedLeave = true;
                if ($leaveStart <= $shiftStart && $leaveEnd >= $shiftEnd) {
                    $fullLeaveTypes[(string) $leave['leave_type']] = true;
                }
            }
        }

        return [
            'has_approved_leave' => $hasApprovedLeave,
            'full_leave_types' => array_keys($fullLeaveTypes),
        ];
    }

    private function fulltimeDayRecord(
        string $date,
        ?array $attendance,
        array $employeeLeavePeriods
    ): ?array {
        $schedule = !empty($attendance['shift_start']) && !empty($attendance['shift_end'])
            ? [
                'shift_start' => (string) $attendance['shift_start'],
                'shift_end' => (string) $attendance['shift_end'],
            ]
            : WorkSchedule::fixedSchedule(WorkSchedule::FULLTIME, $date);
        if ($schedule === null) {
            return null;
        }

        $checkIn = (string) ($attendance['check_in'] ?? '');
        $checkOut = (string) ($attendance['check_out'] ?? '');
        $hasCheckIn = $checkIn !== '';
        $hasCheckOut = $checkOut !== '';
        $workedMinutes = (int) ($attendance['worked_minutes'] ?? 0);
        if ($hasCheckIn && $hasCheckOut && $workedMinutes === 0) {
            $checkInAt = strtotime($date . ' ' . $checkIn);
            $checkOutAt = strtotime($date . ' ' . $checkOut);
            if ($checkOutAt <= $checkInAt) {
                $checkOutAt += 86400;
            }
            $workedMinutes = max(0, (int) (($checkOutAt - $checkInAt) / 60));
        }

        $shiftStart = new DateTimeImmutable($date . ' ' . $schedule['shift_start']);
        $shiftEnd = new DateTimeImmutable($date . ' ' . $schedule['shift_end']);
        if ($shiftEnd <= $shiftStart) {
            $shiftEnd = $shiftEnd->modify('+1 day');
        }
        $checkInAt = $hasCheckIn
            ? new DateTimeImmutable($date . ' ' . $checkIn)
            : null;
        $checkOutAt = $hasCheckOut
            ? new DateTimeImmutable($date . ' ' . $checkOut)
            : null;
        if (
            $checkInAt !== null
            && $checkInAt < $shiftStart
            && $shiftEnd->format('Y-m-d') > $shiftStart->format('Y-m-d')
        ) {
            $checkInAt = $checkInAt->modify('+1 day');
        }
        if ($checkOutAt !== null && $checkInAt !== null && $checkOutAt <= $checkInAt) {
            $checkOutAt = $checkOutAt->modify('+1 day');
        }
        $lateMinutes = $checkInAt !== null
            ? max(0, (int) (($checkInAt->getTimestamp() - $shiftStart->getTimestamp()) / 60))
            : 0;
        $earlyMinutes = $checkOutAt !== null
            ? max(0, (int) (($shiftEnd->getTimestamp() - $checkOutAt->getTimestamp()) / 60))
            : 0;
        $leave = $this->leaveCoverage(
            $employeeLeavePeriods,
            $date,
            $schedule['shift_start'],
            $schedule['shift_end']
        );
        if ($hasCheckIn && $hasCheckOut) {
            $state = $lateMinutes > 0 ? 'late' : ($earlyMinutes > 0 ? 'early' : 'on-time');
        } elseif ($hasCheckIn) {
            $state = $date < date('Y-m-d') ? 'incomplete' : 'working';
        } elseif ($leave['full_leave_types'] !== []) {
            $state = 'leave';
        } elseif ($leave['has_approved_leave']) {
            $state = 'partial-leave';
        } elseif ((int) ($attendance['is_absent'] ?? 0) === 1 || $date < date('Y-m-d')) {
            $state = 'absent';
        } else {
            $state = 'not_started';
        }

        return [
            'date' => $date,
            'shift_start' => $schedule['shift_start'],
            'shift_end' => $schedule['shift_end'],
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'worked_minutes' => $workedMinutes,
            'late_minutes' => $lateMinutes,
            'early_minutes' => $earlyMinutes,
            'is_absent' => (int) ($attendance['is_absent'] ?? 0),
            'attendance_status' => $attendance['attendance_status'] ?? null,
            'has_check_in' => $hasCheckIn,
            'has_completed_shift' => $hasCheckIn && $hasCheckOut,
            'has_approved_leave' => $leave['has_approved_leave'],
            'full_leave_types' => $leave['full_leave_types'],
            'state' => $state,
        ];
    }

    private function hasShiftEnded(string $date, string $startTime, string $endTime): bool
    {
        $start = new DateTimeImmutable($date . ' ' . $startTime);
        $end = new DateTimeImmutable($date . ' ' . $endTime);
        if ($end <= $start) {
            $end = $end->modify('+1 day');
        }

        return new DateTimeImmutable() >= $end;
    }

    private function overtimeMinutesByDate(int $employeeId, string $fromDate, string $toDate): array
    {
        $statement = $this->pdo->prepare(
            'SELECT DATE(t.gio_bat_dau) AS overtime_date,
                    SUM(COALESCE(t.tong_phut_tang_ca, 0)) AS overtime_minutes
             FROM tang_ca t
             LEFT JOIN cham_cong c ON c.id = t.cham_cong_id
             WHERE COALESCE(t.nhan_vien_id, c.nhan_vien_id) = :employee_id
               AND t.trang_thai = \'DA_DUYET\'
               AND DATE(t.gio_bat_dau) BETWEEN :from_date AND :to_date
             GROUP BY DATE(t.gio_bat_dau)'
        );
        $statement->execute([
            'employee_id' => $employeeId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]);
        $minutesByDate = [];
        foreach ($statement->fetchAll() as $row) {
            $minutesByDate[(string) $row['overtime_date']] = (int) $row['overtime_minutes'];
        }

        return $minutesByDate;
    }

    public function listAssignments(
        string $date,
        ?int $employeeId = null,
        bool $includeFulltimeDefault = false,
        bool $includeUnassignedInterns = false,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null
    ): array
    {
        $this->validateDate($date);
        $sql = $this->assignmentQuery()
            . ' WHERE a.ngay_lam = :work_date AND a.trang_thai = \'DA_PHAN\'
                    AND (e.ngay_nghi_viec IS NULL OR a.ngay_lam < e.ngay_nghi_viec)';
        $parameters = ['work_date' => $date];
        if ($employeeId !== null) {
            $sql .= ' AND a.nhan_vien_id = :employee_id';
            $parameters['employee_id'] = $employeeId;
        }
        if ($departmentIds !== null || $scopeEmployeeIds !== null) {
            $sql .= $this->employeeScopeClause(
                'e',
                $departmentIds ?? [],
                $scopeEmployeeIds ?? [],
                $parameters
            );
        }
        $sql .= ' ORDER BY c.gio_bat_dau, e.ho_ten';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        $assignments = $this->prepareAssignments($statement->fetchAll());
        if ($assignments === [] && $includeFulltimeDefault && $employeeId !== null) {
            $employee = $this->employeeScheduleIdentity($employeeId);
            if (
                $employee !== null
                && (int) $employee['active'] === 1
                && ($employee['termination_date'] === null || $date < $employee['termination_date'])
                && $employee['employee_type'] === WorkSchedule::FULLTIME
            ) {
                $schedule = WorkSchedule::fixedSchedule(WorkSchedule::FULLTIME, $date);
                if ($schedule !== null) {
                    $now = new DateTimeImmutable();
                    $start = new DateTimeImmutable($date . ' ' . $schedule['shift_start']);
                    $end = new DateTimeImmutable($date . ' ' . $schedule['shift_end']);
                    $assignments[] = [
                        'id' => 'fulltime-' . $employeeId . '-' . $date,
                        'work_date' => $date,
                        'employee_id' => $employeeId,
                        'employee_code' => $employee['employee_code'],
                        'name' => $employee['name'],
                        'role' => $employee['role'],
                        'department' => $employee['department'],
                        'shift_id' => 0,
                        'shift_name' => $schedule['shift_name'],
                        'start' => $schedule['shift_start'],
                        'end' => $schedule['shift_end'],
                        'break_start' => null,
                        'break_end' => null,
                        'location' => '',
                        'status' => $now < $start ? 'upcoming' : ($now < $end ? 'active' : 'completed'),
                        'expected_minutes' => 480,
                    ];
                }
            }
        }
        if ($includeUnassignedInterns && $employeeId === null) {
            $scopeClause = '';
            $unassignedParameters = [
                'work_date' => $date,
                'assignment_date' => $date,
            ];
            if ($departmentIds !== null || $scopeEmployeeIds !== null) {
                $scopeClause = $this->employeeScopeClause(
                    'e',
                    $departmentIds ?? [],
                    $scopeEmployeeIds ?? [],
                    $unassignedParameters
                );
            }
            $unassignedStatement = $this->pdo->prepare(
                'SELECT e.id AS employee_id, e.ma_nhan_vien AS employee_code,
                        e.ho_ten AS name, COALESCE(e.chuc_vu, \'\') AS role,
                        COALESCE(d.ten_phong_ban, \'\') AS department
                 FROM nhan_vien e
                 LEFT JOIN phong_ban d ON d.id = e.ma_phong_ban
                 WHERE e.loai_nhan_vien = \'INTERN\'
                   AND e.trang_thai = 1
                   AND (e.ngay_nghi_viec IS NULL OR :work_date < e.ngay_nghi_viec)
                   AND NOT EXISTS (
                       SELECT 1 FROM phan_ca a
                       WHERE a.nhan_vien_id = e.id
                         AND a.ngay_lam = :assignment_date
                         AND a.trang_thai = \'DA_PHAN\'
                   )'
                    . $scopeClause .
                '
                 ORDER BY e.ho_ten'
            );
            $unassignedStatement->execute($unassignedParameters);
            foreach ($unassignedStatement->fetchAll() as $employee) {
                $assignments[] = [
                    'id' => 'unassigned-' . (int) $employee['employee_id'] . '-' . $date,
                    'work_date' => $date,
                    'employee_id' => (int) $employee['employee_id'],
                    'employee_code' => $employee['employee_code'],
                    'name' => $employee['name'],
                    'role' => $employee['role'],
                    'department' => $employee['department'],
                    'shift_id' => null,
                    'shift_name' => 'Chưa phân ca',
                    'start' => '',
                    'end' => '',
                    'break_start' => null,
                    'break_end' => null,
                    'location' => '',
                    'status' => 'unassigned',
                    'expected_minutes' => 0,
                ];
            }
        }

        return $assignments;
    }

    public function listAssignmentsRange(
        string $fromDate,
        string $toDate,
        ?int $scopeEmployeeId = null,
        ?int $departmentId = null,
        ?int $selectedEmployeeId = null,
        ?int $shiftId = null,
        ?array $scopeDepartmentIds = null,
        ?array $scopeEmployeeIds = null
    ): array {
        $this->validateDate($fromDate);
        $this->validateDate($toDate);
        $startDate = new DateTimeImmutable($fromDate);
        $endDate = new DateTimeImmutable($toDate);
        if (
            $endDate < $startDate || (int) $startDate->diff($endDate)->format('%a') > 366
            || ($shiftId !== null && $shiftId < 1)
        ) {
            throw new InvalidArgumentException('Khoảng thời gian lọc lịch phân ca không hợp lệ.');
        }

        $sql = $this->assignmentQuery()
            . ' WHERE a.ngay_lam BETWEEN :from_date AND :to_date
                    AND a.trang_thai = \'DA_PHAN\'
                    AND (e.ngay_nghi_viec IS NULL OR a.ngay_lam < e.ngay_nghi_viec)';
        $parameters = ['from_date' => $fromDate, 'to_date' => $toDate];
        $employeeId = $scopeEmployeeId ?? $selectedEmployeeId;
        if ($employeeId !== null) {
            $sql .= ' AND a.nhan_vien_id = :employee_id';
            $parameters['employee_id'] = $employeeId;
        }
        if ($departmentId !== null) {
            $sql .= ' AND e.ma_phong_ban = :department_id';
            $parameters['department_id'] = $departmentId;
        }
        if ($scopeDepartmentIds !== null || $scopeEmployeeIds !== null) {
            $sql .= $this->employeeScopeClause(
                'e',
                $scopeDepartmentIds ?? [],
                $scopeEmployeeIds ?? [],
                $parameters
            );
        }
        if ($shiftId !== null) {
            $sql .= ' AND a.ca_lam_viec_id = :shift_id';
            $parameters['shift_id'] = $shiftId;
        }
        $sql .= ' ORDER BY a.ngay_lam, c.gio_bat_dau, e.ho_ten';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        return $this->prepareAssignments($statement->fetchAll());
    }

    private function prepareAssignments(array $assignments): array
    {
        $now = new DateTimeImmutable();
        foreach ($assignments as &$assignment) {
            $start = new DateTimeImmutable($assignment['work_date'] . ' ' . $assignment['start']);
            $end = new DateTimeImmutable($assignment['work_date'] . ' ' . $assignment['end']);
            if ($end <= $start) {
                $end = $end->modify('+1 day');
            }
            $minutes = (int) (($end->getTimestamp() - $start->getTimestamp()) / 60);
            if (!empty($assignment['break_start']) && !empty($assignment['break_end'])) {
                $breakStart = new DateTimeImmutable($assignment['work_date'] . ' ' . $assignment['break_start']);
                $breakEnd = new DateTimeImmutable($assignment['work_date'] . ' ' . $assignment['break_end']);
                if ($breakStart < $start) {
                    $breakStart = $breakStart->modify('+1 day');
                }
                if ($breakEnd <= $breakStart) {
                    $breakEnd = $breakEnd->modify('+1 day');
                }
                if ($breakStart >= $start && $breakEnd <= $end) {
                    $minutes -= (int) (($breakEnd->getTimestamp() - $breakStart->getTimestamp()) / 60);
                }
            }

            $assignment['status'] = $now < $start ? 'upcoming' : ($now < $end ? 'active' : 'completed');
            $assignment['expected_minutes'] = max(0, $minutes);
            $assignment['id'] = (string) $assignment['id'];
            $assignment['employee_id'] = (int) $assignment['employee_id'];
        }
        unset($assignment);

        return $assignments;
    }

    public function listShiftTypes(bool $includeInactive = false): array
    {
        $sql = 'SELECT id, ten_ca AS name, gio_bat_dau AS start, gio_ket_thuc AS end,
                       COALESCE(so_phut_cho_di_muon, 0) AS late_tolerance,
                       trang_thai AS active
                FROM ca_lam_viec';
        if (!$includeInactive) {
            $sql .= ' WHERE trang_thai = 1';
        }
        $sql .= ' ORDER BY gio_bat_dau, id';
        $statement = $this->pdo->query($sql);

        return $statement->fetchAll();
    }

    public function setShiftTypeActive(int $shiftId, bool $active): void
    {
        $check = $this->pdo->prepare('SELECT id FROM ca_lam_viec WHERE id = :id');
        $check->execute(['id' => $shiftId]);
        if ($check->fetchColumn() === false) {
            throw new InvalidArgumentException('Loại ca làm việc không tồn tại.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE ca_lam_viec SET trang_thai = :active WHERE id = :id'
        );
        $statement->execute([
            'id' => $shiftId,
            'active' => $active ? 1 : 0,
        ]);
    }

    public function saveAssignment(array $data): array
    {
        $employeeId = filter_var($data['employeeId'] ?? null, FILTER_VALIDATE_INT);
        $date = $data['date'] ?? '';
        $shiftId = isset($data['shiftId']) ? filter_var($data['shiftId'], FILTER_VALIDATE_INT) : null;
        $start = $data['start'] ?? '';
        $end = $data['end'] ?? '';
        $locationValue = $data['location'] ?? '';
        if (!is_string($date) || !is_string($start) || !is_string($end) || !is_string($locationValue)) {
            throw new InvalidArgumentException('Thông tin ca làm việc không hợp lệ.');
        }
        $location = trim($locationValue);
        $id = isset($data['id']) ? filter_var($data['id'], FILTER_VALIDATE_INT) : null;

        if (!$employeeId || $employeeId < 1 || ($id !== null && (!$id || $id < 1))) {
            throw new InvalidArgumentException('Nhân viên hoặc ca làm việc không hợp lệ.');
        }
        $this->validateDate($date);
        if ($shiftId !== null) {
            if (!$shiftId || $shiftId < 1) {
                throw new InvalidArgumentException('Loại ca làm việc không hợp lệ.');
            }
            $shiftStatement = $this->pdo->prepare(
                'SELECT gio_bat_dau, gio_ket_thuc FROM ca_lam_viec
                 WHERE id = :id AND trang_thai = 1 LIMIT 1'
            );
            $shiftStatement->execute(['id' => $shiftId]);
            $shift = $shiftStatement->fetch();
            if ($shift === false) {
                throw new InvalidArgumentException('Loại ca làm việc không tồn tại.');
            }
            $start = (string) $shift['gio_bat_dau'];
            $end = (string) $shift['gio_ket_thuc'];
        }
        $this->validateTime($start);
        $this->validateTime($end);
        if ($location === '' || mb_strlen($location) > 100) {
            throw new InvalidArgumentException('Địa điểm làm việc không hợp lệ.');
        }
        $isNewAssignment = $id === null;

        $this->pdo->beginTransaction();
        try {
            $employeeCheck = $this->pdo->prepare(
                'SELECT id, loai_nhan_vien FROM nhan_vien
                 WHERE id = :id AND trang_thai = 1
                   AND (ngay_nghi_viec IS NULL OR :work_date < ngay_nghi_viec)
                 FOR UPDATE'
            );
            $employeeCheck->execute(['id' => $employeeId, 'work_date' => $date]);
            $employee = $employeeCheck->fetch();
            if ($employee === false) {
                throw new InvalidArgumentException('Nhân viên không tồn tại hoặc đã ngừng hoạt động.');
            }
            if ($employee['loai_nhan_vien'] === WorkSchedule::FULLTIME) {
                $fulltimeAssignmentSql = 'SELECT COUNT(*)
                                          FROM phan_ca
                                          WHERE nhan_vien_id = :employee_id
                                            AND ngay_lam = :work_date
                                            AND trang_thai = \'DA_PHAN\'';
                $fulltimeAssignmentParameters = [
                    'employee_id' => $employeeId,
                    'work_date' => $date,
                ];
                if ($id !== null) {
                    $fulltimeAssignmentSql .= ' AND id <> :excluded_id';
                    $fulltimeAssignmentParameters['excluded_id'] = $id;
                }
                $fulltimeAssignmentCheck = $this->pdo->prepare($fulltimeAssignmentSql);
                $fulltimeAssignmentCheck->execute($fulltimeAssignmentParameters);
                if ((int) $fulltimeAssignmentCheck->fetchColumn() > 0) {
                    throw new InvalidArgumentException(
                        'Mỗi nhân viên Fulltime chỉ có thể có một ca được phân trong một ngày.'
                    );
                }
            }
            $previousAssignment = null;
            if ($id !== null) {
                $assignmentCheck = $this->pdo->prepare(
                    'SELECT a.id
                     FROM phan_ca a
                     WHERE a.id = :id AND a.trang_thai = \'DA_PHAN\'
                     FOR UPDATE'
                );
                $assignmentCheck->execute(['id' => $id]);
                $existingAssignment = $assignmentCheck->fetch();
                if ($existingAssignment === false) {
                    throw new InvalidArgumentException('Ca làm việc không tồn tại.');
                }
                $previousAssignmentStatement = $this->pdo->prepare(
                    'SELECT a.id, a.nhan_vien_id, a.ca_lam_viec_id, a.ngay_lam, a.dia_diem
                     FROM phan_ca a
                     WHERE a.id = :id AND a.trang_thai = \'DA_PHAN\' FOR UPDATE'
                );
                $previousAssignmentStatement->execute(['id' => $id]);
                $previousAssignment = $previousAssignmentStatement->fetch();
                if ($previousAssignment === false) {
                    throw new InvalidArgumentException('Ca làm việc không tồn tại.');
                }
                $attendanceCheck = $this->pdo->prepare(
                    'SELECT COUNT(*) FROM cham_cong WHERE phan_ca_id = :assignment_id'
                );
                $attendanceCheck->execute(['assignment_id' => $id]);
                if ((int) $attendanceCheck->fetchColumn() > 0) {
                    throw new InvalidArgumentException('Không thể sửa ca đã có dữ liệu chấm công.');
                }
            }

            $shiftId = $this->findOrCreateShiftType($start, $end);
            $shiftNameStatement = $this->pdo->prepare('SELECT ten_ca FROM ca_lam_viec WHERE id = :id');
            $shiftNameStatement->execute(['id' => $shiftId]);
            $shiftName = (string) $shiftNameStatement->fetchColumn();
            $this->assertScheduleAvailable($employeeId, $date, $start, $end, $shiftName, $id);
            $assignmentChanged = $isNewAssignment
                || (int) $previousAssignment['nhan_vien_id'] !== $employeeId
                || (int) $previousAssignment['ca_lam_viec_id'] !== $shiftId
                || (string) $previousAssignment['ngay_lam'] !== $date
                || (string) $previousAssignment['dia_diem'] !== $location;
            if ($id === null) {
                $statement = $this->pdo->prepare(
                    'INSERT INTO phan_ca (nhan_vien_id, ca_lam_viec_id, ngay_lam, dia_diem, trang_thai)
                     VALUES (:employee_id, :shift_id, :work_date, :location, \'DA_PHAN\')'
                );
                $statement->execute([
                    'employee_id' => $employeeId,
                    'shift_id' => $shiftId,
                    'work_date' => $date,
                    'location' => $location,
                ]);
                $id = (int) $this->pdo->lastInsertId();
            } else {
                $statement = $this->pdo->prepare(
                    'UPDATE phan_ca
                     SET nhan_vien_id = :employee_id, ca_lam_viec_id = :shift_id,
                         ngay_lam = :work_date, dia_diem = :location
                     WHERE id = :id AND trang_thai = \'DA_PHAN\''
                );
                $statement->execute([
                    'employee_id' => $employeeId,
                    'shift_id' => $shiftId,
                    'work_date' => $date,
                    'location' => $location,
                    'id' => $id,
                ]);
            }
            if ($assignmentChanged) {
                if (
                    !$isNewAssignment
                    && (int) $previousAssignment['nhan_vien_id'] !== $employeeId
                ) {
                    $previousDate = (new DateTimeImmutable(
                        (string) $previousAssignment['ngay_lam']
                    ))->format('d/m/Y');
                    NotificationModel::sendToEmployee(
                        $this->pdo,
                        (int) $previousAssignment['nhan_vien_id'],
                        'Lịch làm việc đã thay đổi',
                        'Ca làm việc ngày ' . $previousDate . ' đã được quản lý điều chỉnh.',
                        'schedule_updated',
                        '?action=schedule&date=' . (string) $previousAssignment['ngay_lam'] . '#schedule',
                        'schedule',
                        (int) $previousAssignment['id']
                    );
                }
                $dateLabel = (new DateTimeImmutable($date))->format('d/m/Y');
                $title = $isNewAssignment ? 'Bạn được phân ca làm việc' : 'Lịch làm việc đã cập nhật';
                $message = sprintf(
                    'Ca %s ngày %s, %s - %s tại %s.',
                    $shiftName,
                    $dateLabel,
                    substr($start, 0, 5),
                    substr($end, 0, 5),
                    $location
                );
                NotificationModel::sendToEmployee(
                    $this->pdo,
                    $employeeId,
                    $title,
                    $message,
                    $isNewAssignment ? 'schedule' : 'schedule_updated',
                    '?action=schedule&date=' . $date . '#schedule',
                    'schedule',
                    (int) $id
                );
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        $assignments = $this->listAssignments($date);
        foreach ($assignments as $assignment) {
            if ((int) $assignment['id'] === $id) {
                return $assignment;
            }
        }

        throw new RuntimeException('Không thể tải lại ca làm việc vừa lưu.');
    }

    public function cancelAssignment(int $assignmentId): void
    {
        $this->pdo->beginTransaction();
        try {
            $assignment = $this->pdo->prepare(
                'SELECT a.id
                 FROM phan_ca a
                 WHERE a.id = :id AND a.trang_thai = \'DA_PHAN\'
                 FOR UPDATE'
            );
            $assignment->execute(['id' => $assignmentId]);
            $assignmentRecord = $assignment->fetch();
            if ($assignmentRecord === false) {
                throw new InvalidArgumentException('Ca làm việc không tồn tại hoặc đã bị hủy.');
            }
            $assignmentDetails = $this->pdo->prepare(
                'SELECT id, nhan_vien_id, ngay_lam
                 FROM phan_ca WHERE id = :id AND trang_thai = \'DA_PHAN\' FOR UPDATE'
            );
            $assignmentDetails->execute(['id' => $assignmentId]);
            $assignmentRow = $assignmentDetails->fetch();
            if ($assignmentRow === false) {
                throw new InvalidArgumentException('Ca làm việc không tồn tại hoặc đã bị hủy.');
            }
            $attendance = $this->pdo->prepare(
                'SELECT COUNT(*) FROM cham_cong WHERE phan_ca_id = :assignment_id'
            );
            $attendance->execute(['assignment_id' => $assignmentId]);
            if ((int) $attendance->fetchColumn() > 0) {
                throw new InvalidArgumentException('Không thể hủy ca đã có dữ liệu chấm công hoặc tăng ca.');
            }
            $update = $this->pdo->prepare(
                'UPDATE phan_ca SET trang_thai = \'HUY\' WHERE id = :id'
            );
            $update->execute(['id' => $assignmentId]);
            NotificationModel::sendToEmployee(
                $this->pdo,
                (int) $assignmentRow['nhan_vien_id'],
                'Ca làm việc đã bị hủy',
                'Ca làm việc ngày '
                    . (new DateTimeImmutable((string) $assignmentRow['ngay_lam']))->format('d/m/Y')
                    . ' đã được quản lý hủy.',
                'schedule_cancelled',
                '?action=schedule&date=' . (string) $assignmentRow['ngay_lam'] . '#schedule',
                'schedule',
                $assignmentId
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function getAttendance(int $employeeId, string $date): array
    {
        $this->validateDate($date);
        $schedule = $this->resolveWorkSchedule($employeeId, $date);
        if ($schedule === null) {
            return [
                'check_in' => '',
                'check_out' => '',
                'late_minutes' => 0,
                'early_minutes' => 0,
                'has_assignment' => false,
                'shift_name' => 'Ca làm việc',
                'shift_start' => '',
                'shift_end' => '',
                'location' => '',
            ];
        }

        $attendanceSql = 'SELECT DATE_FORMAT(c.thoi_gian_vao, \'%H:%i\') AS check_in,
                                 DATE_FORMAT(c.thoi_gian_ra, \'%H:%i\') AS check_out,
                                 c.trang_thai AS attendance_status,
                                 COALESCE(c.so_phut_di_muon, 0) AS late_minutes,
                                 COALESCE(c.so_phut_ve_som, 0) AS early_minutes
                          FROM cham_cong c
                          WHERE c.nhan_vien_id = :employee_id
                            AND c.ngay_lam = :work_date';
        $parameters = ['employee_id' => $employeeId, 'work_date' => $date];
        if ($schedule['assignment_id'] !== null) {
            $attendanceSql .= ' AND c.phan_ca_id = :assignment_id';
            $parameters['assignment_id'] = $schedule['assignment_id'];
        } else {
            $attendanceSql .= ' AND c.phan_ca_id IS NULL';
        }
        $attendanceSql .= ' ORDER BY
                                CASE
                                    WHEN c.thoi_gian_vao IS NOT NULL AND c.thoi_gian_ra IS NULL THEN 0
                                    WHEN c.trang_thai = \'VANG_MAT\' THEN 2
                                    WHEN c.id IS NULL OR c.thoi_gian_vao IS NULL THEN 1
                                    ELSE 2
                                END,
                                c.id
                            LIMIT 1';
        $statement = $this->pdo->prepare(
            $attendanceSql
        );
        $statement->execute($parameters);
        $record = $statement->fetch();

        return [
            'check_in' => $record['check_in'] ?? '',
            'check_out' => $record['check_out'] ?? '',
            'late_minutes' => (int) ($record['late_minutes'] ?? 0),
            'early_minutes' => (int) ($record['early_minutes'] ?? 0),
            'has_assignment' => true,
            'attendance_status' => $record['attendance_status'] ?? null,
            'shift_name' => $schedule['shift_name'],
            'shift_start' => substr((string) $schedule['shift_start'], 0, 5),
            'shift_end' => substr((string) $schedule['shift_end'], 0, 5),
            'location' => $schedule['location'] ?? '',
        ];
    }

    public function attendanceHistory(int $employeeId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT COALESCE(c.ngay_lam, a.ngay_lam) AS date,
                    DATE_FORMAT(c.thoi_gian_vao, \'%H:%i\') AS check_in,
                    DATE_FORMAT(c.thoi_gian_ra, \'%H:%i\') AS check_out,
                    c.tong_phut_lam AS worked_minutes,
                    COALESCE(c.so_phut_di_muon, 0) AS late_minutes,
                    COALESCE(c.so_phut_ve_som, 0) AS early_minutes,
                    c.trang_thai AS attendance_status
             FROM cham_cong c
             LEFT JOIN phan_ca a ON a.id = c.phan_ca_id
             INNER JOIN nhan_vien e ON e.id = c.nhan_vien_id
             WHERE c.nhan_vien_id = :employee_id
                   AND (e.ngay_nghi_viec IS NULL OR COALESCE(c.ngay_lam, a.ngay_lam) < e.ngay_nghi_viec)
             ORDER BY COALESCE(c.ngay_lam, a.ngay_lam) DESC LIMIT 90'
        );
        $statement->execute(['employee_id' => $employeeId]);

        return $statement->fetchAll();
    }

    public function faceProfileStatus(int $employeeId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT enrolled_at, updated_at
             FROM lumicine_face_profiles
             WHERE employee_id = :employee_id
             LIMIT 1'
        );
        $statement->execute(['employee_id' => $employeeId]);
        $profile = $statement->fetch();

        return [
            'enrolled' => $profile !== false,
            'updated_at' => $profile['updated_at'] ?? null,
        ];
    }

    public function validateFaceDescriptor(array $descriptor): array
    {
        if (count($descriptor) !== 128) {
            throw new InvalidArgumentException('Dữ liệu khuôn mặt không hợp lệ.');
        }

        $normalized = [];
        foreach ($descriptor as $value) {
            if (!is_int($value) && !is_float($value) && !is_string($value)) {
                throw new InvalidArgumentException('Dữ liệu khuôn mặt không hợp lệ.');
            }
            $number = (float) $value;
            if (!is_finite($number)) {
                throw new InvalidArgumentException('Dữ liệu khuôn mặt không hợp lệ.');
            }
            $normalized[] = $number;
        }

        return $normalized;
    }

    private function normalizeFaceDescriptors(array $descriptors): array
    {
        if (count($descriptors) === 128 && !is_array(reset($descriptors))) {
            return [$this->validateFaceDescriptor($descriptors)];
        }
        if (count($descriptors) < 1 || count($descriptors) > 5) {
            throw new InvalidArgumentException('Cần đăng ký từ 1 đến 5 góc khuôn mặt.');
        }

        $normalized = [];
        foreach ($descriptors as $descriptor) {
            if (!is_array($descriptor)) {
                throw new InvalidArgumentException('Dữ liệu khuôn mặt không hợp lệ.');
            }
            $normalized[] = $this->validateFaceDescriptor($descriptor);
        }

        return $normalized;
    }

    public function enrollFace(int $employeeId, array $descriptors): void
    {
        $descriptors = $this->normalizeFaceDescriptors($descriptors);
        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_face_profiles (employee_id, face_descriptor)
             VALUES (:employee_id, :descriptor)
             ON DUPLICATE KEY UPDATE
                 face_descriptor = VALUES(face_descriptor)'
        );
        $statement->execute([
            'employee_id' => $employeeId,
            'descriptor' => json_encode($descriptors, JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function verifyFace(int $employeeId, array $descriptor): bool
    {
        $descriptor = $this->validateFaceDescriptor($descriptor);
        $statement = $this->pdo->prepare(
            'SELECT face_descriptor
             FROM lumicine_face_profiles
             WHERE employee_id = :employee_id
             LIMIT 1'
        );
        $statement->execute(['employee_id' => $employeeId]);
        $profile = $statement->fetch();
        if ($profile === false) {
            throw new InvalidArgumentException('Bạn chưa đăng ký khuôn mặt.');
        }

        $savedDescriptor = json_decode((string) $profile['face_descriptor'], true);
        if (!is_array($savedDescriptor)) {
            throw new RuntimeException('Dữ liệu khuôn mặt đã đăng ký không hợp lệ.');
        }

        $savedDescriptors = $this->normalizeFaceDescriptors($savedDescriptor);
        $minimumDistance = INF;
        foreach ($savedDescriptors as $savedTemplate) {
            $distance = 0.0;
            foreach ($descriptor as $index => $value) {
                $difference = $value - $savedTemplate[$index];
                $distance += $difference * $difference;
            }
            $minimumDistance = min($minimumDistance, sqrt($distance));
        }

        return $minimumDistance <= 0.45;
    }

    public function punch(int $employeeId, string $date): array
    {
        if ($date !== date('Y-m-d')) {
            throw new InvalidArgumentException('Chỉ có thể chấm công trong ngày hiện tại.');
        }

        $this->pdo->beginTransaction();
        try {
            $employee = $this->employeeScheduleIdentity($employeeId, true);
            if (
                $employee === null
                || (int) $employee['active'] !== 1
                || ($employee['termination_date'] !== null && $date >= $employee['termination_date'])
            ) {
                throw new InvalidArgumentException('Hồ sơ nhân viên không hoạt động trong ngày chấm công.');
            }
            $schedule = $this->resolveWorkSchedule($employeeId, $date, true);
            if ($schedule === null) {
                throw new InvalidArgumentException(
                    $employee['employee_type'] === WorkSchedule::FULLTIME
                        ? 'Fulltime không có lịch làm việc mặc định vào cuối tuần.'
                        : 'Bạn chưa được phân ca trong ngày hôm nay.'
                );
            }
            $assignmentId = $schedule['assignment_id'] ?? null;

            $attendanceSql = 'SELECT id, thoi_gian_vao, thoi_gian_ra, trang_thai
                              FROM cham_cong
                              WHERE nhan_vien_id = :employee_id
                                AND ngay_lam = :work_date';
            $attendanceParameters = ['employee_id' => $employeeId, 'work_date' => $date];
            if ($assignmentId !== null) {
                $attendanceSql .= ' AND phan_ca_id = :assignment_id';
                $attendanceParameters['assignment_id'] = $assignmentId;
            } else {
                $attendanceSql .= ' AND phan_ca_id IS NULL';
            }
            $attendanceSql .= ' ORDER BY
                                    CASE
                                        WHEN thoi_gian_vao IS NOT NULL AND thoi_gian_ra IS NULL THEN 0
                                        WHEN trang_thai = \'VANG_MAT\' THEN 2
                                        WHEN thoi_gian_vao IS NULL THEN 1
                                        ELSE 2
                                    END,
                                    id
                                LIMIT 1 FOR UPDATE';
            $attendanceStatement = $this->pdo->prepare($attendanceSql);
            $attendanceStatement->execute($attendanceParameters);
            $attendance = $attendanceStatement->fetch();
            if ($attendance === false) {
                $createAttendance = $this->pdo->prepare(
                    'INSERT INTO cham_cong (nhan_vien_id, phan_ca_id, ngay_lam, trang_thai)
                     VALUES (:employee_id, :assignment_id, :work_date, \'CHUA_CHECK_IN\')'
                );
                $createAttendance->execute([
                    'employee_id' => $employeeId,
                    'assignment_id' => $assignmentId,
                    'work_date' => $date,
                ]);
                $attendance = [
                    'id' => (int) $this->pdo->lastInsertId(),
                    'thoi_gian_vao' => null,
                    'thoi_gian_ra' => null,
                    'trang_thai' => 'CHUA_CHECK_IN',
                ];
            }
            if ($attendance === false) {
                throw new RuntimeException('Không thể tạo bản ghi chấm công.');
            }
            if ($attendance['trang_thai'] === 'VANG_MAT') {
                throw new InvalidArgumentException('Bản ghi của ca này đã được đánh dấu vắng mặt.');
            }

            if ($attendance['thoi_gian_vao'] === null) {
                $update = $this->pdo->prepare(
                    'UPDATE cham_cong
                     SET thoi_gian_vao = NOW(),
                         so_phut_di_muon = GREATEST(
                             0,
                             TIMESTAMPDIFF(
                                 MINUTE,
                                 CONCAT(:work_date, \' \', :start_time),
                                 NOW()
                             )
                         ),
                         trang_thai = \'DANG_LAM\'
                     WHERE id = :id'
                );
                $update->execute([
                    'work_date' => $date,
                    'start_time' => $schedule['shift_start'],
                    'id' => $attendance['id'],
                ]);
                $punchType = 'check_in';
            } else {
                $update = $this->pdo->prepare(
                    'UPDATE cham_cong
                     SET thoi_gian_ra = NOW(),
                         tong_phut_lam = GREATEST(0, TIMESTAMPDIFF(MINUTE, thoi_gian_vao, NOW())),
                         so_phut_ve_som = GREATEST(
                             0,
                             TIMESTAMPDIFF(
                                 MINUTE,
                                 NOW(),
                                 TIMESTAMPADD(
                                     DAY,
                                     CASE
                                         WHEN :end_time_compare <= :start_time_compare THEN 1
                                         ELSE 0
                                     END,
                                     TIMESTAMP(:work_date_end, :end_time_value)
                                 )
                             )
                         ),
                         trang_thai = \'DA_HOAN_THANH\'
                     WHERE id = :id'
                );
                $update->execute([
                    'end_time_compare' => $schedule['shift_end'],
                    'start_time_compare' => $schedule['shift_start'],
                    'work_date_end' => $date,
                    'end_time_value' => $schedule['shift_end'],
                    'id' => $attendance['id'],
                ]);
                $punchType = 'check_out';
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return ['type' => $punchType, 'record' => $this->getAttendance($employeeId, $date)];
    }

    public function overtimeRequests(?int $employeeId = null, ?array $departmentIds = null, ?array $scopeEmployeeIds = null): array
    {
        $sql = 'SELECT o.id, e.ho_ten AS employee_name,
                       DATE_FORMAT(o.gio_bat_dau, \'%Y-%m-%dT%H:%i\') AS start,
                       DATE_FORMAT(o.gio_ket_thuc, \'%Y-%m-%dT%H:%i\') AS end,
                       o.ly_do AS reason,
                       o.created_at AS submitted_at,
                       o.workflow_stage,
                       COALESCE(reviewer.ho_ten, \'\') AS reviewer_name,
                       CASE o.trang_thai
                           WHEN \'CHO_DUYET\' THEN \'pending\'
                           WHEN \'DA_DUYET\' THEN \'approved\'
                           ELSE \'rejected\'
                       END AS status
                FROM tang_ca o
                LEFT JOIN cham_cong c ON c.id = o.cham_cong_id
                LEFT JOIN phan_ca a ON a.id = c.phan_ca_id
                INNER JOIN nhan_vien e ON e.id = COALESCE(o.nhan_vien_id, a.nhan_vien_id)
                LEFT JOIN nhan_vien reviewer ON reviewer.id = o.nguoi_duyet_id';
        $parameters = [];
        $conditions = [];
        if ($employeeId !== null) {
            $conditions[] = 'COALESCE(o.nhan_vien_id, a.nhan_vien_id) = :employee_id';
            $parameters['employee_id'] = $employeeId;
        }
        if ($departmentIds !== null || $scopeEmployeeIds !== null) {
            $conditions[] = ltrim(substr(trim($this->employeeScopeClause(
                'e',
                $departmentIds ?? [],
                $scopeEmployeeIds ?? [],
                $parameters
            )), 4));
        }
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY o.created_at DESC, o.id DESC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function submitOvertime(int $employeeId, string $start, string $end, string $reason): void
    {
        $startDate = $this->parseDateTime($start);
        $endDate = $this->parseDateTime($end);
        if ($endDate <= $startDate || mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw new InvalidArgumentException('Thời gian hoặc lý do tăng ca không hợp lệ.');
        }
        if ($this->overlapsAdministrativeHours($startDate, $endDate)) {
            throw new InvalidArgumentException('Chỉ được đăng ký tăng ca ngoài giờ hành chính 08:00 - 17:00.');
        }

        $this->pdo->beginTransaction();
        try {
            $employeeCheck = $this->pdo->prepare(
                'SELECT id, ho_ten, loai_nhan_vien FROM nhan_vien
                 WHERE id = :id AND trang_thai = 1
                   AND (
                       ngay_nghi_viec IS NULL
                       OR (:start_date < ngay_nghi_viec AND :end_date < ngay_nghi_viec)
                   )'
            );
            $employeeCheck->execute([
                'id' => $employeeId,
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => $endDate->format('Y-m-d'),
            ]);
            $employee = $employeeCheck->fetch();
            if ($employee === false) {
                throw new InvalidArgumentException('Không thể đăng ký tăng ca sau ngày nghỉ việc.');
            }

            $overlappingRequest = $this->pdo->prepare(
                'SELECT o.id
                 FROM tang_ca o
                 LEFT JOIN cham_cong c ON c.id = o.cham_cong_id
                 LEFT JOIN phan_ca a ON a.id = c.phan_ca_id
                 WHERE COALESCE(o.nhan_vien_id, a.nhan_vien_id, c.nhan_vien_id) = :employee_id
                   AND o.trang_thai = \'CHO_DUYET\'
                   AND o.gio_bat_dau < :end_at
                   AND o.gio_ket_thuc > :start_at
                 LIMIT 1'
            );
            $overlappingRequest->execute([
                'employee_id' => $employeeId,
                'end_at' => $endDate->format('Y-m-d H:i:s'),
                'start_at' => $startDate->format('Y-m-d H:i:s'),
            ]);
            if ($overlappingRequest->fetchColumn() !== false) {
                throw new InvalidArgumentException('Bạn đã có yêu cầu tăng ca đang chờ duyệt trùng thời gian này.');
            }

            $matchingAssignmentId = null;
            if ($employee['loai_nhan_vien'] === WorkSchedule::INTERN) {
                $assignmentStatement = $this->pdo->prepare(
                    'SELECT a.id, a.ngay_lam AS work_date,
                            c.gio_bat_dau AS shift_start, c.gio_ket_thuc AS shift_end
                     FROM phan_ca a
                     INNER JOIN ca_lam_viec c ON c.id = a.ca_lam_viec_id
                     WHERE a.nhan_vien_id = :employee_id
                           AND a.ngay_lam BETWEEN :from_date AND :work_date
                           AND a.trang_thai = \'DA_PHAN\'
                     ORDER BY a.ngay_lam, c.gio_bat_dau, a.id
                     FOR UPDATE'
                );
                $assignmentStatement->execute([
                    'employee_id' => $employeeId,
                    'work_date' => $startDate->format('Y-m-d'),
                    'from_date' => $startDate->modify('-1 day')->format('Y-m-d'),
                ]);
                $assignments = $assignmentStatement->fetchAll();
                if ($assignments === []) {
                    throw new InvalidArgumentException('Bạn chưa được phân ca trong ngày tăng ca.');
                }

                foreach ($assignments as $assignment) {
                    if ((string) $assignment['work_date'] === $startDate->format('Y-m-d')) {
                        $matchingAssignmentId = (int) $assignment['id'];
                        break;
                    }
                }
                if ($matchingAssignmentId === null) {
                    $matchingAssignmentId = (int) $assignments[0]['id'];
                }

                foreach ($assignments as $assignment) {
                    $shiftStart = $this->parseDateTime(
                        (string) $assignment['work_date'] . 'T' . substr((string) $assignment['shift_start'], 0, 5)
                    );
                    $shiftEnd = $this->parseDateTime(
                        (string) $assignment['work_date'] . 'T' . substr((string) $assignment['shift_end'], 0, 5)
                    );
                    if ($shiftEnd <= $shiftStart) {
                        $shiftEnd = $shiftEnd->modify('+1 day');
                    }

                    if ($startDate < $shiftEnd && $endDate > $shiftStart) {
                        throw new InvalidArgumentException(
                            'Thời gian tăng ca không hợp lệ vì trùng hoặc nằm trong giờ làm việc '
                            . $shiftStart->format('H:i') . ' - ' . $shiftEnd->format('H:i') . ' ngày '
                            . $assignment['work_date'] . '.'
                        );
                    }
                }
            } elseif (WorkSchedule::fixedSchedule(
                WorkSchedule::FULLTIME,
                $startDate->format('Y-m-d')
            ) === null) {
                throw new InvalidArgumentException('Fulltime không có lịch làm việc mặc định vào cuối tuần.');
            }
            $attendanceId = null;
            if ($matchingAssignmentId !== null) {
                $createAttendance = $this->pdo->prepare(
                    'INSERT INTO cham_cong (nhan_vien_id, phan_ca_id, ngay_lam, trang_thai)
                     VALUES (:employee_id, :assignment_id, :work_date, \'CHUA_CHECK_IN\')
                     ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
                );
                $createAttendance->execute([
                    'employee_id' => $employeeId,
                    'assignment_id' => $matchingAssignmentId,
                    'work_date' => $startDate->format('Y-m-d'),
                ]);
                $attendanceStatement = $this->pdo->prepare(
                    'SELECT id FROM cham_cong WHERE phan_ca_id = :assignment_id'
                );
                $attendanceStatement->execute(['assignment_id' => $matchingAssignmentId]);
                $attendanceId = $attendanceStatement->fetchColumn();
                if ($attendanceId === false) {
                    throw new RuntimeException('Không thể liên kết đơn tăng ca với lịch chấm công.');
                }
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO tang_ca (nhan_vien_id, cham_cong_id, gio_bat_dau, gio_ket_thuc, tong_phut_tang_ca, ly_do, trang_thai)
                 VALUES (:employee_id, :attendance_id, :start_at, :end_at, TIMESTAMPDIFF(MINUTE, :start_at_calc, :end_at_calc), :reason, \'CHO_DUYET\')'
            );
            $startValue = $startDate->format('Y-m-d H:i:s');
            $endValue = $endDate->format('Y-m-d H:i:s');
            $insert->execute([
                'employee_id' => $employeeId,
                'attendance_id' => $attendanceId,
                'start_at' => $startValue,
                'end_at' => $endValue,
                'start_at_calc' => $startValue,
                'end_at_calc' => $endValue,
                'reason' => trim($reason),
            ]);
            $requestId = (int) $this->pdo->lastInsertId();
            NotificationModel::sendToPermissionRecipients(
                $this->pdo,
                $employeeId,
                'overtime.receive',
                'Có yêu cầu tăng ca mới',
                sprintf(
                    '%s đã gửi yêu cầu tăng ca ngày %s, từ %s đến %s. Trạng thái: chờ duyệt. Vui lòng kiểm tra và xử lý.',
                    (string) $employee['ho_ten'],
                    $startDate->format('d/m/Y'),
                    $startDate->format('H:i'),
                    $endDate->format('H:i')
                ),
                'overtime_pending',
                '?action=admin-overtime',
                'overtime',
                $requestId
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function leaveTypes(): array
    {
        return self::LEAVE_TYPES;
    }

    public function leaveRequests(?int $employeeId = null, ?array $departmentIds = null, ?array $scopeEmployeeIds = null): array
    {
        $sql = 'SELECT l.id, e.ho_ten AS employee_name,
                       DATE_FORMAT(l.gio_bat_dau, \'%Y-%m-%dT%H:%i\') AS start,
                       DATE_FORMAT(l.gio_ket_thuc, \'%Y-%m-%dT%H:%i\') AS end,
                       l.loai_nghi AS leave_type,
                       l.ly_do AS reason,
                       l.created_at AS submitted_at,
                       l.workflow_stage,
                       COALESCE(reviewer.ho_ten, \'\') AS reviewer_name,
                       CASE l.trang_thai
                           WHEN \'CHO_DUYET\' THEN \'pending\'
                           WHEN \'DA_DUYET\' THEN \'approved\'
                           ELSE \'rejected\'
                       END AS status
                FROM lumicine_leave_requests l
                INNER JOIN nhan_vien e ON e.id = l.nhan_vien_id
                LEFT JOIN nhan_vien reviewer ON reviewer.id = l.nguoi_duyet_id';
        $parameters = [];
        $conditions = [];
        if ($employeeId !== null) {
            $conditions[] = 'l.nhan_vien_id = :employee_id';
            $parameters['employee_id'] = $employeeId;
        }
        if ($departmentIds !== null || $scopeEmployeeIds !== null) {
            $conditions[] = ltrim(substr(trim($this->employeeScopeClause(
                'e',
                $departmentIds ?? [],
                $scopeEmployeeIds ?? [],
                $parameters
            )), 4));
        }
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY l.created_at DESC, l.id DESC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public function submitLeave(
        int $employeeId,
        string $start,
        string $end,
        string $reason,
        string $leaveType
    ): void
    {
        $startDate = $this->parseDateTime($start);
        $endDate = $this->parseDateTime($end);
        $reason = trim($reason);
        if (
            $endDate <= $startDate
            || lumicineUtf8Length($reason) < 5
            || lumicineUtf8Length($reason) > 1000
            || !isset(self::LEAVE_TYPES[$leaveType])
        ) {
            throw new InvalidArgumentException('Thời gian hoặc lý do nghỉ phép không hợp lệ.');
        }
        $now = new DateTimeImmutable();
        if ($startDate < $now) {
            throw new InvalidArgumentException('Không thể đăng ký nghỉ phép trong quá khứ.');
        }

        $this->pdo->beginTransaction();
        try {
            $employeeCheck = $this->pdo->prepare(
                'SELECT id, ho_ten FROM nhan_vien
                 WHERE id = :id AND trang_thai = 1
                   AND (
                       ngay_nghi_viec IS NULL
                       OR (:leave_start_date < ngay_nghi_viec AND :leave_end_date < ngay_nghi_viec)
                   )'
            );
            $employeeCheck->execute([
                'id' => $employeeId,
                'leave_start_date' => $startDate->format('Y-m-d'),
                'leave_end_date' => $endDate->format('Y-m-d'),
            ]);
            $employee = $employeeCheck->fetch();
            if ($employee === false) {
                throw new InvalidArgumentException('Nhân viên không tồn tại hoặc đã ngừng hoạt động.');
            }

            $overlap = $this->pdo->prepare(
                'SELECT id FROM lumicine_leave_requests
                 WHERE nhan_vien_id = :employee_id
                   AND trang_thai IN (\'CHO_DUYET\', \'DA_DUYET\')
                   AND gio_bat_dau <= :end_at
                   AND gio_ket_thuc >= :start_at
                 LIMIT 1 FOR UPDATE'
            );
            $overlap->execute([
                'employee_id' => $employeeId,
                'start_at' => $startDate->format('Y-m-d H:i:s'),
                'end_at' => $endDate->format('Y-m-d H:i:s'),
            ]);
            if ($overlap->fetchColumn() !== false) {
                throw new InvalidArgumentException('Thời gian nghỉ phép bị trùng với đơn đang chờ duyệt hoặc đã được duyệt.');
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO lumicine_leave_requests
                 (nhan_vien_id, gio_bat_dau, gio_ket_thuc, loai_nghi, ly_do, trang_thai)
                 VALUES (:employee_id, :start_at, :end_at, :leave_type, :reason, \'CHO_DUYET\')'
            );
            $insert->execute([
                'employee_id' => $employeeId,
                'start_at' => $startDate->format('Y-m-d H:i:s'),
                'end_at' => $endDate->format('Y-m-d H:i:s'),
                'leave_type' => $leaveType,
                'reason' => $reason,
            ]);
            $requestId = (int) $this->pdo->lastInsertId();
            NotificationModel::sendToPermissionRecipients(
                $this->pdo,
                $employeeId,
                'leave.receive',
                'Có yêu cầu nghỉ phép mới',
                sprintf(
                    '%s đã gửi đơn nghỉ phép ngày %s, từ %s đến %s. Trạng thái: chờ duyệt. Vui lòng kiểm tra và xử lý.',
                    (string) $employee['ho_ten'],
                    $startDate->format('d/m/Y'),
                    $startDate->format('H:i'),
                    $endDate->format('H:i')
                ),
                'leave_pending',
                '?action=admin-leave',
                'leave',
                $requestId
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function leaveWorkflowStage(int $requestId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT workflow_stage
             FROM lumicine_leave_requests
             WHERE id = :id AND trang_thai = \'CHO_DUYET\''
        );
        $statement->execute(['id' => $requestId]);
        $stage = $statement->fetchColumn();

        return $stage === false ? null : (string) $stage;
    }

    public function advanceLeaveWorkflow(
        int $requestId,
        string $action,
        int $actorUserId,
        ?int $actorEmployeeId
    ): void {
        $this->pdo->beginTransaction();
        try {
            $requestStatement = $this->pdo->prepare(
                'SELECT l.nhan_vien_id, l.gio_bat_dau, l.gio_ket_thuc, l.workflow_stage,
                        COALESCE(e.ho_ten, \'\') AS employee_name
                 FROM lumicine_leave_requests l
                 LEFT JOIN nhan_vien e ON e.id = l.nhan_vien_id
                 WHERE l.id = :id AND l.trang_thai = \'CHO_DUYET\' FOR UPDATE'
            );
            $requestStatement->execute(['id' => $requestId]);
            $request = $requestStatement->fetch();
            if ($request === false) {
                throw new InvalidArgumentException('Đơn nghỉ phép không tồn tại hoặc đã được xử lý.');
            }
            if (
                $actorEmployeeId !== null
                && (int) $request['nhan_vien_id'] === $actorEmployeeId
            ) {
                throw new InvalidArgumentException('Không thể tự xử lý đơn nghỉ phép của chính mình.');
            }

            $stage = (string) $request['workflow_stage'];
            $nextStage = $this->nextRequestWorkflowStage($stage, $action);
            $databaseStatus = $action === 'approve'
                ? 'DA_DUYET'
                : ($action === 'reject' ? 'TU_CHOI' : 'CHO_DUYET');
            $statement = $this->pdo->prepare(
                'UPDATE lumicine_leave_requests
                 SET trang_thai = :status,
                     workflow_stage = :next_stage,
                     nguoi_duyet_id = COALESCE(:reviewer_id, nguoi_duyet_id)
                 WHERE id = :id AND trang_thai = \'CHO_DUYET\''
            );
            $statement->execute([
                'status' => $databaseStatus,
                'next_stage' => $nextStage,
                'reviewer_id' => $nextStage === 'completed' ? $actorEmployeeId : null,
                'id' => $requestId,
            ]);
            if ($statement->rowCount() === 0) {
                throw new InvalidArgumentException('Đơn nghỉ phép không tồn tại hoặc đã được xử lý.');
            }

            $this->insertWorkflowEvent(
                'leave',
                $requestId,
                $action,
                $stage,
                $nextStage,
                $actorUserId
            );
            if ($nextStage !== 'completed') {
                $nextPermission = [
                    'department_confirmation' => 'leave.confirm',
                    'executive_approval' => 'leave.approve',
                ][$nextStage] ?? null;
                if ($nextPermission !== null) {
                    $startAt = new DateTimeImmutable((string) $request['gio_bat_dau']);
                    $endAt = new DateTimeImmutable((string) $request['gio_ket_thuc']);
                    NotificationModel::sendToPermissionRecipients(
                        $this->pdo,
                        (int) $request['nhan_vien_id'],
                        $nextPermission,
                        'Yêu cầu nghỉ phép cần được xử lý',
                        sprintf(
                            '%s đã gửi đơn nghỉ phép ngày %s, từ %s đến %s. Trạng thái: chờ duyệt. Vui lòng kiểm tra và xử lý.',
                            (string) $request['employee_name'],
                            $startAt->format('d/m/Y'),
                            $startAt->format('H:i'),
                            $endAt->format('H:i')
                        ),
                        'leave_pending',
                        '?action=admin-leave',
                        'leave',
                        $requestId
                    );
                }
            }
            if ($nextStage === 'completed') {
                $approved = $action === 'approve';
                $start = (new DateTimeImmutable((string) $request['gio_bat_dau']))->format('d/m/Y H:i');
                NotificationModel::sendToEmployee(
                    $this->pdo,
                    (int) $request['nhan_vien_id'],
                    $approved ? 'Đơn nghỉ phép đã được duyệt' : 'Đơn nghỉ phép bị từ chối',
                    'Đơn nghỉ phép bắt đầu lúc ' . $start . ' đã '
                        . ($approved ? 'được duyệt.' : 'bị từ chối.'),
                    $approved ? 'leave_approved' : 'leave_rejected',
                    '?action=requests',
                    'leave',
                    $requestId
                );
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function cancelLeave(int $requestId, int $employeeId): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM lumicine_leave_requests
             WHERE id = :id AND nhan_vien_id = :employee_id AND trang_thai = \'CHO_DUYET\''
        );
        $statement->execute([
            'id' => $requestId,
            'employee_id' => $employeeId,
        ]);
        if ($statement->rowCount() === 0) {
            throw new InvalidArgumentException('Chỉ có thể hủy đơn nghỉ phép đang chờ duyệt.');
        }
    }

    public function overtimeWorkflowStage(int $requestId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT workflow_stage
             FROM tang_ca
             WHERE id = :id AND trang_thai = \'CHO_DUYET\''
        );
        $statement->execute(['id' => $requestId]);
        $stage = $statement->fetchColumn();

        return $stage === false ? null : (string) $stage;
    }

    public function advanceOvertimeWorkflow(
        int $requestId,
        string $action,
        int $actorUserId,
        ?int $actorEmployeeId
    ): void
    {
        $this->pdo->beginTransaction();
        try {
            $requestStatement = $this->pdo->prepare(
                'SELECT o.id, o.nhan_vien_id, o.cham_cong_id,
                        o.gio_bat_dau, o.gio_ket_thuc, o.trang_thai, o.workflow_stage,
                        COALESCE(e.ho_ten, \'\') AS employee_name
                 FROM tang_ca o
                 LEFT JOIN cham_cong c ON c.id = o.cham_cong_id
                 LEFT JOIN phan_ca a ON a.id = c.phan_ca_id
                 LEFT JOIN nhan_vien e ON e.id = COALESCE(o.nhan_vien_id, a.nhan_vien_id)
                 WHERE o.id = :id AND o.trang_thai = \'CHO_DUYET\' FOR UPDATE'
            );
            $requestStatement->execute(['id' => $requestId]);
            $request = $requestStatement->fetch();
            if ($request === false) {
                throw new InvalidArgumentException('Đơn tăng ca không tồn tại hoặc đã được xử lý.');
            }

            $notificationEmployeeId = (int) ($request['nhan_vien_id'] ?? 0);
            if ($notificationEmployeeId === 0 && $request['cham_cong_id'] !== null) {
                $legacyStatement = $this->pdo->prepare(
                    'SELECT nhan_vien_id FROM cham_cong WHERE id = :attendance_id'
                );
                $legacyStatement->execute(['attendance_id' => $request['cham_cong_id']]);
                $notificationEmployeeId = (int) ($legacyStatement->fetchColumn() ?: 0);
            }
            if (
                $actorEmployeeId !== null
                && $notificationEmployeeId > 0
                && $notificationEmployeeId === $actorEmployeeId
            ) {
                throw new InvalidArgumentException('Không thể tự xử lý đơn tăng ca của chính mình.');
            }

            $stage = (string) $request['workflow_stage'];
            $nextStage = $this->nextRequestWorkflowStage($stage, $action);
            $databaseStatus = $action === 'approve'
                ? 'DA_DUYET'
                : ($action === 'reject' ? 'TU_CHOI' : 'CHO_DUYET');
            if ($action === 'approve') {
                $employeeId = $notificationEmployeeId;
                if ($employeeId < 1) {
                    throw new InvalidArgumentException('Đơn tăng ca chưa gắn hồ sơ nhân viên.');
                }
                $start = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $request['gio_bat_dau']);
                $end = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $request['gio_ket_thuc']);
                if (!$start || !$end || $end <= $start || $this->overlapsAdministrativeHours($start, $end)) {
                    throw new InvalidArgumentException('Chỉ được duyệt tăng ca ngoài giờ hành chính 08:00 - 17:00.');
                }
                $employeeCheck = $this->pdo->prepare(
                    'SELECT id FROM nhan_vien
                     WHERE id = :id AND trang_thai = 1
                       AND (
                           ngay_nghi_viec IS NULL
                           OR (:start_date < ngay_nghi_viec AND :end_date < ngay_nghi_viec)
                       )'
                );
                $employeeCheck->execute([
                    'id' => $employeeId,
                    'start_date' => $start->format('Y-m-d'),
                    'end_date' => $end->format('Y-m-d'),
                ]);
                if ($employeeCheck->fetchColumn() === false) {
                    throw new InvalidArgumentException('Không thể duyệt tăng ca sau ngày nghỉ việc.');
                }
            }

            $statement = $this->pdo->prepare(
                'UPDATE tang_ca
                 SET trang_thai = :status,
                     workflow_stage = :next_stage,
                     nguoi_duyet_id = COALESCE(:reviewer_id, nguoi_duyet_id)
                 WHERE id = :id AND trang_thai = \'CHO_DUYET\''
            );
            $statement->execute([
                'status' => $databaseStatus,
                'next_stage' => $nextStage,
                'reviewer_id' => $nextStage === 'completed' ? $actorEmployeeId : null,
                'id' => $requestId,
            ]);
            if ($statement->rowCount() === 0) {
                throw new InvalidArgumentException('Đơn tăng ca không tồn tại hoặc đã được xử lý.');
            }
            $this->insertWorkflowEvent(
                'overtime',
                $requestId,
                $action,
                $stage,
                $nextStage,
                $actorUserId
            );
            if ($nextStage !== 'completed') {
                $nextPermission = [
                    'department_confirmation' => 'overtime.confirm',
                    'executive_approval' => 'overtime.approve',
                ][$nextStage] ?? null;
                if ($nextPermission !== null && $notificationEmployeeId > 0) {
                    $startAt = new DateTimeImmutable((string) $request['gio_bat_dau']);
                    $endAt = new DateTimeImmutable((string) $request['gio_ket_thuc']);
                    NotificationModel::sendToPermissionRecipients(
                        $this->pdo,
                        $notificationEmployeeId,
                        $nextPermission,
                        'Yêu cầu tăng ca cần được xử lý',
                        sprintf(
                            '%s đã gửi yêu cầu tăng ca ngày %s, từ %s đến %s. Trạng thái: chờ duyệt. Vui lòng kiểm tra và xử lý.',
                            (string) $request['employee_name'],
                            $startAt->format('d/m/Y'),
                            $startAt->format('H:i'),
                            $endAt->format('H:i')
                        ),
                        'overtime_pending',
                        '?action=admin-overtime',
                        'overtime',
                        $requestId
                    );
                }
            }
            if ($notificationEmployeeId > 0 && $nextStage === 'completed') {
                $approved = $action === 'approve';
                $start = (new DateTimeImmutable((string) $request['gio_bat_dau']))->format('d/m/Y H:i');
                NotificationModel::sendToEmployee(
                    $this->pdo,
                    $notificationEmployeeId,
                    $approved ? 'Đơn tăng ca đã được duyệt' : 'Đơn tăng ca bị từ chối',
                    'Đơn tăng ca bắt đầu lúc ' . $start . ' đã '
                        . ($approved ? 'được duyệt.' : 'bị từ chối.'),
                    $approved ? 'overtime_approved' : 'overtime_rejected',
                    '?action=requests',
                    'overtime',
                    $requestId
                );
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function nextRequestWorkflowStage(string $stage, string $action): string
    {
        if ($stage === 'hr_intake' && $action === 'receive') {
            return 'department_confirmation';
        }
        if ($stage === 'department_confirmation' && $action === 'confirm') {
            return 'executive_approval';
        }
        if (
            in_array($stage, ['department_confirmation', 'executive_approval'], true)
            && $action === 'reject'
        ) {
            return 'completed';
        }
        if ($stage === 'executive_approval' && $action === 'approve') {
            return 'completed';
        }

        throw new InvalidArgumentException('Thao tác không phù hợp với bước xử lý hiện tại.');
    }

    private function insertWorkflowEvent(
        string $workflowType,
        int $workflowId,
        string $action,
        string $stageFrom,
        string $stageTo,
        int $actorUserId
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_workflow_events
                (workflow_type, workflow_id, action, stage_from, stage_to, actor_user_id)
             VALUES
                (:workflow_type, :workflow_id, :action, :stage_from, :stage_to, :actor_user_id)'
        );
        $statement->execute([
            'workflow_type' => $workflowType,
            'workflow_id' => $workflowId,
            'action' => $action,
            'stage_from' => $stageFrom,
            'stage_to' => $stageTo,
            'actor_user_id' => $actorUserId,
        ]);
    }

    public function holidays(int $year): array
    {
        $statement = $this->pdo->prepare(
            'SELECT DATE_FORMAT(ngay, \'%Y-%m-%d\') AS date, ten_ngay AS name,
                    loai_ngay AS type, \'manual\' AS source
             FROM lumicine_holidays WHERE YEAR(ngay) = :year ORDER BY ngay'
        );
        $statement->execute(['year' => $year]);

        return $statement->fetchAll();
    }

    public function addHoliday(string $date, string $name, string $type): void
    {
        $this->validateDate($date);
        if (mb_strlen(trim($name)) === 0 || mb_strlen(trim($name)) > 150) {
            throw new InvalidArgumentException('Tên ngày nghỉ không hợp lệ.');
        }
        if (!in_array($type, ['holiday', 'workday'], true)) {
            throw new InvalidArgumentException('Loại ngày không hợp lệ.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_holidays (ngay, ten_ngay, loai_ngay)
             VALUES (:date, :name, :type)'
        );
        try {
            $statement->execute(['date' => $date, 'name' => trim($name), 'type' => $type]);
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw new InvalidArgumentException('Ngày này đã có trong lịch nghỉ.');
            }
            throw $exception;
        }
    }

    public function removeHoliday(string $date): void
    {
        $this->validateDate($date);
        $statement = $this->pdo->prepare('DELETE FROM lumicine_holidays WHERE ngay = :date');
        $statement->execute(['date' => $date]);
        if ($statement->rowCount() === 0) {
            throw new InvalidArgumentException('Không tìm thấy ngày nghỉ cần xóa.');
        }
    }

    public function payrollStartDay(): int
    {
        $statement = $this->pdo->prepare(
            'SELECT setting_value FROM lumicine_settings WHERE setting_key = :setting_key'
        );
        $statement->execute(['setting_key' => 'payroll_start_day']);
        $value = $statement->fetchColumn();
        $day = filter_var($value, FILTER_VALIDATE_INT);
        if ($value === false || $day === false || $day < 1 || $day > 31) {
            throw new RuntimeException('Ngày bắt đầu kỳ lương trong cài đặt không hợp lệ.');
        }

        return $day;
    }

    public function savePayrollStartDay(int $day): void
    {
        if ($day < 1 || $day > 31) {
            throw new InvalidArgumentException('Ngày bắt đầu kỳ lương phải từ 1 đến 31.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_settings (setting_key, setting_value)
             VALUES (\'payroll_start_day\', :insert_value)
             ON DUPLICATE KEY UPDATE setting_value = :update_value'
        );
        $statement->execute([
            'insert_value' => (string) $day,
            'update_value' => (string) $day,
        ]);
    }

    public function attendanceReport(
        int $month,
        int $year,
        ?array $departmentIds = null,
        ?array $employeeIds = null
    ): array
    {
        if ($month < 1 || $month > 12 || $year < 2020 || $year > 2100) {
            throw new InvalidArgumentException('Kỳ báo cáo không hợp lệ.');
        }

        $startDay = $this->payrollStartDay();
        $periodStart = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $periodStart = $periodStart->setDate(
            $year,
            $month,
            min($startDay, (int) $periodStart->format('t'))
        );
        $nextPeriodStart = $periodStart->modify('first day of next month');
        $nextPeriodStart = $nextPeriodStart->setDate(
            (int) $nextPeriodStart->format('Y'),
            (int) $nextPeriodStart->format('n'),
            min($startDay, (int) $nextPeriodStart->format('t'))
        );
        $periodEnd = $nextPeriodStart->modify('-1 day')->format('Y-m-d');
        $periodStartValue = $periodStart->format('Y-m-d');
        $leaveTypes = self::LEAVE_TYPES;
        $employeeParameters = [
            'history_start' => $periodStartValue,
            'history_end' => $periodEnd,
        ];
        $employeeScopeSql = '';
        if ($departmentIds !== null || $employeeIds !== null) {
            $employeeScopeSql = $this->employeeScopeClause(
                'e',
                $departmentIds ?? [],
                $employeeIds ?? [],
                $employeeParameters
            );
        }
        $employeeStatement = $this->pdo->prepare(
            'SELECT e.id, e.ma_nhan_vien AS employee_code, e.ho_ten AS name,
                    COALESCE(d.ten_phong_ban, \'\') AS department,
                    COALESCE(e.chuc_vu, \'\') AS position,
                    e.loai_nhan_vien AS employee_type,
                    e.ngay_nghi_viec AS termination_date
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.ma_phong_ban
             WHERE (
                e.trang_thai = 1
                OR EXISTS (
                    SELECT 1 FROM phan_ca history
                    WHERE history.nhan_vien_id = e.id
                      AND history.trang_thai = \'DA_PHAN\'
                      AND history.ngay_lam BETWEEN :history_start AND :history_end
                      AND (e.ngay_nghi_viec IS NULL OR history.ngay_lam < e.ngay_nghi_viec)
                ))
                ' . $employeeScopeSql . '
             ORDER BY e.ho_ten'
        );
        $employeeStatement->execute($employeeParameters);
        $employees = [];
        foreach ($employeeStatement->fetchAll() as $row) {
            $employees[(int) $row['id']] = [
                'id' => $row['employee_code'],
                'name' => $row['name'],
                'department' => $row['department'],
                'position' => $row['position'],
                'employeeType' => $row['employee_type'],
                'terminationDate' => $row['termination_date'],
                'workingDays' => 0,
                'worked' => 0,
                'leave' => 0,
                'leaveByType' => array_fill_keys(array_keys($leaveTypes), 0),
                'partialLeave' => 0,
                'incomplete' => 0,
                'absent' => 0,
                'late' => 0,
                'lateMinutes' => 0,
                'lateMinutesPerOccurrence' => 0,
                'earlyMinutes' => 0,
                'overtime' => 0,
                'holidayWorkDays' => 0,
                'holidayRestDays' => 0,
                'makeupWorkDates' => [],
                'dailyRecords' => [],
                '_days' => [],
            ];
        }

        $assignmentStatement = $this->pdo->prepare(
            'SELECT a.nhan_vien_id AS employee_id, a.ngay_lam AS work_date,
                    s.gio_bat_dau AS shift_start, s.gio_ket_thuc AS shift_end,
                    c.thoi_gian_vao AS check_in, c.thoi_gian_ra AS check_out,
                    c.trang_thai AS attendance_status,
                    COALESCE(c.so_phut_di_muon, 0) AS late_minutes,
                    COALESCE(c.so_phut_ve_som, 0) AS early_minutes,
                    (SELECT l.loai_nghi
                     FROM lumicine_leave_requests l
                     WHERE l.nhan_vien_id = a.nhan_vien_id
                       AND l.trang_thai = \'DA_DUYET\'
                       AND l.gio_bat_dau <= TIMESTAMP(a.ngay_lam, s.gio_bat_dau)
                       AND l.gio_ket_thuc >= TIMESTAMP(
                           CASE
                               WHEN s.gio_ket_thuc <= s.gio_bat_dau
                                   THEN DATE_ADD(a.ngay_lam, INTERVAL 1 DAY)
                               ELSE a.ngay_lam
                           END,
                           s.gio_ket_thuc
                       )
                     ORDER BY l.gio_bat_dau, l.id
                     LIMIT 1) AS full_leave_type,
                    EXISTS (
                        SELECT 1 FROM lumicine_leave_requests l
                        WHERE l.nhan_vien_id = a.nhan_vien_id
                          AND l.trang_thai = \'DA_DUYET\'
                          AND l.gio_bat_dau < TIMESTAMP(
                              CASE
                                  WHEN s.gio_ket_thuc <= s.gio_bat_dau
                                      THEN DATE_ADD(a.ngay_lam, INTERVAL 1 DAY)
                                  ELSE a.ngay_lam
                              END,
                              s.gio_ket_thuc
                          )
                          AND l.gio_ket_thuc > TIMESTAMP(a.ngay_lam, s.gio_bat_dau)
                    ) AS has_approved_leave
             FROM phan_ca a
             INNER JOIN nhan_vien e ON e.id = a.nhan_vien_id
             INNER JOIN ca_lam_viec s ON s.id = a.ca_lam_viec_id
             LEFT JOIN cham_cong c ON c.phan_ca_id = a.id
             WHERE a.trang_thai = \'DA_PHAN\'
               AND e.loai_nhan_vien = \'INTERN\'
               AND a.ngay_lam BETWEEN :period_start AND :period_end
               AND (e.ngay_nghi_viec IS NULL OR a.ngay_lam < e.ngay_nghi_viec)
               AND (a.dia_diem IS NULL OR a.dia_diem <> \'Tăng ca\')
             ORDER BY a.nhan_vien_id, a.ngay_lam, s.gio_bat_dau'
        );
        $assignmentStatement->execute([
            'period_start' => $periodStartValue,
            'period_end' => $periodEnd,
        ]);
        $rows = $assignmentStatement->fetchAll();

        foreach ($rows as $row) {
            $employeeId = (int) $row['employee_id'];
            if (!isset($employees[$employeeId])) {
                continue;
            }
            $workDate = (string) $row['work_date'];
            if (!isset($employees[$employeeId]['_days'][$workDate])) {
                $employees[$employeeId]['_days'][$workDate] = [
                    'date' => $workDate,
                    'assignmentCount' => 0,
                    'fullLeaveCount' => 0,
                    'fullLeaveTypes' => [],
                    'hasApprovedLeave' => false,
                    'hasCheckIn' => false,
                    'hasCompletedShift' => false,
                    'checkIn' => '',
                    'checkOut' => '',
                    'lateMinutes' => 0,
                    'earlyMinutes' => 0,
                    'attendanceStatus' => null,
                ];
            }
            $day =& $employees[$employeeId]['_days'][$workDate];
            $day['assignmentCount']++;
            $day['hasApprovedLeave'] = $day['hasApprovedLeave'] || (bool) $row['has_approved_leave'];
            if ($row['full_leave_type'] !== null && isset($leaveTypes[$row['full_leave_type']])) {
                $day['fullLeaveCount']++;
                $day['fullLeaveTypes'][$row['full_leave_type']] = true;
            }

            if ($row['check_in'] !== null) {
                $day['hasCheckIn'] = true;
                $day['checkIn'] = $day['checkIn'] === ''
                    ? date('H:i', strtotime($row['check_in']))
                    : min($day['checkIn'], date('H:i', strtotime($row['check_in'])));
                $day['lateMinutes'] += (int) $row['late_minutes'];
                if ($row['check_out'] !== null) {
                    $day['hasCompletedShift'] = true;
                    $formattedCheckOut = date('H:i', strtotime($row['check_out']));
                    $day['checkOut'] = $day['checkOut'] === ''
                        ? $formattedCheckOut
                        : max($day['checkOut'], $formattedCheckOut);
                    $day['earlyMinutes'] += (int) $row['early_minutes'];
                }
                $day['attendanceStatus'] = $row['attendance_status'];
            } elseif ($row['attendance_status'] === 'VANG_MAT') {
                $day['attendanceStatus'] = 'VANG_MAT';
            }
            unset($day);
        }

        foreach ($employees as &$employee) {
            foreach ($employee['_days'] as $day) {
                $employee['workingDays']++;
                if ($day['hasCheckIn']) {
                    if ($day['hasCompletedShift']) {
                        $employee['worked']++;
                        $employee['lateMinutes'] += $day['lateMinutes'];
                        $employee['earlyMinutes'] += $day['earlyMinutes'];
                        if ($day['lateMinutes'] > 0) {
                            $employee['late']++;
                        }
                        $state = $day['lateMinutes'] > 0
                            ? 'late'
                            : ($day['earlyMinutes'] > 0 ? 'early' : 'on-time');
                    } else {
                        $employee['incomplete']++;
                        $state = 'incomplete';
                    }
                } elseif ($day['fullLeaveCount'] === $day['assignmentCount']) {
                    $employee['leave']++;
                    foreach (array_keys($day['fullLeaveTypes']) as $leaveType) {
                        $employee['leaveByType'][$leaveType]++;
                    }
                    $state = 'leave';
                } elseif ($day['hasApprovedLeave']) {
                    $employee['partialLeave']++;
                    $state = 'partial-leave';
                } else {
                    $employee['absent']++;
                    $state = 'absent';
                }

                $employee['dailyRecords'][] = [
                    'date' => $day['date'],
                    'checkIn' => $day['checkIn'],
                    'checkOut' => $day['checkOut'],
                    'state' => $state,
                    'lateMinutes' => $day['lateMinutes'],
                    'earlyMinutes' => $day['earlyMinutes'],
                    'leaveTypes' => array_keys($day['fullLeaveTypes']),
                    'attendanceStatus' => $day['attendanceStatus'],
                ];
            }
            unset($employee['_days']);
        }
        unset($employee);

        $fulltimeIds = [];
        foreach ($employees as $employeeId => $employee) {
            if ($employee['employeeType'] === WorkSchedule::FULLTIME) {
                $fulltimeIds[] = (int) $employeeId;
            }
        }
        if ($fulltimeIds !== []) {
            $fulltimeAttendance = $this->fulltimeAttendanceRecords(
                $periodStartValue,
                $periodEnd,
                $fulltimeIds
            );
            $approvedLeavePeriods = $this->approvedLeavePeriods(
                $periodStartValue,
                $periodEnd,
                $fulltimeIds
            );
            $today = date('Y-m-d');
            foreach ($fulltimeIds as $employeeId) {
                $employee =& $employees[$employeeId];
                $cursor = new DateTimeImmutable($periodStartValue);
                $last = new DateTimeImmutable($periodEnd);
                while ($cursor <= $last) {
                    $workDate = $cursor->format('Y-m-d');
                    $cursor = $cursor->modify('+1 day');
                    if (
                        $employee['terminationDate'] !== null
                        && $workDate >= $employee['terminationDate']
                    ) {
                        continue;
                    }
                    $day = $this->fulltimeDayRecord(
                        $workDate,
                        $fulltimeAttendance[$employeeId][$workDate] ?? null,
                        $approvedLeavePeriods[$employeeId] ?? []
                    );
                    if ($day === null) {
                        continue;
                    }
                    $isCurrentShiftFinished = $workDate === $today
                        && $this->hasShiftEnded(
                            $workDate,
                            $day['shift_start'],
                            $day['shift_end']
                        );
                    if (
                        $workDate < $today
                        || ($workDate === $today && $isCurrentShiftFinished)
                        || $day['has_completed_shift']
                    ) {
                        $employee['workingDays']++;
                        if ($day['has_check_in'] && $day['has_completed_shift']) {
                            $employee['worked']++;
                            $employee['lateMinutes'] += $day['late_minutes'];
                            $employee['earlyMinutes'] += $day['early_minutes'];
                            if ($day['late_minutes'] > 0) {
                                $employee['late']++;
                            }
                        } elseif ($day['has_check_in']) {
                            $employee['incomplete']++;
                        } elseif ($day['full_leave_types'] !== []) {
                            $employee['leave']++;
                            foreach ($day['full_leave_types'] as $leaveType) {
                                if (isset($employee['leaveByType'][$leaveType])) {
                                    $employee['leaveByType'][$leaveType]++;
                                }
                            }
                        } elseif ($day['has_approved_leave']) {
                            $employee['partialLeave']++;
                        } else {
                            $employee['absent']++;
                        }
                    }
                    $employee['dailyRecords'][] = [
                        'date' => $day['date'],
                        'checkIn' => $day['check_in'],
                        'checkOut' => $day['check_out'],
                        'state' => $day['state'],
                        'lateMinutes' => $day['late_minutes'],
                        'earlyMinutes' => $day['early_minutes'],
                        'leaveTypes' => $day['full_leave_types'],
                        'attendanceStatus' => $day['attendance_status'],
                    ];
                }
                unset($employee);
            }
        }

        $overtimeStatement = $this->pdo->prepare(
            'SELECT COALESCE(t.nhan_vien_id, c.nhan_vien_id) AS employee_id,
                    SUM(t.tong_phut_tang_ca) AS overtime_minutes
             FROM tang_ca t
             LEFT JOIN cham_cong c ON c.id = t.cham_cong_id
             INNER JOIN nhan_vien e ON e.id = COALESCE(t.nhan_vien_id, c.nhan_vien_id)
             WHERE t.trang_thai = \'DA_DUYET\'
               AND DATE(t.gio_bat_dau) BETWEEN :period_start AND :period_end
               AND (e.ngay_nghi_viec IS NULL OR DATE(t.gio_bat_dau) < e.ngay_nghi_viec)
             GROUP BY COALESCE(t.nhan_vien_id, c.nhan_vien_id)'
        );
        $overtimeStatement->execute([
            'period_start' => $periodStartValue,
            'period_end' => $periodEnd,
        ]);
        foreach ($overtimeStatement->fetchAll() as $row) {
            $employeeId = (int) $row['employee_id'];
            if (isset($employees[$employeeId])) {
                $employees[$employeeId]['overtime'] = (int) $row['overtime_minutes'] / 60;
            }
        }

        foreach ($employees as &$employee) {
            $employee['lateMinutesPerOccurrence'] = $employee['late'] > 0
                ? (int) round($employee['lateMinutes'] / $employee['late'])
                : 0;
        }
        unset($employee);

        return array_values($employees);
    }

    public function dashboardReport(
        string $fromDate,
        string $toDate,
        ?int $departmentId = null,
        ?array $scopeDepartmentIds = null,
        ?array $scopeEmployeeIds = null
    ): array
    {
        $this->validateDate($fromDate);
        $this->validateDate($toDate);
        $start = new DateTimeImmutable($fromDate);
        $end = new DateTimeImmutable($toDate);
        if ($end < $start || (int) $start->diff($end)->format('%a') > 366) {
            throw new InvalidArgumentException('Khoảng thời gian báo cáo không hợp lệ.');
        }

        $scopedDepartmentIds = $scopeDepartmentIds
            ?? ($departmentId !== null ? [$departmentId] : null);
        $hasEmployeeScope = $scopedDepartmentIds !== null || $scopeEmployeeIds !== null;
        $employeeDepartmentIds = $scopedDepartmentIds ?? [];
        $employeeIds = $scopeEmployeeIds ?? [];
        $employeeParams = ['start' => $fromDate, 'end' => $toDate];
        $departmentClause = '';
        if ($hasEmployeeScope) {
            $departmentClause = $this->employeeScopeClause(
                'e',
                $employeeDepartmentIds,
                $employeeIds,
                $employeeParams
            );
        }

        $employeeCountParams = ['end' => $toDate];
        $employeeCountScope = '';
        if ($hasEmployeeScope) {
            $employeeCountScope = $this->employeeScopeClause(
                'e',
                $employeeDepartmentIds,
                $employeeIds,
                $employeeCountParams
            );
        }
        $employeeStatement = $this->pdo->prepare(
            'SELECT COUNT(DISTINCT e.id) AS total_employees
             FROM nhan_vien e
             WHERE e.trang_thai = 1
               AND (e.ngay_nghi_viec IS NULL OR e.ngay_nghi_viec > :end)'
               . $employeeCountScope
        );
        $employeeStatement->execute($employeeCountParams);
        $totalEmployees = (int) $employeeStatement->fetchColumn();

        $attendanceStatement = $this->pdo->prepare(
            'SELECT a.ngay_lam AS work_date,
                    a.nhan_vien_id AS employee_id,
                    e.ho_ten AS employee_name,
                    COALESCE(d.ten_phong_ban, \'Chưa phân công\') AS department_name,
                    COUNT(DISTINCT a.id) AS assignment_count,
                    COUNT(DISTINCT CASE
                        WHEN c.thoi_gian_vao IS NOT NULL AND c.thoi_gian_ra IS NOT NULL
                        THEN a.id END) AS completed_count,
                    MAX(CASE WHEN c.thoi_gian_vao IS NOT NULL AND c.thoi_gian_ra IS NOT NULL
                             AND COALESCE(c.so_phut_di_muon, 0) > 0 THEN 1 ELSE 0 END) AS is_late,
                    MAX(CASE WHEN c.thoi_gian_vao IS NOT NULL AND c.thoi_gian_ra IS NOT NULL
                             AND COALESCE(c.so_phut_di_muon, 0) = 0 THEN 1 ELSE 0 END) AS is_on_time,
                    EXISTS (
                        SELECT 1 FROM lumicine_leave_requests l
                        WHERE l.nhan_vien_id = a.nhan_vien_id
                          AND l.trang_thai = \'DA_DUYET\'
                          AND DATE(l.gio_bat_dau) <= a.ngay_lam
                          AND DATE(l.gio_ket_thuc) >= a.ngay_lam
                    ) AS is_leave
             FROM phan_ca a
             INNER JOIN nhan_vien e ON e.id = a.nhan_vien_id
             LEFT JOIN phong_ban d ON d.id = e.ma_phong_ban
             LEFT JOIN cham_cong c ON c.phan_ca_id = a.id
             WHERE a.trang_thai = \'DA_PHAN\'
               AND e.loai_nhan_vien = \'INTERN\'
               AND a.ngay_lam BETWEEN :start AND :end
               AND (e.ngay_nghi_viec IS NULL OR a.ngay_lam < e.ngay_nghi_viec)'
               . $departmentClause
               . ' GROUP BY a.ngay_lam, a.nhan_vien_id, e.ho_ten, d.ten_phong_ban
                 ORDER BY a.ngay_lam, a.nhan_vien_id'
        );
        $attendanceStatement->execute($employeeParams);

        $daily = [];
        $worked = 0;
        $late = 0;
        $leaveDays = 0;
        $leaveSeen = [];
        $topEmployees = [];
        $departmentWork = [];
        foreach ($attendanceStatement->fetchAll() as $row) {
            $date = (string) $row['work_date'];
            $employeeId = (int) $row['employee_id'];
            if (!isset($daily[$date])) {
                $daily[$date] = ['date' => $date, 'on_time' => 0, 'late' => 0, 'absent' => 0];
            }
            if ((int) $row['completed_count'] > 0) {
                $worked++;
                if ((int) $row['is_late'] === 1) {
                    $late++;
                    $daily[$date]['late']++;
                } else {
                    $daily[$date]['on_time']++;
                }
                if (!isset($topEmployees[$employeeId])) {
                    $topEmployees[$employeeId] = [
                        'name' => (string) $row['employee_name'],
                        'work_days' => 0,
                    ];
                }
                $topEmployees[$employeeId]['work_days']++;
                $departmentName = (string) $row['department_name'];
                $departmentWork[$departmentName] = ($departmentWork[$departmentName] ?? 0) + 1;
            } elseif ((int) $row['is_leave'] === 1) {
                $leaveKey = $date . ':' . $employeeId;
                if (!isset($leaveSeen[$leaveKey])) {
                    $leaveSeen[$leaveKey] = true;
                    $leaveDays++;
                }
            } else {
                $daily[$date]['absent']++;
            }
        }

        $fulltimeEmployeeParams = ['start' => $fromDate];
        $fulltimeDepartmentClause = '';
        if ($hasEmployeeScope) {
            $fulltimeDepartmentClause = $this->employeeScopeClause(
                'e',
                $employeeDepartmentIds,
                $employeeIds,
                $fulltimeEmployeeParams
            );
        }
        $fulltimeEmployeeStatement = $this->pdo->prepare(
            'SELECT e.id, e.ho_ten AS name, e.ngay_nghi_viec AS termination_date,
                    COALESCE(d.ten_phong_ban, \'Chưa phân công\') AS department_name
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.ma_phong_ban
             WHERE e.loai_nhan_vien = \'FULLTIME\'
               AND e.trang_thai = 1
               AND (e.ngay_nghi_viec IS NULL OR e.ngay_nghi_viec > :start)'
               . $fulltimeDepartmentClause
        );
        $fulltimeEmployeeStatement->execute($fulltimeEmployeeParams);
        $fulltimeEmployees = $fulltimeEmployeeStatement->fetchAll();
        $fulltimeIds = array_map(static fn (array $employee): int => (int) $employee['id'], $fulltimeEmployees);
        $fulltimeAttendance = $fulltimeIds === []
            ? []
            : $this->fulltimeAttendanceRecords($fromDate, $toDate, $fulltimeIds);
        $fulltimeLeavePeriods = $fulltimeIds === []
            ? []
            : $this->approvedLeavePeriods($fromDate, $toDate, $fulltimeIds);
        $today = date('Y-m-d');
        foreach ($fulltimeEmployees as $employee) {
            $employeeId = (int) $employee['id'];
            $cursor = new DateTimeImmutable($fromDate);
            while ($cursor <= $end) {
                $date = $cursor->format('Y-m-d');
                $cursor = $cursor->modify('+1 day');
                if (
                    $employee['termination_date'] !== null
                    && $date >= $employee['termination_date']
                ) {
                    continue;
                }
                $day = $this->fulltimeDayRecord(
                    $date,
                    $fulltimeAttendance[$employeeId][$date] ?? null,
                    $fulltimeLeavePeriods[$employeeId] ?? []
                );
                if ($day === null) {
                    continue;
                }
                $currentShiftFinished = $date === $today
                    && $this->hasShiftEnded($date, $day['shift_start'], $day['shift_end']);
                if (!isset($daily[$date])) {
                    $daily[$date] = ['date' => $date, 'on_time' => 0, 'late' => 0, 'absent' => 0];
                }
                if ($day['has_completed_shift']) {
                    $worked++;
                    if ($day['late_minutes'] > 0) {
                        $late++;
                        $daily[$date]['late']++;
                    } else {
                        $daily[$date]['on_time']++;
                    }
                    if (!isset($topEmployees[$employeeId])) {
                        $topEmployees[$employeeId] = ['name' => (string) $employee['name'], 'work_days' => 0];
                    }
                    $topEmployees[$employeeId]['work_days']++;
                    $departmentName = (string) $employee['department_name'];
                    $departmentWork[$departmentName] = ($departmentWork[$departmentName] ?? 0) + 1;
                } elseif ($day['has_approved_leave']) {
                    if ($date < $today || ($date === $today && $currentShiftFinished)) {
                        $leaveKey = $date . ':' . $employeeId;
                        if (!isset($leaveSeen[$leaveKey])) {
                            $leaveSeen[$leaveKey] = true;
                            $leaveDays++;
                        }
                    }
                } elseif ($date < $today || ($date === $today && $currentShiftFinished)) {
                    $daily[$date]['absent']++;
                }
            }
        }

        $leaveStatement = $this->pdo->prepare(
            'SELECT l.trang_thai,
                    COUNT(DISTINCT l.id) AS request_count
             FROM lumicine_leave_requests l
             INNER JOIN nhan_vien e ON e.id = l.nhan_vien_id
             WHERE DATE(l.gio_bat_dau) <= :end
               AND DATE(l.gio_ket_thuc) >= :start'
               . $departmentClause
               . ' GROUP BY l.trang_thai'
        );
        $leaveStatement->execute($employeeParams);
        $leaveStatus = ['approved' => 0, 'pending' => 0, 'rejected' => 0];
        foreach ($leaveStatement->fetchAll() as $row) {
            $key = $row['trang_thai'] === 'DA_DUYET' ? 'approved'
                : ($row['trang_thai'] === 'CHO_DUYET' ? 'pending' : 'rejected');
            $leaveStatus[$key] = (int) $row['request_count'];
        }

        $overtimeStatement = $this->pdo->prepare(
            'SELECT DATE(o.gio_bat_dau) AS overtime_date,
                    o.trang_thai,
                    SUM(COALESCE(o.tong_phut_tang_ca, 0)) AS overtime_minutes
             FROM tang_ca o
             INNER JOIN nhan_vien e ON e.id = COALESCE(o.nhan_vien_id,
                 (SELECT c.nhan_vien_id FROM cham_cong c WHERE c.id = o.cham_cong_id LIMIT 1))
             WHERE DATE(o.gio_bat_dau) BETWEEN :start AND :end'
               . $departmentClause
               . ' GROUP BY DATE(o.gio_bat_dau), o.trang_thai
                 ORDER BY overtime_date'
        );
        $overtimeStatement->execute($employeeParams);
        $overtimeDaily = [];
        $overtimeTotals = ['approved' => 0, 'pending' => 0, 'rejected' => 0];
        foreach ($overtimeStatement->fetchAll() as $row) {
            $date = (string) $row['overtime_date'];
            $key = $row['trang_thai'] === 'DA_DUYET' ? 'approved'
                : ($row['trang_thai'] === 'CHO_DUYET' ? 'pending' : 'rejected');
            $minutes = (int) $row['overtime_minutes'];
            $overtimeTotals[$key] += $minutes;
            if (!isset($overtimeDaily[$date])) {
                $overtimeDaily[$date] = ['date' => $date, 'approved' => 0, 'pending' => 0, 'rejected' => 0];
            }
            $overtimeDaily[$date][$key] += round($minutes / 60, 2);
        }

        $departmentWorkRows = [];
        foreach ($departmentWork as $department => $workDays) {
            $departmentWorkRows[] = ['department' => $department, 'work_days' => $workDays];
        }
        usort(
            $departmentWorkRows,
            static fn (array $left, array $right): int => strcasecmp($left['department'], $right['department'])
        );
        $departmentWork = $departmentWorkRows;
        $topEmployees = array_values($topEmployees);
        usort($topEmployees, static function (array $left, array $right): int {
            return $right['work_days'] <=> $left['work_days']
                ?: strcasecmp($left['name'], $right['name']);
        });
        $topEmployees = array_slice($topEmployees, 0, 5);

        $cursor = new DateTimeImmutable($fromDate);
        $last = new DateTimeImmutable($toDate);
        $dailyFilled = [];
        while ($cursor <= $last) {
            $date = $cursor->format('Y-m-d');
            $dailyFilled[] = $daily[$date] ?? ['date' => $date, 'on_time' => 0, 'late' => 0, 'absent' => 0];
            $cursor = $cursor->modify('+1 day');
        }

        $overtimeFilled = [];
        $cursor = new DateTimeImmutable($fromDate);
        while ($cursor <= $last) {
            $date = $cursor->format('Y-m-d');
            $overtimeFilled[] = $overtimeDaily[$date] ?? ['date' => $date, 'approved' => 0, 'pending' => 0, 'rejected' => 0];
            $cursor = $cursor->modify('+1 day');
        }

        return [
            'period' => ['from' => $fromDate, 'to' => $toDate],
            'summary' => [
                'total_employees' => $totalEmployees,
                'total_work_days' => $worked,
                'total_late' => $late,
                'total_leave_days' => $leaveDays,
            ],
            'attendance_daily' => $dailyFilled,
            'department_work' => $departmentWork,
            'leave_status' => $leaveStatus,
            'overtime_daily' => $overtimeFilled,
            'overtime_totals' => [
                'approved_hours' => round($overtimeTotals['approved'] / 60, 2),
                'pending_hours' => round($overtimeTotals['pending'] / 60, 2),
                'rejected_hours' => round($overtimeTotals['rejected'] / 60, 2),
            ],
            'top_employees' => $topEmployees,
        ];
    }

    private function assignmentQuery(): string
    {
        return 'SELECT a.id, a.ngay_lam AS work_date, e.id AS employee_id,
                       e.ma_nhan_vien AS employee_code, e.ho_ten AS name,
                       COALESCE(e.chuc_vu, \'\') AS role,
                       COALESCE(d.ten_phong_ban, \'\') AS department,
                       c.id AS shift_id, c.ten_ca AS shift_name,
                       c.gio_bat_dau AS start, c.gio_ket_thuc AS end,
                       c.gio_nghi_bat_dau AS break_start, c.gio_nghi_ket_thuc AS break_end,
                       COALESCE(a.dia_diem, \'\') AS location
                FROM phan_ca a
                INNER JOIN nhan_vien e ON e.id = a.nhan_vien_id
                INNER JOIN ca_lam_viec c ON c.id = a.ca_lam_viec_id
                LEFT JOIN phong_ban d ON d.id = e.ma_phong_ban';
    }

    private function assertScheduleAvailable(
        int $employeeId,
        string $date,
        string $startTime,
        string $endTime,
        string $shiftName,
        ?int $excludedAssignmentId
    ): void {
        $newStart = new DateTimeImmutable($date . ' ' . $startTime);
        $newEnd = new DateTimeImmutable($date . ' ' . $endTime);
        if ($newEnd <= $newStart) {
            $newEnd = $newEnd->modify('+1 day');
        }

        $previousDate = (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
        $nextDate = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
        $sql = 'SELECT a.id, a.ngay_lam AS work_date, c.ten_ca AS shift_name,
                       c.gio_bat_dau AS start, c.gio_ket_thuc AS end, e.ho_ten AS employee_name
                FROM phan_ca a
                INNER JOIN ca_lam_viec c ON c.id = a.ca_lam_viec_id
                INNER JOIN nhan_vien e ON e.id = a.nhan_vien_id
                WHERE a.nhan_vien_id = :employee_id
                  AND a.trang_thai = \'DA_PHAN\'
                  AND a.ngay_lam BETWEEN :previous_date AND :next_date';
        $parameters = [
            'employee_id' => $employeeId,
            'previous_date' => $previousDate,
            'next_date' => $nextDate,
        ];
        if ($excludedAssignmentId !== null) {
            $sql .= ' AND a.id <> :excluded_id';
            $parameters['excluded_id'] = $excludedAssignmentId;
        }
        $sql .= ' ORDER BY a.ngay_lam, c.gio_bat_dau FOR UPDATE';

        $existingStatement = $this->pdo->prepare($sql);
        $existingStatement->execute($parameters);
        $existingAssignments = $existingStatement->fetchAll();
        foreach ($existingAssignments as $existing) {
            $existingStart = new DateTimeImmutable($existing['work_date'] . ' ' . $existing['start']);
            $existingEnd = new DateTimeImmutable($existing['work_date'] . ' ' . $existing['end']);
            if ($existingEnd <= $existingStart) {
                $existingEnd = $existingEnd->modify('+1 day');
            }
            if (SchedulePlanningEngine::intervalsOverlap(
                $newStart->format('Y-m-d H:i:s'),
                $newEnd->format('Y-m-d H:i:s'),
                $existingStart->format('Y-m-d H:i:s'),
                $existingEnd->format('Y-m-d H:i:s')
            )) {
                throw new InvalidArgumentException(
                    $this->scheduleConflictMessage(
                        (string) $existing['employee_name'],
                        $date,
                        $shiftName,
                        $newStart,
                        $newEnd,
                        (string) $existing['shift_name'],
                        $existingStart,
                        $existingEnd
                    )
                );
            }
        }

        $policyTable = $this->pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'lumicine_schedule_policy\''
        );
        $policyTable->execute();
        if ((int) $policyTable->fetchColumn() === 0) {
            return;
        }
        $policy = $this->pdo->query(
            'SELECT min_rest_minutes FROM lumicine_schedule_policy WHERE id = 1'
        )->fetchColumn();
        $minimumRestMinutes = $policy === false ? 0 : (int) $policy;
        if ($minimumRestMinutes === 0) {
            return;
        }
        foreach ($existingAssignments as $existing) {
            $existingStart = new DateTimeImmutable($existing['work_date'] . ' ' . $existing['start']);
            $existingEnd = new DateTimeImmutable($existing['work_date'] . ' ' . $existing['end']);
            if ($existingEnd <= $existingStart) {
                $existingEnd = $existingEnd->modify('+1 day');
            }
            $gapMinutes = $newStart >= $existingEnd
                ? (int) (($newStart->getTimestamp() - $existingEnd->getTimestamp()) / 60)
                : ($existingStart >= $newEnd
                    ? (int) (($existingStart->getTimestamp() - $newEnd->getTimestamp()) / 60)
                    : 0);
            if ($gapMinutes < $minimumRestMinutes) {
                $existingStartLabel = $existingStart->format('H:i')
                    . ($existingStart->format('Y-m-d') !== $newStart->format('Y-m-d')
                        ? ' ngày ' . $existingStart->format('d/m/Y')
                        : '');
                $existingEndLabel = $existingEnd->format('H:i')
                    . ($existingEnd->format('Y-m-d') !== $existingStart->format('Y-m-d')
                        ? ' ngày ' . $existingEnd->format('d/m/Y')
                        : '');
                $newEndLabel = $newEnd->format('H:i')
                    . ($newEnd->format('Y-m-d') !== $newStart->format('Y-m-d')
                        ? ' ngày ' . $newEnd->format('d/m/Y')
                        : '');
                throw new InvalidArgumentException(
                    'Không thể phân ca cho ' . $existing['employee_name'] . ' ngày ' . $newStart->format('d/m/Y')
                    . '. Ca ' . $shiftName . ' (' . $newStart->format('H:i') . '–' . $newEndLabel
                    . ') chỉ cách ca ' . $existing['shift_name'] . ' (' . $existingStartLabel
                    . '–' . $existingEndLabel . ') ' . $gapMinutes
                    . ' phút, thấp hơn thời gian nghỉ tối thiểu ' . $minimumRestMinutes
                    . ' phút đã cấu hình. Vui lòng điều chỉnh lịch.'
                );
            }
        }
    }

    private function scheduleConflictMessage(
        string $employeeName,
        string $date,
        string $newShiftName,
        DateTimeImmutable $newStart,
        DateTimeImmutable $newEnd,
        string $existingShiftName,
        DateTimeImmutable $existingStart,
        DateTimeImmutable $existingEnd
    ): string {
        $existingStartLabel = $existingStart->format('H:i')
            . ($existingStart->format('Y-m-d') !== $date
                ? ' ngày ' . $existingStart->format('d/m/Y')
                : '');
        $existingEndLabel = $existingEnd->format('H:i')
            . ($existingEnd->format('Y-m-d') !== $existingStart->format('Y-m-d')
                ? ' ngày ' . $existingEnd->format('d/m/Y')
                : '');
        $newEndLabel = $newEnd->format('H:i')
            . ($newEnd->format('Y-m-d') !== $newStart->format('Y-m-d')
                ? ' ngày ' . $newEnd->format('d/m/Y')
                : '');

        return 'Không thể phân ca cho ' . $employeeName . ' ngày '
            . (new DateTimeImmutable($date))->format('d/m/Y')
            . '. Nhân viên đã có lịch ' . $existingShiftName . ' từ ' . $existingStartLabel
            . ' đến ' . $existingEndLabel . ', bị chồng lấn với ca mới ' . $newShiftName
            . ' từ ' . $newStart->format('H:i') . ' đến ' . $newEndLabel
            . '. Vui lòng điều chỉnh lịch trước khi lưu.';
    }

    private function findOrCreateShiftType(string $start, string $end): int
    {
        $statement = $this->pdo->prepare(
            'SELECT id FROM ca_lam_viec
             WHERE gio_bat_dau = :start AND gio_ket_thuc = :end AND trang_thai = 1
             ORDER BY id LIMIT 1'
        );
        $statement->execute(['start' => $start, 'end' => $end]);
        $shiftId = $statement->fetchColumn();
        if ($shiftId !== false) {
            return (int) $shiftId;
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO ca_lam_viec (ten_ca, gio_bat_dau, gio_ket_thuc, trang_thai)
             VALUES (:name, :start, :end, 1)'
        );
        $insert->execute([
            'name' => 'Ca ' . substr($start, 0, 5) . '-' . substr($end, 0, 5),
            'start' => $start,
            'end' => $end,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function validateDate(string $date): void
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Ngày không hợp lệ.');
        }
    }

    private function validateTime(string $time): void
    {
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $time) !== 1) {
            throw new InvalidArgumentException('Giờ làm việc không hợp lệ.');
        }
    }

    private function parseDateTime(string $value): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
        if (!$parsed || $parsed->format('Y-m-d\TH:i') !== $value) {
            throw new InvalidArgumentException('Thời gian không hợp lệ.');
        }

        return $parsed;
    }

    private function overlapsAdministrativeHours(DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        $date = $start->setTime(0, 0);
        $lastDate = $end->setTime(0, 0);

        while ($date <= $lastDate) {
            $workStart = $date->setTime(8, 0);
            $workEnd = $date->setTime(17, 0);
            if ($start < $workEnd && $end > $workStart) {
                return true;
            }
            $date = $date->modify('+1 day');
        }

        return false;
    }

    private function employeeScopeClause(
        string $alias,
        array $departmentIds,
        array $employeeIds,
        array &$parameters
    ): string {
        $conditions = [];
        if ($departmentIds !== []) {
            $conditions[] = $alias . '.ma_phong_ban IN ('
                . $this->placeholders('scope_department', $departmentIds, $parameters) . ')';
        }
        if ($employeeIds !== []) {
            $conditions[] = $alias . '.id IN ('
                . $this->placeholders('scope_employee', $employeeIds, $parameters) . ')';
        }

        return $conditions === [] ? ' AND 1=0' : ' AND (' . implode(' OR ', $conditions) . ')';
    }

    private function placeholders(string $prefix, array $values, array &$parameters): string
    {
        $placeholders = [];
        foreach (array_values(array_unique(array_map('intval', $values))) as $index => $value) {
            $name = $prefix . '_' . $index;
            $placeholders[] = ':' . $name;
            $parameters[$name] = $value;
        }

        return implode(', ', $placeholders);
    }
}
