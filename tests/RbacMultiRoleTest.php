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
    'JOIN vai_tro r ON r.id = ur.role_id AND r.is_active = 1',
    $authorization,
    'Permissions are not aggregated from active assigned roles.'
);
$assertContains(
    'public function setEmployeeAccountRoles(',
    $userModel,
    'User model does not support saving multiple roles.'
);
$assertContains(
    'Vai trÃ² chÃ­nh pháº£i náº±m trong danh sÃ¡ch vai trÃ² Ä‘Ã£ chá»n.',
    $userModel,
    'Role assignment does not validate the data-scope role.'
);
$assertContains(
    "if (\$resource === 'employee-account-proposals')",
    $api,
    'Account changes do not use the proposal API.'
);
$assertContains(
    "\$this->requirePermission(\$userId, 'accounts.approve');",
    $api,
    'Proposal decisions are not protected by accounts.approve.'
);
$assertContains(
    'Táº¡o hoáº·c sá»­a tÃ i khoáº£n pháº£i Ä‘Æ°á»£c gá»­i dÆ°á»›i dáº¡ng Ä‘á» xuáº¥t Ä‘á»ƒ GiÃ¡m Ä‘á»‘c phÃª duyá»‡t.',
    $api,
    'Direct account changes can bypass approval.'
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
    'roles: roleCheckboxes.filter',
    $accountScript,
    'Account form does not submit multiple role selections.'
);
$assertContains(
    'KhÃ´ng thá»ƒ tá»± xá»­ lÃ½ Ä‘Æ¡n nghá»‰ phÃ©p cá»§a chÃ­nh mÃ¬nh.',
    $workforce,
    'Leave workflow no longer prevents self-approval.'
);
$assertContains(
    'KhÃ´ng thá»ƒ tá»± xá»­ lÃ½ Ä‘Æ¡n tÄƒng ca cá»§a chÃ­nh mÃ¬nh.',
    $workforce,
    'Overtime workflow no longer prevents self-approval.'
);

echo "Multi-role RBAC migration, login, API, scope selection and self-approval checks passed.\n";
