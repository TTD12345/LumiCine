<?php

class UserModel
{
    public function isUserActive(int $userId): bool
    {
        return true;
    }

    public function setEmployeeAccountRole(int $accountId, string $role, int $currentUserId): void
    {
        $GLOBALS['rbacAccountRoleChange'] = [$accountId, $role, $currentUserId];
    }
}

class AuthorizationModel
{
    private const ROLE_PERMISSIONS = [
        'hr' => [
            'employees.view', 'employees.manage', 'contracts.view', 'leave.view', 'leave.receive',
            'accounts.manage', 'accounts.propose',
            'employees.sensitive.view',
            'overtime.view', 'overtime.receive',
            'attendance.self', 'attendance.self.view', 'timesheet.self.view',
            'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
            'profile.self.view',
        ],
        'accountant' => [
            'employees.view',
            'salary.view', 'salary.manage', 'salary.export',
            'reports.view', 'reports.payroll.view',
        ],
        'department_head' => [
            'employees.view', 'employees.manage', 'leave.view', 'leave.confirm',
            'overtime.view', 'overtime.confirm',
            'recruitment.view', 'recruitment.propose',
            'attendance.self', 'attendance.self.view', 'timesheet.self.view',
            'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
            'profile.self.view',
        ],
        'deputy_director' => [
            'employees.view', 'employees.manage', 'departments.view',
            'shifts.view', 'shift.assign', 'attendance.view',
            'reports.view', 'recruitment.view', 'recruitment.review',
        ],
        'director' => [
            'recruitment.view', 'recruitment.approve', 'accounts.manage', 'accounts.approve',
            'permissions.manage',
        ],
        'chairman' => ['employees.view', 'employees.manage', 'recruitment.view'],
        'employee' => ['salary.self.view'],
    ];

    public function hasPermission(int $userId, string $permissionCode): bool
    {
        $overrides = $GLOBALS['rbacTestOverrides'][$userId] ?? [];
        $effects = $overrides[$permissionCode] ?? [];
        if (is_array($effects) && in_array('deny', $effects, true)) {
            return false;
        }
        if ($effects === 'deny') {
            return false;
        }
        if ($effects === 'grant' || (is_array($effects) && in_array('grant', $effects, true))) {
            return true;
        }

        $role = $GLOBALS['rbacTestUsers'][$userId]['role'] ?? '';
        return in_array($permissionCode, self::ROLE_PERMISSIONS[$role] ?? [], true);
    }

    public function scopeForUser(int $userId, string $role, ?int $employeeId): array
    {
        return [
            'company' => in_array($role, ['hr', 'accountant', 'director', 'chairman'], true),
            'view_only' => in_array($role, ['accountant', 'chairman'], true),
            'department_ids' => in_array($role, ['department_head', 'deputy_director'], true) ? [5] : [],
            'employee_ids' => [],
            'self_employee_id' => $employeeId,
        ];
    }

    public function allowsEmployee(
        int $userId,
        string $role,
        ?int $linkedEmployeeId,
        string $permissionCode,
        string $action,
        int $targetEmployeeId
    ): bool {
        if (!$this->hasPermission($userId, $permissionCode)) {
            return false;
        }
        if ($role === 'chairman') {
            return in_array($permissionCode, ['employees.view', 'employees.manage'], true);
        }
        if (in_array($role, ['hr', 'accountant'], true)) {
            return true;
        }

        return in_array($role, ['department_head', 'deputy_director'], true)
            && in_array($targetEmployeeId, [42, 50], true);
    }

    public function salaryEmployeeId(int $salaryId): ?int
    {
        return [501 => 42, 502 => 50, 503 => 99][$salaryId] ?? null;
    }

    public function leaveEmployeeId(int $requestId): ?int
    {
        return [700 => 50, 701 => 99, 702 => 50][$requestId] ?? null;
    }

    public function overtimeEmployeeId(int $requestId): ?int
    {
        return [800 => 50, 801 => 99, 802 => 50][$requestId] ?? null;
    }

    public function allowsDepartment(
        int $userId,
        string $role,
        ?int $linkedEmployeeId,
        string $permissionCode,
        string $action,
        int $departmentId
    ): bool {
        return $this->hasPermission($userId, $permissionCode)
            && (
                in_array($role, ['hr', 'accountant', 'director'], true)
                || ($role === 'chairman' && $permissionCode === 'employees.manage')
                || (in_array($role, ['department_head', 'deputy_director'], true) && $departmentId === 5)
            );
    }
}

class WorkforceModel
{
    private const EMPLOYEES = [
        ['id' => 42, 'department_id' => 5],
        ['id' => 50, 'department_id' => 5],
        ['id' => 99, 'department_id' => 8],
    ];

    public function findEmployeeIdByUserEmployeeId(?int $userEmployeeId): ?int
    {
        return [9 => 42, 10 => 50, 11 => 50][$userEmployeeId] ?? null;
    }

    public function findEmployeeIdByCode(?string $employeeCode): ?int
    {
        return null;
    }

    public function leaveRequests(?int $employeeId = null, ?array $departmentIds = null, ?array $scopeEmployeeIds = null): array
    {
        $requests = [
            ['id' => 700, 'employee_id' => 50, 'employee_name' => 'Own employee', 'status' => 'pending'],
            ['id' => 999, 'employee_id' => 99, 'employee_name' => 'Out of scope', 'status' => 'pending'],
        ];
        return $employeeId === null
            ? $requests
            : array_values(array_filter($requests, static fn (array $request): bool => $request['employee_id'] === $employeeId));
    }

    public function leaveTypes(): array
    {
        return ['PHEP_NAM' => 'Annual leave'];
    }

    public function overtimeRequests(?int $employeeId = null, ?array $departmentIds = null, ?array $scopeEmployeeIds = null): array
    {
        $requests = [
            ['id' => 800, 'employee_id' => 50, 'employee_name' => 'Own employee', 'status' => 'pending'],
            ['id' => 999, 'employee_id' => 99, 'employee_name' => 'Out of scope', 'status' => 'pending'],
        ];
        return $employeeId === null
            ? $requests
            : array_values(array_filter($requests, static fn (array $request): bool => $request['employee_id'] === $employeeId));
    }

