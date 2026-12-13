<?php

class AiChatService
{
    private WorkforceModel $workforce;
    private AiPermissionModel $aiPermissions;

    public function __construct(
        WorkforceModel $workforce,
        AiPermissionModel $aiPermissions
    ) {
        $this->workforce = $workforce;
        $this->aiPermissions = $aiPermissions;
    }

    public static function classifyIntent(string $question): ?string
    {
        $text = self::normalize($question);
        $managerQuestion = preg_match(
            '/\b(nhan vien nao|ai dang|ai chua|ai di|ai co|danh sach nhan vien|nhan vien trong|phong ban|phong toi|bao nhieu nguoi|bao nhieu nhan vien)\b/u',
            $text
        ) === 1;

        if (self::containsAny($text, ['huong dan', 'lam the nao', 'cach xem', 'cach su dung', 'quy trinh'])
            && self::containsAny($text, ['lich su', 'bang cong', 'cham cong', 'check in', 'check-in'])) {
            return self::containsAny($text, ['lich su', 'bang cong'])
                ? 'guide_attendance_history'
                : 'guide_attendance';
        }

        if (self::containsAny($text, ['cham cong', 'check in', 'check-in', 'check out', 'check-out', 'di muon', 've som'])) {
            if ($managerQuestion) {
                if (self::hasDateRange($text) || self::hasExplicitDate($text)) {
                    return 'managed_attendance_period_unsupported';
                }
                if (self::containsAny($text, ['chua cham cong', 'chua check in', 'chua check-in', 'chua vao'])) {
                    return 'managed_attendance_missing';
                }
                if (self::containsAny($text, ['di muon', 'muon'])) {
                    return 'managed_attendance_late';
                }
                return 'managed_attendance_today';
            }
            if (self::hasDateRange($text)) {
                return 'attendance_history_range';
            }
            if (self::hasExplicitDate($text) || self::hasRelativeDate($text)) {
                return 'attendance_on_date';
            }
            if (self::containsAny($text, ['bao nhieu phut di muon', 'tong phut di muon', 'so phut di muon', 'thong ke di muon'])) {
                return 'attendance_late_summary';
            }
            if (self::containsAny($text, ['lich su', 'bang cong', 'thang nay', 'tuan nay'])) {
                return 'attendance_history';
            }
            return 'attendance_today';
        }

        if (self::containsAny($text, ['ca nao', 'lich ca', 'phan ca', 'ca lam', 'lich lam viec'])) {
            return self::hasExplicitDate($text) || self::hasRelativeDate($text)
                ? 'shift_on_date'
                : 'shift_today';
        }

        if (self::containsAny($text, ['nghi phep', 'phep nam', 'ngay phep'])) {
            if (self::containsAny($text, ['con bao nhieu', 'con lai', 'so du', 'quy phep'])) {
                return 'leave_balance';
            }
            if (self::containsAny($text, ['huong dan', 'lam sao', 'cach dang ky', 'quy trinh'])) {
                return 'guide_leave';
            }
            if ($managerQuestion) {
                return 'managed_leave_requests';
            }
            return 'leave_requests';
        }

        if (self::containsAny($text, ['tang ca', 'lam them', 'don ot'])) {
            if (self::containsAny($text, ['huong dan', 'lam sao', 'cach dang ky', 'quy trinh'])) {
                return 'guide_overtime';
            }
            if ($managerQuestion) {
                return 'managed_overtime_requests';
            }
            return 'overtime_requests';
        }

        if (self::containsAny($text, ['huong dan', 'lam the nao', 'cach xem', 'cach su dung', 'quy trinh'])) {
            if (self::containsAny($text, ['lich su', 'bang cong'])) {
                return 'guide_attendance_history';
            }
            if (self::containsAny($text, ['cham cong', 'check in', 'check-in'])) {
                return 'guide_attendance';
            }
            return 'guide_general';
        }

        return null;
    }

