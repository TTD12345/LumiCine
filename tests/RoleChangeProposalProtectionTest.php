<?php

$sources = [
    'migration' => file_get_contents(
        __DIR__ . '/../database/migrations/2026-12-19-create-role-change-proposals.sql'
    ),
    'proposal model' => file_get_contents(
        __DIR__ . '/../models/RoleChangeProposalModel.php'
    ),
    'user model' => file_get_contents(__DIR__ . '/../models/UserModel.php'),
    'API controller' => file_get_contents(__DIR__ . '/../controllers/ApiController.php'),
    'account UI' => file_get_contents(__DIR__ . '/../assets/js/employee-accounts.js'),
];

foreach ($sources as $label => $source) {
    if (!is_string($source)) {
        throw new RuntimeException("Could not read {$label}.");
    }
}

$assertContains = static function (string $needle, string $source, string $message): void {
    if (strpos($source, $needle) === false) {
        throw new RuntimeException($message);
    }
};

$assertContains(
    "'role_changes.approve_chairman'",
    $sources['migration'],
    'Chairman-independent approval permission is missing.'
);
$assertContains(
    "if (\$reviewerId === \$targetUserId)",
    $sources['proposal model'],
    'Role-change self-approval guard is missing.'
);
$assertContains(
    "\$currentTarget['roles'] !== \$oldRoles",
    $sources['proposal model'],
    'Role-change stale-role validation is missing.'
);
$assertContains(
    "'role_changes.approve_chairman'",
    $sources['proposal model'],
    'Chairman approval permission is not rechecked.'
);
$assertContains(
    "if (!\$approvedProposal)",
    $sources['user model'],
    'Direct role mutation guard is missing.'
);
$assertContains(
    "if ((int) \$statement->fetchColumn() === 0)",
    $sources['proposal model'],
    'Last-management-role protection is missing.'
);
$assertContains(
    "requirePermission(\$userId, 'role_changes.propose')",
    $sources['API controller'],
    'Role-change proposal API is not permission-gated.'
);
$assertContains(
    "role-change-proposals",
    $sources['account UI'],
    'Role-change UI is not wired to the protected API.'
);

echo "Role-change proposal protection checks passed.\n";