    public function leaveWorkflowStage(int $requestId): ?string
    {
        return $GLOBALS['rbacWorkflowStage'] ?? null;
    }

    public function advanceLeaveWorkflow(
        int $requestId,
        string $action,
        int $actorUserId,
        ?int $actorEmployeeId
    ): void {
        $GLOBALS['rbacWorkflowAction'] = $action;
    }

    public function overtimeWorkflowStage(int $requestId): ?string
    {
        return $GLOBALS['rbacWorkflowStage'] ?? null;
    }

    public function advanceOvertimeWorkflow(
        int $requestId,
        string $action,
        int $actorUserId,
        ?int $actorEmployeeId
    ): void {
        $GLOBALS['rbacWorkflowAction'] = $action;
    }

    public function listEmployees(?array $departmentIds = null, ?array $employeeIds = null): array
    {
        return $this->filterEmployees($departmentIds, $employeeIds);
    }

    public function listManagedEmployees(?array $departmentIds = null, ?array $employeeIds = null): array
    {
        return $this->filterEmployees($departmentIds, $employeeIds);
    }

    public function employeeProfile(int $employeeId): array
    {
        return [
            'employee_code' => 'E' . $employeeId,
            'name' => 'Employee ' . $employeeId,
            'national_id_number' => 'TEST-ID-' . $employeeId,
        ];
    }

    public function employeeProfileDetails(
        int $employeeId,
        ?int $month = null,
        ?int $year = null
    ): array
    {
        return [
            'profile' => $this->employeeProfile($employeeId),
            'attendance' => [],
            'leave' => [],
            'overtime' => [],
        ];
    }

    public function employeePosition(int $employeeId): ?string
    {
        return 'Current position';
    }

    public function saveEmployee(array $data): int
    {
        if (($data['position'] ?? null) !== 'Cashier') {
            throw new RuntimeException('Employee position was not passed to saveEmployee.');
        }

        return 123;
    }

    public function saveEmployeeAccountProfile(int $employeeId, array $data): void
    {
        $GLOBALS['rbacSensitiveProfileSaved'] = $employeeId;
    }

    private function filterEmployees(?array $departmentIds, ?array $employeeIds): array
    {
        if ($departmentIds === null && $employeeIds === null) {
            return self::EMPLOYEES;
        }

        return array_values(array_filter(
            self::EMPLOYEES,
            static fn (array $employee): bool =>
                in_array($employee['department_id'], $departmentIds ?? [], true)
                || in_array($employee['id'], $employeeIds ?? [], true)
        ));
    }
}

class HrmModulesModel
{
    private const SALARIES = [
        [
            'employee_id' => 42,
            'department_id' => 5,
            'employee_code' => 'E042',
            'full_name' => 'Employee 42',
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'base_salary' => 1000,
            'gross_salary' => 1100,
            'net_salary' => 1100,
            'status' => 'locked',
        ],
        [
            'employee_id' => 50,
            'department_id' => 5,
            'employee_code' => 'E050',
            'full_name' => 'Employee 50',
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'base_salary' => 1200,
            'gross_salary' => 1300,
            'net_salary' => 1300,
            'status' => 'locked',
        ],
        [
            'employee_id' => 99,
            'department_id' => 8,
            'employee_code' => 'E099',
            'full_name' => 'Out of scope',
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'base_salary' => 9000,
            'gross_salary' => 9000,
            'net_salary' => 9000,
            'status' => 'locked',
        ],
    ];

    public function contracts(
        int $employeeId,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null
    ): array {
        return $employeeId > 0 ? [['employee_id' => $employeeId]] : [];
    }

    public function recruitmentExists(int $recruitmentId): bool
    {
        return in_array($recruitmentId, [1, 2], true);
    }

    public function recruitmentDepartmentId(int $recruitmentId): ?int
    {
        return [1 => 5, 2 => 8][$recruitmentId] ?? null;
    }

    public function recruitmentStatus(int $recruitmentId): ?string
    {
        return $GLOBALS['rbacRecruitmentStatus'] ?? null;
    }

    public function transitionRecruitment(int $recruitmentId, string $decision, int $actorUserId): string
    {
        return $decision === 'review' ? 'reviewed' : ($decision === 'approve' ? 'open' : 'rejected');
    }

    public function proposeRecruitment(array $data, int $actorUserId): int
    {
        return 700;
    }

    public function candidates(int $recruitmentId): array
    {
        return [['id' => $recruitmentId * 100, 'recruitment_id' => $recruitmentId]];
    }

    public function salaryPeriods(
        int $employeeId,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null,
        bool $lockedOnly = false
    ): array {
        return array_values(array_filter(
            self::SALARIES,
            static function (array $salary) use (
                $employeeId,
                $departmentIds,
                $scopeEmployeeIds,
                $lockedOnly
            ): bool {
                if ($employeeId > 0 && $salary['employee_id'] !== $employeeId) {
                    return false;
                }
                if ($lockedOnly && !in_array($salary['status'], ['locked', 'paid'], true)) {
                    return false;
                }
                if ($departmentIds === null && $scopeEmployeeIds === null) {
                    return true;
                }

                return in_array($salary['department_id'], $departmentIds ?? [], true)
                    || in_array($salary['employee_id'], $scopeEmployeeIds ?? [], true);
            }
        ));
    }

    public function lockSalary(
        int $salaryId,
        int $approvedBy,
        ?int $approverEmployeeId
    ): void {
        $salaryEmployeeId = [501 => 42, 502 => 50, 503 => 99][$salaryId] ?? null;
        if ($salaryEmployeeId === null) {
            throw new InvalidArgumentException('Không tìm thấy phiếu lương.');
        }
        if ($approverEmployeeId !== null && $salaryEmployeeId === $approverEmployeeId) {
            throw new DomainException('Bạn không thể duyệt hoặc khóa phiếu lương của chính mình.');
        }
    }

