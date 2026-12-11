<?php

class AiAnalyticsModel extends BaseModel
{
    public function summary(array $scope, int $month, int $year, ?int $departmentId = null): array
    {
        $month = max(1, min(12, $month));
        $year = max(2020, min(2100, $year));
        $start = sprintf('%04d-%02d-01', $year, $month);
        $next = (new DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');

        $employeeWhere = ['e.status = 1'];
        $parameters = [];
        $scopeFilter = $this->scopeWhere('e', $scope, 'employee');
        if ($scopeFilter['sql'] !== '') {
            $employeeWhere[] = $scopeFilter['sql'];
            $parameters += $scopeFilter['params'];
        }
        if ($departmentId !== null) {
            $employeeWhere[] = 'e.department_id = :department_id';
            $parameters['department_id'] = $departmentId;
        }

        $employeeSql = 'SELECT COUNT(*) AS total
                        FROM employees e
                        WHERE ' . implode(' AND ', $employeeWhere);
        $employeeStatement = $this->pdo->prepare($employeeSql);
        $employeeStatement->execute($parameters);
        $employeeTotal = (int) $employeeStatement->fetchColumn();

        $departmentWhere = ['d.status = 1'];
        $departmentParameters = [];
        if (!$scope['company']) {
            if ($scope['department_ids'] !== []) {
                $departmentWhere[] = 'd.id IN (' . $this->placeholders($scope['department_ids'], 'department') . ')';
                foreach ($scope['department_ids'] as $index => $id) {
                    $departmentParameters['department_' . $index] = $id;
                }
            } elseif ($departmentId !== null) {
                $departmentWhere[] = 'd.id = :department_id';
                $departmentParameters['department_id'] = $departmentId;
            } else {
                $departmentWhere[] = '1 = 0';
            }
        }
        if ($departmentId !== null) {
            $departmentWhere[] = 'd.id = :department_id';
            $departmentParameters['department_id'] = $departmentId;
        }

        $departmentSql = 'SELECT d.id, d.department_name,
                                 COUNT(e.id) AS employee_count
                          FROM departments d
                          LEFT JOIN employees e
                            ON e.department_id = d.id
                           AND e.status = 1';
        $scopeFilter = $this->scopeWhere('e', $scope, 'employee');
        if ($scopeFilter['sql'] !== '') {
            $departmentSql .= ' AND ' . $scopeFilter['sql'];
            $departmentParameters += $scopeFilter['params'];
        }
        $departmentSql .= ' WHERE ' . implode(' AND ', $departmentWhere)
            . ' GROUP BY d.id, d.department_name'
            . ' ORDER BY d.department_name';
        $departmentStatement = $this->pdo->prepare($departmentSql);
        $departmentStatement->execute($departmentParameters);
        $departments = array_map(static fn (array $row): array => [
            'department_id' => (int) $row['id'],
            'department_name' => (string) $row['department_name'],
            'employee_count' => (int) $row['employee_count'],
        ], $departmentStatement->fetchAll());

        $attendanceWhere = ['a.work_date >= :start', 'a.work_date < :next'];
        $attendanceParameters = ['start' => $start, 'next' => $next];
        $attendanceScope = $this->scopeWhere('e', $scope, 'employee');
        if ($attendanceScope['sql'] !== '') {
            $attendanceWhere[] = $attendanceScope['sql'];
            $attendanceParameters += $attendanceScope['params'];
        }
        if ($departmentId !== null) {
            $attendanceWhere[] = 'e.department_id = :department_id';
            $attendanceParameters['department_id'] = $departmentId;
        }
        $attendanceSql = 'SELECT
                            COUNT(*) AS total_records,
                            SUM(CASE WHEN a.status = \'late\' OR a.late_minutes > 0 THEN 1 ELSE 0 END) AS late_records,
                            SUM(CASE WHEN a.status = \'absent\' THEN 1 ELSE 0 END) AS absent_records,
                            SUM(CASE WHEN a.status = \'present\' OR a.status = \'late\' THEN 1 ELSE 0 END) AS present_records
                          FROM attendance_records a
                          JOIN employees e ON e.id = a.employee_id
                          WHERE ' . implode(' AND ', $attendanceWhere);
        $attendanceStatement = $this->pdo->prepare($attendanceSql);
        $attendanceStatement->execute($attendanceParameters);
        $attendance = $attendanceStatement->fetch();
        $attendanceTotal = (int) ($attendance['total_records'] ?? 0);
        $lateCount = (int) ($attendance['late_records'] ?? 0);

        $leaveWhere = ['l.start_at < :next', 'l.end_at >= :start'];
        $leaveParameters = ['start' => $start . ' 00:00:00', 'next' => $next . ' 00:00:00'];
        $leaveScope = $this->scopeWhere('e', $scope, 'employee');
        if ($leaveScope['sql'] !== '') {
            $leaveWhere[] = $leaveScope['sql'];
            $leaveParameters += $leaveScope['params'];
        }
        if ($departmentId !== null) {
            $leaveWhere[] = 'e.department_id = :department_id';
            $leaveParameters['department_id'] = $departmentId;
        }
        $leaveSql = 'SELECT
                        COUNT(*) AS total_requests,
                        SUM(CASE WHEN l.status = \'pending\' THEN 1 ELSE 0 END) AS pending_requests,
                        SUM(CASE WHEN l.status IN (\'approved\',\'completed\') THEN 1 ELSE 0 END) AS approved_requests
                     FROM lumicine_leave_requests l
                     JOIN employees e ON e.id = l.employee_id
                     WHERE ' . implode(' AND ', $leaveWhere);
        $leaveStatement = $this->pdo->prepare($leaveSql);
        $leaveStatement->execute($leaveParameters);
        $leave = $leaveStatement->fetch();

        $overtimeWhere = ['o.start_at < :next', 'o.end_at >= :start'];
        $overtimeParameters = ['start' => $start . ' 00:00:00', 'next' => $next . ' 00:00:00'];
        $overtimeScope = $this->scopeWhere('e', $scope, 'employee');
        if ($overtimeScope['sql'] !== '') {
            $overtimeWhere[] = $overtimeScope['sql'];
            $overtimeParameters += $overtimeScope['params'];
        }
        if ($departmentId !== null) {
            $overtimeWhere[] = 'e.department_id = :department_id';
            $overtimeParameters['department_id'] = $departmentId;
        }
        $overtimeSql = 'SELECT
                            COUNT(*) AS total_requests,
                            SUM(CASE WHEN o.status = \'pending\' THEN 1 ELSE 0 END) AS pending_requests,
                            COALESCE(SUM(o.overtime_minutes),0) AS overtime_minutes
                        FROM overtime_requests o
                        JOIN employees e ON e.id = o.employee_id
                        WHERE ' . implode(' AND ', $overtimeWhere);
        $overtimeStatement = $this->pdo->prepare($overtimeSql);
        $overtimeStatement->execute($overtimeParameters);
        $overtime = $overtimeStatement->fetch();

        return [
            'period' => ['month' => $month, 'year' => $year, 'start' => $start, 'end' => $next],
            'employees' => [
                'total' => $employeeTotal,
                'by_department' => $departments,
            ],
            'attendance' => [
                'total_records' => $attendanceTotal,
                'present_records' => (int) ($attendance['present_records'] ?? 0),
                'late_records' => $lateCount,
                'absent_records' => (int) ($attendance['absent_records'] ?? 0),
                'late_rate' => $attendanceTotal > 0 ? round($lateCount * 100 / $attendanceTotal, 2) : 0,
            ],
            'leave' => [
                'total_requests' => (int) ($leave['total_requests'] ?? 0),
                'pending_requests' => (int) ($leave['pending_requests'] ?? 0),
                'approved_requests' => (int) ($leave['approved_requests'] ?? 0),
            ],
            'overtime' => [
                'total_requests' => (int) ($overtime['total_requests'] ?? 0),
                'pending_requests' => (int) ($overtime['pending_requests'] ?? 0),
                'overtime_minutes' => (int) ($overtime['overtime_minutes'] ?? 0),
            ],
        ];
    }

    private function scopeWhere(string $employeeAlias, array $scope, string $mode): array
    {
        if ($scope['company']) {
            return ['sql' => '', 'params' => []];
        }
        $params = [];
        $clauses = [];
        if ($scope['department_ids'] !== []) {
            $placeholders = $this->placeholders($scope['department_ids'], 'scope_department');
            $clauses[] = $employeeAlias . '.department_id IN (' . $placeholders . ')';
            foreach ($scope['department_ids'] as $index => $id) {
                $params['scope_department_' . $index] = $id;
            }
        }
        if ($scope['employee_ids'] !== []) {
            $placeholders = $this->placeholders($scope['employee_ids'], 'scope_employee');
            $clauses[] = $employeeAlias . '.id IN (' . $placeholders . ')';
            foreach ($scope['employee_ids'] as $index => $id) {
                $params['scope_employee_' . $index] = $id;
            }
        }
        if ($scope['self_employee_id'] !== null) {
            $clauses[] = $employeeAlias . '.id = :self_employee_id';
            $params['self_employee_id'] = $scope['self_employee_id'];
        }
        if ($clauses === []) {
            return ['sql' => '1 = 0', 'params' => []];
        }
        return ['sql' => '(' . implode(' OR ', $clauses) . ')', 'params' => $params];
    }

    private function placeholders(array $values, string $prefix): string
    {
        $placeholders = [];
        foreach (array_keys($values) as $index) {
            $placeholders[] = ':' . $prefix . '_' . $index;
        }
        return implode(',', $placeholders);
    }
}
