<?php

$baseMigration = file_get_contents(__DIR__ . '/../database/migrations/2026-12-01-enforce-rbac.sql');
$workflowMigration = file_get_contents(__DIR__ . '/../database/migrations/2026-12-02-align-rbac-workflows.sql');
$personalAreaMigration = file_get_contents(__DIR__ . '/../database/migrations/2026-12-02-separate-personal-and-management-areas.sql');
$accountantEmployeeViewMigration = file_get_contents(
    __DIR__ . '/../database/migrations/2026-12-06-grant-accountant-employee-view.sql'
);
$chairmanEmployeeManagementMigration = file_get_contents(
    __DIR__ . '/../database/migrations/2026-12-08-grant-chairman-employee-management.sql'
);
if (
    !is_string($baseMigration)
    || !is_string($workflowMigration)
    || !is_string($personalAreaMigration)
    || !is_string($accountantEmployeeViewMigration)
    || !is_string($chairmanEmployeeManagementMigration)
) {
    throw new RuntimeException('Could not read the RBAC migrations.');
}

$extractRolePermissions = static function (string $migration): array {
    preg_match_all(
        "/\\(r\\.code = '([^']+)' AND p\\.code IN \\((.*?)\\)\\)/s",
        $migration,
        $matches,
        PREG_SET_ORDER
    );
    $result = [];
    foreach ($matches as $match) {
        preg_match_all("/'([^']+)'/", $match[2], $permissionMatches);
        $result[$match[1]] = array_values(array_unique($permissionMatches[1]));
    }

    return $result;
};

$actual = $extractRolePermissions($baseMigration);
foreach ($extractRolePermissions($workflowMigration) as $role => $permissions) {
    $actual[$role] = $permissions;
}
if (
    strpos($accountantEmployeeViewMigration, "p.code = 'employees.view'") !== false
    && strpos($accountantEmployeeViewMigration, "r.code = 'accountant'") !== false
) {
    $actual['accountant'][] = 'employees.view';
}
if (
    strpos($chairmanEmployeeManagementMigration, "p.code = 'employees.manage'") !== false
    && strpos($chairmanEmployeeManagementMigration, "r.code = 'chairman'") !== false
) {
    $actual['chairman'][] = 'employees.manage';
}
$personalPermissionInsert = substr(
    $personalAreaMigration,
    strpos($personalAreaMigration, 'JOIN lumicine_permissions p ON p.code IN (')
);
$personalPermissionInsert = substr($personalPermissionInsert, 0, strpos($personalPermissionInsert, ')'));
preg_match_all("/'([^']+)'/", $personalPermissionInsert, $personalPermissionMatches);
$personalPermissions = $personalPermissionMatches[1];
foreach ($actual as $role => $permissions) {
    if ($role !== 'chairman') {
        $actual[$role] = array_values(array_unique(array_merge($permissions, $personalPermissions)));
    }
}
if (count($actual) !== 9) {
    throw new RuntimeException(sprintf('Expected nine role permission lists; found %d.', count($actual)));
}