    public function answer(
        int $userId,
        ?int $employeeId,
        array $effectiveScope,
        array $hrmPermissions,
        string $question
    ): ?array {
        $intent = self::classifyIntent($question);
        if ($intent === null) {
            return null;
        }

        if (strpos($intent, 'guide_') === 0) {
            return [
                'reply' => $this->guideAnswer($intent, $hrmPermissions),
                'source' => 'Hướng dẫn chức năng hiện có',
            ];
        }

        if ($intent === 'leave_balance') {
            return [
                'reply' => 'Hệ thống hiện chưa có dữ liệu số dư/quỹ phép để tra cứu chính xác. '
                    . 'Mình không thể tự ước tính ngày phép còn lại. Bạn có thể hỏi HR hoặc xem các đơn nghỉ phép đã gửi tại mục “Đơn của tôi”.',
                'source' => 'Cấu trúc dữ liệu hiện có',
            ];
        }

        if ($intent === 'managed_attendance_period_unsupported') {
            return [
                'reply' => 'Chatbox hiện hỗ trợ tra cứu tình trạng chấm công trong ngày cho phạm vi quản lý. '
                    . 'Với ngày/khoảng ngày khác, vui lòng dùng báo cáo chấm công có phân quyền để xem dữ liệu chính xác.',
                'source' => 'Phạm vi tính năng chat hiện tại',
            ];
        }

        if (strpos($intent, 'managed_') === 0) {
            return $this->answerManagedQuestion(
                $intent,
                $userId,
                $employeeId,
                $effectiveScope,
                $hrmPermissions
            );
        }

        if ($employeeId === null) {
            return [
                'reply' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên nên mình chưa thể tra cứu dữ liệu cá nhân. '
                    . 'Vui lòng liên hệ quản trị viên để cập nhật liên kết tài khoản.',
                'source' => 'Trạng thái liên kết tài khoản',
            ];
        }

        if ($intent === 'shift_today' || $intent === 'shift_on_date') {
            if (!in_array('shifts.view', $hrmPermissions, true)
                || !$this->aiPermissions->hasPermission($userId, 'ai.attendance.own.read')) {
                return $this->forbidden('Bạn không có quyền AI để tra cứu ca làm việc cá nhân.');
            }
            $date = self::requestedDate($question);
            if ($date === null) {
                return [
                    'reply' => 'Ngày bạn nhập không hợp lệ. Hãy dùng định dạng YYYY-MM-DD hoặc DD/MM/YYYY.',
                    'source' => 'Định dạng ngày',
                ];
            }
            return $this->todayShift($employeeId, $date);
        }

        if ($intent === 'leave_requests') {
            if (!in_array('leave.self.view', $hrmPermissions, true)
                || !$this->aiPermissions->hasPermission($userId, 'ai.leave.own.read')) {
                return $this->forbidden('Bạn không có quyền xem đơn nghỉ phép cá nhân qua AI.');
            }
            return $this->personalRequests($this->workforce->leaveRequests($employeeId), 'nghỉ phép');
        }

        if ($intent === 'overtime_requests') {
            if (!in_array('overtime.self.view', $hrmPermissions, true)
                || !$this->aiPermissions->hasPermission($userId, 'ai.overtime.own.read')) {
                return $this->forbidden('Bạn không có quyền xem đơn tăng ca cá nhân qua AI.');
            }
            return $this->personalRequests($this->workforce->overtimeRequests($employeeId), 'tăng ca');
        }

        if (!in_array('attendance.self.view', $hrmPermissions, true)
            || !$this->aiPermissions->hasPermission($userId, 'ai.attendance.own.read')) {
            return $this->forbidden('Bạn không có quyền xem dữ liệu chấm công cá nhân qua AI.');
        }

        if ($intent === 'attendance_today' || $intent === 'attendance_on_date') {
            $date = self::requestedDate($question);
            if ($date === null) {
                return [
                    'reply' => 'Ngày bạn nhập không hợp lệ. Hãy dùng định dạng YYYY-MM-DD hoặc DD/MM/YYYY.',
                    'source' => 'Định dạng ngày',
                ];
            }
            return $this->todayAttendance($employeeId, $date);
        }

        if ($intent === 'attendance_history_range') {
            $range = self::requestedDateRange($question);
            if ($range === null) {
                return [
                    'reply' => 'Mình chưa nhận diện được hai mốc ngày. Hãy hỏi theo dạng “lịch sử chấm công từ 01/06/2026 đến 15/06/2026”.',
                    'source' => 'Định dạng câu hỏi',
                ];
            }
            $days = (int) (new DateTimeImmutable($range['from']))
                ->diff(new DateTimeImmutable($range['to']))
                ->format('%a');
            if ($days > 89) {
                return [
                    'reply' => 'Khoảng tra cứu tối đa là 90 ngày. Hãy thu hẹp khoảng thời gian rồi thử lại.',
                    'source' => 'Giới hạn truy vấn',
                ];
            }
            return $this->attendanceHistoryRecords(
                $this->workforce->attendanceHistoryRange($employeeId, $range['from'], $range['to']),
                $range['from'],
                $range['to']
            );
        }

        $timesheet = $this->workforce->employeeTimesheet(
            $employeeId,
            (int) date('n'),
            (int) date('Y')
        );
        if ($intent === 'attendance_late_summary') {
            return $this->lateSummary($timesheet);
        }
        if ($intent === 'attendance_history') {
            return $this->attendanceHistory($timesheet);
        }

        return null;
    }

