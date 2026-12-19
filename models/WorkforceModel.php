<?php

require_once __DIR__ . '/SchedulePlanningEngine.php';
require_once __DIR__ . '/WorkSchedule.php';
require_once __DIR__ . '/NotificationModel.php';

class WorkforceModel extends BaseModel
{
    private const LEAVE_TYPES = [
        'PHEP_NAM' => 'PhÃ©p nÄƒm',
        'NGHI_OM' => 'Nghá»‰ á»‘m',
        'KHONG_LUONG' => 'Nghá»‰ khÃ´ng lÆ°Æ¡ng',
        'VIEC_RIENG' => 'Viá»‡c riÃªng',
        'KHAC' => 'KhÃ¡c',
    ];

    public function __construct()
    {
        parent::__construct();
    }

    public function unreadNotificationsCount(int $userId): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM thong_bao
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
             FROM thong_bao
             WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC
             LIMIT 50'
        );
        $statement->execute(['user_id' => $userId]);

        return NotificationModel::normalizeForDisplay($statement->fetchAll());
    }

    public function searchNotifications(
        int $userId,
        array $filters,
        ?array $departmentIds = null,
        ?array $employeeIds = null
    ): array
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
            throw new InvalidArgumentException('Loáº¡i thÃ´ng bÃ¡o khÃ´ng há»£p lá»‡.');
        }
        if (!in_array($status, ['all', 'unread', 'read'], true)) {
            throw new InvalidArgumentException('Tráº¡ng thÃ¡i thÃ´ng bÃ¡o khÃ´ng há»£p lá»‡.');
        }
        if (lumicineUtf8Length($search) > 100) {
            throw new InvalidArgumentException('Tá»« khÃ³a tÃ¬m kiáº¿m quÃ¡ dÃ i.');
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
            'SELECT COUNT(*) FROM thong_bao WHERE ' . $where
        );
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $offset = ($page - 1) * $perPage;
        $statsParameters = [];
        $statsWhere = '1=1';
        if ($departmentIds !== null || $employeeIds !== null) {
            $statsWhere .= $this->employeeScopeClause(
                'e',
                $departmentIds ?? [],
                $employeeIds ?? [],
                $statsParameters
            );
        }
        $statsStatement = $this->pdo->prepare(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN e.status = 1 AND (e.termination_date IS NULL OR e.termination_date > CURDATE()) THEN 1 ELSE 0 END) AS active_count,
                    SUM(CASE WHEN e.status <> 1 OR (e.termination_date IS NOT NULL AND e.termination_date <= CURDATE()) THEN 1 ELSE 0 END) AS inactive_count
             FROM nhan_vien e
             WHERE ' . $statsWhere
        );
        $statsStatement->execute($statsParameters);
        $stats = $statsStatement->fetch();
        $statement = $this->pdo->prepare(
            'SELECT id, title, message, type, url, entity_type, entity_id,
                    DATE_FORMAT(created_at, \'%Y-%m-%d %H:%i:%s\') AS created_at,
                    read_at IS NULL AS unread
             FROM thong_bao
             WHERE ' . $where . '
             ORDER BY created_at DESC, id DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset
        );
        $statement->execute($parameters);

        return [
            'notifications' => NotificationModel::normalizeForDisplay($statement->fetchAll()),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'pages' => max(1, (int) ceil($total / $perPage)),
            'stats' => [
                'total' => (int) ($stats['total'] ?? 0),
                'active' => (int) ($stats['active_count'] ?? 0),
                'inactive' => (int) ($stats['inactive_count'] ?? 0),
            ],
        ];
    }

    public function markNotificationsRead(int $userId): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE thong_bao
             SET read_at = CURRENT_TIMESTAMP
             WHERE user_id = :user_id AND read_at IS NULL'
        );
        $statement->execute(['user_id' => $userId]);
    }

    public function markNotificationRead(int $userId, int $notificationId): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE thong_bao
             SET read_at = COALESCE(read_at, CURRENT_TIMESTAMP)
             WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute(['id' => $notificationId, 'user_id' => $userId]);
        if ($statement->rowCount() > 0) {
            return true;
        }

        $check = $this->pdo->prepare(
            'SELECT 1 FROM thong_bao WHERE id = :id AND user_id = :user_id'
        );
        $check->execute(['id' => $notificationId, 'user_id' => $userId]);

        return $check->fetchColumn() !== false;
    }

    public function deleteNotification(int $userId, int $notificationId): bool
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM thong_bao WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute(['id' => $notificationId, 'user_id' => $userId]);

        return $statement->rowCount() > 0;
    }

    public function employeeProfile(int $employeeId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT e.id, e.employee_code AS employee_code, e.full_name AS name,
                    COALESCE(e.position_title, \'\') AS position,
                    COALESCE(d.department_name, \'\') AS department,
                    COALESCE(manager.full_name, \'\') AS manager_name,
                    e.department_id, e.manager_employee_id, e.employee_type,
                    e.status, e.termination_date,
                    COALESCE(u.birth_date, e.birth_date) AS birth_date,
                    COALESCE(u.phone, e.phone_number) AS phone,
                    COALESCE(u.email, e.email) AS email,
                    COALESCE(u.hire_date, e.hire_date) AS hire_date,
                    u.avatar_path,
                    u.work_email,
                    COALESCE(u.gender, e.gender) AS gender,
                    COALESCE(u.permanent_address, e.permanent_address) AS permanent_address,
                    COALESCE(u.current_address, e.current_address) AS current_address,
                    u.national_id_number, u.national_id_issue_date,
                    u.national_id_issue_place, u.emergency_phone,
                    (u.id IS NOT NULL) AS account_linked
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.department_id
             LEFT JOIN nhan_vien manager ON manager.id = e.manager_employee_id
             LEFT JOIN nguoi_dung u ON u.employee_id = e.id
             WHERE e.id = :employee_id
             LIMIT 1'
        );
        $statement->execute(['employee_id' => $employeeId]);
        $profile = $statement->fetch();
        if ($profile === false) {
            throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y há»“ sÆ¡ nhÃ¢n viÃªn.');
        }

        return $profile;
    }

    public function employeeProfileDetails(
        int $employeeId,
        ?int $month = null,
        ?int $year = null
    ): array
    {
        $profile = $this->employeeProfile($employeeId);
        if (($month === null) !== ($year === null)) {
            throw new InvalidArgumentException('ThÃ¡ng báº£ng cÃ´ng khÃ´ng há»£p lá»‡.');
        }
        $month = $month ?? (int) date('n');
        $year = $year ?? (int) date('Y');
        $timesheet = $this->employeeTimesheet(
            $employeeId,
            $month,
            $year,
            $this->payrollStartDay()
        );

        $attendanceCounts = [
            'scheduled' => count($timesheet['records']),
            'worked' => 0,
            'late' => 0,
            'early' => 0,
            'leave' => 0,
            'absent' => 0,
            'incomplete' => 0,
        ];
        foreach ($timesheet['records'] as $record) {
            if (($record['status'] ?? '') === 'leave') {
                $attendanceCounts['leave']++;
            } elseif (($record['status'] ?? '') === 'absent') {
                $attendanceCounts['absent']++;
            } elseif (($record['status'] ?? '') === 'incomplete') {
                $attendanceCounts['incomplete']++;
            }
            if (($record['status'] ?? '') === 'late') {
                $attendanceCounts['late']++;
            }
            if (($record['status'] ?? '') === 'early') {
                $attendanceCounts['early']++;
            }
            if (!empty($record['check_in']) && !empty($record['check_out'])) {
                $attendanceCounts['worked']++;
            }
        }

        $leaveRequests = $this->leaveRequests($employeeId);
        $approvedLeaveUsed = 0;
        $yearStart = sprintf('%04d-01-01', $year);
        $yearEnd = sprintf('%04d-12-31', $year);
        foreach ($leaveRequests as $request) {
            if (($request['status'] ?? '') !== 'approved'
                || ($request['leave_type'] ?? '') !== 'PHEP_NAM') {
                continue;
            }
            $start = substr((string) $request['start'], 0, 10);
            $end = substr((string) $request['end'], 0, 10);
            $overlapStart = max($start, $yearStart);
            $overlapEnd = min($end, $yearEnd);
            if ($overlapStart <= $overlapEnd) {
                $approvedLeaveUsed += (int) (
                    (strtotime($overlapEnd) - strtotime($overlapStart)) / 86400
                ) + 1;
            }
        }

        return [
            'profile' => $profile,
            'attendance' => [
                'summary' => $attendanceCounts,
                'records' => $timesheet['records'],
                'period' => $timesheet['period'],
                'overtime_minutes' => (int) $timesheet['summary']['overtime_minutes'],
            ],
            'leave' => [
                'allocated' => null,
                'used' => $approvedLeaveUsed,
                'remaining' => null,
                'history' => $leaveRequests,
            ],
            'overtime' => [
                'approved_minutes' => (int) $timesheet['summary']['overtime_minutes'],
                'history' => $this->overtimeRequests($employeeId),
            ],
        ];
    }

    public function saveEmployeeAccountProfile(int $employeeId, array $data): void
    {
        $fields = [
            'workEmail' => 190,
            'gender' => 32,
            'permanentAddress' => 500,
            'currentAddress' => 500,
            'nationalIdNumber' => 32,
            'nationalIdIssuePlace' => 190,
            'emergencyPhone' => 30,
        ];
        $values = [];
        foreach ($fields as $key => $maxLength) {
            $value = $data[$key] ?? null;
            if (!is_string($value)) {
                throw new InvalidArgumentException('ThÃ´ng tin há»“ sÆ¡ cÃ¡ nhÃ¢n khÃ´ng há»£p lá»‡.');
            }
            $value = trim($value);
            if (lumicineUtf8Length($value) > $maxLength) {
                throw new InvalidArgumentException('Má»™t hoáº·c nhiá»u thÃ´ng tin há»“ sÆ¡ vÆ°á»£t quÃ¡ Ä‘á»™ dÃ i cho phÃ©p.');
            }
            $values[$key] = $value === '' ? null : $value;
        }

        if ($values['workEmail'] !== null && filter_var($values['workEmail'], FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Email cÃ´ng viá»‡c khÃ´ng há»£p lá»‡.');
        }
        if ($values['gender'] !== null
            && !in_array($values['gender'], ['male', 'female', 'other', 'prefer_not_to_say'], true)) {
            throw new InvalidArgumentException('Giá»›i tÃ­nh khÃ´ng há»£p lá»‡.');
        }
        if ($values['emergencyPhone'] !== null
            && preg_match('/^[0-9+().\\s-]+$/', $values['emergencyPhone']) !== 1) {
            throw new InvalidArgumentException('Sá»‘ Ä‘iá»‡n thoáº¡i kháº©n cáº¥p khÃ´ng há»£p lá»‡.');
        }

        $issueDate = $data['nationalIdIssueDate'] ?? null;
        if (!is_string($issueDate)) {
            throw new InvalidArgumentException('NgÃ y cáº¥p CCCD khÃ´ng há»£p lá»‡.');
        }
        $issueDate = trim($issueDate);
        if ($issueDate !== '') {
            $this->validateDate($issueDate);
        }

        $account = $this->pdo->prepare(
            'SELECT id FROM nguoi_dung WHERE employee_id = :employee_id LIMIT 1'
        );
        $account->execute(['employee_id' => $employeeId]);
        if ($account->fetchColumn() === false) {
            throw new InvalidArgumentException(
                'NhÃ¢n viÃªn chÆ°a Ä‘Æ°á»£c liÃªn káº¿t vá»›i tÃ i khoáº£n; khÃ´ng thá»ƒ lÆ°u thÃ´ng tin vÃ o lumicine_users.'
            );
        }

        $statement = $this->pdo->prepare(
            'UPDATE nguoi_dung
             SET work_email = :work_email,
                 gender = :gender,
                 permanent_address = :permanent_address,
                 current_address = :current_address,
                 national_id_number = :national_id_number,
                 national_id_issue_date = :national_id_issue_date,
                 national_id_issue_place = :national_id_issue_place,
                 emergency_phone = :emergency_phone,
                 profile_updated_at = CURRENT_TIMESTAMP
             WHERE employee_id = :employee_id'
        );
        $statement->execute([
            'work_email' => $values['workEmail'],
            'gender' => $values['gender'],
            'permanent_address' => $values['permanentAddress'],
            'current_address' => $values['currentAddress'],
            'national_id_number' => $values['nationalIdNumber'],
            'national_id_issue_date' => $issueDate !== '' ? $issueDate : null,
            'national_id_issue_place' => $values['nationalIdIssuePlace'],
            'emergency_phone' => $values['emergencyPhone'],
            'employee_id' => $employeeId,
        ]);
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
            throw new InvalidArgumentException('Sá»‘ Ä‘iá»‡n thoáº¡i hoáº·c email khÃ´ng há»£p lá»‡.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE nguoi_dung
             SET phone = :phone, email = :email, profile_updated_at = CURRENT_TIMESTAMP
             WHERE employee_id = :employee_id'
        );
        $statement->execute([
            'employee_id' => $employeeId,
            'phone' => $phone !== '' ? $phone : null,
            'email' => $email !== '' ? $email : null,
        ]);
        if ($statement->rowCount() === 0) {
            $account = $this->pdo->prepare(
                'SELECT 1 FROM nguoi_dung WHERE employee_id = :employee_id LIMIT 1'
            );
            $account->execute(['employee_id' => $employeeId]);
            if ($account->fetchColumn() === false) {
                throw new InvalidArgumentException(
                    'NhÃ¢n viÃªn chÆ°a Ä‘Æ°á»£c liÃªn káº¿t vá»›i tÃ i khoáº£n Ä‘á»ƒ lÆ°u há»“ sÆ¡ cÃ¡ nhÃ¢n.'
                );
            }
        }
    }

    public function employeeTimesheet(int $employeeId, int $month, int $year, int $periodStartDay = 1): array
    {
        if (
            $month < 1 || $month > 12 || $year < 2020 || $year > 2100
            || $periodStartDay < 1 || $periodStartDay > 31
        ) {
            throw new InvalidArgumentException('ThÃ¡ng báº£ng cÃ´ng khÃ´ng há»£p lá»‡.');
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
            'SELECT a.work_date AS date,
                    MIN(s.start_at) AS shift_start, MAX(s.end_at) AS shift_end,
                    DATE_FORMAT(MIN(c.check_in_at), \'%H:%i\') AS check_in,
                    DATE_FORMAT(MAX(c.check_out_at), \'%H:%i\') AS check_out,
                    COALESCE(SUM(c.worked_minutes), 0) AS worked_minutes,
                    COALESCE(MAX(c.late_minutes), 0) AS late_minutes,
                    COALESCE(MAX(c.early_minutes), 0) AS early_minutes,
                    MAX(c.status = \'VANG_MAT\') AS is_absent,
                    EXISTS (
                        SELECT 1 FROM don_nghi_phep l
                        WHERE l.employee_id = a.employee_id
                          AND l.status = \'DA_DUYET\'
                          AND DATE(l.start_at) <= a.work_date
                          AND DATE(l.end_at) >= a.work_date
                    ) AS approved_leave,
                    COALESCE((
                        SELECT SUM(t.overtime_minutes)
                        FROM don_tang_ca t
                        WHERE t.employee_id = a.employee_id
                          AND t.status = \'DA_DUYET\'
                          AND DATE(t.start_at) = a.work_date
                    ), 0) AS overtime_minutes
             FROM phan_ca a
             INNER JOIN ca_lam_viec s ON s.id = a.shift_id
             INNER JOIN nhan_vien e ON e.id = a.employee_id
             LEFT JOIN cham_cong c ON c.shift_assignment_id = a.id
             WHERE a.employee_id = :employee_id
               AND a.status = \'DA_PHAN\'
               AND e.employee_type IN (\'INTERN\', \'PARTTIME\')
               AND a.work_date >= :month_start
               AND a.work_date < :next_month
               AND (e.termination_date IS NULL OR a.work_date < e.termination_date)
             GROUP BY a.employee_id, a.work_date
             ORDER BY a.work_date DESC'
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
             WHERE employee_code = :employee_code
               AND status = 1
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
               AND status = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $employeeId]);
        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    public function listEmployees(?array $departmentIds = null, ?array $employeeIds = null): array
    {
        $sql =
            'SELECT e.id, e.employee_code AS code, e.full_name AS name,
                    COALESCE(e.position_title, \'\') AS position,
                    e.employee_type AS employee_type,
                    e.manager_employee_id AS manager_employee_id,
                    COALESCE(d.department_name, \'\') AS department
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.department_id
             WHERE e.status = 1
               AND (e.termination_date IS NULL OR e.termination_date > CURDATE())';
        $parameters = [];
        if ($departmentIds !== null || $employeeIds !== null) {
            $sql .= $this->employeeScopeClause('e', $departmentIds ?? [], $employeeIds ?? [], $parameters);
        }
        $sql .= ' ORDER BY e.full_name';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function listPositions(
        ?array $departmentIds = null,
        ?array $employeeIds = null
    ): array {
        $sql = 'SELECT DISTINCT TRIM(e.position_title) AS position
                FROM nhan_vien e
                WHERE e.position_title IS NOT NULL AND TRIM(e.position_title) <> \'\'';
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
            'SELECT COALESCE(position_title, \'\') FROM nhan_vien WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $employeeId]);
        $position = $statement->fetchColumn();

        return $position === false ? null : (string) $position;
    }

    public function listManagedEmployees(?array $departmentIds = null, ?array $employeeIds = null): array
    {
        $sql =
            'SELECT e.id, e.employee_code AS code, e.full_name AS name,
                    COALESCE(e.position_title, \'\') AS position,
                    e.employee_type AS employee_type,
                    e.manager_employee_id AS manager_employee_id,
                    e.department_id AS department_id,
                    COALESCE(d.department_name, \'\') AS department,
                    COALESCE(u.phone, e.phone_number, \'\') AS phone,
                    COALESCE(u.email, e.email, \'\') AS email,
                    COALESCE(u.hire_date, e.hire_date) AS hire_date,
                    u.avatar_path AS avatar_path,
                    e.termination_date AS termination_date,
                    (e.status = 1 AND (e.termination_date IS NULL OR e.termination_date > CURDATE())) AS active
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.department_id
             LEFT JOIN nguoi_dung u ON u.employee_id = e.id
             WHERE 1=1';
        $parameters = [];
        if ($departmentIds !== null || $employeeIds !== null) {
            $sql .= $this->employeeScopeClause('e', $departmentIds ?? [], $employeeIds ?? [], $parameters);
        }
        $sql .= ' ORDER BY e.status DESC, e.employee_code ASC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function searchManagedEmployees(
        ?array $departmentIds,
        ?array $employeeIds,
        array $filters
    ): array {
        $search = trim((string) ($filters['search'] ?? ''));
        $departmentId = $filters['departmentId'] ?? null;
        $position = trim((string) ($filters['position'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $employeeType = (string) ($filters['employeeType'] ?? 'all');
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['perPage'] ?? 20)));

        if (lumicineUtf8Length($search) > 100 || lumicineUtf8Length($position) > 100) {
            throw new InvalidArgumentException('Tá»« khÃ³a lá»c nhÃ¢n viÃªn quÃ¡ dÃ i.');
        }
        if (!in_array($status, ['all', 'active', 'inactive'], true)) {
            throw new InvalidArgumentException('Tráº¡ng thÃ¡i nhÃ¢n viÃªn khÃ´ng há»£p lá»‡.');
        }
        if (!in_array($employeeType, ['all', 'FULLTIME', 'INTERN', 'PARTTIME'], true)) {
            throw new InvalidArgumentException('Loại hình nhân viên không hợp lệ.');
        }
        if ($departmentId !== null && $departmentId !== '') {
            $departmentId = filter_var($departmentId, FILTER_VALIDATE_INT);
            if ($departmentId === false || $departmentId < 1) {
                throw new InvalidArgumentException('PhÃ²ng ban khÃ´ng há»£p lá»‡.');
            }
        } else {
            $departmentId = null;
        }

        $conditions = ['1=1'];
        $parameters = [];
        if ($departmentIds !== null || $employeeIds !== null) {
            $scopeClause = $this->employeeScopeClause(
                'e',
                $departmentIds ?? [],
                $employeeIds ?? [],
                $parameters
            );
            $conditions[] = substr($scopeClause, 5);
        }
        if ($departmentId !== null) {
            $conditions[] = 'e.department_id = :filter_department_id';
            $parameters['filter_department_id'] = $departmentId;
        }
        if ($search !== '') {
            $conditions[] = '(e.employee_code LIKE :search_code OR e.full_name LIKE :search_name OR COALESCE(u.email, e.email, \'\') LIKE :search_email)';
            $parameters['search_code'] = '%' . $search . '%';
            $parameters['search_name'] = '%' . $search . '%';
            $parameters['search_email'] = '%' . $search . '%';
        }
        if ($position !== '') {
            $conditions[] = 'COALESCE(e.position_title, \'\') = :filter_position';
            $parameters['filter_position'] = $position;
        }
        if ($employeeType !== 'all') {
            $conditions[] = 'e.employee_type = :filter_employee_type';
            $parameters['filter_employee_type'] = $employeeType;
        }
        if ($status === 'active') {
            $conditions[] = '(e.status = 1 AND (e.termination_date IS NULL OR e.termination_date > CURDATE()))';
        } elseif ($status === 'inactive') {
            $conditions[] = '(e.status <> 1 OR (e.termination_date IS NOT NULL AND e.termination_date <= CURDATE()))';
        }

        $where = implode(' AND ', $conditions);
        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM nhan_vien e
             LEFT JOIN nguoi_dung u ON u.employee_id = e.id
             WHERE ' . $where
        );
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $offset = ($page - 1) * $perPage;
        $statement = $this->pdo->prepare(
            'SELECT e.id, e.employee_code AS code, e.full_name AS name,
                    COALESCE(e.position_title, \'\') AS position,
                    e.employee_type AS employee_type,
                    e.manager_employee_id AS manager_employee_id,
                    e.department_id AS department_id,
                    COALESCE(d.department_name, \'\') AS department,
                    COALESCE(u.phone, e.phone_number, \'\') AS phone,
                    COALESCE(u.email, e.email, \'\') AS email,
                    COALESCE(u.hire_date, e.hire_date) AS hire_date,
                    u.avatar_path AS avatar_path,
                    e.termination_date AS termination_date,
                    (e.status = 1 AND (e.termination_date IS NULL OR e.termination_date > CURDATE())) AS active
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.department_id
             LEFT JOIN nguoi_dung u ON u.employee_id = e.id
             WHERE ' . $where . '
             ORDER BY e.status DESC, e.employee_code ASC
             LIMIT ' . $perPage . ' OFFSET ' . $offset
        );
        $statement->execute($parameters);

        return [
            'employees' => $statement->fetchAll(),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    public function listDepartments(?array $departmentIds = null): array
    {
        $sql =
            'SELECT d.id, d.department_name AS name, COUNT(e.id) AS employee_count
             FROM phong_ban d
             LEFT JOIN nhan_vien e ON e.department_id = d.id
             WHERE 1=1';
        $parameters = [];
        if ($departmentIds !== null) {
            if ($departmentIds === []) {
                return [];
            }
            $sql .= ' AND d.id IN (' . $this->placeholders('department_scope', $departmentIds, $parameters) . ')';
        }
        $sql .= ' GROUP BY d.id, d.department_name ORDER BY d.department_name ASC';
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
        $managerProvided = array_key_exists('managerEmployeeId', $data);
        $managerValue = $data['managerEmployeeId'] ?? null;
        $terminationDate = $data['terminationDate'] ?? null;
        $employeeType = $data['employeeType'] ?? null;
        $managerEmployeeId = null;
        if ($managerProvided && $managerValue !== null && $managerValue !== '') {
            $managerEmployeeId = filter_var($managerValue, FILTER_VALIDATE_INT);
            if (!$managerEmployeeId || $managerEmployeeId < 1 || $managerEmployeeId === $id) {
                throw new InvalidArgumentException('Quáº£n lÃ½ trá»±c tiáº¿p khÃ´ng há»£p lá»‡.');
            }
        }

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
            throw new InvalidArgumentException('ThÃ´ng tin nhÃ¢n viÃªn khÃ´ng há»£p lá»‡.');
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
            throw new InvalidArgumentException('MÃ£ nhÃ¢n viÃªn, há» tÃªn hoáº·c chá»©c vá»¥ khÃ´ng há»£p lá»‡.');
        }

        $department = null;
        if ($departmentId !== null && $departmentId !== '') {
            $department = filter_var($departmentId, FILTER_VALIDATE_INT);
            if (!$department || $department < 1) {
                throw new InvalidArgumentException('PhÃ²ng ban khÃ´ng há»£p lá»‡.');
            }
            $departmentCheck = $this->pdo->prepare('SELECT id FROM phong_ban WHERE id = :id LIMIT 1');
            $departmentCheck->execute(['id' => $department]);
            if ($departmentCheck->fetchColumn() === false) {
                throw new InvalidArgumentException('PhÃ²ng ban khÃ´ng tá»“n táº¡i.');
            }
        }

        if (!$managerProvided && $id !== null) {
            $currentManager = $this->pdo->prepare(
                'SELECT manager_employee_id FROM nhan_vien WHERE id = :id LIMIT 1'
            );
            $currentManager->execute(['id' => $id]);
            $currentManagerId = $currentManager->fetchColumn();
            if ($currentManagerId === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y há»“ sÆ¡ nhÃ¢n viÃªn.');
            }
            $managerEmployeeId = $currentManagerId === null ? null : (int) $currentManagerId;
        }

        if ($managerProvided && $managerEmployeeId !== null) {
            $managerCheck = $this->pdo->prepare(
                'SELECT id FROM nhan_vien
                 WHERE id = :manager_id AND status = 1
                   AND (termination_date IS NULL OR termination_date > CURDATE())
                 LIMIT 1'
            );
            $managerCheck->execute(['manager_id' => $managerEmployeeId]);
            if ($managerCheck->fetchColumn() === false) {
                throw new InvalidArgumentException('Quáº£n lÃ½ trá»±c tiáº¿p khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ ngá»«ng hoáº¡t Ä‘á»™ng.');
            }
        }

        $duplicateSql = 'SELECT id FROM nhan_vien WHERE employee_code = :code';
        $duplicateParameters = ['code' => $code];
        if ($id !== null) {
            $duplicateSql .= ' AND id <> :id';
            $duplicateParameters['id'] = $id;
        }
        $duplicate = $this->pdo->prepare($duplicateSql . ' LIMIT 1');
        $duplicate->execute($duplicateParameters);
        if ($duplicate->fetchColumn() !== false) {
            throw new InvalidArgumentException('MÃ£ nhÃ¢n viÃªn Ä‘Ã£ Ä‘Æ°á»£c sá»­ dá»¥ng.');
        }

        if ($id === null) {
            $employeeType = $employeeType ?? WorkSchedule::FULLTIME;
            $statement = $this->pdo->prepare(
                'INSERT INTO nhan_vien
                    (employee_code, full_name, position_title, employee_type,
                     department_id, manager_employee_id, termination_date, status)
                 VALUES (:code, :name, :position, :employee_type,
                         :department_id, :manager_employee_id, :termination_date, 1)'
            );
            $statement->execute([
                'code' => $code,
                'name' => $name,
                'position' => $position !== '' ? $position : null,
                'employee_type' => $employeeType,
                'department_id' => $department,
                'manager_employee_id' => $managerEmployeeId,
                'termination_date' => $terminationDate,
            ]);

            return (int) $this->pdo->lastInsertId();
        }

        $this->pdo->beginTransaction();
        try {
            $current = $this->pdo->prepare(
                'SELECT employee_code, employee_type
                 FROM nhan_vien WHERE id = :id LIMIT 1 FOR UPDATE'
            );
            $current->execute(['id' => $id]);
            $currentEmployee = $current->fetch();
            if ($currentEmployee === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y há»“ sÆ¡ nhÃ¢n viÃªn.');
            }
            $currentCode = (string) $currentEmployee['employee_code'];
            $employeeType = $employeeType ?? (string) $currentEmployee['employee_type'];

            if ($managerProvided && $managerEmployeeId !== null) {
                $ancestorStatement = $this->pdo->prepare(
                    'SELECT manager_employee_id FROM nhan_vien WHERE id = :id LIMIT 1'
                );
                $ancestorId = $managerEmployeeId;
                $visitedManagers = [];
                while ($ancestorId !== null) {
                    if ($ancestorId === $id) {
                        throw new InvalidArgumentException('KhÃ´ng thá»ƒ táº¡o vÃ²ng láº·p trong sÆ¡ Ä‘á»“ quáº£n lÃ½.');
                    }
                    if (isset($visitedManagers[$ancestorId])) {
                        throw new RuntimeException('ÄÃ£ phÃ¡t hiá»‡n vÃ²ng láº·p trong sÆ¡ Ä‘á»“ quáº£n lÃ½ hiá»‡n táº¡i.');
                    }
                    $visitedManagers[$ancestorId] = true;
                    $ancestorStatement->execute(['id' => $ancestorId]);
                    $nextAncestorId = $ancestorStatement->fetchColumn();
                    if ($nextAncestorId === false) {
                        throw new InvalidArgumentException('Quáº£n lÃ½ trá»±c tiáº¿p khÃ´ng tá»“n táº¡i.');
                    }
                    $ancestorId = $nextAncestorId === null ? null : (int) $nextAncestorId;
                }
            }

            if ((string) $currentCode !== $code) {
                $mappedAccount = $this->pdo->prepare(
                    'SELECT id FROM nguoi_dung
                     WHERE BINARY employee_code = BINARY :old_code LIMIT 1'
                );
                $mappedAccount->execute(['old_code' => $currentCode]);
                if ($mappedAccount->fetchColumn() !== false) {
                    $codeInUse = $this->pdo->prepare(
                        'SELECT id FROM nguoi_dung
                         WHERE employee_code = :new_code LIMIT 1'
                    );
                    $codeInUse->execute(['new_code' => $code]);
                    if ($codeInUse->fetchColumn() !== false) {
                        throw new InvalidArgumentException('MÃ£ nhÃ¢n viÃªn má»›i Ä‘Ã£ Ä‘Æ°á»£c liÃªn káº¿t vá»›i tÃ i khoáº£n khÃ¡c.');
                    }
                    $updateMapping = $this->pdo->prepare(
                        'UPDATE nguoi_dung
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
                 SET employee_code = :code, full_name = :name, position_title = :position,
                     employee_type = :employee_type,
                     department_id = :department_id,
                     manager_employee_id = :manager_employee_id,
                     termination_date = :termination_date
                 WHERE id = :id'
            );
            $statement->execute([
                'code' => $code,
                'name' => $name,
                'position' => $position !== '' ? $position : null,
                'employee_type' => $employeeType,
                'department_id' => $department,
                'manager_employee_id' => $managerEmployeeId,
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
            throw new InvalidArgumentException('NhÃ¢n viÃªn khÃ´ng há»£p lá»‡.');
        }
        if ($active) {
            $termination = $this->pdo->prepare(
                'SELECT termination_date FROM nhan_vien WHERE id = :id LIMIT 1'
            );
            $termination->execute(['id' => $employeeId]);
            $terminationDate = $termination->fetchColumn();
            if ($terminationDate === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y há»“ sÆ¡ nhÃ¢n viÃªn.');
            }
            if ($terminationDate !== null && $terminationDate <= date('Y-m-d')) {
                throw new InvalidArgumentException('HÃ£y xÃ³a hoáº·c cáº­p nháº­t ngÃ y nghá»‰ viá»‡c trÆ°á»›c khi kÃ­ch hoáº¡t nhÃ¢n viÃªn.');
            }
        }
        $statement = $this->pdo->prepare(
            'UPDATE nhan_vien SET status = :active WHERE id = :id'
        );
        $statement->execute(['active' => $active ? 1 : 0, 'id' => $employeeId]);
        if ($statement->rowCount() === 0) {
            $exists = $this->pdo->prepare('SELECT id FROM nhan_vien WHERE id = :id LIMIT 1');
            $exists->execute(['id' => $employeeId]);
            if ($exists->fetchColumn() === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y há»“ sÆ¡ nhÃ¢n viÃªn.');
            }
        }
    }

    public function saveDepartment(array $data): int
    {
        $id = isset($data['id']) ? filter_var($data['id'], FILTER_VALIDATE_INT) : null;
        $name = $data['name'] ?? null;
        if (($id !== null && (!$id || $id < 1)) || !is_string($name)) {
            throw new InvalidArgumentException('ThÃ´ng tin phÃ²ng ban khÃ´ng há»£p lá»‡.');
        }
        $name = trim($name);
        if ($name === '' || lumicineUtf8Length($name) > 100) {
            throw new InvalidArgumentException('TÃªn phÃ²ng ban pháº£i cÃ³ tá»‘i Ä‘a 100 kÃ½ tá»±.');
        }

        $duplicateSql = 'SELECT id FROM phong_ban WHERE department_name = :name';
        $duplicateParameters = ['name' => $name];
        if ($id !== null) {
            $duplicateSql .= ' AND id <> :id';
            $duplicateParameters['id'] = $id;
        }
        $duplicate = $this->pdo->prepare($duplicateSql . ' LIMIT 1');
        $duplicate->execute($duplicateParameters);
        if ($duplicate->fetchColumn() !== false) {
            throw new InvalidArgumentException('TÃªn phÃ²ng ban Ä‘Ã£ Ä‘Æ°á»£c sá»­ dá»¥ng.');
        }

        if ($id === null) {
            $statement = $this->pdo->prepare(
                'INSERT INTO phong_ban (department_name) VALUES (:name)'
            );
            $statement->execute(['name' => $name]);

            return (int) $this->pdo->lastInsertId();
        }

        $statement = $this->pdo->prepare(
            'UPDATE phong_ban SET department_name = :name WHERE id = :id'
        );
        $statement->execute(['name' => $name, 'id' => $id]);
        if ($statement->rowCount() === 0) {
            $exists = $this->pdo->prepare('SELECT id FROM phong_ban WHERE id = :id LIMIT 1');
            $exists->execute(['id' => $id]);
            if ($exists->fetchColumn() === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y phÃ²ng ban.');
            }
        }

        return $id;
    }

    public function deleteDepartment(int $departmentId): void
    {
        if ($departmentId < 1) {
            throw new InvalidArgumentException('PhÃ²ng ban khÃ´ng há»£p lá»‡.');
        }

        $usage = $this->pdo->prepare(
            'SELECT COUNT(*) FROM nhan_vien WHERE department_id = :id'
        );
        $usage->execute(['id' => $departmentId]);
        if ((int) $usage->fetchColumn() > 0) {
            throw new InvalidArgumentException('KhÃ´ng thá»ƒ xÃ³a phÃ²ng ban Ä‘ang Ä‘Æ°á»£c gÃ¡n cho nhÃ¢n viÃªn.');
        }

        $statement = $this->pdo->prepare('DELETE FROM phong_ban WHERE id = :id');
        $statement->execute(['id' => $departmentId]);
        if ($statement->rowCount() === 0) {
            throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y phÃ²ng ban.');
        }
    }

    public function listEmployeeAccountMappings(): array
    {
        return $this->pdo->query(
            'SELECT u.id, u.username, u.display_name, u.employee_code, u.employee_id, u.role,
                    COALESCE(direct.full_name, legacy.full_name) AS employee_name
             FROM nguoi_dung u
             LEFT JOIN nhan_vien direct ON direct.id = u.employee_id
             LEFT JOIN nhan_vien legacy ON BINARY legacy.employee_code = BINARY u.employee_code
             ORDER BY u.username'
        )->fetchAll();
    }

    public function updateEmployeeAccountMapping(int $userId, ?string $employeeCode): void
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('TÃ i khoáº£n khÃ´ng há»£p lá»‡.');
        }

        if ($employeeCode !== null) {
            $employeeCode = trim($employeeCode);
            if ($employeeCode === '' || mb_strlen($employeeCode) > 32) {
                throw new InvalidArgumentException('MÃ£ nhÃ¢n viÃªn khÃ´ng há»£p lá»‡.');
            }

            $employee = $this->pdo->prepare(
                'SELECT id FROM nhan_vien
                 WHERE employee_code = :employee_code AND status = 1
                 LIMIT 1'
            );
            $employee->execute(['employee_code' => $employeeCode]);
            $employeeId = $employee->fetchColumn();
            if ($employeeId === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y nhÃ¢n viÃªn Ä‘ang hoáº¡t Ä‘á»™ng vá»›i mÃ£ nÃ y.');
            }
        } else {
            $employeeId = null;
        }

        $account = $this->pdo->prepare(
            'SELECT id FROM nguoi_dung
             WHERE id = :user_id
               AND role IN (\'employee\', \'accountant\', \'hr\', \'chairman\')
             LIMIT 1'
        );
        $account->execute(['user_id' => $userId]);
        if ($account->fetchColumn() === false) {
            throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y tÃ i khoáº£n nhÃ¢n viÃªn.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE nguoi_dung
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
                throw new InvalidArgumentException('MÃ£ nhÃ¢n viÃªn nÃ y Ä‘Ã£ Ä‘Æ°á»£c liÃªn káº¿t vá»›i má»™t tÃ i khoáº£n khÃ¡c.');
            }
            throw $exception;
        }
    }

    private function employeeScheduleIdentity(int $employeeId, bool $forUpdate = false): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT e.id AS employee_id, e.employee_code AS employee_code,
                    e.full_name AS name, COALESCE(e.position_title, \'\') AS role,
                    COALESCE(d.department_name, \'\') AS department,
                    e.employee_type AS employee_type, e.status AS active,
                    e.termination_date AS termination_date
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.department_id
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

        if ($employee['employee_type'] === WorkSchedule::FULLTIME) {
            $schedule = WorkSchedule::fixedSchedule(WorkSchedule::FULLTIME, $date);
            return $schedule === null
                ? null
                : $schedule + ['assignment_id' => null, 'location' => ''];
        }

        $statement = $this->pdo->prepare(
            'SELECT a.id AS assignment_id, s.shift_name AS shift_name,
                    s.start_at AS shift_start, s.end_at AS shift_end,
                    COALESCE(a.location, \'\') AS location
             FROM phan_ca a
             INNER JOIN ca_lam_viec s ON s.id = a.shift_id
             LEFT JOIN cham_cong attendance ON attendance.shift_assignment_id = a.id
             WHERE a.employee_id = :employee_id
               AND a.work_date = :work_date
               AND a.status = \'DA_PHAN\'
             ORDER BY CASE
                          WHEN attendance.check_in_at IS NOT NULL AND attendance.check_out_at IS NULL THEN 0
                          WHEN attendance.status = \'VANG_MAT\' THEN 2
                          WHEN attendance.id IS NULL OR attendance.check_in_at IS NULL THEN 1
                          ELSE 2
                      END,
                      s.start_at, a.id
             LIMIT 1'
             . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $statement->execute(['employee_id' => $employeeId, 'work_date' => $date]);
        $schedule = $statement->fetch();

        return $schedule === false ? null : $schedule;
    }

    private function fulltimeAttendanceRecords(
        string $fromDate,
        string $toDate,
        array $employeeIds = []
    ): array {
        $sql = 'SELECT c.employee_id AS employee_id, c.work_date AS work_date,
                       MIN(DATE_FORMAT(c.check_in_at, \'%H:%i\')) AS check_in,
                       MAX(DATE_FORMAT(c.check_out_at, \'%H:%i\')) AS check_out,
                       COALESCE(SUM(c.worked_minutes), 0) AS worked_minutes,
                       MAX(c.status = \'VANG_MAT\') AS is_absent,
                       MAX(c.status) AS attendance_status
                FROM cham_cong c
                INNER JOIN nhan_vien e ON e.id = c.employee_id
                WHERE e.employee_type = \'FULLTIME\'
                  AND c.work_date BETWEEN :from_date AND :to_date';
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
        $sql .= ' GROUP BY c.employee_id, c.work_date';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        $records = [];
        foreach ($statement->fetchAll() as $record) {
            $records[(int) $record['employee_id']][(string) $record['work_date']] = $record;
        }

        $assignmentSql = 'SELECT a.employee_id AS employee_id, a.work_date AS work_date,
                                 s.start_at AS shift_start, s.end_at AS shift_end,
                                 DATE_FORMAT(c.check_in_at, \'%H:%i\') AS check_in,
                                 DATE_FORMAT(c.check_out_at, \'%H:%i\') AS check_out,
                                 COALESCE(c.worked_minutes, 0) AS worked_minutes,
                                 (c.status = \'VANG_MAT\') AS is_absent,
                                 c.status AS attendance_status
                          FROM phan_ca a
                          INNER JOIN nhan_vien e ON e.id = a.employee_id
                          INNER JOIN ca_lam_viec s ON s.id = a.shift_id
                          LEFT JOIN cham_cong c ON c.shift_assignment_id = a.id
                          WHERE e.employee_type = \'FULLTIME\'
                            AND a.status = \'DA_PHAN\'
                            AND a.work_date BETWEEN :from_date AND :to_date';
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
        $sql = 'SELECT employee_id AS employee_id, start_at AS start_at,
                       end_at AS end_at, leave_type AS leave_type
                FROM don_nghi_phep
                WHERE status = \'DA_DUYET\'
                  AND start_at < :range_end
                  AND end_at > :range_start';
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
            $sql .= ' AND employee_id IN (' . implode(', ', $placeholders) . ')';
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
            'SELECT DATE(t.start_at) AS overtime_date,
                    SUM(COALESCE(t.overtime_minutes, 0)) AS overtime_minutes
             FROM don_tang_ca t
             LEFT JOIN cham_cong c ON c.id = t.attendance_record_id
             WHERE COALESCE(t.employee_id, c.employee_id) = :employee_id
               AND t.status = \'DA_DUYET\'
               AND DATE(t.start_at) BETWEEN :from_date AND :to_date
             GROUP BY DATE(t.start_at)'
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
            . ' WHERE a.work_date = :work_date AND a.status = \'DA_PHAN\'
                    AND (e.termination_date IS NULL OR a.work_date < e.termination_date)';
        $parameters = ['work_date' => $date];
        if ($employeeId !== null) {
            $sql .= ' AND a.employee_id = :employee_id';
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
        $sql .= ' ORDER BY c.start_at, e.full_name';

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
                'SELECT e.id AS employee_id, e.employee_code AS employee_code,
                        e.full_name AS name, COALESCE(e.position_title, \'\') AS role,
                        COALESCE(d.department_name, \'\') AS department
                 FROM nhan_vien e
                 LEFT JOIN phong_ban d ON d.id = e.department_id
                 WHERE e.employee_type = \'INTERN\'
                   AND e.status = 1
                   AND (e.termination_date IS NULL OR :work_date < e.termination_date)
                   AND NOT EXISTS (
                       SELECT 1 FROM phan_ca a
                       WHERE a.employee_id = e.id
                         AND a.work_date = :assignment_date
                         AND a.status = \'DA_PHAN\'
                   )'
                    . $scopeClause .
                '
                 ORDER BY e.full_name'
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
                    'shift_name' => 'ChÆ°a phÃ¢n ca',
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
            throw new InvalidArgumentException('Khoáº£ng thá»i gian lá»c lá»‹ch phÃ¢n ca khÃ´ng há»£p lá»‡.');
        }

        $sql = $this->assignmentQuery()
            . ' WHERE a.work_date BETWEEN :from_date AND :to_date
                    AND a.status = \'DA_PHAN\'
                    AND (e.termination_date IS NULL OR a.work_date < e.termination_date)';
        $parameters = ['from_date' => $fromDate, 'to_date' => $toDate];
        $employeeId = $scopeEmployeeId ?? $selectedEmployeeId;
        if ($employeeId !== null) {
            $sql .= ' AND a.employee_id = :employee_id';
            $parameters['employee_id'] = $employeeId;
        }
        if ($departmentId !== null) {
            $sql .= ' AND e.department_id = :department_id';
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
            $sql .= ' AND a.shift_id = :shift_id';
            $parameters['shift_id'] = $shiftId;
        }
        $sql .= ' ORDER BY a.work_date, c.start_at, e.full_name';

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
        $sql = 'SELECT id, shift_name AS name, start_at AS start, end_at AS end,
                       COALESCE(late_grace_minutes, 0) AS late_tolerance,
                       status AS active
                FROM ca_lam_viec';
        if (!$includeInactive) {
            $sql .= ' WHERE status = 1';
        }
        $sql .= ' ORDER BY start_at, id';
        $statement = $this->pdo->query($sql);

        return $statement->fetchAll();
    }

    public function setShiftTypeActive(int $shiftId, bool $active): void
    {
        $check = $this->pdo->prepare('SELECT id FROM ca_lam_viec WHERE id = :id');
        $check->execute(['id' => $shiftId]);
        if ($check->fetchColumn() === false) {
            throw new InvalidArgumentException('Loáº¡i ca lÃ m viá»‡c khÃ´ng tá»“n táº¡i.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE ca_lam_viec SET status = :active WHERE id = :id'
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
            throw new InvalidArgumentException('ThÃ´ng tin ca lÃ m viá»‡c khÃ´ng há»£p lá»‡.');
        }
        $location = trim($locationValue);
        $id = isset($data['id']) ? filter_var($data['id'], FILTER_VALIDATE_INT) : null;

        if (!$employeeId || $employeeId < 1 || ($id !== null && (!$id || $id < 1))) {
            throw new InvalidArgumentException('NhÃ¢n viÃªn hoáº·c ca lÃ m viá»‡c khÃ´ng há»£p lá»‡.');
        }
        $this->validateDate($date);
        if ($shiftId !== null) {
            if (!$shiftId || $shiftId < 1) {
                throw new InvalidArgumentException('Loáº¡i ca lÃ m viá»‡c khÃ´ng há»£p lá»‡.');
            }
            $shiftStatement = $this->pdo->prepare(
                'SELECT start_at, end_at FROM ca_lam_viec
                 WHERE id = :id AND status = 1 LIMIT 1'
            );
            $shiftStatement->execute(['id' => $shiftId]);
            $shift = $shiftStatement->fetch();
            if ($shift === false) {
                throw new InvalidArgumentException('Loáº¡i ca lÃ m viá»‡c khÃ´ng tá»“n táº¡i.');
            }
            $start = (string) $shift['start_at'];
            $end = (string) $shift['end_at'];
        }
        $this->validateTime($start);
        $this->validateTime($end);
        if ($location === '' || mb_strlen($location) > 100) {
            throw new InvalidArgumentException('Äá»‹a Ä‘iá»ƒm lÃ m viá»‡c khÃ´ng há»£p lá»‡.');
        }
        $isNewAssignment = $id === null;

        $this->pdo->beginTransaction();
        try {
            $employeeCheck = $this->pdo->prepare(
                'SELECT id, employee_type FROM nhan_vien
                 WHERE id = :id AND status = 1
                   AND (termination_date IS NULL OR :work_date < termination_date)
                 FOR UPDATE'
            );
            $employeeCheck->execute(['id' => $employeeId, 'work_date' => $date]);
            $employee = $employeeCheck->fetch();
            if ($employee === false) {
                throw new InvalidArgumentException('NhÃ¢n viÃªn khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ ngá»«ng hoáº¡t Ä‘á»™ng.');
            }
            if ($employee['employee_type'] === WorkSchedule::FULLTIME && $isNewAssignment) {
                throw new InvalidArgumentException(
                    'NhÃ¢n viÃªn Fulltime sá»­ dá»¥ng lá»‹ch cá»‘ Ä‘á»‹nh, khÃ´ng cáº§n phÃ¢n ca.'
                );
            }
            $previousAssignment = null;
            if ($id !== null) {
                $assignmentCheck = $this->pdo->prepare(
                    'SELECT a.id
                     FROM phan_ca a
                     WHERE a.id = :id AND a.status = \'DA_PHAN\'
                     FOR UPDATE'
                );
                $assignmentCheck->execute(['id' => $id]);
                $existingAssignment = $assignmentCheck->fetch();
                if ($existingAssignment === false) {
                    throw new InvalidArgumentException('Ca lÃ m viá»‡c khÃ´ng tá»“n táº¡i.');
                }
                $previousAssignmentStatement = $this->pdo->prepare(
                    'SELECT a.id, a.employee_id, a.shift_id, a.work_date, a.location
                     FROM phan_ca a
                     WHERE a.id = :id AND a.status = \'DA_PHAN\' FOR UPDATE'
                );
                $previousAssignmentStatement->execute(['id' => $id]);
                $previousAssignment = $previousAssignmentStatement->fetch();
                if ($previousAssignment === false) {
                    throw new InvalidArgumentException('Ca lÃ m viá»‡c khÃ´ng tá»“n táº¡i.');
                }
                $attendanceCheck = $this->pdo->prepare(
                    'SELECT COUNT(*) FROM cham_cong WHERE shift_assignment_id = :assignment_id'
                );
                $attendanceCheck->execute(['assignment_id' => $id]);
                if ((int) $attendanceCheck->fetchColumn() > 0) {
                    throw new InvalidArgumentException('KhÃ´ng thá»ƒ sá»­a ca Ä‘Ã£ cÃ³ dá»¯ liá»‡u cháº¥m cÃ´ng.');
                }
            }

            $shiftId = $this->findOrCreateShiftType($start, $end);
            $shiftNameStatement = $this->pdo->prepare('SELECT shift_name FROM ca_lam_viec WHERE id = :id');
            $shiftNameStatement->execute(['id' => $shiftId]);
            $shiftName = (string) $shiftNameStatement->fetchColumn();
            $this->assertScheduleAvailable($employeeId, $date, $start, $end, $shiftName, $id);
            $assignmentChanged = $isNewAssignment
                || (int) $previousAssignment['employee_id'] !== $employeeId
                || (int) $previousAssignment['shift_id'] !== $shiftId
                || (string) $previousAssignment['work_date'] !== $date
                || (string) $previousAssignment['location'] !== $location;
            if ($id === null) {
                $statement = $this->pdo->prepare(
                    'INSERT INTO phan_ca (employee_id, shift_id, work_date, location, status)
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
                     SET employee_id = :employee_id, shift_id = :shift_id,
                         work_date = :work_date, location = :location
                     WHERE id = :id AND status = \'DA_PHAN\''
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
                    && (int) $previousAssignment['employee_id'] !== $employeeId
                ) {
                    $previousDate = (new DateTimeImmutable(
                        (string) $previousAssignment['work_date']
                    ))->format('d/m/Y');
                    NotificationModel::sendToEmployee(
                        $this->pdo,
                        (int) $previousAssignment['employee_id'],
                        'Lịch làm việc đã thay đổi',
                        'Ca làm việc ngày ' . $previousDate . ' đã được quản lý điều chỉnh.',
                        'schedule_updated',
                        '?action=schedule&date=' . (string) $previousAssignment['work_date'] . '#schedule',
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

        throw new RuntimeException('KhÃ´ng thá»ƒ táº£i láº¡i ca lÃ m viá»‡c vá»«a lÆ°u.');
    }

    public function cancelAssignment(int $assignmentId): void
    {
        $this->pdo->beginTransaction();
        try {
            $assignment = $this->pdo->prepare(
                'SELECT a.id
                 FROM phan_ca a
                 WHERE a.id = :id AND a.status = \'DA_PHAN\'
                 FOR UPDATE'
            );
            $assignment->execute(['id' => $assignmentId]);
            $assignmentRecord = $assignment->fetch();
            if ($assignmentRecord === false) {
                throw new InvalidArgumentException('Ca lÃ m viá»‡c khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ bá»‹ há»§y.');
            }
            $assignmentDetails = $this->pdo->prepare(
                'SELECT id, employee_id, work_date
                 FROM phan_ca WHERE id = :id AND status = \'DA_PHAN\' FOR UPDATE'
            );
            $assignmentDetails->execute(['id' => $assignmentId]);
            $assignmentRow = $assignmentDetails->fetch();
            if ($assignmentRow === false) {
                throw new InvalidArgumentException('Ca lÃ m viá»‡c khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ bá»‹ há»§y.');
            }
            $attendance = $this->pdo->prepare(
                'SELECT COUNT(*) FROM cham_cong WHERE shift_assignment_id = :assignment_id'
            );
            $attendance->execute(['assignment_id' => $assignmentId]);
            if ((int) $attendance->fetchColumn() > 0) {
                throw new InvalidArgumentException('KhÃ´ng thá»ƒ há»§y ca Ä‘Ã£ cÃ³ dá»¯ liá»‡u cháº¥m cÃ´ng hoáº·c tÄƒng ca.');
            }
            $update = $this->pdo->prepare(
                'UPDATE phan_ca SET status = \'HUY\' WHERE id = :id'
            );
            $update->execute(['id' => $assignmentId]);
            NotificationModel::sendToEmployee(
                $this->pdo,
                (int) $assignmentRow['employee_id'],
                'Ca làm việc đã bị hủy',
                'Ca làm việc ngày '
                    . (new DateTimeImmutable((string) $assignmentRow['work_date']))->format('d/m/Y')
                    . ' đã được quản lý hủy.',
                'schedule_cancelled',
                '?action=schedule&date=' . (string) $assignmentRow['work_date'] . '#schedule',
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
                'shift_name' => 'Ca lÃ m viá»‡c',
                'shift_start' => '',
                'shift_end' => '',
                'location' => '',
            ];
        }

        $attendanceSql = 'SELECT DATE_FORMAT(c.check_in_at, \'%H:%i\') AS check_in,
                                 DATE_FORMAT(c.check_out_at, \'%H:%i\') AS check_out,
                                 c.status AS attendance_status,
                                 COALESCE(c.late_minutes, 0) AS late_minutes,
                                 COALESCE(c.early_minutes, 0) AS early_minutes
                          FROM cham_cong c
                          WHERE c.employee_id = :employee_id
                            AND c.work_date = :work_date';
        $parameters = ['employee_id' => $employeeId, 'work_date' => $date];
        if ($schedule['assignment_id'] !== null) {
            $attendanceSql .= ' AND c.shift_assignment_id = :assignment_id';
            $parameters['assignment_id'] = $schedule['assignment_id'];
        } else {
            $attendanceSql .= ' AND c.shift_assignment_id IS NULL';
        }
        $attendanceSql .= ' ORDER BY
                                CASE
                                    WHEN c.check_in_at IS NOT NULL AND c.check_out_at IS NULL THEN 0
                                    WHEN c.status = \'VANG_MAT\' THEN 2
                                    WHEN c.id IS NULL OR c.check_in_at IS NULL THEN 1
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

    public function saveAttendanceManagement(
        int $employeeId,
        string $date,
        ?string $checkIn,
        ?string $checkOut,
        string $status
    ): array {
        $this->validateDate($date);
        if (
            !in_array(
                $status,
                ['CHUA_CHECK_IN', 'DANG_LAM', 'DA_HOAN_THANH', 'VANG_MAT'],
                true
            )
        ) {
            throw new InvalidArgumentException('Trạng thái chấm công không hợp lệ.');
        }
        if ($checkIn !== null) {
            $this->validateTime($checkIn);
        }
        if ($checkOut !== null) {
            $this->validateTime($checkOut);
        }
        if ($status === 'DA_HOAN_THANH' && ($checkIn === null || $checkOut === null)) {
            throw new InvalidArgumentException('Chấm công hoàn thành cần giờ vào và giờ ra.');
        }
        if ($status === 'DANG_LAM' && $checkIn === null) {
            throw new InvalidArgumentException('Chấm công đang làm cần giờ vào.');
        }
        if (
            in_array($status, ['CHUA_CHECK_IN', 'VANG_MAT'], true)
            && ($checkIn !== null || $checkOut !== null)
        ) {
            throw new InvalidArgumentException('Trạng thái này không được có giờ chấm công.');
        }

        $schedule = $this->resolveWorkSchedule($employeeId, $date, true);
        if ($schedule === null || $schedule['assignment_id'] === null) {
            throw new InvalidArgumentException('Không tìm thấy lịch phân ca để xử lý chấm công.');
        }
        $checkInAt = null;
        $checkOutAt = null;
        if ($checkIn !== null) {
            $checkInAt = new DateTimeImmutable($date . ' ' . $checkIn);
        }
        if ($checkOut !== null) {
            $checkOutAt = new DateTimeImmutable($date . ' ' . $checkOut);
            $shiftEnd = new DateTimeImmutable($date . ' ' . $schedule['shift_end']);
            if ($shiftEnd <= new DateTimeImmutable($date . ' ' . $schedule['shift_start'])) {
                $checkOutAt = $checkOutAt->modify('+1 day');
            }
        }
        if ($checkInAt !== null && $checkOutAt !== null && $checkOutAt <= $checkInAt) {
            throw new InvalidArgumentException('Giờ ra phải sau giờ vào.');
        }

        $workedMinutes = 0;
        $lateMinutes = 0;
        $earlyMinutes = 0;
        if ($checkInAt !== null && $checkOutAt !== null) {
            $workedMinutes = (int) (($checkOutAt->getTimestamp() - $checkInAt->getTimestamp()) / 60);
            $shiftStart = new DateTimeImmutable($date . ' ' . $schedule['shift_start']);
            $shiftEnd = new DateTimeImmutable($date . ' ' . $schedule['shift_end']);
            if ($shiftEnd <= $shiftStart) {
                $shiftEnd = $shiftEnd->modify('+1 day');
            }
            $lateMinutes = max(
                0,
                (int) (($checkInAt->getTimestamp() - $shiftStart->getTimestamp()) / 60)
            );
            $earlyMinutes = max(
                0,
                (int) (($shiftEnd->getTimestamp() - $checkOutAt->getTimestamp()) / 60)
            );
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO cham_cong
                (employee_id, shift_assignment_id, work_date, check_in_at, check_out_at,
                 worked_minutes, late_minutes, early_minutes, status)
             VALUES
                (:employee_id, :assignment_id, :work_date, :check_in_at, :check_out_at,
                 :worked_minutes, :late_minutes, :early_minutes, :status)
             ON DUPLICATE KEY UPDATE
                check_in_at = VALUES(check_in_at),
                check_out_at = VALUES(check_out_at),
                worked_minutes = VALUES(worked_minutes),
                late_minutes = VALUES(late_minutes),
                early_minutes = VALUES(early_minutes),
                status = VALUES(status),
                updated_at = CURRENT_TIMESTAMP'
        );
        $statement->execute([
            'employee_id' => $employeeId,
            'assignment_id' => $schedule['assignment_id'],
            'work_date' => $date,
            'check_in_at' => $checkInAt?->format('Y-m-d H:i:s'),
            'check_out_at' => $checkOutAt?->format('Y-m-d H:i:s'),
            'worked_minutes' => $workedMinutes,
            'late_minutes' => $lateMinutes,
            'early_minutes' => $earlyMinutes,
            'status' => $status,
        ]);

        return $this->getAttendance($employeeId, $date);
    }

    public function attendanceHistory(int $employeeId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT COALESCE(c.work_date, a.work_date) AS date,
                    DATE_FORMAT(c.check_in_at, \'%H:%i\') AS check_in,
                    DATE_FORMAT(c.check_out_at, \'%H:%i\') AS check_out,
                    c.worked_minutes AS worked_minutes,
                    COALESCE(c.late_minutes, 0) AS late_minutes,
                    COALESCE(c.early_minutes, 0) AS early_minutes,
                    c.status AS attendance_status
             FROM cham_cong c
             LEFT JOIN phan_ca a ON a.id = c.shift_assignment_id
             INNER JOIN nhan_vien e ON e.id = c.employee_id
             WHERE c.employee_id = :employee_id
                   AND (e.termination_date IS NULL OR COALESCE(c.work_date, a.work_date) < e.termination_date)
             ORDER BY COALESCE(c.work_date, a.work_date) DESC LIMIT 90'
        );
        $statement->execute(['employee_id' => $employeeId]);

        return $statement->fetchAll();
    }

    public function attendanceHistoryRange(int $employeeId, string $fromDate, string $toDate): array
    {
        $this->validateDate($fromDate);
        $this->validateDate($toDate);
        if ($fromDate > $toDate) {
            throw new InvalidArgumentException('Khoảng ngày chấm công không hợp lệ.');
        }

        $statement = $this->pdo->prepare(
            'SELECT COALESCE(c.work_date, a.work_date) AS date,
                    DATE_FORMAT(c.check_in_at, \'%H:%i\') AS check_in,
                    DATE_FORMAT(c.check_out_at, \'%H:%i\') AS check_out,
                    c.worked_minutes AS worked_minutes,
                    COALESCE(c.late_minutes, 0) AS late_minutes,
                    COALESCE(c.early_minutes, 0) AS early_minutes,
                    c.status AS attendance_status
             FROM cham_cong c
             LEFT JOIN phan_ca a ON a.id = c.shift_assignment_id
             INNER JOIN nhan_vien e ON e.id = c.employee_id
             WHERE c.employee_id = :employee_id
               AND COALESCE(c.work_date, a.work_date) >= :from_date
               AND COALESCE(c.work_date, a.work_date) <= :to_date
               AND (e.termination_date IS NULL OR COALESCE(c.work_date, a.work_date) < e.termination_date)
             ORDER BY COALESCE(c.work_date, a.work_date) DESC, c.id DESC
             LIMIT 90'
        );
        $statement->execute([
            'employee_id' => $employeeId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]);

        return $statement->fetchAll();
    }

    public function faceProfileStatus(int $employeeId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT enrolled_at, updated_at
             FROM ho_so_khuon_mat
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
            throw new InvalidArgumentException('Dá»¯ liá»‡u khuÃ´n máº·t khÃ´ng há»£p lá»‡.');
        }

        $normalized = [];
        foreach ($descriptor as $value) {
            if (!is_int($value) && !is_float($value) && !is_string($value)) {
                throw new InvalidArgumentException('Dá»¯ liá»‡u khuÃ´n máº·t khÃ´ng há»£p lá»‡.');
            }
            $number = (float) $value;
            if (!is_finite($number)) {
                throw new InvalidArgumentException('Dá»¯ liá»‡u khuÃ´n máº·t khÃ´ng há»£p lá»‡.');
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
            throw new InvalidArgumentException('Cáº§n Ä‘Äƒng kÃ½ tá»« 1 Ä‘áº¿n 5 gÃ³c khuÃ´n máº·t.');
        }

        $normalized = [];
        foreach ($descriptors as $descriptor) {
            if (!is_array($descriptor)) {
                throw new InvalidArgumentException('Dá»¯ liá»‡u khuÃ´n máº·t khÃ´ng há»£p lá»‡.');
            }
            $normalized[] = $this->validateFaceDescriptor($descriptor);
        }

        return $normalized;
    }

    public function enrollFace(int $employeeId, array $descriptors): void
    {
        $descriptors = $this->normalizeFaceDescriptors($descriptors);
        $lockStatement = $this->pdo->query("SELECT GET_LOCK('lumicine_face_profile_enrollment', 10)");
        if ((int) $lockStatement->fetchColumn() !== 1) {
            throw new RuntimeException('Không thể xác thực đăng ký khuôn mặt lúc này. Vui lòng thử lại.');
        }

        try {
            $statement = $this->pdo->prepare(
                'SELECT employee_id, face_descriptor
                 FROM ho_so_khuon_mat
                 WHERE employee_id <> :employee_id'
            );
            $statement->execute(['employee_id' => $employeeId]);
            while ($profile = $statement->fetch()) {
                $savedDescriptors = json_decode((string) $profile['face_descriptor'], true);
                if (!is_array($savedDescriptors)) {
                    throw new RuntimeException('Dữ liệu khuôn mặt đã đăng ký không hợp lệ.');
                }
                $savedTemplates = $this->normalizeFaceDescriptors($savedDescriptors);
                foreach ($descriptors as $descriptor) {
                    if ($this->faceDescriptorsMatch($descriptor, $savedTemplates)) {
                        throw new InvalidArgumentException(
                            'Khuôn mặt này đã được đăng ký cho một tài khoản khác.'
                        );
                    }
                }
            }

            $insertStatement = $this->pdo->prepare(
                'INSERT INTO ho_so_khuon_mat (employee_id, face_descriptor)
                 VALUES (:employee_id, :descriptor)
                 ON DUPLICATE KEY UPDATE
                     face_descriptor = VALUES(face_descriptor)'
            );
            $insertStatement->execute([
                'employee_id' => $employeeId,
                'descriptor' => json_encode($descriptors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('lumicine_face_profile_enrollment')");
        }
    }

    private function faceDescriptorsMatch(array $descriptor, array $templates): bool
    {
        foreach ($templates as $template) {
            $distance = 0.0;
            foreach ($descriptor as $index => $value) {
                $difference = $value - $template[$index];
                $distance += $difference * $difference;
            }
            if (sqrt($distance) <= 0.45) {
                return true;
            }
        }

        return false;
    }

    public function verifyFace(int $employeeId, array $descriptor): bool
    {
        $descriptor = $this->validateFaceDescriptor($descriptor);
        $statement = $this->pdo->prepare(
            'SELECT face_descriptor
             FROM ho_so_khuon_mat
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
            throw new RuntimeException('Dá»¯ liá»‡u khuÃ´n máº·t Ä‘Ã£ Ä‘Äƒng kÃ½ khÃ´ng há»£p lá»‡.');
        }

        $savedDescriptors = $this->normalizeFaceDescriptors($savedDescriptor);

        return $this->faceDescriptorsMatch($descriptor, $savedDescriptors);
    }

    public function punch(int $employeeId, string $date): array
    {
        if ($date !== date('Y-m-d')) {
            throw new InvalidArgumentException('Chá»‰ cÃ³ thá»ƒ cháº¥m cÃ´ng trong ngÃ y hiá»‡n táº¡i.');
        }

        $this->pdo->beginTransaction();
        try {
            $employee = $this->employeeScheduleIdentity($employeeId, true);
            if (
                $employee === null
                || (int) $employee['active'] !== 1
                || ($employee['termination_date'] !== null && $date >= $employee['termination_date'])
            ) {
                throw new InvalidArgumentException('Há»“ sÆ¡ nhÃ¢n viÃªn khÃ´ng hoáº¡t Ä‘á»™ng trong ngÃ y cháº¥m cÃ´ng.');
            }
            $schedule = $this->resolveWorkSchedule($employeeId, $date, true);
            if ($schedule === null) {
                throw new InvalidArgumentException(
                    $employee['employee_type'] === WorkSchedule::FULLTIME
                        ? 'Fulltime khÃ´ng cÃ³ lá»‹ch lÃ m viá»‡c máº·c Ä‘á»‹nh vÃ o cuá»‘i tuáº§n.'
                        : 'Báº¡n chÆ°a Ä‘Æ°á»£c phÃ¢n ca trong ngÃ y hÃ´m nay.'
                );
            }
            $assignmentId = $schedule['assignment_id'] ?? null;

            $attendanceSql = 'SELECT id, check_in_at, check_out_at, status
                              FROM cham_cong
                              WHERE employee_id = :employee_id
                                AND work_date = :work_date';
            $attendanceParameters = ['employee_id' => $employeeId, 'work_date' => $date];
            if ($assignmentId !== null) {
                $attendanceSql .= ' AND shift_assignment_id = :assignment_id';
                $attendanceParameters['assignment_id'] = $assignmentId;
            } else {
                $attendanceSql .= ' AND shift_assignment_id IS NULL';
            }
            $attendanceSql .= ' ORDER BY
                                    CASE
                                        WHEN check_in_at IS NOT NULL AND check_out_at IS NULL THEN 0
                                        WHEN status = \'VANG_MAT\' THEN 2
                                        WHEN check_in_at IS NULL THEN 1
                                        ELSE 2
                                    END,
                                    id
                                LIMIT 1 FOR UPDATE';
            $attendanceStatement = $this->pdo->prepare($attendanceSql);
            $attendanceStatement->execute($attendanceParameters);
            $attendance = $attendanceStatement->fetch();
            if ($attendance === false) {
                $createAttendance = $this->pdo->prepare(
                    'INSERT INTO cham_cong (employee_id, shift_assignment_id, work_date, status)
                     VALUES (:employee_id, :assignment_id, :work_date, \'CHUA_CHECK_IN\')'
                );
                $createAttendance->execute([
                    'employee_id' => $employeeId,
                    'assignment_id' => $assignmentId,
                    'work_date' => $date,
                ]);
                $attendance = [
                    'id' => (int) $this->pdo->lastInsertId(),
                    'check_in_at' => null,
                    'check_out_at' => null,
                    'status' => 'CHUA_CHECK_IN',
                ];
            }
            if ($attendance === false) {
                throw new RuntimeException('KhÃ´ng thá»ƒ táº¡o báº£n ghi cháº¥m cÃ´ng.');
            }
            if ($attendance['status'] === 'VANG_MAT') {
                throw new InvalidArgumentException('Báº£n ghi cá»§a ca nÃ y Ä‘Ã£ Ä‘Æ°á»£c Ä‘Ã¡nh dáº¥u váº¯ng máº·t.');
            }

            if ($attendance['check_in_at'] === null) {
                $update = $this->pdo->prepare(
                    'UPDATE cham_cong
                     SET check_in_at = NOW(),
                         late_minutes = GREATEST(
                             0,
                             TIMESTAMPDIFF(
                                 MINUTE,
                                 CONCAT(:work_date, \' \', :start_time),
                                 NOW()
                             )
                         ),
                         status = \'DANG_LAM\'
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
                     SET check_out_at = NOW(),
                         worked_minutes = GREATEST(0, TIMESTAMPDIFF(MINUTE, check_in_at, NOW())),
                         early_minutes = GREATEST(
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
                         status = \'DA_HOAN_THANH\'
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
        $sql = 'SELECT o.id, e.full_name AS employee_name,
                       DATE_FORMAT(o.start_at, \'%Y-%m-%dT%H:%i\') AS start,
                       DATE_FORMAT(o.end_at, \'%Y-%m-%dT%H:%i\') AS end,
                       o.reason AS reason,
                       o.created_at AS submitted_at,
                       o.workflow_stage,
                       COALESCE(reviewer.full_name, \'\') AS reviewer_name,
                       CASE o.status
                           WHEN \'CHO_DUYET\' THEN \'pending\'
                           WHEN \'DA_DUYET\' THEN \'approved\'
                           ELSE \'rejected\'
                       END AS status
                FROM don_tang_ca o
                LEFT JOIN cham_cong c ON c.id = o.attendance_record_id
                LEFT JOIN phan_ca a ON a.id = c.shift_assignment_id
                INNER JOIN nhan_vien e ON e.id = COALESCE(o.employee_id, a.employee_id)
                LEFT JOIN nhan_vien reviewer ON reviewer.id = o.reviewer_employee_id';
        $parameters = [];
        $conditions = [];
        if ($employeeId !== null) {
            $conditions[] = 'COALESCE(o.employee_id, a.employee_id) = :employee_id';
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
            throw new InvalidArgumentException('Thá»i gian hoáº·c lÃ½ do tÄƒng ca khÃ´ng há»£p lá»‡.');
        }
        $this->pdo->beginTransaction();
        try {
            $employeeCheck = $this->pdo->prepare(
                'SELECT id, full_name, employee_type FROM nhan_vien
                 WHERE id = :id AND status = 1
                   AND (
                       termination_date IS NULL
                       OR (:start_date < termination_date AND :end_date < termination_date)
                   )'
            );
            $employeeCheck->execute([
                'id' => $employeeId,
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => $endDate->format('Y-m-d'),
            ]);
            $employee = $employeeCheck->fetch();
            if ($employee === false) {
                throw new InvalidArgumentException('KhÃ´ng thá»ƒ Ä‘Äƒng kÃ½ tÄƒng ca sau ngÃ y nghá»‰ viá»‡c.');
            }
            if ($this->overlapsAdministrativeHours($startDate, $endDate, (string) $employee['employee_type'])) {
                throw new InvalidArgumentException('Thá»i gian tÄƒng ca trÃ¹ng giá» lÃ m viá»‡c cá»§a nhÃ¢n viÃªn.');
            }

            $overlappingRequest = $this->pdo->prepare(
                'SELECT o.id
                 FROM don_tang_ca o
                 LEFT JOIN cham_cong c ON c.id = o.attendance_record_id
                 LEFT JOIN phan_ca a ON a.id = c.shift_assignment_id
                 WHERE COALESCE(o.employee_id, a.employee_id, c.employee_id) = :employee_id
                   AND o.status = \'CHO_DUYET\'
                   AND o.start_at < :end_at
                   AND o.end_at > :start_at
                 LIMIT 1'
            );
            $overlappingRequest->execute([
                'employee_id' => $employeeId,
                'end_at' => $endDate->format('Y-m-d H:i:s'),
                'start_at' => $startDate->format('Y-m-d H:i:s'),
            ]);
            if ($overlappingRequest->fetchColumn() !== false) {
                throw new InvalidArgumentException('Báº¡n Ä‘Ã£ cÃ³ yÃªu cáº§u tÄƒng ca Ä‘ang chá» duyá»‡t trÃ¹ng thá»i gian nÃ y.');
            }

            $matchingAssignmentId = null;
            if ($employee['employee_type'] === WorkSchedule::INTERN) {
                $assignmentStatement = $this->pdo->prepare(
                    'SELECT a.id, a.work_date AS work_date,
                            c.start_at AS shift_start, c.end_at AS shift_end
                     FROM phan_ca a
                     INNER JOIN ca_lam_viec c ON c.id = a.shift_id
                     WHERE a.employee_id = :employee_id
                           AND a.work_date BETWEEN :from_date AND :work_date
                           AND a.status = \'DA_PHAN\'
                     ORDER BY a.work_date, c.start_at, a.id
                     FOR UPDATE'
                );
                $assignmentStatement->execute([
                    'employee_id' => $employeeId,
                    'work_date' => $startDate->format('Y-m-d'),
                    'from_date' => $startDate->modify('-1 day')->format('Y-m-d'),
                ]);
                $assignments = $assignmentStatement->fetchAll();
                if ($assignments === []) {
                    throw new InvalidArgumentException('Báº¡n chÆ°a Ä‘Æ°á»£c phÃ¢n ca trong ngÃ y tÄƒng ca.');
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
                            'Thá»i gian tÄƒng ca khÃ´ng há»£p lá»‡ vÃ¬ trÃ¹ng hoáº·c náº±m trong giá» lÃ m viá»‡c '
                            . $shiftStart->format('H:i') . ' - ' . $shiftEnd->format('H:i') . ' ngÃ y '
                            . $assignment['work_date'] . '.'
                        );
                    }
                }
            } elseif (WorkSchedule::fixedSchedule(
                WorkSchedule::FULLTIME,
                $startDate->format('Y-m-d')
            ) === null) {
                throw new InvalidArgumentException('Fulltime khÃ´ng cÃ³ lá»‹ch lÃ m viá»‡c máº·c Ä‘á»‹nh vÃ o cuá»‘i tuáº§n.');
            }
            $attendanceId = null;
            if ($matchingAssignmentId !== null) {
                $createAttendance = $this->pdo->prepare(
                    'INSERT INTO cham_cong (employee_id, shift_assignment_id, work_date, status)
                     VALUES (:employee_id, :assignment_id, :work_date, \'CHUA_CHECK_IN\')
                     ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
                );
                $createAttendance->execute([
                    'employee_id' => $employeeId,
                    'assignment_id' => $matchingAssignmentId,
                    'work_date' => $startDate->format('Y-m-d'),
                ]);
                $attendanceStatement = $this->pdo->prepare(
                    'SELECT id FROM cham_cong WHERE shift_assignment_id = :assignment_id'
                );
                $attendanceStatement->execute(['assignment_id' => $matchingAssignmentId]);
                $attendanceId = $attendanceStatement->fetchColumn();
                if ($attendanceId === false) {
                    throw new RuntimeException('KhÃ´ng thá»ƒ liÃªn káº¿t Ä‘Æ¡n tÄƒng ca vá»›i lá»‹ch cháº¥m cÃ´ng.');
                }
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO don_tang_ca (employee_id, attendance_record_id, start_at, end_at, overtime_minutes, reason, status)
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
                    (string) $employee['full_name'],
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
        $sql = 'SELECT l.id, e.full_name AS employee_name,
                       DATE_FORMAT(l.start_at, \'%Y-%m-%dT%H:%i\') AS start,
                       DATE_FORMAT(l.end_at, \'%Y-%m-%dT%H:%i\') AS end,
                       l.leave_type AS leave_type,
                       l.reason AS reason,
                       l.created_at AS submitted_at,
                       l.workflow_stage,
                       COALESCE(reviewer.full_name, \'\') AS reviewer_name,
                       CASE l.status
                           WHEN \'CHO_DUYET\' THEN \'pending\'
                           WHEN \'DA_DUYET\' THEN \'approved\'
                           ELSE \'rejected\'
                       END AS status
                FROM don_nghi_phep l
                INNER JOIN nhan_vien e ON e.id = l.employee_id
                LEFT JOIN nhan_vien reviewer ON reviewer.id = l.reviewer_employee_id';
        $parameters = [];
        $conditions = [];
        if ($employeeId !== null) {
            $conditions[] = 'l.employee_id = :employee_id';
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
            throw new InvalidArgumentException('Thá»i gian hoáº·c lÃ½ do nghá»‰ phÃ©p khÃ´ng há»£p lá»‡.');
        }
        $now = new DateTimeImmutable();
        if ($startDate < $now) {
            throw new InvalidArgumentException('KhÃ´ng thá»ƒ Ä‘Äƒng kÃ½ nghá»‰ phÃ©p trong quÃ¡ khá»©.');
        }

        $this->pdo->beginTransaction();
        try {
            $employeeCheck = $this->pdo->prepare(
                'SELECT id, full_name FROM nhan_vien
                 WHERE id = :id AND status = 1
                   AND (
                       termination_date IS NULL
                       OR (:leave_start_date < termination_date AND :leave_end_date < termination_date)
                   )'
            );
            $employeeCheck->execute([
                'id' => $employeeId,
                'leave_start_date' => $startDate->format('Y-m-d'),
                'leave_end_date' => $endDate->format('Y-m-d'),
            ]);
            $employee = $employeeCheck->fetch();
            if ($employee === false) {
                throw new InvalidArgumentException('NhÃ¢n viÃªn khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ ngá»«ng hoáº¡t Ä‘á»™ng.');
            }

            $overlap = $this->pdo->prepare(
                'SELECT id FROM don_nghi_phep
                 WHERE employee_id = :employee_id
                   AND status IN (\'CHO_DUYET\', \'DA_DUYET\')
                   AND start_at <= :end_at
                   AND end_at >= :start_at
                 LIMIT 1 FOR UPDATE'
            );
            $overlap->execute([
                'employee_id' => $employeeId,
                'start_at' => $startDate->format('Y-m-d H:i:s'),
                'end_at' => $endDate->format('Y-m-d H:i:s'),
            ]);
            if ($overlap->fetchColumn() !== false) {
                throw new InvalidArgumentException('Thá»i gian nghá»‰ phÃ©p bá»‹ trÃ¹ng vá»›i Ä‘Æ¡n Ä‘ang chá» duyá»‡t hoáº·c Ä‘Ã£ Ä‘Æ°á»£c duyá»‡t.');
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO don_nghi_phep
                 (employee_id, start_at, end_at, leave_type, reason, status, workflow_stage)
                 VALUES (:employee_id, :start_at, :end_at, :leave_type, :reason, \'CHO_DUYET\', :workflow_stage)'
            );
            $insert->execute([
                'employee_id' => $employeeId,
                'start_at' => $startDate->format('Y-m-d H:i:s'),
                'end_at' => $endDate->format('Y-m-d H:i:s'),
                'leave_type' => $leaveType,
                'reason' => $reason,
                'workflow_stage' => 'department_confirmation',
            ]);
            $requestId = (int) $this->pdo->lastInsertId();
            NotificationModel::sendToPermissionRecipients(
                $this->pdo,
                $employeeId,
                'leave.confirm',
                'Có yêu cầu nghỉ phép cần trưởng phòng xác nhận',
                sprintf(
                    '%s đã gửi đơn nghỉ phép ngày %s, từ %s đến %s. Trạng thái: chờ trưởng phòng xác nhận.',
                    (string) $employee['full_name'],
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
             FROM don_nghi_phep
             WHERE id = :id AND status = \'CHO_DUYET\''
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
                'SELECT l.employee_id, l.start_at, l.end_at, l.workflow_stage,
                        COALESCE(e.full_name, \'\') AS employee_name
                 FROM don_nghi_phep l
                 LEFT JOIN nhan_vien e ON e.id = l.employee_id
                 WHERE l.id = :id AND l.status = \'CHO_DUYET\' FOR UPDATE'
            );
            $requestStatement->execute(['id' => $requestId]);
            $request = $requestStatement->fetch();
            if ($request === false) {
                throw new InvalidArgumentException('ÄÆ¡n nghá»‰ phÃ©p khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ Ä‘Æ°á»£c xá»­ lÃ½.');
            }
            if (
                $actorEmployeeId !== null
                && (int) $request['employee_id'] === $actorEmployeeId
            ) {
                throw new InvalidArgumentException('KhÃ´ng thá»ƒ tá»± xá»­ lÃ½ Ä‘Æ¡n nghá»‰ phÃ©p cá»§a chÃ­nh mÃ¬nh.');
            }

            $stage = (string) $request['workflow_stage'];
            $nextStage = $this->nextRequestWorkflowStage($stage, $action);
            $databaseStatus = $action === 'approve'
                ? 'DA_DUYET'
                : ($action === 'reject' ? 'TU_CHOI' : 'CHO_DUYET');
            $statement = $this->pdo->prepare(
                'UPDATE don_nghi_phep
                 SET status = :status,
                     workflow_stage = :next_stage,
                     reviewer_employee_id = COALESCE(:reviewer_id, reviewer_employee_id)
                 WHERE id = :id AND status = \'CHO_DUYET\''
            );
            $statement->execute([
                'status' => $databaseStatus,
                'next_stage' => $nextStage,
                'reviewer_id' => $nextStage === 'completed' ? $actorEmployeeId : null,
                'id' => $requestId,
            ]);
            if ($statement->rowCount() === 0) {
                throw new InvalidArgumentException('ÄÆ¡n nghá»‰ phÃ©p khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ Ä‘Æ°á»£c xá»­ lÃ½.');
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
                    $startAt = new DateTimeImmutable((string) $request['start_at']);
                    $endAt = new DateTimeImmutable((string) $request['end_at']);
                    NotificationModel::sendToPermissionRecipients(
                        $this->pdo,
                        (int) $request['employee_id'],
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
                $start = (new DateTimeImmutable((string) $request['start_at']))->format('d/m/Y H:i');
                NotificationModel::sendToEmployee(
                    $this->pdo,
                    (int) $request['employee_id'],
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
            'DELETE FROM don_nghi_phep
             WHERE id = :id AND employee_id = :employee_id AND status = \'CHO_DUYET\''
        );
        $statement->execute([
            'id' => $requestId,
            'employee_id' => $employeeId,
        ]);
        if ($statement->rowCount() === 0) {
            throw new InvalidArgumentException('Chá»‰ cÃ³ thá»ƒ há»§y Ä‘Æ¡n nghá»‰ phÃ©p Ä‘ang chá» duyá»‡t.');
        }
    }

    public function overtimeWorkflowStage(int $requestId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT workflow_stage
             FROM don_tang_ca
             WHERE id = :id AND status = \'CHO_DUYET\''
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
                '                SELECT o.id, o.employee_id, o.attendance_record_id,
                        o.start_at, o.end_at, o.status, o.workflow_stage,
                       COALESCE(e.full_name, \'\') AS employee_name,
                       COALESCE(e.employee_type, \'FULLTIME\') AS employee_type
                 FROM don_tang_ca o
                 LEFT JOIN cham_cong c ON c.id = o.attendance_record_id
                 LEFT JOIN phan_ca a ON a.id = c.shift_assignment_id
                 LEFT JOIN nhan_vien e ON e.id = COALESCE(o.employee_id, a.employee_id)
                 WHERE o.id = :id AND o.status = \'CHO_DUYET\' FOR UPDATE'
            );
            $requestStatement->execute(['id' => $requestId]);
            $request = $requestStatement->fetch();
            if ($request === false) {
                throw new InvalidArgumentException('ÄÆ¡n tÄƒng ca khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ Ä‘Æ°á»£c xá»­ lÃ½.');
            }

            $notificationEmployeeId = (int) ($request['employee_id'] ?? 0);
            if ($notificationEmployeeId === 0 && $request['attendance_record_id'] !== null) {
                $legacyStatement = $this->pdo->prepare(
                    'SELECT employee_id FROM cham_cong WHERE id = :attendance_id'
                );
                $legacyStatement->execute(['attendance_id' => $request['attendance_record_id']]);
                $notificationEmployeeId = (int) ($legacyStatement->fetchColumn() ?: 0);
            }
            if (
                $actorEmployeeId !== null
                && $notificationEmployeeId > 0
                && $notificationEmployeeId === $actorEmployeeId
            ) {
                throw new InvalidArgumentException('KhÃ´ng thá»ƒ tá»± xá»­ lÃ½ Ä‘Æ¡n tÄƒng ca cá»§a chÃ­nh mÃ¬nh.');
            }

            $stage = (string) $request['workflow_stage'];
            $nextStage = $this->nextRequestWorkflowStage($stage, $action);
            $databaseStatus = $action === 'approve'
                ? 'DA_DUYET'
                : ($action === 'reject' ? 'TU_CHOI' : 'CHO_DUYET');
            if ($action === 'approve') {
                $employeeId = $notificationEmployeeId;
                if ($employeeId < 1) {
                    throw new InvalidArgumentException('ÄÆ¡n tÄƒng ca chÆ°a gáº¯n há»“ sÆ¡ nhÃ¢n viÃªn.');
                }
                $start = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $request['start_at']);
                $end = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $request['end_at']);
                if (
                    !$start || !$end || $end <= $start
                    || $this->overlapsAdministrativeHours(
                        $start,
                        $end,
                        (string) $request['employee_type']
                    )
                ) {
                    throw new InvalidArgumentException('Thá»i gian tÄƒng ca trÃ¹ng giá» lÃ m viá»‡c cá»§a nhÃ¢n viÃªn.');
                }
                $employeeCheck = $this->pdo->prepare(
                    'SELECT id FROM nhan_vien
                     WHERE id = :id AND status = 1
                       AND (
                           termination_date IS NULL
                           OR (:start_date < termination_date AND :end_date < termination_date)
                       )'
                );
                $employeeCheck->execute([
                    'id' => $employeeId,
                    'start_date' => $start->format('Y-m-d'),
                    'end_date' => $end->format('Y-m-d'),
                ]);
                if ($employeeCheck->fetchColumn() === false) {
                    throw new InvalidArgumentException('KhÃ´ng thá»ƒ duyá»‡t tÄƒng ca sau ngÃ y nghá»‰ viá»‡c.');
                }
            }

            $statement = $this->pdo->prepare(
                'UPDATE don_tang_ca
                 SET status = :status,
                     workflow_stage = :next_stage,
                     reviewer_employee_id = COALESCE(:reviewer_id, reviewer_employee_id)
                 WHERE id = :id AND status = \'CHO_DUYET\''
            );
            $statement->execute([
                'status' => $databaseStatus,
                'next_stage' => $nextStage,
                'reviewer_id' => $nextStage === 'completed' ? $actorEmployeeId : null,
                'id' => $requestId,
            ]);
            if ($statement->rowCount() === 0) {
                throw new InvalidArgumentException('ÄÆ¡n tÄƒng ca khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ Ä‘Æ°á»£c xá»­ lÃ½.');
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
                    $startAt = new DateTimeImmutable((string) $request['start_at']);
                    $endAt = new DateTimeImmutable((string) $request['end_at']);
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
                $start = (new DateTimeImmutable((string) $request['start_at']))->format('d/m/Y H:i');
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

        throw new InvalidArgumentException('Thao tÃ¡c khÃ´ng phÃ¹ há»£p vá»›i bÆ°á»›c xá»­ lÃ½ hiá»‡n táº¡i.');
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
            'INSERT INTO su_kien_quy_trinh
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
            'SELECT DATE_FORMAT(holiday_date, \'%Y-%m-%d\') AS date, holiday_name AS name,
                    day_type AS type, \'manual\' AS source
             FROM ngay_nghi WHERE YEAR(holiday_date) = :year ORDER BY holiday_date'
        );
        $statement->execute(['year' => $year]);

        return $statement->fetchAll();
    }

    public function addHoliday(string $date, string $name, string $type): void
    {
        $this->validateDate($date);
        if (mb_strlen(trim($name)) === 0 || mb_strlen(trim($name)) > 150) {
            throw new InvalidArgumentException('TÃªn ngÃ y nghá»‰ khÃ´ng há»£p lá»‡.');
        }
        if (!in_array($type, ['holiday', 'workday'], true)) {
            throw new InvalidArgumentException('Loáº¡i ngÃ y khÃ´ng há»£p lá»‡.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO ngay_nghi (holiday_date, holiday_name, day_type)
             VALUES (:date, :name, :type)'
        );
        try {
            $statement->execute(['date' => $date, 'name' => trim($name), 'type' => $type]);
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw new InvalidArgumentException('NgÃ y nÃ y Ä‘Ã£ cÃ³ trong lá»‹ch nghá»‰.');
            }
            throw $exception;
        }
    }

    public function removeHoliday(string $date): void
    {
        $this->validateDate($date);
        $statement = $this->pdo->prepare('DELETE FROM ngay_nghi WHERE holiday_date = :date');
        $statement->execute(['date' => $date]);
        if ($statement->rowCount() === 0) {
            throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y ngÃ y nghá»‰ cáº§n xÃ³a.');
        }
    }

    public function payrollStartDay(): int
    {
        $statement = $this->pdo->prepare(
            'SELECT setting_value FROM cau_hinh WHERE setting_key = :setting_key'
        );
        $statement->execute(['setting_key' => 'payroll_start_day']);
        $value = $statement->fetchColumn();
        $day = filter_var($value, FILTER_VALIDATE_INT);
        if ($value === false || $day === false || $day < 1 || $day > 31) {
            throw new RuntimeException('NgÃ y báº¯t Ä‘áº§u ká»³ lÆ°Æ¡ng trong cÃ i Ä‘áº·t khÃ´ng há»£p lá»‡.');
        }

        return $day;
    }

    public function savePayrollStartDay(int $day): void
    {
        if ($day < 1 || $day > 31) {
            throw new InvalidArgumentException('NgÃ y báº¯t Ä‘áº§u ká»³ lÆ°Æ¡ng pháº£i tá»« 1 Ä‘áº¿n 31.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO cau_hinh (setting_key, setting_value)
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
            throw new InvalidArgumentException('Ká»³ bÃ¡o cÃ¡o khÃ´ng há»£p lá»‡.');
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
            'SELECT e.id, e.employee_code AS employee_code, e.full_name AS name,
                    COALESCE(d.department_name, \'\') AS department,
                    COALESCE(e.position_title, \'\') AS position,
                    e.employee_type AS employee_type,
                    e.termination_date AS termination_date
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.department_id
             WHERE (
                e.status = 1
                OR EXISTS (
                    SELECT 1 FROM phan_ca history
                    WHERE history.employee_id = e.id
                      AND history.status = \'DA_PHAN\'
                      AND history.work_date BETWEEN :history_start AND :history_end
                      AND (e.termination_date IS NULL OR history.work_date < e.termination_date)
                ))
                ' . $employeeScopeSql . '
             ORDER BY e.full_name'
        );
        $employeeStatement->execute($employeeParameters);
        $employees = [];
        foreach ($employeeStatement->fetchAll() as $row) {
            $employees[(int) $row['id']] = [
                'id' => $row['employee_code'],
                'employeeId' => (int) $row['id'],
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
            'SELECT a.employee_id AS employee_id, a.work_date AS work_date,
                    s.start_at AS shift_start, s.end_at AS shift_end,
                    c.check_in_at AS check_in, c.check_out_at AS check_out,
                    c.status AS attendance_status,
                    COALESCE(c.late_minutes, 0) AS late_minutes,
                    COALESCE(c.early_minutes, 0) AS early_minutes,
                    (SELECT l.leave_type
                     FROM don_nghi_phep l
                     WHERE l.employee_id = a.employee_id
                       AND l.status = \'DA_DUYET\'
                       AND l.start_at <= TIMESTAMP(a.work_date, s.start_at)
                       AND l.end_at >= TIMESTAMP(
                           CASE
                               WHEN s.end_at <= s.start_at
                                   THEN DATE_ADD(a.work_date, INTERVAL 1 DAY)
                               ELSE a.work_date
                           END,
                           s.end_at
                       )
                     ORDER BY l.start_at, l.id
                     LIMIT 1) AS full_leave_type,
                    EXISTS (
                        SELECT 1 FROM don_nghi_phep l
                        WHERE l.employee_id = a.employee_id
                          AND l.status = \'DA_DUYET\'
                          AND l.start_at < TIMESTAMP(
                              CASE
                                  WHEN s.end_at <= s.start_at
                                      THEN DATE_ADD(a.work_date, INTERVAL 1 DAY)
                                  ELSE a.work_date
                              END,
                              s.end_at
                          )
                          AND l.end_at > TIMESTAMP(a.work_date, s.start_at)
                    ) AS has_approved_leave
             FROM phan_ca a
             INNER JOIN nhan_vien e ON e.id = a.employee_id
             INNER JOIN ca_lam_viec s ON s.id = a.shift_id
             LEFT JOIN cham_cong c ON c.shift_assignment_id = a.id
             WHERE a.status = \'DA_PHAN\'
               AND e.employee_type IN (\'INTERN\', \'PARTTIME\')
               AND a.work_date BETWEEN :period_start AND :period_end
               AND (e.termination_date IS NULL OR a.work_date < e.termination_date)
               AND (a.location IS NULL OR a.location <> \'TÄƒng ca\')
             ORDER BY a.employee_id, a.work_date, s.start_at'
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
            'SELECT COALESCE(t.employee_id, c.employee_id) AS employee_id,
                    SUM(t.overtime_minutes) AS overtime_minutes
             FROM don_tang_ca t
             LEFT JOIN cham_cong c ON c.id = t.attendance_record_id
             INNER JOIN nhan_vien e ON e.id = COALESCE(t.employee_id, c.employee_id)
             WHERE t.status = \'DA_DUYET\'
               AND DATE(t.start_at) BETWEEN :period_start AND :period_end
               AND (e.termination_date IS NULL OR DATE(t.start_at) < e.termination_date)
             GROUP BY COALESCE(t.employee_id, c.employee_id)'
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
            throw new InvalidArgumentException('Khoáº£ng thá»i gian bÃ¡o cÃ¡o khÃ´ng há»£p lá»‡.');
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
             WHERE e.status = 1
               AND (e.termination_date IS NULL OR e.termination_date > :end)'
               . $employeeCountScope
        );
        $employeeStatement->execute($employeeCountParams);
        $totalEmployees = (int) $employeeStatement->fetchColumn();

        $attendanceStatement = $this->pdo->prepare(
            'SELECT a.work_date AS work_date,
                    a.employee_id AS employee_id,
                    e.full_name AS employee_name,
                    COALESCE(d.department_name, \'ChÆ°a phÃ¢n cÃ´ng\') AS department_name,
                    COUNT(DISTINCT a.id) AS assignment_count,
                    COUNT(DISTINCT CASE
                        WHEN c.check_in_at IS NOT NULL AND c.check_out_at IS NOT NULL
                        THEN a.id END) AS completed_count,
                    MAX(CASE WHEN c.check_in_at IS NOT NULL AND c.check_out_at IS NOT NULL
                             AND COALESCE(c.late_minutes, 0) > 0 THEN 1 ELSE 0 END) AS is_late,
                    MAX(CASE WHEN c.check_in_at IS NOT NULL AND c.check_out_at IS NOT NULL
                             AND COALESCE(c.late_minutes, 0) = 0 THEN 1 ELSE 0 END) AS is_on_time,
                    EXISTS (
                        SELECT 1 FROM don_nghi_phep l
                        WHERE l.employee_id = a.employee_id
                          AND l.status = \'DA_DUYET\'
                          AND DATE(l.start_at) <= a.work_date
                          AND DATE(l.end_at) >= a.work_date
                    ) AS is_leave
             FROM phan_ca a
             INNER JOIN nhan_vien e ON e.id = a.employee_id
             LEFT JOIN phong_ban d ON d.id = e.department_id
             LEFT JOIN cham_cong c ON c.shift_assignment_id = a.id
             WHERE a.status = \'DA_PHAN\'
               AND e.employee_type IN (\'INTERN\', \'PARTTIME\')
               AND a.work_date BETWEEN :start AND :end
               AND (e.termination_date IS NULL OR a.work_date < e.termination_date)'
               . $departmentClause
               . ' GROUP BY a.work_date, a.employee_id, e.full_name, d.department_name
                 ORDER BY a.work_date, a.employee_id'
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
            'SELECT e.id, e.full_name AS name, e.termination_date AS termination_date,
                    COALESCE(d.department_name, \'ChÆ°a phÃ¢n cÃ´ng\') AS department_name
             FROM nhan_vien e
             LEFT JOIN phong_ban d ON d.id = e.department_id
             WHERE e.employee_type = \'FULLTIME\'
               AND e.status = 1
               AND (e.termination_date IS NULL OR e.termination_date > :start)'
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
            'SELECT l.status,
                    COUNT(DISTINCT l.id) AS request_count
             FROM don_nghi_phep l
             INNER JOIN nhan_vien e ON e.id = l.employee_id
             WHERE DATE(l.start_at) <= :end
               AND DATE(l.end_at) >= :start'
               . $departmentClause
               . ' GROUP BY l.status'
        );
        $leaveStatement->execute($employeeParams);
        $leaveStatus = ['approved' => 0, 'pending' => 0, 'rejected' => 0];
        foreach ($leaveStatement->fetchAll() as $row) {
            $key = $row['status'] === 'DA_DUYET' ? 'approved'
                : ($row['status'] === 'CHO_DUYET' ? 'pending' : 'rejected');
            $leaveStatus[$key] = (int) $row['request_count'];
        }

        $overtimeStatement = $this->pdo->prepare(
            'SELECT DATE(o.start_at) AS overtime_date,
                    o.status,
                    SUM(COALESCE(o.overtime_minutes, 0)) AS overtime_minutes
             FROM don_tang_ca o
             INNER JOIN nhan_vien e ON e.id = COALESCE(o.employee_id,
                 (SELECT c.employee_id FROM cham_cong c WHERE c.id = o.attendance_record_id LIMIT 1))
             WHERE DATE(o.start_at) BETWEEN :start AND :end'
               . $departmentClause
               . ' GROUP BY DATE(o.start_at), o.status
                 ORDER BY overtime_date'
        );
        $overtimeStatement->execute($employeeParams);
        $overtimeDaily = [];
        $overtimeTotals = ['approved' => 0, 'pending' => 0, 'rejected' => 0];
        foreach ($overtimeStatement->fetchAll() as $row) {
            $date = (string) $row['overtime_date'];
            $key = $row['status'] === 'DA_DUYET' ? 'approved'
                : ($row['status'] === 'CHO_DUYET' ? 'pending' : 'rejected');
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
        return 'SELECT a.id, a.work_date AS work_date, e.id AS employee_id,
                       e.employee_code AS employee_code, e.full_name AS name,
                       COALESCE(e.position_title, \'\') AS role,
                       COALESCE(d.department_name, \'\') AS department,
                       c.id AS shift_id, c.shift_name AS shift_name,
                       c.start_at AS start, c.end_at AS end,
                       c.break_start_at AS break_start, c.break_end_at AS break_end,
                       COALESCE(a.location, \'\') AS location
                FROM phan_ca a
                INNER JOIN nhan_vien e ON e.id = a.employee_id
                INNER JOIN ca_lam_viec c ON c.id = a.shift_id
                LEFT JOIN phong_ban d ON d.id = e.department_id';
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
        $sql = 'SELECT a.id, a.work_date AS work_date, c.shift_name AS shift_name,
                       c.start_at AS start, c.end_at AS end, e.full_name AS employee_name
                FROM phan_ca a
                INNER JOIN ca_lam_viec c ON c.id = a.shift_id
                INNER JOIN nhan_vien e ON e.id = a.employee_id
                WHERE a.employee_id = :employee_id
                  AND a.status = \'DA_PHAN\'
                  AND a.work_date BETWEEN :previous_date AND :next_date';
        $parameters = [
            'employee_id' => $employeeId,
            'previous_date' => $previousDate,
            'next_date' => $nextDate,
        ];
        if ($excludedAssignmentId !== null) {
            $sql .= ' AND a.id <> :excluded_id';
            $parameters['excluded_id'] = $excludedAssignmentId;
        }
        $sql .= ' ORDER BY a.work_date, c.start_at FOR UPDATE';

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
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'chinh_sach_ca_lam_viec\''
        );
        $policyTable->execute();
        if ((int) $policyTable->fetchColumn() === 0) {
            return;
        }
        $policy = $this->pdo->query(
            'SELECT min_rest_minutes FROM chinh_sach_ca_lam_viec WHERE id = 1'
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
                        ? ' ngÃ y ' . $existingStart->format('d/m/Y')
                        : '');
                $existingEndLabel = $existingEnd->format('H:i')
                    . ($existingEnd->format('Y-m-d') !== $existingStart->format('Y-m-d')
                        ? ' ngÃ y ' . $existingEnd->format('d/m/Y')
                        : '');
                $newEndLabel = $newEnd->format('H:i')
                    . ($newEnd->format('Y-m-d') !== $newStart->format('Y-m-d')
                        ? ' ngÃ y ' . $newEnd->format('d/m/Y')
                        : '');
                throw new InvalidArgumentException(
                    'KhÃ´ng thá»ƒ phÃ¢n ca cho ' . $existing['employee_name'] . ' ngÃ y ' . $newStart->format('d/m/Y')
                    . '. Ca ' . $shiftName . ' (' . $newStart->format('H:i') . 'â€“' . $newEndLabel
                    . ') chá»‰ cÃ¡ch ca ' . $existing['shift_name'] . ' (' . $existingStartLabel
                    . 'â€“' . $existingEndLabel . ') ' . $gapMinutes
                    . ' phÃºt, tháº¥p hÆ¡n thá»i gian nghá»‰ tá»‘i thiá»ƒu ' . $minimumRestMinutes
                    . ' phÃºt Ä‘Ã£ cáº¥u hÃ¬nh. Vui lÃ²ng Ä‘iá»u chá»‰nh lá»‹ch.'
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
                ? ' ngÃ y ' . $existingStart->format('d/m/Y')
                : '');
        $existingEndLabel = $existingEnd->format('H:i')
            . ($existingEnd->format('Y-m-d') !== $existingStart->format('Y-m-d')
                ? ' ngÃ y ' . $existingEnd->format('d/m/Y')
                : '');
        $newEndLabel = $newEnd->format('H:i')
            . ($newEnd->format('Y-m-d') !== $newStart->format('Y-m-d')
                ? ' ngÃ y ' . $newEnd->format('d/m/Y')
                : '');

        return 'KhÃ´ng thá»ƒ phÃ¢n ca cho ' . $employeeName . ' ngÃ y '
            . (new DateTimeImmutable($date))->format('d/m/Y')
            . '. NhÃ¢n viÃªn Ä‘Ã£ cÃ³ lá»‹ch ' . $existingShiftName . ' tá»« ' . $existingStartLabel
            . ' Ä‘áº¿n ' . $existingEndLabel . ', bá»‹ chá»“ng láº¥n vá»›i ca má»›i ' . $newShiftName
            . ' tá»« ' . $newStart->format('H:i') . ' Ä‘áº¿n ' . $newEndLabel
            . '. Vui lÃ²ng Ä‘iá»u chá»‰nh lá»‹ch trÆ°á»›c khi lÆ°u.';
    }

    private function findOrCreateShiftType(string $start, string $end): int
    {
        $statement = $this->pdo->prepare(
            'SELECT id FROM ca_lam_viec
             WHERE start_at = :start AND end_at = :end AND status = 1
             ORDER BY id LIMIT 1'
        );
        $statement->execute(['start' => $start, 'end' => $end]);
        $shiftId = $statement->fetchColumn();
        if ($shiftId !== false) {
            return (int) $shiftId;
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO ca_lam_viec (shift_name, start_at, end_at, status)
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
            throw new InvalidArgumentException('NgÃ y khÃ´ng há»£p lá»‡.');
        }
    }

    private function validateTime(string $time): void
    {
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $time) !== 1) {
            throw new InvalidArgumentException('Giá» lÃ m viá»‡c khÃ´ng há»£p lá»‡.');
        }
    }

    private function parseDateTime(string $value): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
        if (!$parsed || $parsed->format('Y-m-d\TH:i') !== $value) {
            throw new InvalidArgumentException('Thá»i gian khÃ´ng há»£p lá»‡.');
        }

        return $parsed;
    }

    private function overlapsAdministrativeHours(
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        string $employeeType
    ): bool
    {
        return WorkSchedule::overlapsAdministrativeHours($start, $end, $employeeType);
    }

    private function employeeScopeClause(
        string $alias,
        array $departmentIds,
        array $employeeIds,
        array &$parameters
    ): string {
        $conditions = [];
        if ($departmentIds !== []) {
            $conditions[] = $alias . '.department_id IN ('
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
