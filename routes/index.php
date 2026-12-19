<?php

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

$requestedAction = $_GET['action'] ?? '/';
$action = is_string($requestedAction) ? $requestedAction : '';

match ($action) {
    '/' => (new HomeController())->index(),
    'admin' => (new HomeController())->admin(),
    'attendance' => (new HomeController())->attendance(),
    'schedule' => (new HomeController())->employeeSection('schedule'),
    'dashboard' => (new HomeController())->employeeSection('dashboard'),
    'timesheet' => (new HomeController())->employeeSection('timesheet'),
    'shift' => (new HomeController())->employeeSection('schedule'),
    'overtime' => (new HomeController())->employeeSection('overtime'),
    'leave' => (new HomeController())->employeeSection('leave'),
    'requests' => (new HomeController())->employeeSection('requests'),
    'notifications' => (new HomeController())->notifications(),
    'profile' => (new HomeController())->employeeSection('profile'),
    'change-password' => (new HomeController())->forcePasswordChange(),
    'activate-account' => (new HomeController())->activateAccount(),
    'employees' => (new HomeController())->adminSection('employees'),
    'reports' => (new HomeController())->adminSection('reports'),
    'admin-summary' => (new HomeController())->admin(),
    'admin-overview' => (new HomeController())->adminSection('overview'),
    'admin-employees' => (new HomeController())->adminSection('employees'),
    'admin-schedule' => (new HomeController())->adminSection('schedule'),
    'admin-attendance' => (new HomeController())->adminSection('attendance'),
    'admin-salary' => (new HomeController())->adminSection('salary'),
    'admin-overtime' => (new HomeController())->adminSection('overtime'),
    'admin-leave' => (new HomeController())->adminSection('overtime'),
    'admin-recruitment' => (new HomeController())->adminSection('recruitment'),
    'admin-reports' => (new HomeController())->adminSection('reports'),
    'admin-settings' => (new HomeController())->adminSection('settings'),
    'admin-accounts' => (new HomeController())->adminSection('accounts'),
    'login' => (new HomeController())->login(),
    'logout' => (new HomeController())->logout(),
    'api' => (new ApiController())->handle(),
    'ai-api' => (new AiController())->handle(),
    'ai-permissions' => (new HomeController())->aiPermissions(),
    'ai-dashboard' => (new HomeController())->aiDashboard(),
    default => http_response_code(404),
};
