<?php

require_once __DIR__ . '/../models/WorkSchedule.php';

function expectWorkSchedule(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

expectWorkSchedule(
    WorkSchedule::fixedSchedule(WorkSchedule::FULLTIME, '2026-11-30') === [
        'shift_name' => 'Lịch Fulltime',
        'shift_start' => '09:00:00',
        'shift_end' => '17:00:00',
    ],
    'A Fulltime employee must receive the fixed schedule on Monday.'
);
expectWorkSchedule(
    WorkSchedule::fixedSchedule(WorkSchedule::FULLTIME, '2026-12-04') !== null,
    'A Fulltime employee must receive the fixed schedule on Friday.'
);
expectWorkSchedule(
    WorkSchedule::fixedSchedule(WorkSchedule::FULLTIME, '2026-12-05') === null,
    'A Fulltime employee must not receive the default schedule on Saturday.'
);
expectWorkSchedule(
    WorkSchedule::fixedSchedule(WorkSchedule::FULLTIME, '2026-12-06') === null,
    'A Fulltime employee must not receive the default schedule on Sunday.'
);
expectWorkSchedule(
    WorkSchedule::fixedSchedule(WorkSchedule::INTERN, '2026-11-30') === null,
    'An Intern must never fall back to the Fulltime schedule.'
);
expectWorkSchedule(
    WorkSchedule::isValidEmployeeType(WorkSchedule::PARTTIME),
    'A Part-time employee type must be valid.'
);
expectWorkSchedule(
    WorkSchedule::fixedSchedule(WorkSchedule::PARTTIME, '2026-11-30') === null,
    'A Part-time employee must not receive the Fulltime fixed schedule.'
);
expectWorkSchedule(
    !WorkSchedule::overlapsAdministrativeHours(
        new DateTimeImmutable('2026-11-30 08:30:00'),
        new DateTimeImmutable('2026-11-30 09:00:00'),
        WorkSchedule::FULLTIME
    ),
    'Fulltime overtime may end at the fixed 09:00 start boundary.'
);
expectWorkSchedule(
    WorkSchedule::overlapsAdministrativeHours(
        new DateTimeImmutable('2026-11-30 08:30:00'),
        new DateTimeImmutable('2026-11-30 09:30:00'),
        WorkSchedule::FULLTIME
    ),
    'Fulltime overtime overlapping the 09:00-17:00 schedule must be rejected.'
);
expectWorkSchedule(
    WorkSchedule::overlapsAdministrativeHours(
        new DateTimeImmutable('2026-11-30 08:30:00'),
        new DateTimeImmutable('2026-11-30 09:00:00'),
        WorkSchedule::INTERN
    ),
    'Intern overtime keeps the common 08:00-17:00 overlap guard.'
);

echo "Work schedule tests passed.\n";
