<?php

$migration = file_get_contents(
    __DIR__ . '/../database/migrations/2026-12-19-rename-written-proposal-tables-vietnamese.sql'
);
$sources = [
    'account proposal model' => file_get_contents(__DIR__ . '/../models/AccountProposalModel.php'),
    'schedule proposal model' => file_get_contents(__DIR__ . '/../models/ScheduleProposalModel.php'),
    'role change proposal model' => file_get_contents(__DIR__ . '/../models/RoleChangeProposalModel.php'),
    'user model' => file_get_contents(__DIR__ . '/../models/UserModel.php'),
];

foreach (['migration' => $migration] + $sources as $label => $source) {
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
    "('lumicine_account_proposals', 'de_xuat_tai_khoan')",
    $migration,
    'Account proposal table rename is missing.'
);
$assertContains(
    "('lumicine_schedule_proposals', 'de_xuat_phan_ca')",
    $migration,
    'Schedule proposal table rename is missing.'
);
$assertContains(
    "('lumicine_role_change_proposals', 'de_xuat_thay_doi_vai_tro')",
    $migration,
    'Role change proposal table rename is missing.'
);
$assertContains('FROM de_xuat_tai_khoan', $sources['account proposal model'], 'Account model uses old table name.');
$assertContains('FROM de_xuat_phan_ca', $sources['schedule proposal model'], 'Schedule model uses old table name.');
$assertContains('FROM de_xuat_thay_doi_vai_tro', $sources['role change proposal model'], 'Role model uses old table name.');
$assertContains('FROM ma_kich_hoat_tai_khoan', $sources['user model'], 'Activation token model uses old table name.');

echo "Vietnamese proposal table-name checks passed.\n";
