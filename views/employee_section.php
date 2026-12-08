<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

// Các dữ liệu chính vẫn do controller cung cấp; chỉ đặt mặc định cho dữ liệu tùy chọn.
$section = isset($section) && is_string($section) ? $section : 'dashboard';
$permissionCodes = isset($permissionCodes) && is_array($permissionCodes) ? $permissionCodes : [];
$currentUser = isset($currentUser) && is_array($currentUser) ? $currentUser : [];
$attendanceToday = isset($attendanceToday) && is_array($attendanceToday) ? $attendanceToday : [];
$employeeShifts = isset($employeeShifts) && is_array($employeeShifts) ? $employeeShifts : [];
$managementLandingAction = $managementLandingAction ?? null;
$csrfToken = $csrfToken ?? '';
$roleLabel = $roleLabel ?? '';
$employeeId = $employeeId ?? null;
$canSubmitOvertime = (bool) ($canSubmitOvertime ?? false);
$canSubmitLeave = (bool) ($canSubmitLeave ?? false);
$scheduleDate = $scheduleDate ?? date('Y-m-d');

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$currentUserName = $escape($currentUser['display_name'] ?? 'Nhân viên');
$currentUserInitials = $escape($currentUser['initials'] ?? 'NV');
$hasPermission = static fn (string $code): bool => in_array($code, $permissionCodes, true);

$sections = [
    'dashboard' => ['kicker' => 'TỔNG QUAN', 'title' => 'Tổng quan', 'description' => 'Thông tin ca làm, chấm công và đơn của bạn trong một nơi.'],
    'attendance' => ['kicker' => 'CHẤM CÔNG', 'title' => 'Chấm công', 'description' => 'Ghi nhận giờ vào, giờ ra và xem trạng thái chấm công.'],
    'timesheet' => ['kicker' => 'BẢNG CÔNG CÁ NHÂN', 'title' => 'Bảng công', 'description' => 'Theo dõi giờ làm, ngày công và tăng ca của riêng bạn.'],
    'shift' => ['kicker' => 'CA LÀM VIỆC', 'title' => 'Ca làm việc', 'description' => 'Danh sách ca làm việc được phân công cho nhân viên.'],
    'overtime' => ['kicker' => 'ĐĂNG KÝ LÀM THÊM', 'title' => 'Đăng ký tăng ca', 'description' => 'Tạo và theo dõi các đơn tăng ca của bạn.'],
    'leave' => ['kicker' => 'NGHỈ PHÉP', 'title' => 'Đăng ký nghỉ phép', 'description' => 'Tạo đơn xin nghỉ và theo dõi trạng thái duyệt.'],
    'requests' => ['kicker' => 'YÊU CẦU CỦA TÔI', 'title' => 'Đơn của tôi', 'description' => 'Theo dõi trạng thái xử lý các đơn bạn đã gửi.'],
    'notifications' => ['kicker' => 'CẬP NHẬT CÁ NHÂN', 'title' => 'Thông báo', 'description' => 'Nhận cập nhật khi quản lý phân ca hoặc xử lý đơn của bạn.'],
    'profile' => ['kicker' => 'HỒ SƠ CÁ NHÂN', 'title' => 'Hồ sơ cá nhân', 'description' => 'Xem hồ sơ, cập nhật thông tin liên hệ và đổi mật khẩu.'],
    'schedule' => ['kicker' => 'LỊCH CÁ NHÂN', 'title' => 'Lịch làm việc của tôi', 'description' => 'Theo dõi ca được phân công cho hồ sơ cá nhân của bạn.'],
];
$page = $sections[$section] ?? $sections['dashboard'];
$mustChangePassword = !empty($currentUser['must_change_password']);
$notificationTarget = '?action=notifications';
$isOvertime = $section === 'overtime';
$isLeave = $section === 'leave';
$isTimesheet = $section === 'timesheet';
$isRequests = $section === 'requests';
$isProfile = $section === 'profile';
$isSchedule = in_array($section, ['schedule', 'shift'], true);
$isNotifications = $section === 'notifications';
$employeeProfileDefaults = [
    'employee_code' => $currentUser['employee_code'] ?? '',
    'name' => $currentUser['display_name'] ?? 'Nhân viên',
    'department' => '',
    'position' => '',
    'birth_date' => null,
    'hire_date' => null,
    'phone' => '',
    'email' => '',
];
$employeeProfile = isset($employeeProfile) && is_array($employeeProfile)
    ? array_merge($employeeProfileDefaults, $employeeProfile)
    : $employeeProfileDefaults;
