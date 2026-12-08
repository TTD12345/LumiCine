<?php

require_once __DIR__ . '/../controllers/HomeController.php';

$controller = new HomeController();
$invoke = static function (string $method, array $permissions) use ($controller) {
    $reflection = new ReflectionMethod(HomeController::class, $method);
    $reflection->setAccessible(true);

    return $reflection->invoke($controller, $permissions);
};

$employeePermissions = ['dashboard.view', 'attendance.self.view'];
if ($invoke('hasEmployeePortalAccess', $employeePermissions) !== true) {
    throw new RuntimeException('A user with personal permissions should have the employee portal.');
}
if ($invoke('managementLandingAction', $employeePermissions) !== null) {
    throw new RuntimeException('A personal-only account must not receive a management landing page.');
}

$chairmanPermissions = ['dashboard.view', 'notifications.self', 'reports.view'];
if ($invoke('hasEmployeePortalAccess', $chairmanPermissions) !== false) {
    throw new RuntimeException('Generic dashboard/notification permissions must not expose the employee portal.');
}
if ($invoke('managementLandingAction', $chairmanPermissions) !== 'admin-overview') {
    throw new RuntimeException('A manager with dashboard permission should land in its management area.');
}

$scopedManagerPermissions = ['dashboard.view', 'employees.view', 'leave.confirm', 'attendance.self.view'];
if ($invoke('managementLandingAction', $scopedManagerPermissions) !== 'admin-overview') {
    throw new RuntimeException('A scoped manager should have a distinct management landing page.');
}

$reportOnlyPermissions = ['reports.view'];
if ($invoke('managementLandingAction', $reportOnlyPermissions) !== 'admin-reports') {
    throw new RuntimeException('A user without dashboard permission should land on an allowed module.');
}
if ($invoke('notificationHomeAction', ['dashboard.view', 'attendance.self.view']) !== 'dashboard') {
    throw new RuntimeException('Notifications should return users with the employee portal to their dashboard.');
}
if ($invoke('notificationHomeAction', ['dashboard.view', 'reports.view']) !== 'admin-overview') {
    throw new RuntimeException('Notifications should return management-only users to the management overview.');
}

if (!defined('APP_BOOTSTRAPPED')) {
    define('APP_BOOTSTRAPPED', true);
}
if (!defined('PATH_VIEW')) {
    define('PATH_VIEW', __DIR__ . '/../views/');
}
$section = 'recruitment';
$permissionCodes = ['recruitment.view'];
$hasEmployeePortal = false;
$hasManagementAccess = true;
$managementLandingAction = 'admin-recruitment';
$currentUser = ['initials' => 'T', 'display_name' => 'Test'];
$roleLabel = 'Test';
$csrfToken = 'test-token';
$employees = [];
$recruitmentDepartments = [];
ob_start();
require __DIR__ . '/../views/admin_section.php';
$recruitmentPage = ob_get_clean();
if (!is_string($recruitmentPage) || strpos($recruitmentPage, 'Quản lý tuyển dụng') === false) {
    throw new RuntimeException('The recruitment management page should render with permission checks.');
}

echo "Employee portal navigation and recruitment template checks passed.\n";