    private function answerManagedQuestion(
        string $intent,
        int $userId,
        ?int $employeeId,
        array $scope,
        array $hrmPermissions
    ): array {
        $module = strpos($intent, 'managed_attendance_') === 0
            ? 'attendance'
            : (strpos($intent, 'managed_leave_') === 0 ? 'leave' : 'overtime');
        $hrmPermission = $module . '.view';
        if (!in_array($hrmPermission, $hrmPermissions, true)) {
            return $this->forbidden('Bạn không có quyền xem dữ liệu ' . $module . ' trong phạm vi quản lý.');
        }

        $isCompanyScope = !empty($scope['company']);
        $departmentIds = $scope['department_ids'] ?? [];
        $employeeIds = $scope['employee_ids'] ?? [];
        $managedEmployeeIds = array_values(array_filter(
            $employeeIds,
            static fn ($id): bool => $employeeId === null || (int) $id !== $employeeId
        ));
        if (!$isCompanyScope && $departmentIds === [] && $managedEmployeeIds === []) {
            return $this->forbidden('Tài khoản hiện không có phạm vi phòng ban/nhân viên được cấp cho truy vấn này.');
        }

        $aiPermission = 'ai.' . $module . '.' . ($isCompanyScope ? 'company' : 'department') . '.read';
        if (!$this->aiPermissions->hasPermission($userId, $aiPermission)) {
            return $this->forbidden('Bạn chưa được cấp quyền AI để xem dữ liệu ' . $module . ' trong phạm vi này.');
        }

        $scopeEmployeeIds = array_values(array_unique(array_filter(
            array_merge($employeeIds, $employeeId === null ? [] : [$employeeId]),
            static fn ($id): bool => (int) $id > 0
        )));
        $queryDepartmentIds = $isCompanyScope ? null : $departmentIds;
        $queryEmployeeIds = $isCompanyScope ? null : $scopeEmployeeIds;

        if (strpos($intent, 'managed_attendance_') === 0) {
            return $this->managedAttendance(
                $intent,
                $queryDepartmentIds,
                $queryEmployeeIds
            );
        }

        $requests = $module === 'leave'
            ? $this->workforce->leaveRequests(null, $queryDepartmentIds, $queryEmployeeIds)
            : $this->workforce->overtimeRequests(null, $queryDepartmentIds, $queryEmployeeIds);
        return $this->managedRequests($requests, $module);
    }

    private function todayShift(int $employeeId, string $date): array
    {
        $assignments = $this->workforce->listAssignments($date, $employeeId, true);
        if ($assignments === []) {
            return [
                'reply' => 'Mình chưa tìm thấy ca được phân cho ngày ' . self::formatDate($date) . '. '
                    . 'Nếu bạn là thực tập sinh, hãy liên hệ quản lý để kiểm tra lịch phân ca. '
                    . 'Chưa có lịch không đồng nghĩa với việc vắng mặt.',
                'source' => 'Lịch phân ca và quy tắc lịch làm việc',
            ];
        }

        $lines = ['Ca làm việc ngày ' . self::formatDate($date) . ':'];
        foreach ($assignments as $assignment) {
            $time = !empty($assignment['start']) && !empty($assignment['end'])
                ? $assignment['start'] . '–' . $assignment['end']
                : 'chưa có giờ ca';
            $lines[] = '• ' . $assignment['shift_name'] . ': ' . $time
                . (!empty($assignment['location']) ? ' · ' . $assignment['location'] : '');
        }

        return [
            'reply' => implode("\n", $lines),
            'source' => 'Lịch phân ca trong database',
        ];
    }