    public function payrollReport(
        string $fromDate,
        string $toDate,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null
    ): array {
        $rows = $this->salaryPeriods(0, $departmentIds, $scopeEmployeeIds, true);
        $employeeIds = array_unique(array_column($rows, 'employee_id'));

        return [
            'salary_records' => count($rows),
            'employees' => count($employeeIds),
            'gross_salary' => array_sum(array_column($rows, 'gross_salary')),
            'net_salary' => array_sum(array_column($rows, 'net_salary')),
        ];
    }
}

class AccountProposalModel
{
    public function isDirector(int $userId): bool
    {
        return ($GLOBALS['rbacTestUsers'][$userId]['role'] ?? '') === 'director';
    }

    public function requireHr(int $userId): void
    {
        if (($GLOBALS['rbacTestUsers'][$userId]['role'] ?? '') !== 'hr') {
            throw new DomainException('HR only.');
        }
    }

    public function requireDirector(int $userId): void
    {
        if (!$this->isDirector($userId)) {
            throw new DomainException('Director only.');
        }
    }

    public function listForUser(int $userId, bool $isDirector): array
    {
        return [];
    }

    public function saveProposal(array $payload, int $userId, bool $submit): array
    {
        return ['id' => 501, 'status' => $submit ? 'pending' : 'draft'];
    }

    public function cancelProposal(int $proposalId, int $userId): void
    {
    }

    public function reviewProposal(
        int $proposalId,
        int $directorId,
        bool $approve,
        ?string $decisionNote
    ): ?string {
        if (($GLOBALS['rbacProposalCreators'][$proposalId] ?? null) === $directorId) {
            throw new DomainException('Cannot approve own proposal.');
        }

        return $approve ? 'index.php?action=activate-account#token=' . str_repeat('a', 64) : null;
    }

    public function reissueActivationLink(int $accountId, int $directorId): string
    {
        return 'index.php?action=activate-account#token=' . str_repeat('b', 64);
    }
}

require_once __DIR__ . '/../controllers/ApiController.php';