$employeeTimesheet = isset($employeeTimesheet) && is_array($employeeTimesheet) ? $employeeTimesheet : [
    'records' => [],
    'summary' => ['work_days' => 0, 'overtime_minutes' => 0, 'leave_days' => 0],
];
$employeeTimesheet['summary'] = isset($employeeTimesheet['summary']) && is_array($employeeTimesheet['summary'])
    ? array_merge(['work_days' => 0, 'overtime_minutes' => 0, 'leave_days' => 0], $employeeTimesheet['summary'])
    : ['work_days' => 0, 'overtime_minutes' => 0, 'leave_days' => 0];
$employeeMonth = $employeeMonth ?? (int) date('n');
$employeeYear = $employeeYear ?? (int) date('Y');
$formatProfileDate = static function ($value): string {
    if (!is_string($value) || trim($value) === '') {
        return 'Chưa cập nhật';
    }

    $timestamp = strtotime($value);
    return $timestamp === false ? 'Chưa cập nhật' : date('d/m/Y', $timestamp);
};
$profileBirthDate = $formatProfileDate($employeeProfile['birth_date'] ?? null);
$profileHireDate = $formatProfileDate($employeeProfile['hire_date'] ?? null);

$todayWorkMinutes = 0;
$checkInValue = $attendanceToday['check_in'] ?? '';
$checkOutValue = $attendanceToday['check_out'] ?? '';
if (is_string($checkInValue) && $checkInValue !== '') {
    $checkInTime = strtotime(date('Y-m-d') . ' ' . $checkInValue);
    if ($checkInTime !== false) {
        $endTime = is_string($checkOutValue) && $checkOutValue !== ''
            ? strtotime(date('Y-m-d') . ' ' . $checkOutValue)
            : time();

        if ($endTime !== false) {
            // Chỉ cộng sang ngày kế tiếp khi đã có giờ ra và ca đi qua nửa đêm.
            if (is_string($checkOutValue) && $checkOutValue !== '' && $endTime <= $checkInTime) {
                $endTime += 86400;
            }
            // Không tính 24 giờ nếu giờ vào được ghi ở tương lai hoặc dữ liệu không hợp lệ.
            if ($endTime >= $checkInTime) {
                $todayWorkMinutes = (int) floor(($endTime - $checkInTime) / 60);
            }
        }
    }
}
$formatHours = static function (int $minutes): string {
    $hours = intdiv($minutes, 60);
    $remainingMinutes = $minutes % 60;
    return $remainingMinutes > 0 ? $hours . ' giờ ' . $remainingMinutes . ' phút' : $hours . ' giờ';
};
$attendanceSummary = !$hasPermission('attendance.self.view')
    ? 'Chưa được cấp quyền xem chấm công'
    : (!$attendanceToday
    ? 'Chưa liên kết hồ sơ'
    : (!($attendanceToday['has_assignment'] ?? false)
        ? 'Chưa có phân ca'
        : (($attendanceToday['attendance_status'] ?? '') === 'VANG_MAT'
            ? 'Vắng mặt'
            : (($attendanceToday['check_out'] ?? '') !== ''
                ? (($attendanceToday['late_minutes'] ?? 0) > 0 ? 'Đi muộn · Đã hoàn thành' : 'Đã hoàn thành')
                : (($attendanceToday['check_in'] ?? '') !== ''
                    ? (($attendanceToday['late_minutes'] ?? 0) > 0 ? 'Đi muộn · Đang làm việc' : 'Đang làm việc')
                    : 'Chưa bắt đầu')))));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($page['title']) ?> | LumiCine</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <?php $employeeCssPath = __DIR__ . '/../assets/css/employee.css'; ?>
    <link href="assets/css/employee.css?v=<?= is_file($employeeCssPath) ? (int) filemtime($employeeCssPath) : 1 ?>" rel="stylesheet">
    <?php if ($isOvertime || $isLeave): ?><link href="assets/css/overtime.css" rel="stylesheet"><?php endif; ?>