    private function todayAttendance(int $employeeId, string $date): array
    {
        $attendance = $this->workforce->getAttendance($employeeId, $date);
        if (empty($attendance['has_assignment'])) {
            return [
                'reply' => 'Ngày ' . self::formatDate($date) . ' không có lịch làm việc được xác định cho hồ sơ của bạn. '
                    . 'Vì vậy mình không thể kết luận là vắng mặt.',
                'source' => 'Lịch làm việc và bản ghi chấm công',
            ];
        }

        $status = 'Chưa ghi nhận check-in';
        if (($attendance['attendance_status'] ?? null) === 'VANG_MAT') {
            $status = 'Bản ghi có trạng thái Vắng mặt';
        } elseif (!empty($attendance['check_out'])) {
            $status = 'Đã check-out';
        } elseif (!empty($attendance['check_in'])) {
            $status = 'Đã check-in, chưa có giờ check-out';
        }

        $lines = [
            'Tình trạng chấm công ngày ' . self::formatDate($date) . ': ' . $status . '.',
            'Ca: ' . ($attendance['shift_name'] ?: 'Ca làm việc')
                . ' (' . ($attendance['shift_start'] ?: '?') . '–' . ($attendance['shift_end'] ?: '?') . ').',
            'Giờ vào: ' . ($attendance['check_in'] !== '' ? $attendance['check_in'] : 'chưa ghi nhận') . '.',
            'Giờ ra: ' . ($attendance['check_out'] !== '' ? $attendance['check_out'] : 'chưa ghi nhận') . '.',
        ];
        if ((int) $attendance['late_minutes'] > 0) {
            $lines[] = 'Đi muộn: ' . (int) $attendance['late_minutes'] . ' phút.';
        }
        if ((int) $attendance['early_minutes'] > 0) {
            $lines[] = 'Về sớm: ' . (int) $attendance['early_minutes'] . ' phút.';
        }

        return [
            'reply' => implode("\n", $lines),
            'source' => 'Bản ghi chấm công và lịch ca trong database',
        ];
    }

    private function lateSummary(array $timesheet): array
    {
        $minutes = 0;
        $occurrences = 0;
        foreach ($timesheet['records'] as $record) {
            $lateMinutes = (int) ($record['late_minutes'] ?? 0);
            $minutes += $lateMinutes;
            if ($lateMinutes > 0) {
                $occurrences++;
            }
        }

        $period = $timesheet['period'] ?? [];
        return [
            'reply' => sprintf(
                "Từ %s đến %s, dữ liệu bảng công ghi nhận %d lần đi muộn, tổng cộng %d phút. "
                    . 'Đây là số liệu từ các bản ghi hiện có, không phải kết luận vi phạm.',
                self::formatDate((string) ($period['start'] ?? date('Y-m-01'))),
                self::formatDate((string) ($period['end'] ?? date('Y-m-t'))),
                $occurrences,
                $minutes
            ),
            'source' => 'Bảng công trong database',
        ];
    }

    private function attendanceHistory(array $timesheet): array
    {
        return $this->attendanceHistoryRecords(
            array_slice($timesheet['records'], 0, 7),
            (string) ($timesheet['period']['start'] ?? ''),
            (string) ($timesheet['period']['end'] ?? '')
        );
    }

