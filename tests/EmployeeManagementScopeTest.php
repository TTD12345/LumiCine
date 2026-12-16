<?php

function assertContainsText(string $needle, string $haystack, string $message): void
{
    if (strpos($haystack, $needle) === false) {
        throw new RuntimeException($message);
    }
}

$authorization = file_get_contents(__DIR__ . '/../models/AuthorizationModel.php');
$workforce = file_get_contents(__DIR__ . '/../models/WorkforceModel.php');
$api = file_get_contents(__DIR__ . '/../controllers/ApiController.php');
$scopeMethodStart = strpos($authorization, 'public function scopeForUser');
if ($scopeMethodStart === false) {
    throw new RuntimeException('Authorization scope method could not be located.');
}
$scopeMethodEnd = strpos($authorization, 'public function allowsEmployee', $scopeMethodStart);
if ($scopeMethodEnd === false) {
    throw new RuntimeException('Authorization scope method could not be located.');
}
$scopeMethod = substr($authorization, $scopeMethodStart, $scopeMethodEnd - $scopeMethodStart);

assertContainsText(
    'FROM vai_tro_theo_nguoi_dung ur',
    $authorization,
    'Authorization does not aggregate roles from vai_tro_theo_nguoi_dung.'
);
assertContainsText(
    'searchManagedEmployees',
    $workforce,
    'Employee search and paging query is missing.'
);
assertContainsText(
    'requireEmployeeAccess',
    $api,
    'Employee detail and management scope checks are missing.'
);
$employeeAccessStart = strpos($authorization, 'public function allowsEmployee');
if ($employeeAccessStart === false) {
    throw new RuntimeException('Employee authorization methods could not be located.');
}
$departmentAccessStart = strpos($authorization, 'public function allowsDepartment', $employeeAccessStart);
if ($departmentAccessStart === false) {
    throw new RuntimeException('Employee authorization methods could not be located.');
}
$employeeAccess = substr($authorization, $employeeAccessStart, $departmentAccessStart - $employeeAccessStart);
$departmentAccessEnd = strpos($authorization, 'public function employeeDepartmentId', $departmentAccessStart);
if ($departmentAccessEnd === false) {
    throw new RuntimeException('Department authorization method could not be located.');
}
$departmentAccess = substr($authorization, $departmentAccessStart, $departmentAccessEnd - $departmentAccessStart);
assertContainsText(
    'SELECT u.role',
    $scopeMethod,
    'The primary role is not used as the data-scope authority.'
);
assertContainsText(
    "'company' => in_array(\$primaryRole, \$companyScopeRoles, true)",
    $scopeMethod,
    'A secondary company role can widen the primary role data scope.'
);
assertContainsText(
    'in_array($primaryRole, self::DEPARTMENT_SCOPE_ROLES, true)',
    $scopeMethod,
    'Department scope is not derived from the primary department role.'
);
assertContainsText(
    "'employees.manage'",
    $employeeAccess,
    'View-only company roles cannot use the employee-management permission.'
);
assertContainsText(
    "'employees.manage'",
    $departmentAccess,
    'View-only company roles cannot manage employee departments.'
);

echo "Employee management RBAC and scope tests passed.\n";
