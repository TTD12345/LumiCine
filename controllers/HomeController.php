<?php

class HomeController
{
    private const PERSONAL_PORTAL_PERMISSIONS = [
        'attendance.self',
        'attendance.self.view',
        'timesheet.self.view',
        'leave.submit',
        'leave.self.view',
        'overtime.submit',
        'overtime.self.view',
        'profile.self.view',
        'profile.self.update',
    ];

    private const MANAGEMENT_LANDING_PERMISSIONS = [
        'overview' => ['dashboard.view'],
        'employees' => ['employees.view'],
        'accounts' => [
            'accounts.view', 'accounts.manage', 'accounts.propose', 'accounts.approve',
            'role_changes.propose', 'role_changes.approve', 'role_changes.approve_chairman',
        ],
        'schedule' => ['shifts.view', 'shift.assign', 'schedule.rules.manage'],
        'attendance' => ['attendance.view', 'attendance.manage'],
        'overtime' => [
            'leave.view', 'leave.receive', 'leave.confirm', 'leave.approve',
            'overtime.view', 'overtime.receive', 'overtime.confirm', 'overtime.approve',
        ],
        'recruitment' => [
            'recruitment.view', 'recruitment.manage', 'recruitment.propose',
            'recruitment.review', 'recruitment.approve',
        ],
        'reports' => ['reports.view'],
        'settings' => ['settings.manage'],
        'salary' => ['contracts.view', 'contracts.manage', 'salary.view', 'salary.manage', 'salary.lock'],
    ];

    private const ROLE_LABELS = [
        'employee' => 'Nhân viên',
        'accountant' => 'Kế toán',
        'hr' => 'HR',
        'chairman' => 'Chủ tịch',
        'deputy_chairman' => 'Phó Chủ tịch',
        'director' => 'Giám đốc',
        'deputy_director' => 'Phó Giám đốc',
        'department_head' => 'Trưởng phòng',
        'department_deputy' => 'Phó phòng',
    ];

    public function index()
    {
        $this->requireUser();
        $this->redirectForRole();
    }