    private function attendanceHistoryRecords(array $records, string $fromDate, string $toDate): array
    {
        if ($records === []) {
            return [
                'reply' => $fromDate !== '' && $toDate !== ''
                    ? 'Không tìm thấy bản ghi chấm công nào trong khoảng ngày đã chọn.'
                    : 'Chưa có dữ liệu bảng công trong kỳ hiện tại.',
                'source' => 'Bảng công trong database',
            ];
        }

        $statusLabels = [
            'leave' => 'Nghỉ phép đã duyệt',
            'absent' => 'Vắng mặt đã được ghi nhận',
            'incomplete' => 'Thiếu dữ liệu/chưa hoàn tất',
            'working' => 'Đang làm việc',
            'not_started' => 'Chưa bắt đầu',
            'late' => 'Hoàn thành, có đi muộn',
            'early' => 'Hoàn thành, có về sớm',
            'complete' => 'Hoàn thành',
            'CHUA_CHECK_IN' => 'Chưa ghi nhận check-in',
            'DANG_LAM' => 'Đang làm việc',
            'DA_HOAN_THANH' => 'Hoàn thành',
            'VANG_MAT' => 'Trạng thái vắng mặt được ghi nhận',
        ];
        $periodLabel = $fromDate !== '' && $toDate !== ''
            ? self::formatDate($fromDate) . ' đến ' . self::formatDate($toDate)
            : 'kỳ hiện tại';
        $lines = ['Các bản ghi chấm công từ ' . $periodLabel . ':'];
        foreach ($records as $record) {
            $date = self::formatDate((string) ($record['date'] ?? ''));
            $status = $statusLabels[$record['status'] ?? $record['attendance_status'] ?? ''] ?? 'Chưa xác định';
            $lines[] = sprintf(
                '• %s: vào %s, ra %s, %s; muộn %d phút.',
                $date,
                !empty($record['check_in']) ? $record['check_in'] : '—',
                !empty($record['check_out']) ? $record['check_out'] : '—',
                $status,
                (int) ($record['late_minutes'] ?? 0)
            );
        }
        if ($fromDate !== '' && $toDate !== '') {
            $lines[] = 'Chỉ gồm bản ghi đã có trong database; ngày không có bản ghi không được suy ra là vắng mặt.';
        } elseif (count($records) === 7) {
            $lines[] = 'Chỉ hiển thị tối đa 7 dòng gần nhất trong kỳ.';
        }

        return [
            'reply' => implode("\n", $lines),
            'source' => 'Bảng công trong database',
        ];
    }

    private function personalRequests(array $requests, string $type): array
    {
        if ($requests === []) {
            return [
                'reply' => 'Chưa tìm thấy đơn ' . $type . ' nào của bạn.',
                'source' => 'Đơn nghỉ phép/tăng ca trong database',
            ];
        }

        $statusLabels = [
            'pending' => 'Chờ duyệt',
            'approved' => 'Đã duyệt',
            'rejected' => 'Từ chối',
        ];
        $lines = ['Các đơn ' . $type . ' gần đây:'];
        foreach (array_slice($requests, 0, 5) as $request) {
            $lines[] = sprintf(
                '• %s đến %s · %s.',
                self::formatDateTime((string) ($request['start'] ?? '')),
                self::formatDateTime((string) ($request['end'] ?? '')),
                $statusLabels[$request['status'] ?? ''] ?? 'Chưa xác định'
            );
        }

        return [
            'reply' => implode("\n", $lines),
            'source' => 'Đơn nghỉ phép/tăng ca trong database',
        ];
    }

    private function managedAttendance(
        string $intent,
        ?array $departmentIds,
        ?array $employeeIds
    ): array {
        $date = date('Y-m-d');
        $employees = $this->workforce->listEmployees($departmentIds, $employeeIds);
        $scheduled = [];
        $matches = [];

        foreach ($employees as $employee) {
            $attendance = $this->workforce->getAttendance((int) $employee['id'], $date);
            if (empty($attendance['has_assignment'])) {
                continue;
            }
            $scheduled[] = $employee;
            if ($intent === 'managed_attendance_missing'
                && empty($attendance['check_in'])
                && ($attendance['attendance_status'] ?? null) !== 'VANG_MAT') {
                $matches[] = $employee + ['attendance' => $attendance];
            } elseif ($intent === 'managed_attendance_late'
                && (int) $attendance['late_minutes'] > 0) {
                $matches[] = $employee + ['attendance' => $attendance];
            } elseif ($intent === 'managed_attendance_today'
                && !empty($attendance['check_in'])) {
                $matches[] = $employee + ['attendance' => $attendance];
            }
        }

        if ($scheduled === []) {
            return [
                'reply' => 'Không có lịch làm việc nào được xác định trong phạm vi được cấp hôm nay. '
                    . 'Không thể dùng dữ liệu này để kết luận nhân viên vắng mặt.',
                'source' => 'Lịch làm việc trong phạm vi được cấp',
            ];
        }

        $label = match ($intent) {
            'managed_attendance_missing' => 'chưa ghi nhận check-in',
            'managed_attendance_late' => 'có dữ liệu đi muộn',
            default => 'đã check-in',
        };
        if ($matches === []) {
            return [
                'reply' => 'Trong ' . count($scheduled) . ' nhân viên có lịch làm việc được xác định hôm nay, '
                    . 'không có bản ghi nào ' . $label . '.',
                'source' => 'Lịch làm việc và bản ghi chấm công trong phạm vi được cấp',
            ];
        }

        $lines = [
            count($matches) . ' nhân viên ' . $label . ' hôm nay ('
                . min(10, count($matches)) . ' kết quả tối đa):',
        ];
        foreach (array_slice($matches, 0, 10) as $employee) {
            $attendance = $employee['attendance'];
            $detail = $intent === 'managed_attendance_late'
                ? ' · muộn ' . (int) $attendance['late_minutes'] . ' phút'
                : ($intent === 'managed_attendance_today'
                    ? ' · vào ' . ($attendance['check_in'] ?: '—')
                    : '');
            $lines[] = '• ' . $employee['name'] . ' · ' . $employee['department'] . $detail;
        }

        return [
            'reply' => implode("\n", $lines)
                . "\nChưa check-in là tình trạng dữ liệu tại thời điểm truy xuất, không phải kết luận nghỉ không phép.",
            'source' => 'Lịch làm việc và bản ghi chấm công trong phạm vi được cấp',
        ];
    }

