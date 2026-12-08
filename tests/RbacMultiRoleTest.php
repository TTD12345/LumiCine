<?php

$migration = file_get_contents(
    __DIR__ . '/../database/migrations/2026-12-09-enable-multiple-user-roles.sql'
);
$authorization = file_get_contents(__DIR__ . '/../models/AuthorizationModel.php');
$userModel = file_get_contents(__DIR__ . '/../models/UserModel.php');
$api = file_get_contents(__DIR__ . '/../controllers/ApiController.php');
$home = file_get_contents(__DIR__ . '/../controllers/HomeController.php');
$accountView = file_get_contents(__DIR__ . '/../views/admin_section.php');
$accountScript = file_get_contents(__DIR__ . '/../assets/js/employee-accounts.js');
$workforce = file_get_contents(__DIR__ . '/../models/WorkforceModel.php');

foreach ([
    'migration' => $migration,
    'authorization model' => $authorization,
    'user model' => $userModel,
    'API controller' => $api,
    'home controller' => $home,
    'account view' => $accountView,
    'account script' => $accountScript,
    'workforce model' => $workforce,
] as $label => $content) {
    if (!is_string($content)) {
        throw new RuntimeException("Could not read the {$label}.");
    }
}

$assertContains = static function (string $needle, string $content, string $message): void {
    if (strpos($content, $needle) === false) {
        throw new RuntimeException($message);
    }
};

$assertContains(
    'MAX(COLUMN_NAME = \'user_id\') = 1',
    $migration,
    'Migration does not remove a standalone user_id unique index.'
);
$assertContains(
    'ADD UNIQUE KEY uq_lumicine_user_roles_user_role (user_id, role_id)',
    $migration,
    'Migration does not ensure uniqueness of each user-role pair.'
);
$assertContains(
    'INSERT IGNORE INTO lumicine_user_roles (user_id, role_id)',
    $migration,
    'Migration does not preserve/backfill existing primary roles.'
);
$assertContains(
    'legacy_roles.user_id = :legacy_roles_user_id',
    $authorization,
    'Legacy role fallback is not limited to users without pivot assignments.'
);
$assertContains(
    'JOIN lumicine_roles r ON r.id = ur.role_id AND r.is_active = 1',
    $authorization,
    'Permissions are not aggregated from active assigned roles.'
);
$assertContains(
    'public function setEmployeeAccountRoles(',
    $userModel,
    'User model does not support saving multiple roles.'
);
$assertContains(
    'Vai trò chính phải nằm trong danh sách vai trò đã chọn.',
    $userModel,
    'Role assignment does not validate the data-scope role.'
);
$rolesApiStart = strpos($api, "if (\$operation === 'roles')");
if ($rolesApiStart === false) {
    throw new RuntimeException('Multi-role API operation could not be located.');
}
$assertContains(
    '$this->requirePermission((int) $user[\'id\'], \'permissions.manage\');',
    substr($api, $rolesApiStart, 1200),
    'Multi-role API operation is not protected by permissions.manage.'
);
$assertContains(
    'static fn (array $role): string => (string) $role[\'code\']',
    $home,
    'Login does not load all assigned roles into the session.'
);
$assertContains(
    '\'permissions\' => $user[\'permissions\']',
    $home,
    'Login does not load effective permissions into the session.'
);
$assertContains(
    'data-account-role value=',
    $accountView,
    'Account form does not render role checkboxes.'
);
$assertContains(
    'id="account-scope-role"',
    $accountView,
    'Account form does not let administrators select the scope role.'
);
$assertContains(
    'body.roles = roleCheckboxes',
    $accountScript,
    'Account form does not submit multiple role selections.'
);
$assertContains(
    'Không thể tự xử lý đơn nghỉ phép của chính mình.',
    $workforce,
    'Leave workflow no longer prevents self-approval.'
);
$assertContains(
    'Không thể tự xử lý đơn tăng ca của chính mình.',
    $workforce,
    'Overtime workflow no longer prevents self-approval.'
);

echo "Multi-role RBAC migration, login, API, scope selection and self-approval checks passed.\n";