</head>
<body>
<div class="employee-app">
    <aside class="employee-sidebar" id="employee-sidebar" aria-label="Điều hướng chính">
        <a class="employee-brand" href="?action=dashboard"><span class="brand-icon"><i class="bi bi-buildings-fill"></i></span><span class="brand-title">LumiCine</span></a>
        <p class="nav-caption">TỔNG QUAN</p>
        <nav class="employee-nav">
            <a class="employee-nav-link <?= $section === 'dashboard' ? 'active' : '' ?>" href="?action=dashboard"><i class="bi bi-grid-1x2"></i><span>Tổng quan</span></a>
            <?php if ($hasPermission('attendance.self.view')): ?><a class="employee-nav-link <?= $section === 'attendance' ? 'active' : '' ?>" href="?action=attendance"><i class="bi bi-fingerprint"></i><span>Chấm công</span></a><?php endif; ?>
            <?php if ($hasPermission('timesheet.self.view')): ?><a class="employee-nav-link <?= $isTimesheet ? 'active' : '' ?>" href="?action=timesheet"><i class="bi bi-calendar2-week"></i><span>Bảng công</span></a><?php endif; ?>
            <?php if ($hasPermission('leave.self.view') || $hasPermission('leave.submit')): ?><a class="employee-nav-link <?= $isLeave ? 'active' : '' ?>" href="?action=leave"><i class="bi bi-calendar2-minus"></i><span>Xin nghỉ phép</span></a><?php endif; ?>
            <?php if ($hasPermission('overtime.self.view') || $hasPermission('overtime.submit')): ?><a class="employee-nav-link <?= $isOvertime ? 'active' : '' ?>" href="?action=overtime"><i class="bi bi-clock-history"></i><span>Đăng ký tăng ca</span></a><?php endif; ?>
            <?php if ($hasPermission('leave.self.view') || $hasPermission('overtime.self.view')): ?><a class="employee-nav-link <?= $isRequests ? 'active' : '' ?>" href="?action=requests"><i class="bi bi-inboxes"></i><span>Đơn của tôi</span></a><?php endif; ?>
            <?php if ($hasPermission('notifications.self')): ?><a class="employee-nav-link <?= $isNotifications ? 'active' : '' ?>" href="<?= $escape($notificationTarget) ?>"><i class="bi bi-bell"></i><span>Thông báo</span></a><?php endif; ?>
            <?php if ($hasPermission('profile.self.view')): ?><a class="employee-nav-link <?= $isProfile ? 'active' : '' ?>" href="?action=profile"><i class="bi bi-person-circle"></i><span>Hồ sơ cá nhân</span></a><?php endif; ?>
            <p class="nav-caption nav-caption-spaced">LỊCH LÀM VIỆC</p>
            <?php if ($hasPermission('dashboard.view')): ?><a class="employee-nav-link <?= $isSchedule ? 'active' : '' ?>" href="?action=schedule"><i class="bi bi-calendar-week"></i><span>Lịch/ca của tôi</span></a><?php endif; ?>
        </nav>
        <div class="employee-sidebar-bottom">
            <?php if ($managementLandingAction !== null): ?>
                <a class="employee-admin-link" href="?action=<?= $escape($managementLandingAction) ?>"><i class="bi bi-shield-lock"></i> Khu vực quản lý</a>
            <?php endif; ?>
            <form class="employee-logout-form" action="index.php?action=logout" method="post"><input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>"><button class="employee-logout-button" type="submit"><i class="bi bi-box-arrow-right"></i> Đăng xuất</button></form>
        </div>
    </aside>
    <div class="sidebar-scrim" id="sidebar-scrim"></div>
    <main class="employee-main">
        <header class="employee-topbar"></header>