if (PHP_SAPI === 'cli-server' || ($argv[1] ?? '') === 'child') {
    $scenario = PHP_SAPI === 'cli-server'
        ? ($_GET['scenario'] ?? '')
        : ($argv[2] ?? '');
    $users = [
        'hr-allowed' => ['id' => 1, 'role' => 'hr'],
        'hr-add-employee-position' => ['id' => 1, 'role' => 'hr'],
        'hr-edit-employee-position-denied' => ['id' => 1, 'role' => 'hr'],
        'accountant-employees-view' => ['id' => 29, 'role' => 'accountant'],
        'accountant-employees-edit-denied' => ['id' => 31, 'role' => 'accountant'],
        'chairman-add-employee-no-department' => ['id' => 83, 'role' => 'chairman'],
        'chairman-add-employee-to-department' => ['id' => 84, 'role' => 'chairman'],
        'employee-denied' => ['id' => 2, 'role' => 'employee', 'employee_id' => 9],
        'hr-user-deny' => ['id' => 3, 'role' => 'hr'],
        'employee-grant' => ['id' => 4, 'role' => 'employee', 'employee_id' => 9],
        'employee-grant-deny' => ['id' => 5, 'role' => 'employee', 'employee_id' => 9],
        'department-head-scoped' => ['id' => 10, 'role' => 'department_head', 'employee_id' => 10],
        'department-head-profile-in-scope' => ['id' => 10, 'role' => 'department_head', 'employee_id' => 10],
        'department-head-profile-other-in-scope' => ['id' => 10, 'role' => 'department_head', 'employee_id' => 10],
        'department-head-profile-out-of-scope' => ['id' => 10, 'role' => 'department_head', 'employee_id' => 10],
        'hr-profile-sensitive' => ['id' => 1, 'role' => 'hr'],
        'hr-sensitive-profile-write' => ['id' => 1, 'role' => 'hr'],
        'department-head-sensitive-profile-write-denied' => ['id' => 10, 'role' => 'department_head', 'employee_id' => 10],
        'department-head-own-leave' => ['id' => 77, 'role' => 'department_head', 'employee_id' => 10],
        'department-head-own-leave-denied' => ['id' => 79, 'role' => 'department_head', 'employee_id' => 10],
        'department-head-own-overtime' => ['id' => 78, 'role' => 'department_head', 'employee_id' => 10],
        'deputy-director-scoped' => ['id' => 76, 'role' => 'deputy_director', 'employee_id' => 11],
        'contracts-in-scope' => ['id' => 10, 'role' => 'department_head', 'employee_id' => 10],
        'contracts-out-of-scope' => ['id' => 10, 'role' => 'department_head', 'employee_id' => 10],
        'salary-accountant' => ['id' => 20, 'role' => 'accountant'],
        'salary-denied' => ['id' => 21, 'role' => 'accountant'],
        'salary-self' => ['id' => 9, 'role' => 'employee', 'employee_id' => 9],
        'salary-scope-denied' => ['id' => 10, 'role' => 'department_head', 'employee_id' => 10],
        'salary-lock-self' => ['id' => 40, 'role' => 'employee', 'employee_id' => 9],
        'salary-lock-other' => ['id' => 41, 'role' => 'accountant'],
        'salary-lock-unauthorized' => ['id' => 42, 'role' => 'employee', 'employee_id' => 9],
        'salary-lock-out-of-scope' => ['id' => 43, 'role' => 'department_head', 'employee_id' => 10],
        'salary-export-scoped' => ['id' => 11, 'role' => 'department_head', 'employee_id' => 11],
        'payroll-report-accountant' => ['id' => 22, 'role' => 'accountant'],
        'payroll-report-view-only' => ['id' => 23, 'role' => 'hr'],
        'payroll-report-scoped' => ['id' => 24, 'role' => 'department_head', 'employee_id' => 10],
        'recruitment-get-denied' => ['id' => 25, 'role' => 'employee', 'employee_id' => 9],
        'candidate-get-denied' => ['id' => 26, 'role' => 'employee', 'employee_id' => 9],
        'leave-hr-receive' => ['id' => 60, 'role' => 'hr'],
        'leave-hr-approve-denied' => ['id' => 61, 'role' => 'hr'],
        'leave-head-confirm' => ['id' => 62, 'role' => 'department_head', 'employee_id' => 9],
        'leave-head-out-of-scope' => ['id' => 63, 'role' => 'department_head', 'employee_id' => 9],
        'leave-head-self' => ['id' => 64, 'role' => 'department_head', 'employee_id' => 10],
        'leave-hr-denied' => ['id' => 65, 'role' => 'hr'],
        'overtime-hr-receive' => ['id' => 66, 'role' => 'hr'],
        'overtime-head-confirm' => ['id' => 67, 'role' => 'department_head', 'employee_id' => 9],
        'overtime-head-self' => ['id' => 68, 'role' => 'department_head', 'employee_id' => 10],
        'recruitment-deputy-review' => ['id' => 70, 'role' => 'deputy_director'],
        'recruitment-deputy-out-of-scope' => ['id' => 71, 'role' => 'deputy_director'],
        'recruitment-director-approve' => ['id' => 72, 'role' => 'director'],
        'director-assign-employee-role' => ['id' => 80, 'role' => 'director'],
        'hr-assign-employee-role-denied' => ['id' => 81, 'role' => 'hr'],
        'hr-direct-user-mapping-denied' => ['id' => 96, 'role' => 'hr'],
        'hr-account-proposal-submit' => ['id' => 90, 'role' => 'hr'],
        'hr-account-approve-denied' => ['id' => 91, 'role' => 'hr'],
        'employee-account-approve-denied' => ['id' => 92, 'role' => 'employee'],
        'director-account-proposal-approve' => ['id' => 93, 'role' => 'director'],
        'director-account-proposal-reject' => ['id' => 94, 'role' => 'director'],
        'director-account-self-approve' => ['id' => 95, 'role' => 'director'],
        'recruitment-chairman-approve-denied' => ['id' => 73, 'role' => 'chairman'],
        'recruitment-head-propose' => ['id' => 74, 'role' => 'department_head', 'employee_id' => 9],
        'recruitment-head-propose-out-of-scope' => ['id' => 75, 'role' => 'department_head', 'employee_id' => 9],
        'recruitment-post-denied' => ['id' => 27, 'role' => 'employee', 'employee_id' => 9],
        'recruitment-put-denied' => ['id' => 27, 'role' => 'employee', 'employee_id' => 9],
        'recruitment-delete-denied' => ['id' => 27, 'role' => 'employee', 'employee_id' => 9],
        'candidate-post-denied' => ['id' => 28, 'role' => 'employee', 'employee_id' => 9],
        'candidate-put-denied' => ['id' => 28, 'role' => 'employee', 'employee_id' => 9],
        'candidate-delete-denied' => ['id' => 28, 'role' => 'employee', 'employee_id' => 9],
        'candidate-in-scope' => ['id' => 30, 'role' => 'department_head', 'employee_id' => 10],
        'candidate-out-of-scope' => ['id' => 30, 'role' => 'department_head', 'employee_id' => 10],
    ];
    if (!isset($users[$scenario])) {
        throw new RuntimeException('Unknown RBAC test scenario.');
    }

    $GLOBALS['rbacTestUsers'] = [$users[$scenario]['id'] => $users[$scenario]];
    $GLOBALS['rbacTestOverrides'] = [
        3 => ['employees.view' => 'deny'],
        4 => ['employees.view' => 'grant'],
        5 => ['employees.view' => ['grant', 'deny']],
        10 => ['contracts.view' => 'grant', 'salary.view' => 'grant'],
        11 => ['salary.view' => 'grant', 'salary.export' => 'grant'],
        41 => ['salary.lock' => 'grant'],
        23 => ['reports.view' => 'grant'],
        24 => ['reports.view' => 'grant', 'reports.payroll.view' => 'grant'],
        30 => ['recruitment.view' => 'grant'],
        40 => ['salary.lock' => 'grant'],
        43 => ['salary.lock' => 'grant'],
        65 => ['leave.receive' => 'deny'],
        79 => ['leave.self.view' => 'deny'],
    ];
    if ($scenario === 'salary-denied') {
        $GLOBALS['rbacTestOverrides'][21] = ['salary.view' => 'deny'];
    }

    $queries = [
        'hr-allowed' => ['resource' => 'employees'],
        'hr-add-employee-position' => ['resource' => 'employees'],
        'hr-edit-employee-position-denied' => ['resource' => 'employees'],
        'accountant-employees-view' => ['resource' => 'employees'],
        'accountant-employees-edit-denied' => ['resource' => 'employees'],
        'chairman-add-employee-no-department' => ['resource' => 'employees'],
        'chairman-add-employee-to-department' => ['resource' => 'employees'],
        'employee-denied' => ['resource' => 'employees'],
        'hr-user-deny' => ['resource' => 'employees'],
        'employee-grant' => ['resource' => 'employees'],
        'employee-grant-deny' => ['resource' => 'employees'],
        'department-head-scoped' => ['resource' => 'employees'],
        'department-head-profile-in-scope' => ['resource' => 'employees', 'profileId' => 50],
        'department-head-profile-other-in-scope' => ['resource' => 'employees', 'profileId' => 42],
        'department-head-profile-out-of-scope' => ['resource' => 'employees', 'profileId' => 99],
        'hr-profile-sensitive' => ['resource' => 'employees', 'profileId' => 99],
        'hr-sensitive-profile-write' => ['resource' => 'employees'],
        'department-head-sensitive-profile-write-denied' => ['resource' => 'employees'],
        'department-head-own-leave' => ['resource' => 'leave', 'view' => 'self'],
        'department-head-own-leave-denied' => ['resource' => 'leave', 'view' => 'self'],
        'department-head-own-overtime' => ['resource' => 'overtime', 'view' => 'self'],
        'deputy-director-scoped' => ['resource' => 'employees'],
        'contracts-in-scope' => ['resource' => 'contracts', 'employeeId' => 50],
        'contracts-out-of-scope' => ['resource' => 'contracts', 'employeeId' => 99],
        'salary-accountant' => ['resource' => 'salary'],
        'salary-denied' => ['resource' => 'salary'],
        'salary-self' => ['resource' => 'salary'],
        'salary-scope-denied' => ['resource' => 'salary', 'employeeId' => 99],
        'salary-lock-self' => ['resource' => 'salary'],
        'salary-lock-other' => ['resource' => 'salary'],
        'salary-lock-unauthorized' => ['resource' => 'salary'],
        'salary-lock-out-of-scope' => ['resource' => 'salary'],
        'salary-export-scoped' => ['resource' => 'salary-export'],
        'payroll-report-accountant' => ['resource' => 'payroll-report'],
        'payroll-report-view-only' => ['resource' => 'payroll-report'],
        'payroll-report-scoped' => ['resource' => 'payroll-report'],
        'recruitment-get-denied' => ['resource' => 'recruitment'],
        'candidate-get-denied' => ['resource' => 'candidates', 'recruitmentId' => 1],
        'leave-hr-receive' => ['resource' => 'leave'],
        'leave-hr-approve-denied' => ['resource' => 'leave'],
        'leave-head-confirm' => ['resource' => 'leave'],
        'leave-head-out-of-scope' => ['resource' => 'leave'],
        'leave-head-self' => ['resource' => 'leave'],
        'leave-hr-denied' => ['resource' => 'leave'],
        'overtime-hr-receive' => ['resource' => 'overtime'],
        'overtime-head-confirm' => ['resource' => 'overtime'],
        'overtime-head-self' => ['resource' => 'overtime'],
        'recruitment-deputy-review' => ['resource' => 'recruitment'],
        'recruitment-deputy-out-of-scope' => ['resource' => 'recruitment'],
        'recruitment-director-approve' => ['resource' => 'recruitment'],
        'director-assign-employee-role' => ['resource' => 'employee-accounts'],
        'hr-assign-employee-role-denied' => ['resource' => 'employee-accounts'],
        'hr-direct-user-mapping-denied' => ['resource' => 'user-mappings'],
        'hr-account-proposal-submit' => ['resource' => 'employee-account-proposals'],
        'hr-account-approve-denied' => ['resource' => 'employee-account-proposals'],
        'employee-account-approve-denied' => ['resource' => 'employee-account-proposals'],
        'director-account-proposal-approve' => ['resource' => 'employee-account-proposals'],
        'director-account-proposal-reject' => ['resource' => 'employee-account-proposals'],
        'director-account-self-approve' => ['resource' => 'employee-account-proposals'],
        'recruitment-chairman-approve-denied' => ['resource' => 'recruitment'],
        'recruitment-head-propose' => ['resource' => 'recruitment'],
        'recruitment-head-propose-out-of-scope' => ['resource' => 'recruitment'],
        'recruitment-post-denied' => ['resource' => 'recruitment'],
        'recruitment-put-denied' => ['resource' => 'recruitment'],
        'recruitment-delete-denied' => ['resource' => 'recruitment'],
        'candidate-post-denied' => ['resource' => 'candidates'],
        'candidate-put-denied' => ['resource' => 'candidates'],
        'candidate-delete-denied' => ['resource' => 'candidates'],
        'candidate-in-scope' => ['resource' => 'candidates', 'recruitmentId' => 1],
        'candidate-out-of-scope' => ['resource' => 'candidates', 'recruitmentId' => 2],
    ];
    $_SESSION['user'] = $users[$scenario];
    $_GET = $queries[$scenario];
    $_SESSION['csrf_token'] = 'test-token';
    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'test-token';
    $GLOBALS['rbacProposalCreators'] = [595 => 95];
    $GLOBALS['rbacWorkflowStage'] = [
        'leave-hr-receive' => 'hr_intake',
        'leave-hr-approve-denied' => 'hr_intake',
        'leave-head-confirm' => 'department_confirmation',
        'leave-head-out-of-scope' => 'department_confirmation',
        'leave-head-self' => 'department_confirmation',
        'leave-hr-denied' => 'hr_intake',
        'overtime-hr-receive' => 'hr_intake',
        'overtime-head-confirm' => 'department_confirmation',
        'overtime-head-self' => 'department_confirmation',
    ][$scenario] ?? null;
    $GLOBALS['rbacRecruitmentStatus'] = [
        'recruitment-deputy-review' => 'proposed',
        'recruitment-deputy-out-of-scope' => 'proposed',
        'recruitment-director-approve' => 'reviewed',
        'recruitment-chairman-approve-denied' => 'reviewed',
    ][$scenario] ?? null;
    $_SERVER['REQUEST_METHOD'] = [
        'hr-add-employee-position' => 'POST',
        'hr-edit-employee-position-denied' => 'POST',
        'accountant-employees-edit-denied' => 'POST',
        'chairman-add-employee-no-department' => 'POST',
        'chairman-add-employee-to-department' => 'POST',
        'hr-sensitive-profile-write' => 'POST',
        'department-head-sensitive-profile-write-denied' => 'POST',
        'recruitment-post-denied' => 'POST',
        'recruitment-put-denied' => 'PUT',
        'recruitment-delete-denied' => 'DELETE',
        'candidate-post-denied' => 'POST',
        'candidate-put-denied' => 'PUT',
        'candidate-delete-denied' => 'DELETE',
        'salary-lock-self' => 'POST',
        'salary-lock-other' => 'POST',
        'salary-lock-unauthorized' => 'POST',
        'salary-lock-out-of-scope' => 'POST',
        'leave-hr-receive' => 'POST',
        'leave-hr-approve-denied' => 'POST',
        'leave-head-confirm' => 'POST',
        'leave-head-out-of-scope' => 'POST',
        'leave-head-self' => 'POST',
        'leave-hr-denied' => 'POST',
        'director-assign-employee-role' => 'POST',
        'hr-assign-employee-role-denied' => 'POST',
        'hr-direct-user-mapping-denied' => 'POST',
        'hr-account-proposal-submit' => 'POST',
        'hr-account-approve-denied' => 'POST',
        'employee-account-approve-denied' => 'POST',
        'director-account-proposal-approve' => 'POST',
        'director-account-proposal-reject' => 'POST',
        'director-account-self-approve' => 'POST',
        'overtime-hr-receive' => 'POST',
        'overtime-head-confirm' => 'POST',
        'overtime-head-self' => 'POST',
        'recruitment-deputy-review' => 'POST',
        'recruitment-deputy-out-of-scope' => 'POST',
        'recruitment-director-approve' => 'POST',
        'recruitment-chairman-approve-denied' => 'POST',
        'recruitment-head-propose' => 'POST',
        'recruitment-head-propose-out-of-scope' => 'POST',
    ][$scenario] ?? 'GET';
    register_shutdown_function(static function (): void {
        echo "\n__HTTP_STATUS__" . http_response_code();
    });
    (new ApiController())->handle();
}