    public function admin()
    {
        $currentUser = $this->requireUser();
        $authorization = new AuthorizationModel();
        $permissionCodes = $authorization->permissionCodes((int) $currentUser['id']);
        if (!in_array('dashboard.view', $permissionCodes, true)) {
            $this->showForbidden();
            return;
        }
        if (!in_array('attendance.view', $permissionCodes, true)) {
            if (in_array('reports.view', $permissionCodes, true)) {
                header('Location: index.php?action=admin-reports');
                exit;
            }
            $this->showForbidden();
            return;
        }
        $workforce = new WorkforceModel();
        $employeeId = $workforce->findEmployeeIdByUserEmployeeId(
            isset($currentUser['employee_id']) ? (int) $currentUser['employee_id'] : null
        ) ?? $workforce->findEmployeeIdByCode($currentUser['employee_code'] ?? null);

        $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT);
        $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
        $month = ($month !== false && $month >= 1 && $month <= 12) ? $month : (int) date('n');
        $year = ($year !== false && $year >= 2020 && $year <= 2100) ? $year : (int) date('Y');
        $scope = $authorization->scopeForUser(
            (int) $currentUser['id'],
            (string) $currentUser['role'],
            $employeeId
        );
        $scopeDepartmentIds = $scope['company'] ? null : $scope['department_ids'];
        $scopeEmployeeIds = $scope['company']
            ? null
            : array_values(array_unique(array_merge(
                $scope['employee_ids'],
                $employeeId === null ? [] : [$employeeId]
            )));
        $hasEmployeePortal = $employeeId !== null
            && $this->hasEmployeePortalAccess($permissionCodes);
        $hasAiChat = (new AiPermissionModel())->hasPermission((int) $currentUser['id'], 'ai.chat.use');
        $managementLandingAction = $this->managementLandingAction($permissionCodes);
        $payrollStartDay = $workforce->payrollStartDay();
        $employees = $workforce->attendanceReport(
            $month,
            $year,
            $scopeDepartmentIds,
            $scopeEmployeeIds
        );
        $roleLabel = $this->roleLabel($currentUser, $workforce, $employeeId);
        $csrfToken = $this->csrfToken();
        require_once PATH_VIEW . 'admin.php';
    }

    public function attendance()
    {
        $currentUser = $this->requireUser();
        $workforce = new WorkforceModel();
        $authorization = new AuthorizationModel();
        if (!$authorization->hasPermission((int) $currentUser['id'], 'attendance.self.view')) {
            $this->showForbidden();
            return;
        }
        $permissionCodes = $authorization->permissionCodes((int) $currentUser['id']);
        $employeeId = $workforce->findEmployeeIdByUserEmployeeId(
            isset($currentUser['employee_id']) ? (int) $currentUser['employee_id'] : null
        ) ?? $workforce->findEmployeeIdByCode($currentUser['employee_code'] ?? null);
        if ($employeeId === null) {
            $this->showEmployeeMappingRequired();
            return;
        }
        $roleLabel = $this->roleLabel($currentUser, $workforce, $employeeId);
        $hasEmployeePortal = $this->hasEmployeePortalAccess($permissionCodes);
        $hasAiChat = (new AiPermissionModel())->hasPermission((int) $currentUser['id'], 'ai.chat.use');
        $managementLandingAction = $this->managementLandingAction($permissionCodes);
        $csrfToken = $this->csrfToken();
        require_once PATH_VIEW . 'attendance.php';
    }

    public function employeeSection(string $section)
    {
        $currentUser = $this->requireUser();
        $authorization = new AuthorizationModel();
        $permissionCodes = $authorization->permissionCodes((int) $currentUser['id']);
        $workforce = new WorkforceModel();
        $employeeId = $workforce->findEmployeeIdByUserEmployeeId(
            isset($currentUser['employee_id']) ? (int) $currentUser['employee_id'] : null
        ) ?? $workforce->findEmployeeIdByCode($currentUser['employee_code'] ?? null);
        if (
            !in_array('dashboard.view', $permissionCodes, true)
            || !$this->hasEmployeePortalAccess($permissionCodes)
        ) {
            $this->showForbidden();
            return;
        }
        if ($employeeId === null) {
            $this->showEmployeeMappingRequired();
            return;
        }
        $requiredPermission = [
            'dashboard' => ['dashboard.view'],
            'timesheet' => ['timesheet.self.view'],
            'shift' => ['dashboard.view'],
            'schedule' => ['dashboard.view'],
            'overtime' => ['overtime.self.view', 'overtime.submit'],
            'leave' => ['leave.self.view', 'leave.submit'],
            'requests' => ['leave.self.view', 'overtime.self.view'],
            'notifications' => ['notifications.self'],
            'profile' => ['profile.self.view'],
        ][$section] ?? null;
        if ($requiredPermission === null) {
            http_response_code(404);
            return;
        }
        $requiredPermissions = is_array($requiredPermission)
            ? $requiredPermission
            : [$requiredPermission];
        if (
            $requiredPermissions !== []
            && array_intersect($requiredPermissions, $permissionCodes) === []
        ) {
            $this->showForbidden();
            return;
        }
        $scheduleDate = date('Y-m-d');
        if (in_array($section, ['schedule', 'shift'], true) && isset($_GET['date'])) {
            $requestedDate = $_GET['date'];
            $parsedDate = is_string($requestedDate)
                ? DateTimeImmutable::createFromFormat('!Y-m-d', $requestedDate)
                : false;
            $dateErrors = DateTimeImmutable::getLastErrors();
            if (
                !$parsedDate
                || $parsedDate->format('Y-m-d') !== $requestedDate
                || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            ) {
                http_response_code(400);
                return;
            }
            $scheduleDate = $requestedDate;
        }
        $employeeShifts = in_array($section, ['schedule', 'shift'], true)
            ? $workforce->listAssignments($scheduleDate, $employeeId, true, false, [], [$employeeId])
            : [];
        $canSubmitOvertime = $employeeId !== null
            && in_array('overtime.submit', $permissionCodes, true);
        $canSubmitLeave = $employeeId !== null
            && in_array('leave.submit', $permissionCodes, true);
        $attendanceToday = $section !== 'dashboard'
            || !in_array('attendance.self.view', $permissionCodes, true)
            ? null
            : $workforce->getAttendance($employeeId, date('Y-m-d'));
        $employeeProfile = !in_array('profile.self.view', $permissionCodes, true)
            || !in_array($section, ['dashboard', 'profile'], true)
            ? null
            : $workforce->employeeProfile($employeeId);
        $employeeMonth = (int) date('n');
        $employeeYear = (int) date('Y');
        $employeeTimesheet = $section !== 'dashboard'
            || !in_array('timesheet.self.view', $permissionCodes, true)
            ? ['records' => [], 'summary' => ['work_days' => 0, 'overtime_minutes' => 0, 'leave_days' => 0]]
            : $workforce->employeeTimesheet($employeeId, $employeeMonth, $employeeYear);
        $roleLabel = $this->roleLabel($currentUser, $workforce, $employeeId);
        $hasEmployeePortal = true;
        $managementLandingAction = $this->managementLandingAction($permissionCodes);
        $hasAiChat = (new AiPermissionModel())->hasPermission((int) $currentUser['id'], 'ai.chat.use');
        $csrfToken = $this->csrfToken();
        require_once PATH_VIEW . 'employee_section.php';
    }

    public function aiDashboard(): void
    {
        $currentUser = $this->requireUser();
        $authorization = new AuthorizationModel();
        $permissionCodes = $authorization->permissionCodes((int) $currentUser['id']);
        if (!(new AiPermissionModel())->hasPermission((int) $currentUser['id'], 'ai.chat.use')) {
            $this->showForbidden();
            return;
        }

        $workforce = new WorkforceModel();
        $employeeId = $workforce->findEmployeeIdByUserEmployeeId(
            isset($currentUser['employee_id']) ? (int) $currentUser['employee_id'] : null
        ) ?? $workforce->findEmployeeIdByCode($currentUser['employee_code'] ?? null);
        if (
            $employeeId !== null
            && in_array('dashboard.view', $permissionCodes, true)
            && $this->hasEmployeePortalAccess($permissionCodes)
        ) {
            header('Location: index.php?action=dashboard');
            exit;
        }

        $target = $this->managementLandingAction($permissionCodes);
        if ($target === null) {
            $this->showForbidden();
            return;
        }
        header('Location: index.php?action=' . rawurlencode($target));
        exit;
    }

    public function aiPermissions(): void
    {
        $currentUser = $this->requireUser();
        $authorization = new AuthorizationModel();
        $aiPermissions = new AiPermissionModel();
        $permissionCodes = $authorization->permissionCodes((int) $currentUser['id']);
        if (
            !in_array('permissions.manage', $permissionCodes, true)
            || !$aiPermissions->hasPermission((int) $currentUser['id'], 'ai.permissions.manage')
        ) {
            $this->showForbidden();
            return;
        }

        $aiPermissionCatalog = $aiPermissions->listPermissions();
        $aiUsers = $aiPermissions->listUsers();
        $roleLabel = $this->roleLabel($currentUser);
        $hasEmployeePortal = false;
        $hasAiChat = (new AiPermissionModel())->hasPermission((int) $currentUser['id'], 'ai.chat.use');
        $canShowNotifications = in_array('notifications.self', $permissionCodes, true);
        $managementLandingAction = $this->managementLandingAction($permissionCodes);
        $csrfToken = $this->csrfToken();
        require_once PATH_VIEW . 'ai_permissions.php';
    }

    public function notifications(): void
    {
        $currentUser = $this->requireUser();
        $authorization = new AuthorizationModel();
        $permissionCodes = $authorization->permissionCodes((int) $currentUser['id']);
        if (!in_array('notifications.self', $permissionCodes, true)) {
            $this->showForbidden();
            return;
        }

        $homeUrl = 'index.php?action=' . $this->notificationHomeAction($permissionCodes);
        $roleLabel = $this->roleLabel($currentUser);
        $hasAiChat = (new AiPermissionModel())->hasPermission((int) $currentUser['id'], 'ai.chat.use');
        $csrfToken = $this->csrfToken();
        require PATH_VIEW . 'notifications.php';
    }

    public function adminSection(string $section)
    {
        $currentUser = $this->requireUser();
        $authorization = new AuthorizationModel();
        $permissionCodes = $authorization->permissionCodes((int) $currentUser['id']);
        $availablePermissions = self::MANAGEMENT_LANDING_PERMISSIONS[$section] ?? null;
        if ($availablePermissions === null) {
            http_response_code(404);
            return;
        }
        $hasManagementAccess = $this->hasManagementAccess($permissionCodes);
        $managementLandingAction = $this->managementLandingAction($permissionCodes);
        $hasAiChat = (new AiPermissionModel())->hasPermission((int) $currentUser['id'], 'ai.chat.use');
        if (
            array_intersect($availablePermissions, $permissionCodes) === []
            || ($section === 'overview' && !$hasManagementAccess)
            || (
                $section === 'schedule'
                && ($_GET['mode'] ?? '') === 'auto'
                && !in_array('schedule.rules.manage', $permissionCodes, true)
            )
        ) {
            $this->showForbidden();
            return;
        }

        $workforce = new WorkforceModel();
        $employeeId = $workforce->findEmployeeIdByUserEmployeeId(
            isset($currentUser['employee_id']) ? (int) $currentUser['employee_id'] : null
        ) ?? $workforce->findEmployeeIdByCode($currentUser['employee_code'] ?? null);
        $scope = $authorization->scopeForUser(
            (int) $currentUser['id'],
            (string) $currentUser['role'],
            $employeeId
        );
        $scopeDepartmentIds = $scope['company'] ? null : $scope['department_ids'];
        $scopeEmployeeIds = $scope['company']
            ? null
            : array_values(array_unique(array_merge(
                $scope['employee_ids'],
                $employeeId === null ? [] : [$employeeId]
            )));
        $hasEmployeePortal = $employeeId !== null
            && $this->hasEmployeePortalAccess($permissionCodes);
        if ($section === 'accounts' && !$scope['company']) {
            $this->showForbidden();
            return;
        }
        $payrollStartDay = $section === 'settings' && in_array('settings.manage', $permissionCodes, true)
            ? $workforce->payrollStartDay()
            : null;
        $attendancePayrollStartDay = $section === 'attendance'
            ? $workforce->payrollStartDay()
            : null;
        $attendanceMonth = (int) date('n');
        $attendanceYear = (int) date('Y');
        if (in_array($section, ['attendance', 'overview'], true)) {
            $requestedMonth = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT);
            $requestedYear = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
            $attendanceMonth = $requestedMonth !== false && $requestedMonth >= 1 && $requestedMonth <= 12
                ? $requestedMonth
                : $attendanceMonth;
            $attendanceYear = $requestedYear !== false && $requestedYear >= 2020 && $requestedYear <= 2100
                ? $requestedYear
                : $attendanceYear;
        }
        $canLoadAttendanceSummary = $section === 'attendance'
            || ($section === 'overview' && in_array('reports.view', $permissionCodes, true));
        $employees = $canLoadAttendanceSummary
            ? $workforce->attendanceReport(
                $attendanceMonth,
                $attendanceYear,
                $scopeDepartmentIds,
                $scopeEmployeeIds
            )
            : [];
        $managedEmployees = $section === 'employees'
            ? $workforce->listManagedEmployees($scopeDepartmentIds, $scopeEmployeeIds)
            : [];
        $departments = $section === 'employees'
            && in_array('departments.view', $permissionCodes, true)
            ? $workforce->listDepartments($scopeDepartmentIds)
            : [];
        $reportDepartments = $section === 'reports'
            ? $workforce->listDepartments($scopeDepartmentIds)
            : [];
        $recruitmentDepartments = $section === 'recruitment'
            ? $workforce->listDepartments($scopeDepartmentIds)
            : [];
        $accountProposalModel = $section === 'accounts' && $scope['company']
            ? new AccountProposalModel()
            : null;
        $isAccountDirector = $accountProposalModel !== null
            && $accountProposalModel->isDirector((int) $currentUser['id']);
        $isAccountHr = $accountProposalModel !== null
            && $accountProposalModel->isHr((int) $currentUser['id']);
        $canReviewAccountChanges = $isAccountDirector
            && in_array('accounts.approve', $permissionCodes, true);
        $canProposeAccountChanges = $isAccountHr
            && in_array('accounts.propose', $permissionCodes, true);
        $roleChangeProposalModel = $section === 'accounts' && $scope['company']
            ? new RoleChangeProposalModel()
            : null;
        $isRoleDirector = $roleChangeProposalModel !== null
            && $roleChangeProposalModel->isDirector((int) $currentUser['id']);
        $isRoleChairman = $roleChangeProposalModel !== null
            && $roleChangeProposalModel->isChairman((int) $currentUser['id']);
        $isRoleHr = $roleChangeProposalModel !== null
            && $roleChangeProposalModel->isHr((int) $currentUser['id']);
        $canReviewRoleChanges = (
            $isRoleDirector
            && in_array('role_changes.approve', $permissionCodes, true)
        ) || (
            $isRoleChairman
            && in_array('role_changes.approve_chairman', $permissionCodes, true)
        );
        $canProposeRoleChanges = $isRoleHr
            && in_array('role_changes.propose', $permissionCodes, true);
        $accountModel = $section === 'accounts' && $scope['company']
            ? new UserModel()
            : null;
        $employeeAccounts = $accountModel === null
            ? []
            : $accountModel->listEmployeeAccounts();
        $accountEmployees = $accountModel === null
            ? []
            : $accountModel->listEmployeesWithoutAccounts();
        $accountRoleOptions = $accountModel === null
            ? []
            : $accountModel->listEmployeeAccountRoles();
        $accountProposals = $accountProposalModel === null
            ? []
            : $accountProposalModel->listForUser((int) $currentUser['id'], $canReviewAccountChanges);
        $roleChangeProposals = $roleChangeProposalModel === null
            ? []
            : $roleChangeProposalModel->listForUser(
                (int) $currentUser['id'],
                $canReviewRoleChanges
            );
        if (
            $section === 'accounts'
            && !$canReviewAccountChanges
            && !$canProposeAccountChanges
            && !$canReviewRoleChanges
            && !$canProposeRoleChanges
        ) {
            $this->showForbidden();
            return;
        }
        $scheduleDate = date('Y-m-d');
        $requestedScheduleMode = $_GET['mode'] ?? 'manage';
        $scheduleMode = is_string($requestedScheduleMode) && $requestedScheduleMode === 'auto'
            ? 'auto'
            : 'manage';
        $scheduleAssignments = $section === 'schedule'
            ? $workforce->listAssignments(
                $scheduleDate,
                null,
                false,
                in_array('shift.assign', $permissionCodes, true),
                $scopeDepartmentIds,
                $scopeEmployeeIds
            )
            : [];
        $scheduleEmployees = $section === 'schedule'
            ? $workforce->listEmployees($scopeDepartmentIds, $scopeEmployeeIds)
            : [];
        $scheduleFilterEmployees = $section === 'schedule'
            ? $workforce->listManagedEmployees($scopeDepartmentIds, $scopeEmployeeIds)
            : [];
        $scheduleShiftTypes = $section === 'schedule'
            ? $workforce->listShiftTypes()
            : [];
        $scheduleShiftFilters = $section === 'schedule'
            ? $workforce->listShiftTypes(in_array('shifts.manage', $permissionCodes, true))
            : [];
        $scheduleDepartments = $section === 'schedule'
            ? $workforce->listDepartments($scopeDepartmentIds)
            : [];
        $salaryEmployees = $section === 'salary'
            ? $workforce->listManagedEmployees($scopeDepartmentIds, $scopeEmployeeIds)
            : [];
        $scheduleProposalModel = $section === 'schedule'
            ? new ScheduleProposalModel()
            : null;
        $scheduleProposals = $scheduleProposalModel === null
            ? []
            : $scheduleProposalModel->listForUser(
                (int) $currentUser['id'],
                $scheduleProposalModel->isDirector((int) $currentUser['id'])
            );
        $roleLabel = $this->roleLabel($currentUser, $workforce, $employeeId);
        $csrfToken = $this->csrfToken();
        require_once PATH_VIEW . 'admin_section.php';
    }

    public function login()
    {
        $currentUser = $this->authenticatedUser();
        if ($currentUser !== null) {
            $this->redirectForRole();
        }

        $errorMessage = '';
        $loginUsername = '';
        $csrfToken = $this->csrfToken();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->validCsrfToken()) {
                http_response_code(400);
                $errorMessage = 'Phiên đăng nhập không hợp lệ. Hãy tải lại trang và thử lại.';
            } else {
                $username = $_POST['username'] ?? '';
                $password = $_POST['password'] ?? '';

                if (!is_string($username) || !is_string($password)) {
                    $errorMessage = 'Thông tin đăng nhập không hợp lệ.';
                } else {
                    $loginUsername = trim($username);

                    try {
                        $user = (new UserModel())->findByUsername($loginUsername);
                        if ($user !== null) {
                            $user['permissions'] = (new AuthorizationModel())->permissionCodes(
                                (int) $user['id']
                            );
                        }
                    } catch (PDOException | RuntimeException $exception) {
                        error_log('LumiCine login database error: ' . $exception->getMessage());
                        $user = null;
                        $errorMessage = 'Không thể truy cập dữ liệu đăng nhập. Kiểm tra cấu hình MySQL và đã chạy các migration cần thiết, gồm database/migrations/2026-12-09-enable-multiple-user-roles.sql.';
                    }

                    if ($errorMessage === '') {
                        if (
                            $user !== null
                            && isset($user['id'], $user['username'], $user['display_name'], $user['role'], $user['password_hash'], $user['is_active'], $user['must_change_password'])
                            && isset($user['roles'], $user['permissions'])
                            && is_string($user['username'])
                            && is_string($user['display_name'])
                            && is_string($user['role'])
                            && is_string($user['password_hash'])
                            && is_array($user['roles'])
                            && is_array($user['permissions'])
                            && (int) $user['is_active'] === 1
                            && array_key_exists($user['role'], self::ROLE_LABELS)
                            && password_verify($password, $user['password_hash'])
                        ) {
                            session_regenerate_id(true);
                            $_SESSION['user'] = [
                                'id' => (int) $user['id'],
                                'username' => $user['username'],
                                'display_name' => $user['display_name'],
                                'employee_code' => $user['employee_code'] === null
                                    ? null
                                    : (string) $user['employee_code'],
                                'employee_id' => $user['employee_id'] === null
                                    ? null
                                    : (int) $user['employee_id'],
                                'role' => $user['role'],
                                'roles' => array_values(array_map(
                                    static fn (array $role): string => (string) $role['code'],
                                    $user['roles']
                                )),
                                'permissions' => $user['permissions'],
                                'must_change_password' => (int) $user['must_change_password'] === 1,
                            ];
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $this->redirectForRole();
                        }

                        $errorMessage = 'Tên đăng nhập hoặc mật khẩu không đúng, hoặc tài khoản đã bị khóa.';
                    }
                }
            }

            $csrfToken = $this->csrfToken();
        }

        require_once PATH_VIEW . 'login.php';
    }

    public function forcePasswordChange()
    {
        $currentUser = $this->requireUser();
        if (empty($currentUser['must_change_password'])) {
            $this->redirectForRole();
            exit;
        }

        $csrfToken = $this->csrfToken();
        require_once PATH_VIEW . 'force_password_change.php';
    }

    public function activateAccount(): void
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        $activationError = '';
        $activationComplete = false;
        $activationToken = '';
        $csrfToken = $this->csrfToken();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!$this->validCsrfToken()) {
                http_response_code(400);
                $activationError = 'Phiên biểu mẫu không hợp lệ. Hãy tải lại trang và thử lại.';
            } else {
                $token = $_POST['token'] ?? null;
                $password = $_POST['password'] ?? null;
                $confirmation = $_POST['confirmation'] ?? null;
                if (!is_string($token) || !is_string($password) || !is_string($confirmation)) {
                    $activationError = 'Thông tin kích hoạt không hợp lệ.';
                } else {
                    $activationToken = $token;
                    try {
                        (new UserModel())->activateEmployeeAccount($token, $password, $confirmation);
                        $activationComplete = true;
                    } catch (InvalidArgumentException $exception) {
                        $activationError = $exception->getMessage();
                    } catch (Throwable $exception) {
                        error_log('LumiCine account activation failed.');
                        $activationError = 'Không thể kích hoạt tài khoản. Hãy thử lại hoặc yêu cầu Giám đốc cấp liên kết mới.';
                    }
                }
            }
        } elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            header('Allow: GET, POST');
            http_response_code(405);
        }

        require_once PATH_VIEW . 'activate_account.php';
    }

    public function logout()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Allow: POST');
            http_response_code(405);
            exit('Phương thức không được hỗ trợ.');
        }

        if (!$this->validCsrfToken()) {
            http_response_code(400);
            exit('Yêu cầu đăng xuất không hợp lệ.');
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $cookie = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $cookie['path'],
                'domain' => $cookie['domain'],
                'secure' => $cookie['secure'],
                'httponly' => $cookie['httponly'],
                'samesite' => $cookie['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();

        header('Location: index.php?action=login&logged_out=1');
        exit;
    }

    private function requireUser(): array
    {
        $user = $this->authenticatedUser();
        if ($user === null) {
            header('Location: index.php?action=login');
            exit;
        }

        $action = $_GET['action'] ?? '/';
        if (
            !empty($user['must_change_password'])
            && !in_array($action, ['change-password', 'api'], true)
        ) {
            header('Location: index.php?action=change-password');
            exit;
        }

        header('Cache-Control: no-store, private');

        return $user;
    }

    private function authenticatedUser(): ?array
    {
        $user = $_SESSION['user'] ?? null;
        if (
            !is_array($user)
            || !isset($user['id'])
            || !is_string($user['username'] ?? null)
            || !is_string($user['display_name'] ?? null)
            || !is_string($user['role'] ?? null)
            || !array_key_exists($user['role'], self::ROLE_LABELS)
        ) {
            return null;
        }

        $nameParts = preg_split('/\s+/u', trim($user['display_name']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = '';
        foreach (array_slice($nameParts, 0, 2) as $part) {
            if (preg_match('/^./u', $part, $match) === 1) {
                $initials .= $match[0];
            }
        }

        $user['initials'] = $initials !== '' ? $initials : 'LC';

        return $user;
    }

    private function roleLabel(
        array $user,
        ?WorkforceModel $workforce = null,
        ?int $employeeId = null
    ): string {
        $role = $user['role'];
        $roleLabel = self::ROLE_LABELS[$role];

        $workforce = $workforce ?? new WorkforceModel();
        if ($employeeId === null) {
            $employeeId = $workforce->findEmployeeIdByUserEmployeeId(
                isset($user['employee_id']) ? (int) $user['employee_id'] : null
            ) ?? $workforce->findEmployeeIdByCode(
                isset($user['employee_code']) && is_string($user['employee_code'])
                    ? $user['employee_code']
                    : null
            );
        }
        if ($employeeId === null) {
            return $roleLabel;
        }

        $position = trim((string) ($workforce->employeePosition($employeeId) ?? ''));

        return $position !== '' ? $position : $roleLabel;
    }

    private function csrfToken(): string
    {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    private function validCsrfToken(): bool
    {
        $provided = $_POST['csrf_token'] ?? '';
        if (!is_string($provided)) {
            return false;
        }
        $expected = (string) ($_SESSION['csrf_token'] ?? '');

        return $expected !== '' && hash_equals($expected, $provided);
    }

    private function redirectForRole(): void
    {
        $user = $_SESSION['user'] ?? null;
        $userPermissions = is_array($user) && isset($user['id'])
            ? (new AuthorizationModel())->permissionCodes((int) $user['id'])
            : [];
        if (
            in_array('dashboard.view', $userPermissions, true)
            && $this->hasEmployeePortalAccess($userPermissions)
            && $this->hasLinkedEmployeeRecord(is_array($user) ? $user : [])
        ) {
            header('Location: index.php?action=dashboard');
            exit;
        }

        $managementLandingAction = $this->managementLandingAction($userPermissions);
        if ($managementLandingAction !== null) {
            header('Location: index.php?action=' . $managementLandingAction);
            exit;
        }

        $this->showForbidden();
    }

    private function hasEmployeePortalAccess(array $permissionCodes): bool
    {
        return array_intersect(self::PERSONAL_PORTAL_PERMISSIONS, $permissionCodes) !== [];
    }

    private function notificationHomeAction(array $permissionCodes): string
    {
        if (
            in_array('dashboard.view', $permissionCodes, true)
            && $this->hasEmployeePortalAccess($permissionCodes)
        ) {
            return 'dashboard';
        }

        return $this->managementLandingAction($permissionCodes) ?? 'dashboard';
    }

    private function hasLinkedEmployeeRecord(array $user): bool
    {
        $workforce = new WorkforceModel();
        $employeeId = $workforce->findEmployeeIdByUserEmployeeId(
            isset($user['employee_id']) ? (int) $user['employee_id'] : null
        );
        if ($employeeId !== null) {
            return true;
        }

        return $workforce->findEmployeeIdByCode(
            isset($user['employee_code']) && is_string($user['employee_code'])
                ? $user['employee_code']
                : null
        ) !== null;
    }

    private function managementLandingAction(array $permissionCodes): ?string
    {
        if (!$this->hasManagementAccess($permissionCodes)) {
            return null;
        }

        foreach (self::MANAGEMENT_LANDING_PERMISSIONS as $section => $permissions) {
            if (array_intersect($permissions, $permissionCodes) !== []) {
                return 'admin-' . $section;
            }
        }

        return null;
    }

    private function hasManagementAccess(array $permissionCodes): bool
    {
        foreach (self::MANAGEMENT_LANDING_PERMISSIONS as $section => $permissions) {
            if ($section !== 'overview' && array_intersect($permissions, $permissionCodes) !== []) {
                return true;
            }
        }

        return false;
    }

    private function showForbidden(): void
    {
        http_response_code(403);
        $currentUser = $this->authenticatedUser() ?? ['display_name' => 'Tài khoản'];
        $roleLabel = isset($currentUser['role'])
            ? (self::ROLE_LABELS[$currentUser['role']] ?? 'Người dùng')
            : 'Người dùng';
        $csrfToken = $this->csrfToken();
        require_once PATH_VIEW . 'forbidden.php';
    }

    private function showEmployeeMappingRequired(): void
    {
        http_response_code(409);
        $csrfToken = $this->csrfToken();
        require_once PATH_VIEW . 'employee_unlinked.php';
    }
}