$expected = [
    'employee' => [
        'attendance.self', 'attendance.self.view', 'timesheet.self.view',
        'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
        'profile.self.view',
        'salary.self.view',
    ],
    'accountant' => [
        'attendance.self', 'attendance.self.view', 'timesheet.self.view',
        'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
        'profile.self.view',
        'employees.view', 'attendance.view', 'timesheet.view', 'salary.view', 'salary.manage', 'salary.export',
        'reports.view', 'reports.payroll.view',
    ],
    'hr' => [
        'attendance.self', 'attendance.self.view', 'timesheet.self.view',
        'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
        'profile.self.view',
        'employees.view', 'employees.manage', 'departments.view', 'departments.manage',
        'positions.view', 'positions.manage', 'accounts.view', 'accounts.manage',
        'shifts.view', 'shifts.manage', 'shift.assign', 'attendance.view', 'attendance.manage',
        'timesheet.view', 'leave.view', 'leave.receive', 'overtime.view', 'overtime.receive',
        'contracts.view', 'contracts.manage', 'recruitment.view', 'recruitment.manage',
        'rewards.view', 'rewards.manage', 'disciplinary.view', 'disciplinary.manage',
        'reports.view', 'schedule.rules.manage',
    ],
    'chairman' => [
        'employees.view', 'employees.manage', 'departments.view', 'reports.view', 'reports.payroll.view',
        'recruitment.view', 'rewards.view', 'disciplinary.view',
    ],
    'deputy_chairman' => [
        'attendance.self', 'attendance.self.view', 'timesheet.self.view',
        'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
        'profile.self.view',
        'employees.view', 'departments.view', 'attendance.view', 'timesheet.view',
        'leave.view', 'overtime.view', 'salary.view', 'reports.view', 'recruitment.view',
    ],
    'director' => [
        'attendance.self', 'attendance.self.view', 'timesheet.self.view',
        'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
        'profile.self.view',
        'employees.view', 'employees.manage', 'departments.view', 'departments.manage',
        'positions.view', 'positions.manage', 'accounts.view', 'accounts.manage',
        'shifts.view', 'shifts.manage', 'shift.assign', 'attendance.view', 'attendance.manage',
        'timesheet.view', 'leave.view', 'leave.approve', 'overtime.view', 'overtime.approve',
        'contracts.view', 'contracts.manage', 'salary.view', 'salary.lock', 'salary.export',
        'recruitment.view', 'recruitment.approve', 'rewards.view', 'rewards.manage',
        'disciplinary.view', 'disciplinary.manage', 'reports.view', 'reports.payroll.view',
        'settings.manage', 'schedule.rules.manage', 'scopes.manage', 'permissions.manage',
    ],
    'deputy_director' => [
        'attendance.self', 'attendance.self.view', 'timesheet.self.view',
        'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
        'profile.self.view',
        'employees.view', 'employees.manage', 'departments.view', 'shifts.view', 'shift.assign',
        'attendance.view', 'timesheet.view', 'leave.view', 'overtime.view',
        'recruitment.view', 'recruitment.review', 'reports.view',
    ],
    'department_head' => [
        'attendance.self', 'attendance.self.view', 'timesheet.self.view',
        'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
        'profile.self.view',
        'employees.view', 'employees.manage', 'departments.view',
        'shifts.view', 'shift.assign', 'attendance.view', 'timesheet.view',
        'leave.view', 'leave.confirm', 'overtime.view', 'overtime.confirm',
        'recruitment.view', 'recruitment.propose',
        'rewards.view', 'rewards.manage', 'disciplinary.view', 'disciplinary.manage', 'reports.view',
    ],
    'department_deputy' => [
        'attendance.self', 'attendance.self.view', 'timesheet.self.view',
        'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
        'profile.self.view',
        'employees.view', 'departments.view', 'shifts.view',
        'attendance.view', 'timesheet.view', 'leave.view', 'overtime.view', 'reports.view',
    ],
];

$testedPermissions = [
    'employees.view', 'employees.manage', 'departments.view', 'departments.manage',
    'positions.view', 'positions.manage', 'accounts.view', 'accounts.manage',
    'shifts.view', 'shifts.manage', 'shift.assign', 'attendance.view', 'attendance.manage',
    'timesheet.view', 'leave.view', 'leave.review', 'leave.receive', 'leave.confirm', 'leave.approve',
    'overtime.view', 'overtime.review', 'overtime.receive', 'overtime.confirm', 'overtime.approve',
    'attendance.self', 'attendance.self.view', 'timesheet.self.view',
    'leave.submit', 'leave.self.view', 'overtime.submit', 'overtime.self.view',
    'profile.self.view', 'salary.self.view', 'salary.view', 'salary.manage', 'salary.lock', 'salary.export',
    'reports.view', 'reports.payroll.view', 'contracts.view', 'contracts.manage',
    'recruitment.view', 'recruitment.manage', 'recruitment.propose', 'recruitment.review',
    'recruitment.approve', 'rewards.view', 'rewards.manage', 'disciplinary.view',
    'disciplinary.manage', 'schedule.rules.manage', 'settings.manage', 'scopes.manage', 'permissions.manage',
];

$permissionInsert = substr($workflowMigration, strpos($workflowMigration, 'INSERT INTO lumicine_permissions'));
$permissionInsert = substr($permissionInsert, 0, strpos($permissionInsert, 'ON DUPLICATE KEY'));
preg_match_all("/\\('([^']+)'/", $permissionInsert, $definedPermissionMatches);
$definedPermissions = array_fill_keys($definedPermissionMatches[1], true);
foreach (['leave.receive', 'leave.confirm', 'leave.approve', 'overtime.receive', 'overtime.confirm',
    'overtime.approve', 'recruitment.propose', 'recruitment.review', 'recruitment.approve'] as $permission) {
    if (!isset($definedPermissions[$permission])) {
        throw new RuntimeException("Workflow migration does not define permission {$permission}.");
    }
}

foreach ($expected as $role => $expectedPermissions) {
    $actualPermissions = array_values(array_intersect($testedPermissions, $actual[$role] ?? []));
    sort($expectedPermissions);
    sort($actualPermissions);
    if ($actualPermissions !== $expectedPermissions) {
        throw new RuntimeException(sprintf(
            'Role %s permission matrix mismatch. Expected [%s], got [%s].',
            $role,
            implode(', ', $expectedPermissions),
            implode(', ', $actualPermissions)
        ));
    }
}

echo "RBAC role permission matrix passed for nine roles and staged approval permissions.\n";