function runRbacApiScenario(
    string $scenario,
    int $expectedStatus,
    ?string $expectedMarker = null,
    ?string $forbiddenMarker = null
): void {
    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, __FILE__, 'child', $scenario],
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        null,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not launch RBAC API test scenario.');
    }

    $requestPayload = [
        'hr-sensitive-profile-write' => [
            'operation' => 'sensitive-profile',
            'id' => 99,
            'workEmail' => 'employee@example.test',
            'gender' => 'female',
            'permanentAddress' => 'Test address',
            'currentAddress' => 'Current test address',
            'nationalIdNumber' => 'TEST-ID-99',
            'nationalIdIssueDate' => '2020-01-01',
            'nationalIdIssuePlace' => 'Test authority',
            'emergencyPhone' => '+10000000000',
        ],
        'department-head-sensitive-profile-write-denied' => [
            'operation' => 'sensitive-profile',
            'id' => 50,
            'workEmail' => 'employee@example.test',
            'gender' => 'female',
            'permanentAddress' => 'Test address',
            'currentAddress' => 'Current test address',
            'nationalIdNumber' => 'TEST-ID-50',
            'nationalIdIssueDate' => '2020-01-01',
            'nationalIdIssuePlace' => 'Test authority',
            'emergencyPhone' => '+10000000000',
        ],
        'chairman-add-employee-no-department' => [
            'operation' => 'save',
            'code' => 'CHAIRMAN-NEW',
            'name' => 'New employee',
            'position' => 'Cashier',
            'employeeType' => 'FULLTIME',
        ],
        'chairman-add-employee-to-department' => [
            'operation' => 'save',
            'code' => 'CHAIRMAN-NEW',
            'name' => 'New employee',
            'position' => 'Cashier',
            'employeeType' => 'FULLTIME',
            'departmentId' => 5,
        ],
        'salary-lock-self' => ['operation' => 'lock', 'salaryId' => 501],
        'director-assign-employee-role' => [
            'operation' => 'role',
            'id' => 100,
            'role' => 'department_head',
        ],
        'hr-direct-user-mapping-denied' => ['userId' => 100, 'employeeCode' => 'EMP-100'],
        'hr-account-proposal-submit' => ['operation' => 'submit'],
        'hr-account-approve-denied' => ['operation' => 'approve', 'proposalId' => 501],
        'employee-account-approve-denied' => ['operation' => 'approve', 'proposalId' => 501],
        'director-account-proposal-approve' => ['operation' => 'approve', 'proposalId' => 502],
        'director-account-proposal-reject' => ['operation' => 'reject', 'proposalId' => 503],
        'director-account-self-approve' => ['operation' => 'approve', 'proposalId' => 595],
        'hr-assign-employee-role-denied' => [
            'operation' => 'role',
            'id' => 100,
            'role' => 'department_head',
        ],
        'salary-lock-other' => ['operation' => 'lock', 'salaryId' => 502],
        'salary-lock-unauthorized' => ['operation' => 'lock', 'salaryId' => 502],
        'salary-lock-out-of-scope' => ['operation' => 'lock', 'salaryId' => 503],
        'leave-hr-receive' => ['operation' => 'workflow', 'id' => 700, 'action' => 'receive'],
        'leave-hr-approve-denied' => ['operation' => 'workflow', 'id' => 700, 'action' => 'approve'],
        'leave-head-confirm' => ['operation' => 'workflow', 'id' => 700, 'action' => 'confirm'],
        'leave-head-out-of-scope' => ['operation' => 'workflow', 'id' => 701, 'action' => 'confirm'],
        'leave-head-self' => ['operation' => 'workflow', 'id' => 702, 'action' => 'confirm'],
        'leave-hr-denied' => ['operation' => 'workflow', 'id' => 700, 'action' => 'receive'],
        'overtime-hr-receive' => ['operation' => 'workflow', 'id' => 800, 'action' => 'receive'],
        'overtime-head-confirm' => ['operation' => 'workflow', 'id' => 800, 'action' => 'confirm'],
        'overtime-head-self' => ['operation' => 'workflow', 'id' => 802, 'action' => 'confirm'],
        'recruitment-deputy-review' => ['operation' => 'workflow', 'id' => 1, 'decision' => 'review'],
        'recruitment-deputy-out-of-scope' => ['operation' => 'workflow', 'id' => 2, 'decision' => 'review'],
        'recruitment-director-approve' => ['operation' => 'workflow', 'id' => 1, 'decision' => 'approve'],
        'recruitment-chairman-approve-denied' => ['operation' => 'workflow', 'id' => 1, 'decision' => 'approve'],
        'recruitment-head-propose' => [
            'operation' => 'propose',
            'departmentId' => 5,
            'positionName' => 'Cashier',
            'quantity' => 1,
            'status' => 'open',
        ],
        'recruitment-head-propose-out-of-scope' => [
            'operation' => 'propose',
            'departmentId' => 8,
            'positionName' => 'Cashier',
            'quantity' => 1,
            'status' => 'open',
        ],
    ][$scenario] ?? null;
    if ($requestPayload !== null) {
        fwrite($pipes[0], json_encode($requestPayload));
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0 || !is_string($output) || !is_string($error)) {
        throw new RuntimeException('RBAC API test scenario failed: ' . $error);
    }

    if (
        preg_match('/__HTTP_STATUS__(\d+)/', $output, $matches) !== 1
        || (int) $matches[1] !== $expectedStatus
    ) {
        throw new RuntimeException(
            sprintf('%s expected HTTP %d; got output: %s', $scenario, $expectedStatus, $output)
        );
    }
    if ($expectedMarker !== null && strpos($output, $expectedMarker) === false) {
        throw new RuntimeException(sprintf('%s did not return expected data: %s', $scenario, $output));
    }
    if ($forbiddenMarker !== null && strpos($output, $forbiddenMarker) !== false) {
        throw new RuntimeException(sprintf('%s exposed out-of-scope data: %s', $scenario, $output));
    }
}

