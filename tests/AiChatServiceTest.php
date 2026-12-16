<?php

require_once __DIR__ . '/../models/WorkSchedule.php';
require_once __DIR__ . '/../models/BaseModel.php';
require_once __DIR__ . '/../models/WorkforceModel.php';
require_once __DIR__ . '/../models/AiPermissionModel.php';
require_once __DIR__ . '/../models/AiChatService.php';

class AiChatTestWorkforceModel extends WorkforceModel
{
    public function __construct()
    {
    }

    public function listAssignments(
        string $date,
        ?int $employeeId = null,
        bool $includeFulltimeDefault = false,
        bool $includeUnassignedInterns = false,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null
    ): array {
        return [[
            'shift_name' => 'Ca sáng',
            'start' => '09:00',
            'end' => '17:00',
            'location' => 'Văn phòng',
        ]];
    }

    public function getAttendance(int $employeeId, string $date): array
    {
        return [
            'check_in' => '',
            'check_out' => '',
            'late_minutes' => 0,
            'early_minutes' => 0,
            'has_assignment' => true,
            'attendance_status' => 'CHUA_CHECK_IN',
            'shift_name' => 'Ca sáng',
            'shift_start' => '09:00',
            'shift_end' => '17:00',
            'location' => '',
        ];
    }

    public function employeeTimesheet(int $employeeId, int $month, int $year, int $periodStartDay = 1): array
    {
        return [
            'records' => [
                ['date' => $year . '-' . sprintf('%02d', $month) . '-02', 'late_minutes' => 4],
                ['date' => $year . '-' . sprintf('%02d', $month) . '-01', 'late_minutes' => 7],
            ],
            'summary' => ['work_days' => 2, 'overtime_minutes' => 0, 'leave_days' => 0],
            'period' => [
                'start' => $year . '-' . sprintf('%02d', $month) . '-01',
                'end' => date('Y-m-t', strtotime($year . '-' . sprintf('%02d', $month) . '-01')),
            ],
        ];
    }

    public function attendanceHistoryRange(int $employeeId, string $fromDate, string $toDate): array
    {
        return [[
            'date' => $fromDate,
            'check_in' => '09:05',
            'check_out' => '17:00',
            'late_minutes' => 5,
            'early_minutes' => 0,
            'attendance_status' => 'DA_HOAN_THANH',
        ]];
    }

    public function leaveRequests(
        ?int $employeeId = null,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null
    ): array {
        return [];
    }

    public function overtimeRequests(
        ?int $employeeId = null,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null
    ): array {
        return [];
    }

    public function listEmployees(?array $departmentIds = null, ?array $employeeIds = null): array
    {
        return [];
    }
}

class AiChatTestPermissionModel extends AiPermissionModel
{
    private array $permissions;

    public function __construct(array $permissions)
    {
        $this->permissions = array_fill_keys($permissions, true);
    }

    public function hasPermission(int $userId, string $permissionCode): bool
    {
        return isset($this->permissions[$permissionCode]);
    }
}

$expect = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$expect(
    AiChatService::classifyIntent('Hôm nay tôi làm ca nào?') === 'shift_on_date',
    'Shift question intent was not recognized.'
);
$expect(
    AiChatService::classifyIntent('Tôi có bao nhiêu phút đi muộn?') === 'attendance_late_summary',
    'Late-minute question intent was not recognized.'
);
$expect(
    AiChatService::classifyIntent('Ai chưa chấm công hôm nay?') === 'managed_attendance_missing',
    'Manager missing-attendance intent was not recognized.'
);
$expect(
    AiChatService::classifyIntent('Ai đi muộn hôm nay?') === 'managed_attendance_late',
    'Manager late-attendance intent was not recognized.'
);
$expect(
    AiChatService::classifyIntent('Lịch sử chấm công từ 01/06/2026 đến 15/06/2026') === 'attendance_history_range',
    'Attendance date-range intent was not recognized.'
);
$expect(
    AiChatService::classifyIntent('Tôi đã chấm công ngày 2026-06-02 chưa?') === 'attendance_on_date',
    'Single-date attendance intent was not recognized.'
);
$expect(
    AiChatService::classifyIntent('Tôi còn bao nhiêu ngày phép?') === 'leave_balance',
    'Leave-balance question intent was not recognized.'
);

$workforce = new AiChatTestWorkforceModel();
$selfScope = [
    'company' => false,
    'department_ids' => [],
    'employee_ids' => [],
    'self_employee_id' => 12,
];
$ownPermissions = new AiChatTestPermissionModel([
    'ai.attendance.own.read',
    'ai.leave.own.read',
    'ai.overtime.own.read',
]);
$service = new AiChatService($workforce, $ownPermissions);

$shiftAnswer = $service->answer(5, 12, $selfScope, ['shifts.view'], 'Hôm nay tôi làm ca nào?');
$expect($shiftAnswer !== null && strpos($shiftAnswer['reply'], '09:00–17:00') !== false, 'Shift answer did not use shift data.');

$attendanceAnswer = $service->answer(
    5,
    12,
    $selfScope,
    ['attendance.self.view'],
    'Tôi đã chấm công hôm nay chưa?'
);
$expect(
    $attendanceAnswer !== null
        && strpos($attendanceAnswer['reply'], 'Chưa ghi nhận check-in') !== false
        && strpos($attendanceAnswer['reply'], 'Vắng mặt') === false,
    'Missing check-in was incorrectly treated as absence.'
);

$dateAnswer = $service->answer(
    5,
    12,
    $selfScope,
    ['attendance.self.view'],
    'Tôi đã chấm công ngày 2026-06-02 chưa?'
);
$expect(
    $dateAnswer !== null && strpos($dateAnswer['reply'], '02/06/2026') !== false,
    'Specific-date attendance query did not use the requested day.'
);

$invalidDateAnswer = $service->answer(
    5,
    12,
    $selfScope,
    ['attendance.self.view'],
    'Tôi đã chấm công ngày 2026-02-31 chưa?'
);
$expect(
    $invalidDateAnswer !== null && strpos($invalidDateAnswer['reply'], 'không hợp lệ') !== false,
    'Invalid attendance date was not rejected.'
);

$rangeAnswer = $service->answer(
    5,
    12,
    $selfScope,
    ['attendance.self.view'],
    'Lịch sử chấm công từ 01/06/2026 đến 15/06/2026'
);
$expect(
    $rangeAnswer !== null && strpos($rangeAnswer['reply'], '09:05') !== false,
    'Attendance date-range query did not return records.'
);

$deniedAnswer = $service->answer(
    5,
    12,
    $selfScope,
    ['attendance.self.view'],
    'Tôi đã chấm công hôm nay chưa?'
);
$expect($deniedAnswer !== null && empty($deniedAnswer['forbidden']), 'Existing self attendance read permission should be allowed.');

$noPermissionService = new AiChatService($workforce, new AiChatTestPermissionModel([]));
$noPermissionAnswer = $noPermissionService->answer(
    5,
    12,
    $selfScope,
    ['attendance.self.view'],
    'Tôi đã chấm công hôm nay chưa?'
);
$expect(!empty($noPermissionAnswer['forbidden']), 'AI permission denial was not enforced.');

echo "AI chat intent, data response and permission tests passed.\n";
