<?php

$sources = [
    'data migration' => file_get_contents(
        __DIR__ . '/../database/migrations/2026-12-19-create-part-time-demo-workflow.sql'
    ),
    'schema migration' => file_get_contents(
        __DIR__ . '/../database/migrations/2026-12-19-add-part-time-contract-payroll-fields.sql'
    ),
    'proposal migration' => file_get_contents(
        __DIR__ . '/../database/migrations/2026-12-19-create-schedule-proposals.sql'
    ),
    'proposal model' => file_get_contents(__DIR__ . '/../models/ScheduleProposalModel.php'),
    'hrm model' => file_get_contents(__DIR__ . '/../models/HrmModulesModel.php'),
    'api controller' => file_get_contents(__DIR__ . '/../controllers/ApiController.php'),
    'salary ui' => file_get_contents(__DIR__ . '/../assets/js/salary-management.js'),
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
    "SELECT 1 AS sequence, 'PT001'",
    $sources['data migration'],
    'Part-time contract demo data does not start at PT001.'
);
$assertContains(
    "UNION ALL SELECT 30, 'PT030'",
    $sources['data migration'],
    'Part-time contract demo data does not end at PT030.'
);
$assertContains(
    "SUM(worked_minutes)",
    $sources['data migration'],
    'Part-time demo salary does not aggregate valid attendance minutes.'
);
$assertContains(
    'hours_per_day',
    $sources['schema migration'],
    'Contract hours-per-day field is missing.'
);
$assertContains(
    'worked_hours',
    $sources['schema migration'],
    'Payroll worked-hours field is missing.'
);
$assertContains(
    "'schedule.approve'",
    $sources['proposal migration'],
    'Schedule approval permission is missing.'
);
$assertContains(
    "if ((int) \$proposal['proposed_by'] === \$directorId)",
    $sources['proposal model'],
    'Schedule proposal self-approval is not blocked.'
);
$assertContains(
    "if (\$employeeType === 'PARTTIME')",
    $sources['hrm model'],
    'Part-time salary calculation branch is missing.'
);
$assertContains(
    "requirePermission(\$userId, 'schedule.approve')",
    $sources['api controller'],
    'Schedule approval API is not permission-gated.'
);
$assertContains(
    "employeeType: salaryTypeFilter.value",
    $sources['salary ui'],
    'Salary UI does not filter by employee type.'
);

echo "Part-time workflow checks passed.\n";