function runApiPostScenario(
    string $scenario,
    array $payload,
    int $expectedStatus,
    ?string $expectedMarker = null
): void {
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    if ($socket === false) {
        throw new RuntimeException('Could not reserve a port for salary lock API tests: ' . $errorMessage);
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    if (!is_string($address) || preg_match('/:(\d+)$/', $address, $matches) !== 1) {
        throw new RuntimeException('Could not determine the salary lock API test port.');
    }
    $port = (int) $matches[1];

    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $port, __FILE__],
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        null,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not launch salary lock API test server.');
    }
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);
        if (is_resource($connection)) {
            fclose($connection);
            $ready = true;
            break;
        }
        usleep(100000);
    }

    if (!$ready) {
        proc_terminate($process);
        $serverError = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        throw new RuntimeException('Salary lock API test server did not start: ' . $serverError);
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nX-CSRF-Token: test-token\r\n",
            'content' => json_encode($payload),
            'ignore_errors' => true,
        ],
    ]);
    $output = file_get_contents(
        'http://127.0.0.1:' . $port . '/?scenario=' . rawurlencode($scenario),
        false,
        $context
    );
    $responseHeaders = $http_response_header ?? [];
    $status = null;
    if (isset($responseHeaders[0]) && preg_match('/\s(\d{3})\s/', $responseHeaders[0], $statusMatches) === 1) {
        $status = (int) $statusMatches[1];
    }

    proc_terminate($process);
    stream_get_contents($pipes[1]);
    $serverError = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    if (!is_string($output) || $status !== $expectedStatus) {
        throw new RuntimeException(sprintf(
            '%s expected HTTP %d; got HTTP %s, body: %s; server error: %s',
            $scenario,
            $expectedStatus,
            $status === null ? 'unknown' : (string) $status,
            is_string($output) ? $output : '',
            $serverError
        ));
    }
    if ($expectedMarker !== null && strpos($output, $expectedMarker) === false) {
        throw new RuntimeException(sprintf('%s did not return expected data: %s', $scenario, $output));
    }
}

