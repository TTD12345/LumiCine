<?php

$sources = [
    'migration' => file_get_contents(__DIR__ . '/../database/migrations/2026-12-10-create-account-approval-activation.sql'),
    'proposal model' => file_get_contents(__DIR__ . '/../models/AccountProposalModel.php'),
    'user model' => file_get_contents(__DIR__ . '/../models/UserModel.php'),
    'API controller' => file_get_contents(__DIR__ . '/../controllers/ApiController.php'),
    'login controller' => file_get_contents(__DIR__ . '/../controllers/HomeController.php'),
    'account view' => file_get_contents(__DIR__ . '/../views/admin_section.php'),
    'account script' => file_get_contents(__DIR__ . '/../assets/js/employee-accounts.js'),
    'activation view' => file_get_contents(__DIR__ . '/../views/activate_account.php'),
];

foreach ($sources as $label => $source) {
    if (!is_string($source)) {
        throw new RuntimeException("Could not read the {$label}.");
    }
}

$assertContains = static function (string $needle, string $source, string $message): void {
    if (strpos($source, $needle) === false) {
        throw new RuntimeException($message);
    }
};

$assertContains(
    "ENUM('draft', 'pending', 'approved', 'rejected', 'cancelled')",
    $sources['migration'],
    'Account proposal status values are incomplete.'
);
$assertContains(
    "WHERE r.code = 'hr'",
    $sources['migration'],
    'HR proposal permission is not assigned to HR.'
);
$assertContains(
    "WHERE r.code = 'director'",
    $sources['migration'],
    'Account approval permission is not assigned to Director.'
);
$assertContains(
    "\$this->requirePermission(\$userId, 'accounts.approve');",
    $sources['API controller'],
    'Approval API is not permission-gated.'
);
$assertContains(
    '$proposals->requireDirector($userId);',
    $sources['API controller'],
    'Approval API does not enforce the primary Director role.'
);
$assertContains(
    'if ((int) $proposal[\'proposed_by\'] === $directorId)',
    $sources['proposal model'],
    'A proposer can approve their own request.'
);
$assertContains(
    'FOR UPDATE',
    $sources['proposal model'],
    'Proposal decisions are not serialized before applying changes.'
);
$assertContains(
    "['username', 'id', 'employeeId', 'roles', 'scopeRole']",
    $sources['proposal model'],
    'Account proposals cannot change the linked employee.'
);
$assertContains(
    'SET username = :username, employee_code = :employee_code, employee_id = :employee_id',
    $sources['user model'],
    'Approved account edits do not update employee association.'
);
$assertContains(
    'previousEmployeeId',
    $sources['user model'],
    'Account approval does not guard against stale employee-link proposals.'
);
$assertContains(
    "\$accountChanges['employeeId'] = (int) \$changes['employeeId'];",
    $sources['proposal model'],
    'Approval does not apply the proposed employee association.'
);
$assertContains(
    'Thay đổi liên kết tài khoản phải được lập thành đề xuất và Giám đốc phê duyệt.',
    $sources['API controller'],
    'Direct employee-account mapping changes are not blocked.'
);
$assertContains(
    'hash(\'sha256\', $token)',
    $sources['proposal model'],
    'Activation tokens are not stored as hashes.'
);
$assertContains(
    't.used_at IS NULL',
    $sources['user model'],
    'Activation tokens are not single-use.'
);
$assertContains(
    't.expires_at > NOW()',
    $sources['user model'],
    'Activation tokens do not expire.'
);
$assertContains(
    'password_hash($password, PASSWORD_DEFAULT)',
    $sources['user model'],
    'Activation does not store a password hash.'
);
$assertContains(
    'must_change_password = 0, is_active = 1',
    $sources['user model'],
    'Activation does not enable the account after password setup.'
);
$assertContains(
    '&& (int) $user[\'is_active\'] === 1',
    $sources['login controller'],
    'Inactive accounts are allowed to log in.'
);
if (
    strpos($sources['account view'], 'id="account-password"') !== false
    || strpos($sources['account view'], 'Mật khẩu phải có ít nhất 8 ký tự; hệ thống chỉ lưu mật khẩu dạng băm') !== false
    || strpos($sources['account script'], 'account-password') !== false
    || strpos($sources['account script'], 'employeeField.hidden = true') !== false
) {
    throw new RuntimeException('Account management still exposes a password input.');
}

echo "Account approval, activation, and password-free account management checks passed.\n";
