<?php

class HrmModulesModel extends BaseModel
{
    public function contracts(
        int $employeeId,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null,
        ?string $employeeType = null
    ): array
    {
        $sql = 'SELECT c.*, e.employee_code, e.full_name
             FROM hop_dong c
             JOIN nhan_vien e ON e.id = c.employee_id
             WHERE (:all_employees = 1 OR c.employee_id = :employee_id)';
        $parameters = ['all_employees' => $employeeId === 0 ? 1 : 0, 'employee_id' => $employeeId];
        $sql .= $this->employeeScopeClause('e', $departmentIds, $scopeEmployeeIds, $parameters);
        if ($employeeType !== null && $employeeType !== 'all') {
            $sql .= ' AND e.employee_type = :employee_type';
            $parameters['employee_type'] = $employeeType;
        }
        $sql .= ' ORDER BY c.start_date DESC, c.id DESC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function saveContract(array $data): int
    {
        $employeeId = filter_var($data['employeeId'] ?? null, FILTER_VALIDATE_INT);
        $contractType = $this->text($data['contractType'] ?? null, 100);
        $contractNumber = $this->nullableText($data['contractNumber'] ?? null, 100);
        $startDate = $this->date($data['startDate'] ?? null);
        $endDate = $this->nullableDate($data['endDate'] ?? null);
        $basicSalary = filter_var($data['basicSalary'] ?? null, FILTER_VALIDATE_FLOAT);
        $hourlyRate = array_key_exists('hourlyRate', $data) && $data['hourlyRate'] !== null
            ? filter_var($data['hourlyRate'], FILTER_VALIDATE_FLOAT)
            : null;
        $hoursPerDay = array_key_exists('hoursPerDay', $data) && $data['hoursPerDay'] !== null
            ? filter_var($data['hoursPerDay'], FILTER_VALIDATE_FLOAT)
            : null;
        $hoursPerWeek = array_key_exists('hoursPerWeek', $data) && $data['hoursPerWeek'] !== null
            ? filter_var($data['hoursPerWeek'], FILTER_VALIDATE_FLOAT)
            : null;
        $status = $data['status'] ?? 'active';

        if (!$employeeId || $employeeId < 1 || $contractType === '') {
            throw new InvalidArgumentException('ThÃ´ng tin há»£p Ä‘á»“ng khÃ´ng há»£p lá»‡.');
        }
        if ($basicSalary === false || $basicSalary < 0) {
            throw new InvalidArgumentException('LÆ°Æ¡ng cÆ¡ báº£n khÃ´ng há»£p lá»‡.');
        }
        if (
            ($hourlyRate !== null && ($hourlyRate === false || $hourlyRate < 0))
            || ($hoursPerDay !== null && ($hoursPerDay === false || $hoursPerDay <= 0))
            || ($hoursPerWeek !== null && ($hoursPerWeek === false || $hoursPerWeek <= 0))
        ) {
            throw new InvalidArgumentException('Thông tin lương theo giờ hoặc giờ làm việc không hợp lệ.');
        }
        if (!in_array($status, ['active', 'expired', 'terminated'], true)) {
            throw new InvalidArgumentException('Tráº¡ng thÃ¡i há»£p Ä‘á»“ng khÃ´ng há»£p lá»‡.');
        }
        if ($endDate !== null && $endDate < $startDate) {
            throw new InvalidArgumentException('NgÃ y káº¿t thÃºc há»£p Ä‘á»“ng khÃ´ng há»£p lá»‡.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO hop_dong
                (employee_id, contract_type, contract_number, start_date, end_date,
                 basic_salary, hourly_rate, hours_per_day, hours_per_week, status)
             VALUES
                (:employee_id, :contract_type, :contract_number, :start_date, :end_date,
                 :basic_salary, :hourly_rate, :hours_per_day, :hours_per_week, :status)'
        );
        try {
            $statement->execute([
                'employee_id' => $employeeId,
                'contract_type' => $contractType,
                'contract_number' => $contractNumber,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'basic_salary' => $basicSalary,
                'hourly_rate' => $hourlyRate,
                'hours_per_day' => $hoursPerDay,
                'hours_per_week' => $hoursPerWeek,
                'status' => $status,
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new InvalidArgumentException('Sá»‘ há»£p Ä‘á»“ng Ä‘Ã£ tá»“n táº¡i hoáº·c nhÃ¢n viÃªn khÃ´ng há»£p lá»‡.');
            }
            throw $exception;
        }

        return (int) $this->pdo->lastInsertId();
    }

    public function salaryPeriods(
        int $employeeId,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null,
        bool $lockedOnly = false,
        ?string $employeeType = null
    ): array
    {
        $sql = 'SELECT s.*, e.employee_code, e.full_name
             FROM luong s
             JOIN nhan_vien e ON e.id = s.employee_id
             WHERE (:all_employees = 1 OR s.employee_id = :employee_id)';
        $parameters = ['all_employees' => $employeeId === 0 ? 1 : 0, 'employee_id' => $employeeId];
        if ($lockedOnly) {
            $sql .= ' AND s.status IN (\'locked\',\'paid\')';
        }
        if ($employeeType !== null && $employeeType !== 'all') {
            $sql .= ' AND e.employee_type = :employee_type';
            $parameters['employee_type'] = $employeeType;
        }
        $sql .= $this->employeeScopeClause('e', $departmentIds, $scopeEmployeeIds, $parameters);
        $sql .= ' ORDER BY s.period_start DESC, s.id DESC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function payrollReport(
        string $fromDate,
        string $toDate,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null
    ): array {
        $from = $this->date($fromDate);
        $to = $this->date($toDate);
        if ($to < $from) {
            throw new InvalidArgumentException('Khoáº£ng thá»i gian bÃ¡o cÃ¡o quá»¹ lÆ°Æ¡ng khÃ´ng há»£p lá»‡.');
        }

        $parameters = ['from_date' => $from, 'to_date' => $to];
        $sql = 'SELECT
                    COUNT(s.id) AS salary_records,
                    COUNT(DISTINCT s.employee_id) AS employees,
                    COALESCE(SUM(s.gross_salary), 0) AS gross_salary,
                    COALESCE(SUM(s.net_salary), 0) AS net_salary
                FROM luong s
                JOIN nhan_vien e ON e.id = s.employee_id
                WHERE s.period_start <= :to_date
                  AND s.period_end >= :from_date
                  AND s.status IN (\'locked\', \'paid\')';
        $sql .= $this->employeeScopeClause('e', $departmentIds, $scopeEmployeeIds, $parameters);
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        $report = $statement->fetch();
        if ($report === false) {
            throw new RuntimeException('KhÃ´ng thá»ƒ táº£i bÃ¡o cÃ¡o quá»¹ lÆ°Æ¡ng.');
        }

        return $report;
    }

    public function calculateSalary(
        int $employeeId,
        string $periodStart,
        string $periodEnd,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null
    ): int
    {
        $employeeId = $employeeId > 0 ? $employeeId : 0;
        $start = $this->date($periodStart);
        $end = $this->date($periodEnd);
        if ($end < $start) {
            throw new InvalidArgumentException('Ká»³ lÆ°Æ¡ng khÃ´ng há»£p lá»‡.');
        }

        $this->pdo->beginTransaction();
        try {
            $employeeParams = [
                'all_employees' => $employeeId === 0 ? 1 : 0,
                'employee_id' => $employeeId,
            ];
            $employeeSql = 'SELECT e.id, e.employee_type
                            FROM nhan_vien e
                            WHERE e.status = 1
                              AND (e.termination_date IS NULL OR e.termination_date > CURDATE())
                              AND (:all_employees = 1 OR e.id = :employee_id)'
                . $this->employeeScopeClause('e', $departmentIds, $scopeEmployeeIds, $employeeParams);
            $employeeStatement = $this->pdo->prepare($employeeSql);
            $employeeStatement->execute($employeeParams);
            $employees = $employeeStatement->fetchAll();

            $contract = $this->pdo->prepare(
                'SELECT basic_salary, hourly_rate, hours_per_day, hours_per_week
                 FROM hop_dong
                 WHERE employee_id = :employee_id
                   AND status = \'active\'
                   AND start_date <= :period_end
                   AND (end_date IS NULL OR end_date >= :period_start)
                 ORDER BY start_date DESC
                 LIMIT 1'
            );
            $workday = $this->pdo->prepare(
                'SELECT COUNT(DISTINCT work_date)
                 FROM cham_cong
                 WHERE employee_id = :employee_id
                   AND work_date BETWEEN :period_start AND :period_end
                   AND status = \'DA_HOAN_THANH\''
            );
            $parttimeWork = $this->pdo->prepare(
                'SELECT COALESCE(SUM(worked_minutes), 0)
                 FROM cham_cong
                 WHERE employee_id = :employee_id
                   AND work_date BETWEEN :period_start AND :period_end
                   AND status = \'DA_HOAN_THANH\'
                   AND check_in_at IS NOT NULL
                   AND check_out_at IS NOT NULL
                   AND worked_minutes > 0'
            );
            $overtime = $this->pdo->prepare(
                'SELECT COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(end_at, start_at))/3600), 0)
                 FROM don_tang_ca
                 WHERE employee_id = :employee_id
                   AND status = \'DA_DUYET\'
                   AND start_at >= :period_start
                   AND end_at <= :period_end'
            );

            $insert = $this->pdo->prepare(
                'INSERT INTO luong
                    (employee_id, period_start, period_end, base_salary,
                     hourly_rate, worked_hours, employee_type, workday_salary,
                     overtime_salary, allowance, bonus, deduction, insurance, tax,
                     gross_salary, net_salary, status)
                 VALUES
                    (:employee_id, :period_start, :period_end, :base_salary,
                     :hourly_rate, :worked_hours, :employee_type, :workday_salary,
                     :overtime_salary, 0, 0, 0, 0, 0,
                     :gross_salary, :net_salary, \'draft\')
                 ON DUPLICATE KEY UPDATE
                    base_salary = VALUES(base_salary),
                    hourly_rate = VALUES(hourly_rate),
                    worked_hours = VALUES(worked_hours),
                    employee_type = VALUES(employee_type),
                    workday_salary = VALUES(workday_salary),
                    overtime_salary = VALUES(overtime_salary),
                    gross_salary = VALUES(gross_salary),
                    net_salary = VALUES(net_salary),
                    updated_at = CURRENT_TIMESTAMP'
            );

            $count = 0;
            foreach ($employees as $employee) {
                $id = (int) $employee['id'];
                $locked = $this->pdo->prepare(
                    'SELECT id FROM luong
                     WHERE employee_id = :employee_id
                       AND period_start = :period_start
                       AND period_end = :period_end
                       AND status IN (\'locked\',\'paid\')
                     FOR UPDATE'
                );
                $locked->execute([
                    'employee_id' => $id,
                    'period_start' => $start,
                    'period_end' => $end,
                ]);
                if ($locked->fetchColumn() !== false) {
                    throw new InvalidArgumentException('KhÃ´ng thá»ƒ tÃ­nh láº¡i báº£ng lÆ°Æ¡ng Ä‘Ã£ khÃ³a hoáº·c Ä‘Ã£ thanh toÃ¡n.');
                }
                $contract->execute([
                    'employee_id' => $id,
                    'period_start' => $start,
                    'period_end' => $end,
                ]);
                $contractRecord = $contract->fetch();
                if ($contractRecord === false) {
                    $contractRecord = [];
                }
                $base = (float) ($contractRecord['basic_salary'] ?? 0);
                $employeeType = (string) $employee['employee_type'];
                $hourlyRate = null;
                $workedHours = null;

                if ($employeeType === 'PARTTIME') {
                    $hourlyRate = (float) ($contractRecord['hourly_rate'] ?? 0);
                    $parttimeWork->execute([
                        'employee_id' => $id,
                        'period_start' => $start,
                        'period_end' => $end,
                    ]);
                    $workedMinutes = (int) $parttimeWork->fetchColumn();
                    $workedHours = $workedMinutes / 60;
                    $workdaySalary = $workedHours * $hourlyRate;
                    $overtimeSalary = 0;
                } else {
                    $workday->execute([
                        'employee_id' => $id,
                        'period_start' => $start,
                        'period_end' => $end,
                    ]);
                    $workDays = (int) $workday->fetchColumn();
                    $workdaySalary = $workDays > 0 ? $base / 26 * $workDays : 0;

                    $overtime->execute([
                        'employee_id' => $id,
                        'period_start' => $start . ' 00:00:00',
                        'period_end' => $end . ' 23:59:59',
                    ]);
                    $overtimeHours = (float) $overtime->fetchColumn();
                    $overtimeSalary = $base / 26 / 8 * $overtimeHours * 1.5;
                }
                $gross = $workdaySalary + $overtimeSalary;

                $insert->execute([
                    'employee_id' => $id,
                    'period_start' => $start,
                    'period_end' => $end,
                    'base_salary' => $base,
                    'hourly_rate' => $hourlyRate,
                    'worked_hours' => $workedHours,
                    'employee_type' => $employeeType,
                    'workday_salary' => $workdaySalary,
                    'overtime_salary' => $overtimeSalary,
                    'gross_salary' => $gross,
                    'net_salary' => $gross,
                ]);
                $count++;
            }

            $this->pdo->commit();
            return $count;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function lockSalary(int $salaryId, int $approvedBy, ?int $approverEmployeeId): void
    {
        $this->pdo->beginTransaction();
        try {
            $salary = $this->pdo->prepare(
                'SELECT employee_id, status
                 FROM luong
                 WHERE id = :id
                 FOR UPDATE'
            );
            $salary->execute(['id' => $salaryId]);
            $record = $salary->fetch();
            if ($record === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y phiáº¿u lÆ°Æ¡ng.');
            }
            if ($approverEmployeeId !== null && (int) $record['employee_id'] === $approverEmployeeId) {
                throw new DomainException('Báº¡n khÃ´ng thá»ƒ duyá»‡t hoáº·c khÃ³a phiáº¿u lÆ°Æ¡ng cá»§a chÃ­nh mÃ¬nh.');
            }
            if (!in_array($record['status'], ['draft', 'reviewed'], true)) {
                throw new InvalidArgumentException('Phiáº¿u lÆ°Æ¡ng khÃ´ng thá»ƒ khÃ³a.');
            }

            $statement = $this->pdo->prepare(
                'UPDATE luong
                 SET status = \'locked\', locked_at = NOW(), approved_by = :approved_by, approved_at = NOW()
                 WHERE id = :id
                   AND status IN (\'draft\', \'reviewed\')'
            );
            $statement->execute(['approved_by' => $approvedBy, 'id' => $salaryId]);
            if ($statement->rowCount() === 0) {
                throw new InvalidArgumentException('Phiáº¿u lÆ°Æ¡ng khÃ´ng thá»ƒ khÃ³a.');
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function recruitmentList(?array $departmentIds = null): array
    {
        $sql = 'SELECT r.*, d.department_name AS department_name,
                    COUNT(c.id) AS candidate_count
             FROM tuyen_dung r
             LEFT JOIN phong_ban d ON d.id = r.department_id
             LEFT JOIN ung_vien c ON c.recruitment_id = r.id
             WHERE 1=1';
        $parameters = [];
        if ($departmentIds !== null) {
            if ($departmentIds === []) {
                return [];
            }
            $sql .= ' AND r.department_id IN ('
                . $this->placeholders('department_scope', $departmentIds, $parameters) . ')';
        }
        $sql .= ' GROUP BY r.id ORDER BY r.created_at DESC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function recruitmentDepartmentId(int $recruitmentId): ?int
    {
        $statement = $this->pdo->prepare(
            'SELECT department_id FROM tuyen_dung WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $recruitmentId]);
        $departmentId = $statement->fetchColumn();

        return $departmentId === false || $departmentId === null ? null : (int) $departmentId;
    }

    public function recruitmentExists(int $recruitmentId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM tuyen_dung WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $recruitmentId]);

        return $statement->fetchColumn() !== false;
    }

    public function recruitmentStatus(int $recruitmentId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT status FROM tuyen_dung WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $recruitmentId]);
        $status = $statement->fetchColumn();

        return $status === false ? null : (string) $status;
    }

    public function proposeRecruitment(array $data, int $actorUserId): int
    {
        $data['createdBy'] = $actorUserId;
        $this->pdo->beginTransaction();
        try {
            $id = $this->saveRecruitment($data);
            $this->insertRecruitmentWorkflowEvent($id, 'proposed', null, 'proposed', $actorUserId);
            $this->pdo->commit();

            return $id;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function transitionRecruitment(int $recruitmentId, string $decision, int $actorUserId): string
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'SELECT status, created_by
                 FROM tuyen_dung
                 WHERE id = :id
                 FOR UPDATE'
            );
            $statement->execute(['id' => $recruitmentId]);
            $request = $statement->fetch();
            if ($request === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y Ä‘á» xuáº¥t tuyá»ƒn dá»¥ng.');
            }
            if ((int) ($request['created_by'] ?? 0) === $actorUserId) {
                throw new DomainException('KhÃ´ng thá»ƒ tá»± xem xÃ©t hoáº·c phÃª duyá»‡t Ä‘á» xuáº¥t tuyá»ƒn dá»¥ng.');
            }

            $currentStatus = (string) $request['status'];
            $nextStatus = null;
            $eventAction = null;
            if ($currentStatus === 'proposed' && $decision === 'review') {
                $nextStatus = 'reviewed';
                $eventAction = 'reviewed';
            } elseif ($currentStatus === 'proposed' && $decision === 'reject') {
                $nextStatus = 'rejected';
                $eventAction = 'rejected';
            } elseif ($currentStatus === 'reviewed' && $decision === 'approve') {
                $nextStatus = 'open';
                $eventAction = 'approved';
            } elseif ($currentStatus === 'reviewed' && $decision === 'reject') {
                $nextStatus = 'rejected';
                $eventAction = 'rejected';
            }
            if ($nextStatus === null || $eventAction === null) {
                throw new InvalidArgumentException('Thao tÃ¡c khÃ´ng phÃ¹ há»£p vá»›i bÆ°á»›c tuyá»ƒn dá»¥ng hiá»‡n táº¡i.');
            }

            $update = $this->pdo->prepare(
                'UPDATE tuyen_dung SET status = :status WHERE id = :id'
            );
            $update->execute(['status' => $nextStatus, 'id' => $recruitmentId]);
            $this->insertRecruitmentWorkflowEvent(
                $recruitmentId,
                $eventAction,
                $currentStatus,
                $nextStatus,
                $actorUserId
            );
            $this->pdo->commit();

            return $nextStatus;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function saveRecruitment(array $data): int
    {
        $positionName = $this->text($data['positionName'] ?? null, 150);
        $rawDepartmentId = $data['departmentId'] ?? null;
        $departmentId = $rawDepartmentId === null || $rawDepartmentId === ''
            ? null
            : filter_var($rawDepartmentId, FILTER_VALIDATE_INT);
        $quantity = filter_var($data['quantity'] ?? null, FILTER_VALIDATE_INT);
        $description = $this->nullableText($data['description'] ?? null, 65535);
        $createdBy = filter_var($data['createdBy'] ?? null, FILTER_VALIDATE_INT);

        if ($positionName === '' || !$quantity || $quantity < 1 || !$createdBy || $createdBy < 1) {
            throw new InvalidArgumentException('ThÃ´ng tin vá»‹ trÃ­ tuyá»ƒn dá»¥ng khÃ´ng há»£p lá»‡.');
        }
        if ($departmentId === false || $departmentId === null || $departmentId < 1) {
            throw new InvalidArgumentException('PhÃ²ng ban tuyá»ƒn dá»¥ng khÃ´ng há»£p lá»‡.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO tuyen_dung
                (position_name, department_id, quantity, description, status, created_by)
             VALUES
                (:position_name, :department_id, :quantity, :description, \'proposed\', :created_by)'
        );
        $statement->execute([
            'position_name' => $positionName,
            'department_id' => $departmentId,
            'quantity' => $quantity,
            'description' => $description,
            'created_by' => $createdBy ?: null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function cancelRecruitment(int $recruitmentId, int $actorUserId): void
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'UPDATE tuyen_dung
                 SET status = \'cancelled\'
                 WHERE id = :id AND status = \'open\''
            );
            $statement->execute(['id' => $recruitmentId]);
            if ($statement->rowCount() === 0) {
                throw new InvalidArgumentException('Chá»‰ cÃ³ thá»ƒ há»§y vá»‹ trÃ­ Ä‘ang tuyá»ƒn dá»¥ng.');
            }
            $this->insertRecruitmentWorkflowEvent(
                $recruitmentId,
                'cancelled',
                'open',
                'cancelled',
                $actorUserId
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function closeRecruitment(int $recruitmentId, int $actorUserId): void
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'UPDATE tuyen_dung
                 SET status = \'closed\'
                 WHERE id = :id AND status = \'open\''
            );
            $statement->execute(['id' => $recruitmentId]);
            if ($statement->rowCount() === 0) {
                throw new InvalidArgumentException('Chá»‰ cÃ³ thá»ƒ Ä‘Ã³ng vá»‹ trÃ­ Ä‘ang tuyá»ƒn dá»¥ng.');
            }
            $this->insertRecruitmentWorkflowEvent(
                $recruitmentId,
                'closed',
                'open',
                'closed',
                $actorUserId
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function insertRecruitmentWorkflowEvent(
        int $recruitmentId,
        string $action,
        ?string $stageFrom,
        string $stageTo,
        int $actorUserId
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO su_kien_quy_trinh
                (workflow_type, workflow_id, action, stage_from, stage_to, actor_user_id)
             VALUES
                (\'recruitment\', :workflow_id, :action, :stage_from, :stage_to, :actor_user_id)'
        );
        $statement->execute([
            'workflow_id' => $recruitmentId,
            'action' => $action,
            'stage_from' => $stageFrom,
            'stage_to' => $stageTo,
            'actor_user_id' => $actorUserId,
        ]);
    }

    public function candidates(int $recruitmentId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM ung_vien
             WHERE recruitment_id = :recruitment_id
             ORDER BY created_at DESC'
        );
        $statement->execute(['recruitment_id' => $recruitmentId]);

        return $statement->fetchAll();
    }

    public function candidateRecruitmentId(int $candidateId): ?int
    {
        $statement = $this->pdo->prepare(
            'SELECT recruitment_id FROM ung_vien WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $candidateId]);
        $recruitmentId = $statement->fetchColumn();

        return $recruitmentId === false ? null : (int) $recruitmentId;
    }

    public function saveCandidate(array $data): int
    {
        $recruitmentId = filter_var($data['recruitmentId'] ?? null, FILTER_VALIDATE_INT);
        $fullName = $this->text($data['fullName'] ?? null, 150);
        $email = $this->nullableText($data['email'] ?? null, 190);
        $phone = $this->nullableText($data['phone'] ?? null, 30);
        $cvUrl = $this->nullableText($data['cvUrl'] ?? null, 255);
        $status = $data['status'] ?? 'new';
        $interviewAt = $this->nullableDateTime($data['interviewAt'] ?? null);
        $evaluation = $this->nullableText($data['evaluation'] ?? null, 65535);

        if (!$recruitmentId || $recruitmentId < 1 || $fullName === '') {
            throw new InvalidArgumentException('ThÃ´ng tin á»©ng viÃªn khÃ´ng há»£p lá»‡.');
        }
        if (!in_array($status, ['new', 'screening', 'interview', 'offered', 'hired', 'rejected'], true)) {
            throw new InvalidArgumentException('Tráº¡ng thÃ¡i á»©ng viÃªn khÃ´ng há»£p lá»‡.');
        }
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Email á»©ng viÃªn khÃ´ng há»£p lá»‡.');
        }

        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (array_key_exists('id', $data) && ($id === false || $id === null || $id < 1)) {
            throw new InvalidArgumentException('á»¨ng viÃªn khÃ´ng há»£p lá»‡.');
        }
        if ($id !== false && $id !== null) {
            $statement = $this->pdo->prepare(
                'UPDATE ung_vien
                 SET recruitment_id = :recruitment_id,
                     full_name = :full_name,
                     email = :email,
                     phone = :phone,
                     cv_url = :cv_url,
                     status = :status,
                     interview_at = :interview_at,
                     evaluation = :evaluation
                 WHERE id = :id'
            );
            $statement->execute([
                'recruitment_id' => $recruitmentId,
                'full_name' => $fullName,
                'email' => $email,
                'phone' => $phone,
                'cv_url' => $cvUrl,
                'status' => $status,
                'interview_at' => $interviewAt,
                'evaluation' => $evaluation,
                'id' => $id,
            ]);

            return (int) $id;
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO ung_vien
                (recruitment_id, full_name, email, phone, cv_url, status, interview_at, evaluation)
             VALUES
                (:recruitment_id, :full_name, :email, :phone, :cv_url, :status, :interview_at, :evaluation)'
        );
        $statement->execute([
            'recruitment_id' => $recruitmentId,
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'cv_url' => $cvUrl,
            'status' => $status,
            'interview_at' => $interviewAt,
            'evaluation' => $evaluation,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function deleteCandidate(int $candidateId): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM ung_vien WHERE id = :id');
        $statement->execute(['id' => $candidateId]);

        return $statement->rowCount() > 0;
    }

    public function saveReward(array $data, int $createdBy): int
    {
        $employeeId = filter_var($data['employeeId'] ?? null, FILTER_VALIDATE_INT);
        $title = $this->text($data['title'] ?? null, 200);
        $achievement = $this->nullableText($data['achievement'] ?? null, 65535);
        $amount = filter_var($data['amount'] ?? 0, FILTER_VALIDATE_FLOAT);
        $date = $this->date($data['decisionDate'] ?? null);
        if (!$employeeId || $title === '' || $amount === false || $amount < 0) {
            throw new InvalidArgumentException('ThÃ´ng tin khen thÆ°á»Ÿng khÃ´ng há»£p lá»‡.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO khen_thuong
                (employee_id, decision_title, achievement, reward_amount, decision_date, created_by)
             VALUES
                (:employee_id, :title, :achievement, :amount, :decision_date, :created_by)'
        );
        $statement->execute([
            'employee_id' => $employeeId,
            'title' => $title,
            'achievement' => $achievement,
            'amount' => $amount,
            'decision_date' => $date,
            'created_by' => $createdBy,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function saveDisciplinary(array $data, int $createdBy): int
    {
        $employeeId = filter_var($data['employeeId'] ?? null, FILTER_VALIDATE_INT);
        $title = $this->text($data['title'] ?? null, 200);
        $description = $this->nullableText($data['description'] ?? null, 65535);
        $action = $this->text($data['action'] ?? null, 200);
        $date = $this->date($data['decisionDate'] ?? null);
        if (!$employeeId || $title === '' || $action === '') {
            throw new InvalidArgumentException('ThÃ´ng tin ká»· luáº­t khÃ´ng há»£p lá»‡.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO ky_luat
                (employee_id, violation_title, violation_description, disciplinary_action, decision_date, created_by)
             VALUES
                (:employee_id, :title, :description, :action, :decision_date, :created_by)'
        );
        $statement->execute([
            'employee_id' => $employeeId,
            'title' => $title,
            'description' => $description,
            'action' => $action,
            'decision_date' => $date,
            'created_by' => $createdBy,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function rewardsAndDisciplinary(
        int $employeeId,
        ?array $departmentIds = null,
        ?array $scopeEmployeeIds = null
    ): array
    {
        $scope1 = [
            'all_employees_1' => $employeeId === 0 ? 1 : 0,
            'employee_id_1' => $employeeId,
        ];
        $scope2 = [
            'all_employees_2' => $employeeId === 0 ? 1 : 0,
            'employee_id_2' => $employeeId,
        ];
        $scopeClause1 = $this->employeeScopeClause(
            'er',
            $departmentIds,
            $scopeEmployeeIds,
            $scope1,
            'reward_scope'
        );
        $scopeClause2 = $this->employeeScopeClause(
            'ed',
            $departmentIds,
            $scopeEmployeeIds,
            $scope2,
            'disciplinary_scope'
        );
        $sql = 'SELECT
                    (SELECT COUNT(*) FROM khen_thuong r
                     JOIN nhan_vien er ON er.id = r.employee_id
                     WHERE (:all_employees_1 = 1 OR r.employee_id = :employee_id_1)'
            . $scopeClause1 . ') AS reward_count,
                    (SELECT COUNT(*) FROM ky_luat d
                     JOIN nhan_vien ed ON ed.id = d.employee_id
                     WHERE (:all_employees_2 = 1 OR d.employee_id = :employee_id_2)'
            . $scopeClause2 . ') AS disciplinary_count';
        $statement = $this->pdo->prepare($sql);
        $statement->execute(array_merge($scope1, $scope2));

        return $statement->fetch();
    }

    private function text(mixed $value, int $maxLength): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = trim($value);
        if ($value === '' || lumicineUtf8Length($value) > $maxLength) {
            return '';
        }
        return $value;
    }

    private function nullableText(mixed $value, int $maxLength): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Ná»™i dung khÃ´ng há»£p lá»‡.');
        }
        $value = trim($value);
        if (lumicineUtf8Length($value) > $maxLength) {
            throw new InvalidArgumentException('Ná»™i dung quÃ¡ dÃ i.');
        }
        return $value;
    }

    private function date(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new InvalidArgumentException('NgÃ y khÃ´ng há»£p lá»‡.');
        }
        $parts = explode('-', $value);
        if (!checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
            throw new InvalidArgumentException('NgÃ y khÃ´ng há»£p lá»‡.');
        }
        return $value;
    }

    private function nullableDate(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : $this->date($value);
    }

    private function nullableDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value) !== 1) {
            throw new InvalidArgumentException('Thá»i gian phá»ng váº¥n khÃ´ng há»£p lá»‡.');
        }
        return str_replace('T', ' ', substr($value, 0, 16) . ':00');
    }

    private function employeeScopeClause(
        string $alias,
        ?array $departmentIds,
        ?array $scopeEmployeeIds,
        array &$parameters,
        string $prefix = 'scope'
    ): string {
        if ($departmentIds === null && $scopeEmployeeIds === null) {
            return '';
        }
        $conditions = [];
        if (is_array($departmentIds) && $departmentIds !== []) {
            $conditions[] = $alias . '.department_id IN ('
                . $this->placeholders($prefix . '_department', $departmentIds, $parameters) . ')';
        }
        if (is_array($scopeEmployeeIds) && $scopeEmployeeIds !== []) {
            $conditions[] = $alias . '.id IN ('
                . $this->placeholders($prefix . '_employee', $scopeEmployeeIds, $parameters) . ')';
        }

        return $conditions === [] ? ' AND 1=0' : ' AND (' . implode(' OR ', $conditions) . ')';
    }

    private function placeholders(string $prefix, array $values, array &$parameters): string
    {
        $placeholders = [];
        foreach (array_values(array_unique(array_map('intval', $values))) as $index => $value) {
            $name = $prefix . '_' . $index;
            $placeholders[] = ':' . $name;
            $parameters[$name] = $value;
        }

        return implode(', ', $placeholders);
    }
}