runRbacApiScenario('hr-allowed', 200, '"id":99');
runRbacApiScenario('accountant-employees-view', 200, '"id":99');
runApiPostScenario(
    'accountant-employees-edit-denied',
    ['operation' => 'status', 'id' => 1, 'active' => true],
    403
);
runApiPostScenario(
    'chairman-add-employee-no-department',
    [
        'operation' => 'save',
        'code' => 'CHAIRMAN-NEW',
        'name' => 'New employee',
        'position' => 'Cashier',
        'employeeType' => 'FULLTIME',
    ],
    201,
    '"id":123'
);
runApiPostScenario(
    'chairman-add-employee-to-department',
    [
        'operation' => 'save',
        'code' => 'CHAIRMAN-NEW',
        'name' => 'New employee',
        'position' => 'Cashier',
        'employeeType' => 'FULLTIME',
        'departmentId' => 5,
    ],
    201,
    '"id":123'
);
runApiPostScenario(
    'hr-add-employee-position',
    [
        'operation' => 'save',
        'code' => 'NEW123',
        'name' => 'New employee',
        'position' => 'Cashier',
        'employeeType' => 'FULLTIME',
    ],
    201,
    '"id":123'
);
runApiPostScenario(
    'hr-edit-employee-position-denied',
    [
        'operation' => 'save',
        'id' => 42,
        'code' => 'EMP042',
        'name' => 'Employee 42',
        'position' => 'Cashier',
        'employeeType' => 'FULLTIME',
    ],
    403
);
runRbacApiScenario('employee-denied', 403);
runRbacApiScenario('hr-user-deny', 403);
runRbacApiScenario('employee-grant', 200, '"id":42', '"id":50');
runRbacApiScenario('employee-grant-deny', 403);
runRbacApiScenario('department-head-scoped', 200, '"id":50', '"id":99');
runRbacApiScenario('department-head-profile-in-scope', 200, '"employee_code":"E50"');
runRbacApiScenario('department-head-profile-other-in-scope', 200, '"employee_code":"E42"', '"national_id_number":"TEST-ID-42"');
runRbacApiScenario('department-head-profile-out-of-scope', 403);
runRbacApiScenario('hr-profile-sensitive', 200, '"national_id_number":"TEST-ID-99"');
runApiPostScenario('hr-sensitive-profile-write', [
    'operation' => 'sensitive-profile',
    'id' => 99,
    'workEmail' => 'employee@example.test',
    'gender' => 'female',
    'permanentAddress' => 'Test address',
    'currentAddress' => 'Current test address',
    'nationalIdNumber' => 'TEST-ID-99',
    'nationalIdIssueDate' => '2020-01-01',
    'nationalIdIssuePlace' => 'Test authority',
    'emergencyPhone' => '+10000000000',
], 200, 'success');
runApiPostScenario('department-head-sensitive-profile-write-denied', [
    'operation' => 'sensitive-profile',
    'id' => 50,
    'workEmail' => 'employee@example.test',
    'gender' => 'female',
    'permanentAddress' => 'Test address',
    'currentAddress' => 'Current test address',
    'nationalIdNumber' => 'TEST-ID-50',
    'nationalIdIssueDate' => '2020-01-01',
    'nationalIdIssuePlace' => 'Test authority',
    'emergencyPhone' => '+10000000000',
], 403);
runRbacApiScenario('department-head-own-leave', 200, '"id":700', '"id":999');
runRbacApiScenario('department-head-own-leave-denied', 403);
runRbacApiScenario('department-head-own-overtime', 200, '"id":800', '"id":999');
runRbacApiScenario('deputy-director-scoped', 200, '"id":50', '"id":99');
runRbacApiScenario('contracts-in-scope', 200, '"employee_id":50');
runRbacApiScenario('contracts-out-of-scope', 403);
runRbacApiScenario('salary-accountant', 200, '"employee_id":99');
runRbacApiScenario('salary-denied', 403);
runRbacApiScenario('salary-self', 200, '"employee_id":42', '"employee_id":50');
runRbacApiScenario('salary-scope-denied', 403);
runApiPostScenario(
    'salary-lock-self',
    ['operation' => 'lock', 'salaryId' => 501],
    403,
    'Bạn không thể duyệt hoặc khóa phiếu lương của chính mình.'
);
runApiPostScenario('salary-lock-other', ['operation' => 'lock', 'salaryId' => 502], 200, '"success":true');
runApiPostScenario('salary-lock-unauthorized', ['operation' => 'lock', 'salaryId' => 502], 403);
runApiPostScenario('salary-lock-out-of-scope', ['operation' => 'lock', 'salaryId' => 503], 403);
runRbacApiScenario('salary-export-scoped', 200, 'E050', 'E099');
runRbacApiScenario('payroll-report-accountant', 200, '"gross_salary":11400');
runRbacApiScenario('payroll-report-view-only', 403);
runRbacApiScenario('payroll-report-scoped', 200, '"gross_salary":2400', '11400');
runRbacApiScenario('recruitment-get-denied', 403);
runRbacApiScenario('candidate-get-denied', 403);
runRbacApiScenario('recruitment-post-denied', 403);
runRbacApiScenario('recruitment-put-denied', 403);
runRbacApiScenario('recruitment-delete-denied', 403);
runRbacApiScenario('candidate-post-denied', 403);
runRbacApiScenario('candidate-put-denied', 403);
runRbacApiScenario('candidate-delete-denied', 403);
runRbacApiScenario('candidate-in-scope', 403);
runRbacApiScenario('candidate-out-of-scope', 403);
runApiPostScenario(
    'director-assign-employee-role',
    ['operation' => 'role', 'id' => 100, 'role' => 'department_head'],
    403
);
runApiPostScenario(
    'hr-assign-employee-role-denied',
    ['operation' => 'role', 'id' => 100, 'role' => 'department_head'],
    403
);
runApiPostScenario(
    'hr-direct-user-mapping-denied',
    ['userId' => 100, 'employeeCode' => 'EMP-100'],
    403
);
runApiPostScenario('hr-account-proposal-submit', ['operation' => 'submit'], 201, '"status":"pending"');
runApiPostScenario('hr-account-approve-denied', ['operation' => 'approve', 'proposalId' => 501], 403);
runApiPostScenario('employee-account-approve-denied', ['operation' => 'approve', 'proposalId' => 501], 403);
runApiPostScenario(
    'director-account-proposal-approve',
    ['operation' => 'approve', 'proposalId' => 502],
    200,
    '"activationUrl"'
);
runApiPostScenario('director-account-proposal-reject', ['operation' => 'reject', 'proposalId' => 503], 200);
runApiPostScenario('director-account-self-approve', ['operation' => 'approve', 'proposalId' => 595], 403);
runApiPostScenario(
    'leave-hr-receive',
    ['operation' => 'workflow', 'id' => 700, 'action' => 'receive'],
    200,
    '"success":true'
);
runApiPostScenario(
    'leave-hr-approve-denied',
    ['operation' => 'workflow', 'id' => 700, 'action' => 'approve'],
    403
);
runApiPostScenario(
    'leave-head-confirm',
    ['operation' => 'workflow', 'id' => 700, 'action' => 'confirm'],
    200,
    '"success":true'
);
runApiPostScenario(
    'leave-head-out-of-scope',
    ['operation' => 'workflow', 'id' => 701, 'action' => 'confirm'],
    403
);
runApiPostScenario(
    'leave-head-self',
    ['operation' => 'workflow', 'id' => 702, 'action' => 'confirm'],
    403
);
runApiPostScenario(
    'leave-hr-denied',
    ['operation' => 'workflow', 'id' => 700, 'action' => 'receive'],
    403
);
runApiPostScenario(
    'overtime-hr-receive',
    ['operation' => 'workflow', 'id' => 800, 'action' => 'receive'],
    200,
    '"success":true'
);
runApiPostScenario(
    'overtime-head-confirm',
    ['operation' => 'workflow', 'id' => 800, 'action' => 'confirm'],
    200,
    '"success":true'
);
runApiPostScenario(
    'overtime-head-self',
    ['operation' => 'workflow', 'id' => 802, 'action' => 'confirm'],
    403
);
runApiPostScenario(
    'recruitment-deputy-review',
    ['operation' => 'workflow', 'id' => 1, 'decision' => 'review'],
    200,
    '"status":"reviewed"'
);
runApiPostScenario(
    'recruitment-deputy-out-of-scope',
    ['operation' => 'workflow', 'id' => 2, 'decision' => 'review'],
    403
);
runApiPostScenario(
    'recruitment-director-approve',
    ['operation' => 'workflow', 'id' => 1, 'decision' => 'approve'],
    200,
    '"status":"open"'
);
runApiPostScenario(
    'recruitment-chairman-approve-denied',
    ['operation' => 'workflow', 'id' => 1, 'decision' => 'approve'],
    403
);
runApiPostScenario(
    'recruitment-head-propose',
    ['operation' => 'propose', 'departmentId' => 5, 'positionName' => 'Cashier', 'quantity' => 1, 'status' => 'open'],
    201,
    '"status":"proposed"'
);
runApiPostScenario(
    'recruitment-head-propose-out-of-scope',
    ['operation' => 'propose', 'departmentId' => 8, 'positionName' => 'Cashier', 'quantity' => 1],
    403
);
echo "RBAC API permission and scope tests passed.\n";