    private function managedRequests(array $requests, string $module): array
    {
        if ($requests === []) {
            return [
                'reply' => 'Không tìm thấy đơn ' . ($module === 'leave' ? 'nghỉ phép' : 'tăng ca')
                    . ' trong phạm vi bạn được phép xem.',
                'source' => 'Đơn nghỉ phép/tăng ca trong phạm vi được cấp',
            ];
        }

        $statusLabels = [
            'pending' => 'Chờ duyệt',
            'approved' => 'Đã duyệt',
            'rejected' => 'Từ chối',
        ];
        $lines = [
            count($requests) . ' đơn ' . ($module === 'leave' ? 'nghỉ phép' : 'tăng ca')
                . ' gần đây trong phạm vi được cấp (tối đa 10 hiển thị):',
        ];
        foreach (array_slice($requests, 0, 10) as $request) {
            $lines[] = sprintf(
                '• %s · %s đến %s · %s.',
                (string) ($request['employee_name'] ?? 'Nhân viên'),
                self::formatDateTime((string) ($request['start'] ?? '')),
                self::formatDateTime((string) ($request['end'] ?? '')),
                $statusLabels[$request['status'] ?? ''] ?? 'Chưa xác định'
            );
        }

        return [
            'reply' => implode("\n", $lines),
            'source' => 'Đơn nghỉ phép/tăng ca trong phạm vi được cấp',
        ];
    }

    private function guideAnswer(string $intent, array $hrmPermissions): string
    {
        if ($intent === 'guide_leave') {
            $destination = in_array('leave.submit', $hrmPermissions, true)
                ? 'Mở mục “Xin nghỉ phép” để tạo đơn; mục “Đơn của tôi” dùng để theo dõi trạng thái.'
                : 'Bạn chưa có quyền gửi đơn nghỉ phép qua tài khoản hiện tại; liên hệ HR để được hướng dẫn.';
            return $destination . ' Trạng thái đơn trong hệ thống gồm Chờ duyệt, Đã duyệt và Từ chối. '
                . 'Chưa có tài liệu nội bộ được kết nối để xác nhận thêm quy định về số ngày hoặc giấy tờ cần nộp.';
        }
        if ($intent === 'guide_overtime') {
            $destination = in_array('overtime.submit', $hrmPermissions, true)
                ? 'Mở mục “Đăng ký tăng ca” để tạo đơn và nhập khoảng thời gian cùng lý do.'
                : 'Bạn chưa có quyền gửi đơn tăng ca qua tài khoản hiện tại; liên hệ quản lý/HR để được hướng dẫn.';
            return $destination . ' Theo dõi đơn tại “Đơn của tôi”; trạng thái hệ thống gồm Chờ duyệt, Đã duyệt và Từ chối. '
                . 'Trợ lý chỉ hướng dẫn, không tự gửi hoặc duyệt đơn.';
        }
        if ($intent === 'guide_attendance') {
            return 'Mở mục “Chấm công” để xem giờ vào/ra và sử dụng nút chấm công theo giao diện. '
                . 'Nếu không ghi nhận được, kiểm tra trạng thái camera và liên hệ quản lý; trợ lý không sửa dữ liệu chấm công.';
        }
        if ($intent === 'guide_attendance_history') {
            return in_array('timesheet.self.view', $hrmPermissions, true)
                ? 'Mở “Bảng công” hoặc “Lịch sử chấm công” trong mục Chấm công để xem các ngày đã ghi nhận. '
                    . 'Trợ lý chỉ hiển thị bản ghi có trong hệ thống.'
                : 'Tài khoản hiện không có quyền xem bảng công cá nhân.';
        }
        return 'Mình có thể hỗ trợ tra cứu ca, chấm công hôm nay, bảng công tháng hiện tại, đơn nghỉ phép và đơn tăng ca '
            . 'trong phạm vi quyền của bạn. Chưa có kho tài liệu nội bộ được kết nối nên mình không tự khẳng định quy định chưa có nguồn.';
    }

