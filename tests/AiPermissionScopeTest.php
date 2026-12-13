<?php

require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../models/BaseModel.php';
require_once __DIR__ . '/../models/AiPermissionModel.php';
require_once __DIR__ . '/../models/AuthorizationModel.php';

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    DB_HOST,
    DB_PORT,
    DB_NAME
);
$pdo = new PDO($dsn, DB_USERNAME, DB_PASSWORD, DB_OPTIONS);

$requiredRolePermissions = [
    'employee' => [
        'ai.attendance.own.read',
        'ai.leave.own.read',
        'ai.overtime.own.read',
    ],
    'department_head' => [
        'ai.attendance.department.read',
        'ai.leave.department.read',
        'ai.overtime.department.read',
    ],
    'hr' => [
        'ai.attendance.company.read',
        'ai.leave.company.read',
        'ai.overtime.company.read',
    ],
    'director' => [
        'ai.attendance.company.read',
        'ai.leave.company.read',
        'ai.overtime.company.read',
    ],
    'chairman' => [
        'ai.attendance.company.read',
        'ai.leave.company.read',
        'ai.overtime.company.read',
    ],
];

$permissionStatement = $pdo->prepare(
    'SELECT p.code
     FROM lumicine_user_roles ur
     JOIN lumicine_roles r ON r.id = ur.role_id
     JOIN lumicine_ai_role_permissions rp ON rp.role_id = r.id
     JOIN lumicine_ai_permissions p ON p.id = rp.permission_id
     WHERE r.code = :role_code'
);

foreach ($requiredRolePermissions as $roleCode => $requiredPermissions) {
    $permissionStatement->execute(['role_code' => $roleCode]);
    $grantedPermissions = array_column($permissionStatement->fetchAll(), 'code');
    foreach ($requiredPermissions as $permissionCode) {
        if (!in_array($permissionCode, $grantedPermissions, true)) {
            throw new RuntimeException("Missing AI role permission {$roleCode}: {$permissionCode}");
        }
    }
}

$headCompanyPermissions = $pdo->prepare(
    'SELECT p.code
     FROM lumicine_roles r
     JOIN lumicine_ai_role_permissions rp ON rp.role_id = r.id
     JOIN lumicine_ai_permissions p ON p.id = rp.permission_id
     WHERE r.code = :role_code
       AND p.code LIKE \'ai.%.company.read\''
);
$headCompanyPermissions->execute(['role_code' => 'department_head']);
if ($headCompanyPermissions->fetchColumn() !== false) {
    throw new RuntimeException('department_head unexpectedly has an AI company-read permission.');
}

$authorization = new AuthorizationModel();
$aiPermissions = new AiPermissionModel();

$users = $pdo->query(
    'SELECT u.id, u.role, u.employee_id
     FROM lumicine_users u
     WHERE u.is_active = 1
     ORDER BY u.id'
)->fetchAll();

$verifiedScopes = 0;
foreach ($users as $user) {
    $userId = (int) $user['id'];
    $role = (string) $user['role'];
    $linkedEmployeeId = $user['employee_id'] === null ? null : (int) $user['employee_id'];
    $hrmScope = $authorization->scopeForUser($userId, $role, $linkedEmployeeId);
    $effectiveScope = $aiPermissions->effectiveScope($userId, $hrmScope, $linkedEmployeeId);

    if (!array_key_exists('company', $effectiveScope)
        || !array_key_exists('department_ids', $effectiveScope)
        || !array_key_exists('employee_ids', $effectiveScope)
        || !array_key_exists('self_employee_id', $effectiveScope)) {
        throw new RuntimeException("AI scope payload is incomplete for user {$userId}");
    }

    if (in_array($role, ['employee', 'department_deputy'], true)
        && $effectiveScope['company']) {
        throw new RuntimeException("Role {$role} unexpectedly has AI company scope.");
    }
    if (in_array($role, ['department_head', 'deputy_director'], true)
        && $effectiveScope['company']) {
        throw new RuntimeException("Role {$role} unexpectedly has AI company scope.");
    }
    if (in_array($role, ['hr', 'director', 'chairman', 'deputy_chairman'], true)
        && !empty($hrmScope['company'])
        && !$effectiveScope['company']) {
        throw new RuntimeException("Company role {$role} lost AI company scope.");
    }

    $verifiedScopes++;
}

if ($verifiedScopes === 0) {
    throw new RuntimeException('No active users available for AI scope verification.');
}

echo "AI role permissions and effective scope checks passed for {$verifiedScopes} active users.\n";
