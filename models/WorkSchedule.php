<?php

final class WorkSchedule
{
    public const FULLTIME = 'FULLTIME';
    public const INTERN = 'INTERN';
    public const PARTTIME = 'PARTTIME';

    public static function isValidEmployeeType(string $employeeType): bool
    {
        return in_array($employeeType, [self::FULLTIME, self::INTERN, self::PARTTIME], true);
    }

    public static function fixedSchedule(string $employeeType, string $date): ?array
    {
        if ($employeeType !== self::FULLTIME) {
            return null;
        }

        $workDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($workDate === false || $workDate->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Ngày làm việc không hợp lệ.');
        }
        if ((int) $workDate->format('N') > 5) {
            return null;
        }

        return [
            'shift_name' => 'Lịch Fulltime',
            'shift_start' => '09:00:00',
            'shift_end' => '17:00:00',
        ];
    }

    public static function overlapsAdministrativeHours(
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        string $employeeType
    ): bool {
        $workStartHour = $employeeType === self::FULLTIME ? 9 : 8;
        $date = $start->setTime(0, 0);
        $lastDate = $end->setTime(0, 0);

        while ($date <= $lastDate) {
            $workStart = $date->setTime($workStartHour, 0);
            $workEnd = $date->setTime(17, 0);
            if ($start < $workEnd && $end > $workStart) {
                return true;
            }
            $date = $date->modify('+1 day');
        }

        return false;
    }
}