    private function forbidden(string $message): array
    {
        return [
            'forbidden' => true,
            'reply' => $message,
            'source' => 'Kiểm tra quyền truy cập',
        ];
    }

    private static function normalize(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        return strtr($text, [
            'á' => 'a', 'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a',
            'ă' => 'a', 'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
            'â' => 'a', 'ấ' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
            'é' => 'e', 'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
            'ê' => 'e', 'ế' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
            'í' => 'i', 'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o',
            'ô' => 'o', 'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
            'ơ' => 'o', 'ớ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
            'ư' => 'u', 'ứ' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
            'ý' => 'y', 'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
            'đ' => 'd',
        ]);
    }

    private static function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (strpos($text, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    private static function hasExplicitDate(string $text): bool
    {
        return preg_match('/\b\d{4}-\d{2}-\d{2}\b|\b\d{1,2}\/\d{1,2}\/\d{4}\b/u', $text) === 1;
    }

    private static function hasDateRange(string $text): bool
    {
        preg_match_all('/\b\d{4}-\d{2}-\d{2}\b|\b\d{1,2}\/\d{1,2}\/\d{4}\b/u', $text, $matches);
        return count($matches[0] ?? []) >= 2;
    }

    private static function hasRelativeDate(string $text): bool
    {
        return self::containsAny($text, ['hom qua', 'ngay mai', 'hom nay']);
    }

    private static function requestedDate(string $question): ?string
    {
        $text = self::normalize($question);
        if (strpos($text, 'hom qua') !== false) {
            return date('Y-m-d', strtotime('-1 day'));
        }
        if (strpos($text, 'ngay mai') !== false) {
            return date('Y-m-d', strtotime('+1 day'));
        }
        if (strpos($text, 'hom nay') !== false) {
            return date('Y-m-d');
        }
        preg_match('/\b(\d{4}-\d{2}-\d{2})\b|\b(\d{1,2})\/(\d{1,2})\/(\d{4})\b/u', $question, $match);
        $date = $match[1] ?? '';
        if ($date === '' && isset($match[2], $match[3], $match[4])) {
            $date = sprintf('%04d-%02d-%02d', (int) $match[4], (int) $match[3], (int) $match[2]);
        }

        return self::isValidDate($date) ? $date : null;
    }

    private static function requestedDateRange(string $question): ?array
    {
        preg_match_all('/\b(\d{4}-\d{2}-\d{2})\b|\b(\d{1,2})\/(\d{1,2})\/(\d{4})\b/u', $question, $matches, PREG_SET_ORDER);
        if (count($matches) < 2) {
            return null;
        }
        $dates = [];
        foreach (array_slice($matches, 0, 2) as $match) {
            $date = $match[1] ?? '';
            if ($date === '' && isset($match[2], $match[3], $match[4])) {
                $date = sprintf('%04d-%02d-%02d', (int) $match[4], (int) $match[3], (int) $match[2]);
            }
            if (!self::isValidDate($date)) {
                return null;
            }
            $dates[] = $date;
        }
        if ($dates[0] > $dates[1]) {
            return null;
        }

        return ['from' => $dates[0], 'to' => $dates[1]];
    }

    private static function isValidDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();
        return $parsed !== false
            && $parsed->format('Y-m-d') === $date
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
    }

    private static function formatDate(string $date): string
    {
        $timestamp = strtotime($date);
        return $timestamp === false ? 'không rõ ngày' : date('d/m/Y', $timestamp);
    }

    private static function formatDateTime(string $dateTime): string
    {
        $timestamp = strtotime($dateTime);
        return $timestamp === false ? 'không rõ thời gian' : date('d/m/Y H:i', $timestamp);
    }
}
