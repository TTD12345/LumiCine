<?php

require_once __DIR__ . '/NotificationModel.php';

class SchedulePlanner extends BaseModel
{
    private const MAX_RANGE_DAYS = 31;
    private const MAX_PLAN_ASSIGNMENTS = 2000;
    private const RULE_DEFINITIONS = [
        'QT001' => [
            'name' => 'PhÃ¢n ca theo chá»©c vá»¥',
            'type' => 'mandatory',
            'scope' => 'Chá»©c vá»¥ Â· phÃ²ng ban Â· ca',
            'description' => 'Chá»‰ chá»n chá»©c vá»¥ Ä‘Æ°á»£c khai bÃ¡o trong quy táº¯c ca cá»§a phÃ²ng ban.',
            'target' => 'auto-rule-form',
        ],
        'QT002' => [
            'name' => 'PhÃ¢n ca theo phÃ²ng ban',
            'type' => 'mandatory',
            'scope' => 'PhÃ²ng ban Â· ca',
            'description' => 'Chá»‰ dÃ¹ng ca Ä‘Æ°á»£c cáº¥u hÃ¬nh cho phÃ²ng ban tÆ°Æ¡ng á»©ng.',
            'target' => 'auto-rule-form',
        ],
        'QT003' => [
            'name' => 'KhÃ´ng trÃ¹ng lá»‹ch',
            'type' => 'mandatory',
            'scope' => 'ToÃ n cÃ´ng ty',
            'description' => 'Kiá»ƒm tra lá»‹ch Ä‘Ã£ xÃ¡c nháº­n vÃ  báº£n dá»± kiáº¿n, bao gá»“m ca qua Ä‘Ãªm.',
            'target' => null,
        ],
        'QT004' => [
            'name' => 'Nghá»‰ phÃ©p Ä‘Ã£ duyá»‡t',
            'type' => 'mandatory',
            'scope' => 'ToÃ n cÃ´ng ty',
            'description' => 'Cháº·n lá»‹ch chá»“ng lÃªn Ä‘Æ¡n nghá»‰ phÃ©p cÃ³ tráº¡ng thÃ¡i Ä‘Ã£ duyá»‡t.',
            'target' => null,
        ],
        'QT005' => [
            'name' => 'Giá»›i háº¡n giá» lÃ m',
            'type' => 'mandatory',
            'scope' => 'ToÃ n cÃ´ng ty',
            'description' => 'Ãp dá»¥ng giá»›i háº¡n giá»/ngÃ y vÃ  giá»/tuáº§n khi Ä‘Æ°á»£c cáº¥u hÃ¬nh.',
            'target' => 'auto-policy-qt005',
        ],
        'QT006' => [
            'name' => 'Nghá»‰ tá»‘i thiá»ƒu giá»¯a ca',
            'type' => 'mandatory',
            'scope' => 'ToÃ n cÃ´ng ty',
            'description' => 'Kiá»ƒm tra thá»i gian nghá»‰ giá»¯a cÃ¡c ca, ká»ƒ cáº£ lá»‹ch qua Ä‘Ãªm.',
            'target' => 'auto-policy-qt006',
        ],
        'QT007' => [
            'name' => 'Tráº¡ng thÃ¡i nhÃ¢n viÃªn',
            'type' => 'mandatory',
            'scope' => 'ToÃ n cÃ´ng ty',
            'description' => 'KhÃ´ng chá»n nhÃ¢n viÃªn ngá»«ng hoáº¡t Ä‘á»™ng hoáº·c Ä‘Ã£ Ä‘áº¿n ngÃ y nghá»‰ viá»‡c.',
            'target' => null,
        ],
        'QT008' => [
            'name' => 'Sá»‘ lÆ°á»£ng nhÃ¢n sá»±',
            'type' => 'mandatory',
            'scope' => 'PhÃ²ng ban Â· ca',
            'description' => 'Bá»• sung Ä‘áº¿n má»©c tá»‘i thiá»ƒu, cáº£nh bÃ¡o thiáº¿u vÃ  khÃ´ng vÆ°á»£t má»©c tá»‘i Ä‘a.',
            'target' => 'auto-rule-form',
        ],
        'QT009' => [
            'name' => 'PhÃ¢n ca cÃ´ng báº±ng',
            'type' => 'priority',
            'scope' => 'ToÃ n cÃ´ng ty',
            'description' => 'Æ¯u tiÃªn nhÃ¢n viÃªn cÃ³ Ã­t ca hÆ¡n trong ká»³ vÃ  trong tuáº§n.',
            'target' => null,
        ],
        'QT010' => [
            'name' => 'CÃ¢n báº±ng giá» lÃ m',
            'type' => 'priority',
            'scope' => 'ToÃ n cÃ´ng ty',
            'description' => 'Æ¯u tiÃªn sá»‘ giá» trong tuáº§n tháº¥p hÆ¡n, sau Ä‘Ã³ Ä‘áº¿n tá»•ng giá» trong ká»³.',
            'target' => null,
        ],
        'QT011' => [
            'name' => 'Æ¯u tiÃªn nguyá»‡n vá»ng',
            'type' => 'priority',
            'scope' => 'NhÃ¢n viÃªn Â· ca',
            'description' => 'Chá»‰ Ã¡p dá»¥ng khi há»‡ thá»‘ng cÃ³ dá»¯ liá»‡u nguyá»‡n vá»ng ca.',
            'target' => null,
        ],
        'QT012' => [
            'name' => 'Háº¡n cháº¿ ca Ä‘Ãªm liÃªn tiáº¿p',
            'type' => 'priority',
            'scope' => 'ToÃ n cÃ´ng ty',
            'description' => 'Æ¯u tiÃªn ngÆ°á»i cÃ³ Ã­t ca Ä‘Ãªm liÃªn tiáº¿p; cÃ³ thá»ƒ Ä‘áº·t má»©c tá»‘i Ä‘a.',
            'target' => 'auto-policy-qt012',
        ],
    ];

    public function configuration(): array
    {
        $shiftTypes = $this->pdo->query(
            'SELECT id, shift_name AS name, start_at AS start, end_at AS end,
                    break_start_at AS break_start, break_end_at AS break_end,
                    status AS active
             FROM ca_lam_viec ORDER BY start_at, id'
        )->fetchAll();
        $departments = $this->pdo->query(
            'SELECT id, department_name AS name
             FROM phong_ban WHERE status = 1 ORDER BY department_name'
        )->fetchAll();
        $positions = $this->pdo->query(
            'SELECT DISTINCT position_title FROM nhan_vien
             WHERE position_title IS NOT NULL AND TRIM(position_title) <> \'\'
             ORDER BY position_title'
        )->fetchAll(PDO::FETCH_COLUMN);
        $rules = $this->pdo->query(
            'SELECT r.id, r.shift_id AS shift_id, r.department_id AS department_id,
                    r.min_staff, r.max_staff, r.status AS active,
                    s.shift_name AS shift_name, s.start_at AS start, s.end_at AS end,
                    d.department_name AS department
             FROM yeu_cau_ca r
             INNER JOIN ca_lam_viec s ON s.id = r.shift_id
             INNER JOIN phong_ban d ON d.id = r.department_id
             ORDER BY s.start_at, d.department_name'
        )->fetchAll();
        $rulePositions = $this->pdo->query(
            'SELECT requirement_id, position_title FROM vi_tri_yeu_cau_ca
             ORDER BY position_title'
        )->fetchAll();
        $positionsByRule = [];
        foreach ($rulePositions as $row) {
            $positionsByRule[(int) $row['requirement_id']][] = $row['position_title'];
        }
        foreach ($rules as &$rule) {
            $rule['id'] = (int) $rule['id'];
            $rule['shift_id'] = (int) $rule['shift_id'];
            $rule['department_id'] = (int) $rule['department_id'];
            $rule['min_staff'] = (int) $rule['min_staff'];
            $rule['max_staff'] = (int) $rule['max_staff'];
            $rule['active'] = (int) $rule['active'] === 1;
            $rule['positions'] = $positionsByRule[$rule['id']] ?? [];
        }
        unset($rule);

        $policy = $this->getPolicy();
        $ruleSettings = $this->getRuleSettings();
        return [
            'shiftTypes' => $shiftTypes,
            'departments' => $departments,
            'positions' => $positions,
            'rules' => $rules,
            'policy' => $policy,
            'ruleCatalog' => $this->buildRuleCatalog($rules, $policy, $ruleSettings),
        ];
    }

    public function saveRequirement(array $data): array
    {
        $shiftId = filter_var($data['shiftId'] ?? null, FILTER_VALIDATE_INT);
        $departmentId = filter_var($data['departmentId'] ?? null, FILTER_VALIDATE_INT);
        $minimum = filter_var($data['minStaff'] ?? null, FILTER_VALIDATE_INT);
        $maximum = filter_var($data['maxStaff'] ?? null, FILTER_VALIDATE_INT);
        $positions = $data['positions'] ?? [];
        if (
            !$shiftId || $shiftId < 1 || !$departmentId || $departmentId < 1
            || $minimum === false || $minimum < 0
            || !$maximum || $maximum < 1 || $maximum > 200
            || $minimum > $maximum || !is_array($positions)
            || count($positions) > 100
        ) {
            throw new InvalidArgumentException('Quy táº¯c nhÃ¢n sá»± theo ca khÃ´ng há»£p lá»‡.');
        }

        $shift = $this->pdo->prepare(
            'SELECT id FROM ca_lam_viec WHERE id = :id AND status = 1'
        );
        $shift->execute(['id' => $shiftId]);
        if ($shift->fetchColumn() === false) {
            throw new InvalidArgumentException('Ca lÃ m viá»‡c khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ ngá»«ng hoáº¡t Ä‘á»™ng.');
        }
        $department = $this->pdo->prepare(
            'SELECT id FROM phong_ban WHERE id = :id AND status = 1'
        );
        $department->execute(['id' => $departmentId]);
        if ($department->fetchColumn() === false) {
            throw new InvalidArgumentException('PhÃ²ng ban khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ ngá»«ng hoáº¡t Ä‘á»™ng.');
        }

        $validPositions = $this->pdo->query(
            'SELECT DISTINCT position_title FROM nhan_vien
             WHERE position_title IS NOT NULL AND TRIM(position_title) <> \'\''
        )->fetchAll(PDO::FETCH_COLUMN);
        $positions = array_values(array_unique(array_filter(
            $positions,
            static fn ($position): bool => is_string($position) && in_array($position, $validPositions, true)
        )));
        if (count($positions) !== count($data['positions'])) {
            throw new InvalidArgumentException('Danh sÃ¡ch chá»©c vá»¥ khÃ´ng há»£p lá»‡ hoáº·c Ä‘Ã£ thay Ä‘á»•i.');
        }

        $this->pdo->beginTransaction();
        try {
            $save = $this->pdo->prepare(
                'INSERT INTO yeu_cau_ca
                    (shift_id, department_id, min_staff, max_staff, status)
                 VALUES (:shift_id, :department_id, :min_staff, :max_staff, 1)
                 ON DUPLICATE KEY UPDATE
                    min_staff = VALUES(min_staff),
                    max_staff = VALUES(max_staff),
                    status = 1'
            );
            $save->execute([
                'shift_id' => $shiftId,
                'department_id' => $departmentId,
                'min_staff' => $minimum,
                'max_staff' => $maximum,
            ]);
            $requirementId = (int) $this->pdo->lastInsertId();
            if ($requirementId === 0) {
                $find = $this->pdo->prepare(
                    'SELECT id FROM yeu_cau_ca
                     WHERE shift_id = :shift_id AND department_id = :department_id'
                );
                $find->execute(['shift_id' => $shiftId, 'department_id' => $departmentId]);
                $requirementId = (int) $find->fetchColumn();
            }
            $removePositions = $this->pdo->prepare(
                'DELETE FROM vi_tri_yeu_cau_ca WHERE requirement_id = :id'
            );
            $removePositions->execute(['id' => $requirementId]);
            $addPosition = $this->pdo->prepare(
                'INSERT INTO vi_tri_yeu_cau_ca (requirement_id, position_title)
                 VALUES (:requirement_id, :position)'
            );
            foreach ($positions as $position) {
                $addPosition->execute(['requirement_id' => $requirementId, 'position' => $position]);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return $this->configuration();
    }

    public function deleteRequirement(int $id): array
    {
        return $this->setRequirementStatus($id, false);
    }

    public function setRequirementStatus(int $id, bool $active): array
    {
        if ($id < 1) {
            throw new InvalidArgumentException('Quy táº¯c phÃ¢n ca khÃ´ng há»£p lá»‡.');
        }
        $statement = $this->pdo->prepare(
            'UPDATE yeu_cau_ca SET status = :active WHERE id = :id'
        );
        $statement->execute(['active' => $active ? 1 : 0, 'id' => $id]);
        if ($statement->rowCount() === 0) {
            $exists = $this->pdo->prepare(
                'SELECT 1 FROM yeu_cau_ca WHERE id = :id'
            );
            $exists->execute(['id' => $id]);
            if ($exists->fetchColumn() === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y quy táº¯c phÃ¢n ca.');
            }
        }
        return $this->configuration();
    }

    public function savePolicy(array $data): array
    {
        $daily = $this->parseHours($data['maxDailyHours'] ?? null, 'giá» tá»‘i Ä‘a trong ngÃ y');
        $weekly = $this->parseHours($data['maxWeeklyHours'] ?? null, 'giá» tá»‘i Ä‘a trong tuáº§n');
        $rest = $this->parseHours($data['minRestHours'] ?? 0, 'thá»i gian nghá»‰ tá»‘i thiá»ƒu');
        $maxConsecutiveNights = $data['maxConsecutiveNights'] ?? null;
        if ($maxConsecutiveNights === '') {
            $maxConsecutiveNights = null;
        }
        if ($maxConsecutiveNights !== null) {
            $maxConsecutiveNights = filter_var($maxConsecutiveNights, FILTER_VALIDATE_INT);
        }
        if (
            ($daily !== null && ($daily < 1 || $daily > 24))
            || ($weekly !== null && ($weekly < 1 || $weekly > 168))
            || $rest < 0 || $rest > 48
            || ($maxConsecutiveNights !== null && (
                $maxConsecutiveNights === false
                || $maxConsecutiveNights < 1
                || $maxConsecutiveNights > 14
            ))
        ) {
            throw new InvalidArgumentException('Giá»›i háº¡n giá» lÃ m hoáº·c thá»i gian nghá»‰ khÃ´ng há»£p lá»‡.');
        }
        if ($daily !== null && $weekly !== null && $daily > $weekly) {
            throw new InvalidArgumentException('Giá»›i háº¡n giá» trong ngÃ y khÃ´ng thá»ƒ lá»›n hÆ¡n giá»›i háº¡n trong tuáº§n.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE chinh_sach_ca_lam_viec
             SET max_daily_minutes = :daily, max_weekly_minutes = :weekly,
                 min_rest_minutes = :rest, max_consecutive_nights = :max_nights
             WHERE id = 1'
        );
        $statement->execute([
            'daily' => $daily === null ? null : (int) round($daily * 60),
            'weekly' => $weekly === null ? null : (int) round($weekly * 60),
            'rest' => (int) round($rest * 60),
            'max_nights' => $maxConsecutiveNights,
        ]);
        return $this->configuration();
    }

    public function saveRuleSettings(array $data): array
    {
        $code = $data['code'] ?? null;
        $enabled = $data['enabled'] ?? null;
        $priorityOrder = filter_var($data['priorityOrder'] ?? null, FILTER_VALIDATE_INT);
        if (
            !is_string($code)
            || !in_array($code, ['QT009', 'QT010', 'QT012'], true)
            || !is_bool($enabled)
            || $priorityOrder === false
            || $priorityOrder < 1
            || $priorityOrder > 99
        ) {
            throw new InvalidArgumentException('Cáº¥u hÃ¬nh quy táº¯c Æ°u tiÃªn khÃ´ng há»£p lá»‡.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE cau_hinh_quy_tac_ca
             SET status = :enabled, priority_order = :priority_order
             WHERE rule_code = :code'
        );
        $statement->execute([
            'enabled' => $enabled ? 1 : 0,
            'priority_order' => $priorityOrder,
            'code' => $code,
        ]);
        if ($statement->rowCount() === 0) {
            $exists = $this->pdo->prepare(
                'SELECT 1 FROM cau_hinh_quy_tac_ca WHERE rule_code = :code'
            );
            $exists->execute(['code' => $code]);
            if ($exists->fetchColumn() === false) {
                throw new RuntimeException('ChÆ°a Ã¡p dá»¥ng migration quáº£n lÃ½ quy táº¯c phÃ¢n ca.');
            }
        }
        return $this->configuration();
    }

    public function preview(array $request): array
    {
        $criteria = $this->validateCriteria($request);
        $context = $this->loadContext($criteria);
        $engine = new SchedulePlanningEngine();
        $result = $engine->plan(
            $criteria['from_date'],
            $criteria['to_date'],
            $context['rules'],
            $context['employees'],
            $context['events'],
            $context['leaves'],
            $context['policy'],
            $context['priority_rules']
        );
        foreach ($result['assignments'] as &$assignment) {
            $assignment['location'] = $criteria['location'];
        }
        unset($assignment);

        return [
            'criteria' => $criteria,
            'assignments' => $result['assignments'],
            'shortages' => $result['shortages'],
            'issues' => $result['issues'],
            'coverage' => $result['coverage'],
            'policy' => $context['policy'],
            'summary' => [
                'planned' => count($result['assignments']),
                'shortage_slots' => array_sum(array_column($result['shortages'], 'missing')),
                'warnings' => count($result['issues']),
            ],
        ];
    }

    public function confirm(array $request): array
    {
        $criteria = $this->validateCriteria($request);
        $assignments = $request['assignments'] ?? null;
        if (!is_array($assignments) || count($assignments) > self::MAX_PLAN_ASSIGNMENTS) {
            throw new InvalidArgumentException('Danh sÃ¡ch ca dá»± kiáº¿n khÃ´ng há»£p lá»‡.');
        }
        if ($assignments === []) {
            throw new InvalidArgumentException('KhÃ´ng cÃ³ ca há»£p lá»‡ Ä‘á»ƒ lÆ°u.');
        }

        $this->pdo->beginTransaction();
        try {
            $employeeIds = [];
            foreach ($assignments as $assignment) {
                if (!is_array($assignment)) {
                    throw new InvalidArgumentException('Má»™t ca dá»± kiáº¿n khÃ´ng há»£p lá»‡.');
                }
                $employeeId = filter_var($assignment['employeeId'] ?? null, FILTER_VALIDATE_INT);
                if (!$employeeId || $employeeId < 1) {
                    throw new InvalidArgumentException('NhÃ¢n viÃªn trong ca dá»± kiáº¿n khÃ´ng há»£p lá»‡.');
                }
                $employeeIds[] = $employeeId;
            }
            $employeeIds = array_values(array_unique($employeeIds));
            sort($employeeIds, SORT_NUMERIC);
            $lockEmployeeRows = $this->pdo->prepare(
                'SELECT id FROM nhan_vien WHERE id = :id FOR UPDATE'
            );
            foreach ($employeeIds as $employeeId) {
                $lockEmployeeRows->execute(['id' => $employeeId]);
                if ($lockEmployeeRows->fetchColumn() === false) {
                    throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y má»™t há»“ sÆ¡ nhÃ¢n viÃªn trong lá»‹ch dá»± kiáº¿n.');
                }
            }

            $context = $this->loadContext($criteria, true);
            $employeesById = [];
            foreach ($context['employees'] as $employee) {
                $employeesById[(int) $employee['id']] = $employee;
            }
            $rulesByDepartmentShift = [];
            foreach ($context['rules'] as $rule) {
                $rulesByDepartmentShift[(int) $rule['department_id'] . ':' . (int) $rule['shift_id']] = $rule;
            }

            $engine = new SchedulePlanningEngine();
            $existingRequirementCounts = [];
            foreach ($context['events'] as $events) {
                foreach ($events as $event) {
                    if (($event['source'] ?? '') !== 'assignment') {
                        continue;
                    }
                    $key = $event['date'] . ':' . (int) $event['shift_id']
                        . ':' . (int) $event['department_id'];
                    $existingRequirementCounts[$key] = ($existingRequirementCounts[$key] ?? 0) + 1;
                }
            }
            $perRuleDateCounts = [];
            $insert = $this->pdo->prepare(
                'INSERT INTO phan_ca (employee_id, shift_id, work_date, location, status)
                 VALUES (:employee_id, :shift_id, :work_date, :location, \'DA_PHAN\')'
            );
            $seenEmployees = [];
            foreach ($assignments as $assignment) {
                $date = $assignment['date'] ?? null;
                $shiftId = filter_var($assignment['shiftId'] ?? null, FILTER_VALIDATE_INT);
                $departmentId = filter_var($assignment['departmentId'] ?? null, FILTER_VALIDATE_INT);
                $employeeId = filter_var($assignment['employeeId'] ?? null, FILTER_VALIDATE_INT);
                $location = $assignment['location'] ?? $criteria['location'];
                if (
                    !is_string($date) || !$shiftId || !$departmentId || !$employeeId
                    || !is_string($location) || $location === '' || lumicineUtf8Length($location) > 100
                    || $date < $criteria['from_date'] || $date > $criteria['to_date']
                    || ($criteria['department_id'] !== null && $departmentId !== $criteria['department_id'])
                    || !in_array($shiftId, $criteria['shift_ids'], true)
                ) {
                    throw new InvalidArgumentException('ThÃ´ng tin ca dá»± kiáº¿n khÃ´ng khá»›p vá»›i pháº¡m vi Ä‘Ã£ chá»n.');
                }
                $this->validateDate($date);
                $ruleKey = $departmentId . ':' . $shiftId;
                $rule = $rulesByDepartmentShift[$ruleKey] ?? null;
                $employee = $employeesById[$employeeId] ?? null;
                if ($rule === null || $employee === null) {
                    throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y quy táº¯c hoáº·c há»“ sÆ¡ nhÃ¢n viÃªn phÃ¹ há»£p vá»›i ca dá»± kiáº¿n.');
                }
                if ((int) $employee['department_id'] !== $departmentId) {
                    throw new InvalidArgumentException('NhÃ¢n viÃªn khÃ´ng thuá»™c phÃ²ng ban cá»§a quy táº¯c ca lÃ m viá»‡c.');
                }
                $reasons = $engine->candidateReasons(
                    $employee,
                    $rule,
                    $date,
                    $context['events'][$employeeId] ?? [],
                    $context['leaves'][$employeeId] ?? [],
                    $context['policy']
                );
                if ($reasons !== []) {
                    if (in_array('schedule_conflict', $reasons, true)) {
                        $candidate = $this->eventForRule($employee, $rule, $date);
                        foreach ($context['events'][$employeeId] ?? [] as $existingEvent) {
                            if (
                                SchedulePlanningEngine::intervalsOverlap(
                                    $candidate['start_at'],
                                    $candidate['end_at'],
                                    $existingEvent['start_at'],
                                    $existingEvent['end_at']
                                )
                            ) {
                                $existingShift = $existingEvent['shift_name']
                                    ?? (($existingEvent['source'] ?? '') === 'approved_overtime'
                                        ? 'tÄƒng ca Ä‘Ã£ duyá»‡t'
                                        : 'tÄƒng ca');
                                $existingStart = new DateTimeImmutable($existingEvent['start_at']);
                                $existingEnd = new DateTimeImmutable($existingEvent['end_at']);
                                $candidateStart = new DateTimeImmutable($candidate['start_at']);
                                $candidateEnd = new DateTimeImmutable($candidate['end_at']);
                                $existingStartLabel = $existingStart->format('H:i')
                                    . ($existingStart->format('Y-m-d') !== $date
                                        ? ' ngÃ y ' . $existingStart->format('d/m/Y')
                                        : '');
                                $existingEndLabel = $existingEnd->format('H:i')
                                    . ($existingEnd->format('Y-m-d') !== $existingStart->format('Y-m-d')
                                        ? ' ngÃ y ' . $existingEnd->format('d/m/Y')
                                        : '');
                                $candidateEndLabel = $candidateEnd->format('H:i')
                                    . ($candidateEnd->format('Y-m-d') !== $candidateStart->format('Y-m-d')
                                        ? ' ngÃ y ' . $candidateEnd->format('d/m/Y')
                                        : '');
                                throw new InvalidArgumentException(
                                    'KhÃ´ng thá»ƒ phÃ¢n ca cho ' . $employee['name'] . ' ngÃ y '
                                    . (new DateTimeImmutable($date))->format('d/m/Y')
                                    . '. NhÃ¢n viÃªn Ä‘Ã£ cÃ³ lá»‹ch ' . $existingShift . ' tá»« ' . $existingStartLabel
                                    . ' Ä‘áº¿n ' . $existingEndLabel
                                    . ', bá»‹ chá»“ng láº¥n vá»›i ca má»›i ' . $rule['shift_name'] . ' tá»« '
                                    . $candidateStart->format('H:i') . ' Ä‘áº¿n ' . $candidateEndLabel
                                    . '. Vui lÃ²ng Ä‘iá»u chá»‰nh lá»‹ch trÆ°á»›c khi lÆ°u.'
                                );
                            }
                        }
                    }
                    throw new InvalidArgumentException(
                        'KhÃ´ng thá»ƒ lÆ°u ca cá»§a ' . $employee['name'] . ': ' . $this->reasonLabels($reasons) . '.'
                    );
                }

                $slotKey = $date . ':' . $shiftId . ':' . $departmentId;
                $perRuleDateCounts[$slotKey] = ($perRuleDateCounts[$slotKey] ?? 0) + 1;
                $existingCount = $existingRequirementCounts[$slotKey] ?? 0;
                if ($existingCount + $perRuleDateCounts[$slotKey] > (int) $rule['max_staff']) {
                    throw new InvalidArgumentException(
                        'Sá»‘ nhÃ¢n viÃªn dá»± kiáº¿n vÆ°á»£t má»©c tá»‘i Ä‘a cá»§a ca ' . $rule['shift_name'] . '.'
                    );
                }
                if ($perRuleDateCounts[$slotKey] > max(0, (int) $rule['min_staff'] - $existingCount)) {
                    throw new InvalidArgumentException(
                        'Sá»‘ ca dá»± kiáº¿n vÆ°á»£t sá»‘ nhÃ¢n viÃªn cÃ²n thiáº¿u theo má»©c tá»‘i thiá»ƒu cá»§a quy táº¯c.'
                    );
                }
                $duplicateKey = $date . ':' . $shiftId . ':' . $employeeId;
                if (isset($seenEmployees[$duplicateKey])) {
                    throw new InvalidArgumentException('Má»™t nhÃ¢n viÃªn khÃ´ng thá»ƒ Ä‘Æ°á»£c phÃ¢n hai láº§n vÃ o cÃ¹ng ca trong cÃ¹ng ngÃ y.');
                }
                $seenEmployees[$duplicateKey] = true;
                $exists = $this->pdo->prepare(
                    'SELECT id FROM phan_ca
                     WHERE employee_id = :employee_id
                       AND shift_id = :shift_id
                       AND work_date = :work_date
                     LIMIT 1'
                );
                $exists->execute([
                    'employee_id' => $employeeId,
                    'shift_id' => $shiftId,
                    'work_date' => $date,
                ]);
                if ($exists->fetchColumn() !== false) {
                    throw new InvalidArgumentException(
                        'Ca cá»§a ' . $employee['name'] . ' Ä‘Ã£ tá»“n táº¡i hoáº·c tá»«ng bá»‹ há»§y; hÃ£y bá» ca nÃ y hoáº·c chá»n nhÃ¢n viÃªn khÃ¡c.'
                    );
                }

                $insert->execute([
                    'employee_id' => $employeeId,
                    'shift_id' => $shiftId,
                    'work_date' => $date,
                    'location' => trim($location),
                ]);
                $assignmentId = (int) $this->pdo->lastInsertId();
                NotificationModel::sendToEmployee(
                    $this->pdo,
                    $employeeId,
                    'Báº¡n Ä‘Æ°á»£c phÃ¢n ca lÃ m viá»‡c',
                    sprintf(
                        'Quáº£n lÃ½ Ä‘Ã£ phÃ¢n ca %s cho báº¡n ngÃ y %s, %s - %s táº¡i %s.',
                        $rule['shift_name'],
                        (new DateTimeImmutable($date))->format('d/m/Y'),
                        substr((string) $rule['start'], 0, 5),
                        substr((string) $rule['end'], 0, 5),
                        trim($location)
                    ),
                    'schedule',
                    '?action=schedule&date=' . $date . '#schedule',
                    'schedule',
                    $assignmentId
                );
                $context['events'][$employeeId][] = $this->eventForRule($employee, $rule, $date);
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($exception instanceof PDOException && $exception->getCode() === '23000') {
                throw new InvalidArgumentException('Lá»‹ch vá»«a thay Ä‘á»•i hoáº·c ca bá»‹ trÃ¹ng; hÃ£y táº¡o láº¡i báº£n xem trÆ°á»›c.');
            }
            throw $exception;
        }

        return ['saved' => count($assignments)];
    }

    private function validateCriteria(array $request): array
    {
        $fromDate = $request['fromDate'] ?? null;
        $toDate = $request['toDate'] ?? null;
        $departmentValue = $request['departmentId'] ?? '';
        $shiftIds = $request['shiftIds'] ?? null;
        $location = $request['location'] ?? null;
        if (
            !is_string($fromDate) || !is_string($toDate)
            || !is_array($shiftIds) || count($shiftIds) < 1 || count($shiftIds) > 50
            || !is_string($location) || trim($location) === '' || lumicineUtf8Length(trim($location)) > 100
        ) {
            throw new InvalidArgumentException('Khoáº£ng thá»i gian, ca lÃ m viá»‡c hoáº·c Ä‘á»‹a Ä‘iá»ƒm khÃ´ng há»£p lá»‡.');
        }
        $this->validateDate($fromDate);
        $this->validateDate($toDate);
        $start = new DateTimeImmutable($fromDate);
        $end = new DateTimeImmutable($toDate);
        if (
            $end < $start
            || (int) $start->diff($end)->format('%a') >= self::MAX_RANGE_DAYS
            || $fromDate < date('Y-m-d')
        ) {
            throw new InvalidArgumentException('Chá»‰ cÃ³ thá»ƒ phÃ¢n ca tá»« hÃ´m nay vÃ  trong khoáº£ng tá»‘i Ä‘a 31 ngÃ y.');
        }

        $departmentId = null;
        if ($departmentValue !== '' && $departmentValue !== null) {
            $departmentId = filter_var($departmentValue, FILTER_VALIDATE_INT);
            if (!$departmentId || $departmentId < 1) {
                throw new InvalidArgumentException('PhÃ²ng ban khÃ´ng há»£p lá»‡.');
            }
        }
        $normalizedShiftIds = [];
        foreach ($shiftIds as $shiftId) {
            $id = filter_var($shiftId, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) {
                throw new InvalidArgumentException('Danh sÃ¡ch ca lÃ m viá»‡c khÃ´ng há»£p lá»‡.');
            }
            $normalizedShiftIds[] = $id;
        }
        $normalizedShiftIds = array_values(array_unique($normalizedShiftIds));

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'department_id' => $departmentId,
            'shift_ids' => $normalizedShiftIds,
            'location' => trim($location),
        ];
    }

    private function loadContext(array $criteria, bool $forUpdate = false): array
    {
        $policy = $this->getPolicy();
        $priorityRules = $this->getPriorityRules();
        if (!in_array('QT012', array_column($priorityRules, 'code'), true)) {
            $policy['max_consecutive_nights'] = null;
        }
        $shiftPlaceholders = implode(',', array_fill(0, count($criteria['shift_ids']), '?'));
        $sql = 'SELECT r.id, r.shift_id AS shift_id, r.department_id AS department_id,
                       r.min_staff, r.max_staff, s.shift_name AS shift_name,
                       s.start_at AS start, s.end_at AS end,
                       s.break_start_at AS break_start, s.break_end_at AS break_end,
                       d.department_name AS department_name
                FROM yeu_cau_ca r
                INNER JOIN ca_lam_viec s ON s.id = r.shift_id AND s.status = 1
                INNER JOIN phong_ban d ON d.id = r.department_id AND d.status = 1
                WHERE r.status = 1 AND r.shift_id IN (' . $shiftPlaceholders . ')';
        $parameters = $criteria['shift_ids'];
        if ($criteria['department_id'] !== null) {
            $sql .= ' AND r.department_id = ?';
            $parameters[] = $criteria['department_id'];
        }
        $sql .= ' ORDER BY s.start_at, r.department_id';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        $rules = $statement->fetchAll();
        if ($rules === []) {
            throw new InvalidArgumentException('ChÆ°a cÃ³ quy táº¯c Ä‘ang hoáº¡t Ä‘á»™ng cho phÃ²ng ban vÃ  ca Ä‘Ã£ chá»n.');
        }

        $positions = $this->pdo->query(
            'SELECT requirement_id, position_title FROM vi_tri_yeu_cau_ca ORDER BY position_title'
        )->fetchAll();
        $positionsByRule = [];
        foreach ($positions as $row) {
            $positionsByRule[(int) $row['requirement_id']][] = $row['position_title'];
        }
        foreach ($rules as &$rule) {
            $rule['id'] = (int) $rule['id'];
            $rule['shift_id'] = (int) $rule['shift_id'];
            $rule['department_id'] = (int) $rule['department_id'];
            $rule['min_staff'] = (int) $rule['min_staff'];
            $rule['max_staff'] = (int) $rule['max_staff'];
            $rule['positions'] = $positionsByRule[$rule['id']] ?? [];
        }
        unset($rule);

        $employees = $this->pdo->query(
            'SELECT e.id, e.full_name AS name, COALESCE(e.position_title, \'\') AS position,
                    e.department_id AS department_id, e.status AS active,
                    e.termination_date AS termination_date
             FROM nhan_vien e
             WHERE e.employee_type = \'INTERN\''
        )->fetchAll();
        foreach ($employees as &$employee) {
            $employee['id'] = (int) $employee['id'];
            $employee['department_id'] = $employee['department_id'] === null
                ? 0
                : (int) $employee['department_id'];
            $employee['active'] = (int) $employee['active'];
            $employee['blocked_slots'] = [];
        }
        unset($employee);

        $blockedSlotStatement = $this->pdo->prepare(
            'SELECT employee_id AS employee_id, shift_id AS shift_id, work_date AS work_date
             FROM phan_ca
             WHERE status = \'HUY\'
               AND work_date BETWEEN :from_date AND :to_date'
        );
        $blockedSlotStatement->execute([
            'from_date' => $criteria['from_date'],
            'to_date' => $criteria['to_date'],
        ]);
        $blockedSlotsByEmployee = [];
        foreach ($blockedSlotStatement->fetchAll() as $row) {
            $blockedSlotsByEmployee[(int) $row['employee_id']][] =
                $row['work_date'] . ':' . (int) $row['shift_id'];
        }
        foreach ($employees as &$employee) {
            $employee['blocked_slots'] = $blockedSlotsByEmployee[(int) $employee['id']] ?? [];
        }
        unset($employee);

        $fromWeek = (new DateTimeImmutable($criteria['from_date']))
            ->modify('monday this week')->modify('-1 day')->format('Y-m-d');
        $toWeek = (new DateTimeImmutable($criteria['to_date']))
            ->modify('sunday this week')->modify('+1 day')->format('Y-m-d');
        $nightHistoryStart = (new DateTimeImmutable($criteria['from_date']))
            ->modify('-' . (int) ($policy['max_consecutive_nights'] ?? 0) . ' days')
            ->format('Y-m-d');
        $scheduleFrom = min($fromWeek, $nightHistoryStart);
        $scheduleStatement = $this->pdo->prepare(
            'SELECT a.employee_id AS employee_id, e.department_id AS department_id,
                    a.work_date AS work_date,
                    a.shift_id AS shift_id, s.shift_name AS shift_name, s.start_at AS start,
                    s.end_at AS end, s.break_start_at AS break_start,
                    s.break_end_at AS break_end
             FROM phan_ca a
             INNER JOIN ca_lam_viec s ON s.id = a.shift_id
             INNER JOIN nhan_vien e ON e.id = a.employee_id
             WHERE a.status = \'DA_PHAN\'
               AND a.work_date BETWEEN :from_date AND :to_date'
        );
        $scheduleStatement->execute(['from_date' => $scheduleFrom, 'to_date' => $toWeek]);
        $events = [];
        foreach ($scheduleStatement->fetchAll() as $row) {
            $employeeId = (int) $row['employee_id'];
            $employee = ['id' => $employeeId, 'department_id' => (int) $row['department_id']];
            $rule = [
                'shift_id' => (int) $row['shift_id'],
                'shift_name' => $row['shift_name'],
                'start' => $row['start'],
                'end' => $row['end'],
                'break_start' => $row['break_start'],
                'break_end' => $row['break_end'],
            ];
            $event = $this->eventForRule($employee, $rule, (string) $row['work_date']);
            $events[$employeeId][] = $event;
        }

        $overtimeStatement = $this->pdo->prepare(
            'SELECT COALESCE(t.employee_id, c.employee_id) AS employee_id,
                    t.start_at AS start_at, t.end_at AS end_at,
                    GREATEST(0, COALESCE(t.overtime_minutes,
                        TIMESTAMPDIFF(MINUTE, t.start_at, t.end_at))) AS minutes
             FROM don_tang_ca t
             LEFT JOIN cham_cong c ON c.id = t.attendance_record_id
             WHERE t.status = \'DA_DUYET\'
               AND t.start_at < :range_end AND t.end_at > :range_start'
        );
        $overtimeStatement->execute([
            'range_start' => $fromWeek . ' 00:00:00',
            'range_end' => $toWeek . ' 23:59:59',
        ]);
        foreach ($overtimeStatement->fetchAll() as $row) {
            $employeeId = (int) $row['employee_id'];
            if ($employeeId < 1) {
                continue;
            }
            $events[$employeeId][] = [
                'employee_id' => $employeeId,
                'department_id' => (int) ($this->employeeDepartment($employees, $employeeId)),
                'shift_id' => 0,
                'date' => substr($row['start_at'], 0, 10),
                'start_at' => $row['start_at'],
                'end_at' => $row['end_at'],
                'minutes' => (int) $row['minutes'],
                'source' => 'overtime',
            ];
        }

        $leaveStatement = $this->pdo->prepare(
            'SELECT employee_id AS employee_id, start_at AS start_at, end_at AS end_at
             FROM don_nghi_phep
             WHERE status = \'DA_DUYET\'
               AND start_at < :range_end AND end_at > :range_start'
        );
        $leaveStatement->execute([
            'range_start' => $fromWeek . ' 00:00:00',
            'range_end' => $toWeek . ' 23:59:59',
        ]);
        $leaves = [];
        foreach ($leaveStatement->fetchAll() as $row) {
            $leaves[(int) $row['employee_id']][] = [
                'start_at' => $row['start_at'],
                'end_at' => $row['end_at'],
            ];
        }

        return [
            'rules' => $rules,
            'employees' => $employees,
            'events' => $events,
            'leaves' => $leaves,
            'policy' => $policy,
            'priority_rules' => $priorityRules,
        ];
    }

    private function eventForRule(array $employee, array $rule, string $date): array
    {
        $start = new DateTimeImmutable($date . ' ' . $rule['start']);
        $end = new DateTimeImmutable($date . ' ' . $rule['end']);
        if ($end <= $start) {
            $end = $end->modify('+1 day');
        }
        $minutes = (int) (($end->getTimestamp() - $start->getTimestamp()) / 60);
        if (!empty($rule['break_start']) && !empty($rule['break_end'])) {
            $breakStart = new DateTimeImmutable($date . ' ' . $rule['break_start']);
            $breakEnd = new DateTimeImmutable($date . ' ' . $rule['break_end']);
            if ($breakStart < $start) {
                $breakStart = $breakStart->modify('+1 day');
            }
            if ($breakEnd <= $breakStart) {
                $breakEnd = $breakEnd->modify('+1 day');
            }
            if ($breakStart >= $start && $breakEnd <= $end) {
                $minutes -= (int) (($breakEnd->getTimestamp() - $breakStart->getTimestamp()) / 60);
            }
        }
        return [
            'employee_id' => (int) $employee['id'],
            'department_id' => (int) $employee['department_id'],
            'shift_id' => (int) $rule['shift_id'],
            'shift_name' => $rule['shift_name'] ?? null,
            'date' => $date,
            'start_at' => $start->format('Y-m-d H:i:s'),
            'end_at' => $end->format('Y-m-d H:i:s'),
            'minutes' => max(0, $minutes),
            'source' => 'assignment',
        ];
    }

    private function employeeDepartment(array $employees, int $employeeId): int
    {
        foreach ($employees as $employee) {
            if ((int) $employee['id'] === $employeeId) {
                return (int) $employee['department_id'];
            }
        }
        return 0;
    }

    private function getPolicy(): array
    {
        $row = $this->pdo->query(
            'SELECT max_daily_minutes, max_weekly_minutes, min_rest_minutes,
                    max_consecutive_nights
             FROM chinh_sach_ca_lam_viec WHERE id = 1'
        )->fetch();
        if ($row === false) {
            throw new RuntimeException('ChÆ°a Ã¡p dá»¥ng migration quy táº¯c tá»± Ä‘á»™ng phÃ¢n ca.');
        }
        return [
            'max_daily_minutes' => $row['max_daily_minutes'] === null
                ? null
                : (int) $row['max_daily_minutes'],
            'max_weekly_minutes' => $row['max_weekly_minutes'] === null
                ? null
                : (int) $row['max_weekly_minutes'],
            'min_rest_minutes' => (int) $row['min_rest_minutes'],
            'max_consecutive_nights' => $row['max_consecutive_nights'] === null
                ? null
                : (int) $row['max_consecutive_nights'],
        ];
    }

    private function getRuleSettings(): array
    {
        $rows = $this->pdo->query(
            'SELECT rule_code AS code, status AS active,
                    priority_order AS priority_order
             FROM cau_hinh_quy_tac_ca'
        )->fetchAll();
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['code']] = [
                'active' => (int) $row['active'] === 1,
                'priority_order' => $row['priority_order'] === null
                    ? null
                    : (int) $row['priority_order'],
            ];
        }
        return $settings;
    }

    private function getPriorityRules(): array
    {
        return $this->pdo->query(
            'SELECT rule_code AS code, priority_order AS priority_order
             FROM cau_hinh_quy_tac_ca
             WHERE status = 1
               AND rule_code IN (\'QT009\', \'QT010\', \'QT012\')
             ORDER BY priority_order, rule_code'
        )->fetchAll();
    }

    private function buildRuleCatalog(array $requirements, array $policy, array $settings): array
    {
        $activeRequirements = array_values(array_filter(
            $requirements,
            static fn (array $requirement): bool => $requirement['active']
        ));
        $activeRuleCount = count($activeRequirements);
        $configured = [
            'QT001' => $activeRuleCount > 0,
            'QT002' => $activeRuleCount > 0,
            'QT003' => true,
            'QT004' => true,
            'QT005' => $policy['max_daily_minutes'] !== null
                || $policy['max_weekly_minutes'] !== null,
            'QT006' => $policy['min_rest_minutes'] > 0,
            'QT007' => true,
            'QT008' => $activeRuleCount > 0,
            'QT009' => true,
            'QT010' => true,
            'QT011' => false,
            'QT012' => true,
        ];

        $catalog = [];
        foreach (self::RULE_DEFINITIONS as $code => $definition) {
            $mandatory = $definition['type'] === 'mandatory';
            $setting = $settings[$code] ?? ['active' => false, 'priority_order' => null];
            $enabled = $mandatory || $setting['active'];
            $available = $code !== 'QT011';
            if (!$available) {
                $status = 'unavailable';
            } elseif (!$enabled) {
                $status = 'inactive';
            } elseif (!($configured[$code] ?? false)) {
                $status = 'not_configured';
            } else {
                $status = 'active';
            }

            $configuration = match ($code) {
                'QT001', 'QT002', 'QT008' => $activeRuleCount . ' ca/phÃ²ng ban Ä‘ang cáº¥u hÃ¬nh',
                'QT005' => $this->formatHourLimits($policy),
                'QT006' => $policy['min_rest_minutes'] . ' phÃºt nghá»‰ tá»‘i thiá»ƒu',
                'QT009', 'QT010', 'QT012' => $enabled
                    ? 'Æ¯u tiÃªn sá»‘ ' . (int) ($setting['priority_order'] ?? 0)
                    : 'Äang táº¯t',
                'QT011' => 'ChÆ°a cÃ³ module Ä‘Äƒng kÃ½ nguyá»‡n vá»ng ca',
                default => 'LuÃ´n Ä‘Æ°á»£c kiá»ƒm tra',
            };
            if ($code === 'QT012' && $policy['max_consecutive_nights'] !== null) {
                $configuration .= ' Â· tá»‘i Ä‘a ' . $policy['max_consecutive_nights'] . ' ca';
            }

            $catalog[] = [
                'code' => $code,
                'name' => $definition['name'],
                'type' => $definition['type'],
                'scope' => $definition['scope'],
                'description' => $definition['description'],
                'enabled' => $enabled,
                'available' => $available,
                'status' => $status,
                'status_label' => [
                    'active' => 'Äang Ã¡p dá»¥ng',
                    'inactive' => 'ÄÃ£ táº¯t',
                    'not_configured' => 'ChÆ°a cáº¥u hÃ¬nh',
                    'unavailable' => 'ChÆ°a há»— trá»£ dá»¯ liá»‡u',
                ][$status],
                'configuration' => $configuration,
                'priority_order' => $setting['priority_order'],
                'can_manage' => in_array($code, ['QT009', 'QT010', 'QT012'], true),
                'target' => $definition['target'],
            ];
        }
        return $catalog;
    }

    private function formatHourLimits(array $policy): string
    {
        $daily = $policy['max_daily_minutes'] === null
            ? 'khÃ´ng giá»›i háº¡n/ngÃ y'
            : 'tá»‘i Ä‘a ' . ($policy['max_daily_minutes'] / 60) . ' giá»/ngÃ y';
        $weekly = $policy['max_weekly_minutes'] === null
            ? 'khÃ´ng giá»›i háº¡n/tuáº§n'
            : 'tá»‘i Ä‘a ' . ($policy['max_weekly_minutes'] / 60) . ' giá»/tuáº§n';
        return $daily . ' Â· ' . $weekly;
    }

    private function parseHours($value, string $label): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw new InvalidArgumentException('GiÃ¡ trá»‹ ' . $label . ' khÃ´ng há»£p lá»‡.');
        }
        if (!is_numeric($value)) {
            throw new InvalidArgumentException('GiÃ¡ trá»‹ ' . $label . ' khÃ´ng há»£p lá»‡.');
        }
        $hours = (float) $value;
        if (!is_finite($hours) || $hours < 0) {
            throw new InvalidArgumentException('GiÃ¡ trá»‹ ' . $label . ' khÃ´ng há»£p lá»‡.');
        }
        return $hours;
    }

    private function reasonLabels(array $reasons): string
    {
        $labels = [
            'inactive' => 'QT007: nhÃ¢n viÃªn Ä‘Ã£ ngá»«ng hoáº¡t Ä‘á»™ng',
            'terminated' => 'QT007: Ä‘Ã£ Ä‘áº¿n ngÃ y nghá»‰ viá»‡c',
            'position' => 'QT001: chá»©c vá»¥ khÃ´ng phÃ¹ há»£p',
            'previously_cancelled' => 'QT003: ca nÃ y Ä‘Ã£ tá»«ng bá»‹ há»§y',
            'approved_leave' => 'QT004: cÃ³ lá»‹ch nghá»‰ phÃ©p Ä‘Ã£ duyá»‡t',
            'schedule_conflict' => 'QT003: bá»‹ trÃ¹ng lá»‹ch',
            'insufficient_rest' => 'QT006: khÃ´ng Ä‘á»§ thá»i gian nghá»‰ giá»¯a ca',
            'daily_limit' => 'QT005: vÆ°á»£t giá»›i háº¡n giá» trong ngÃ y',
            'weekly_limit' => 'QT005: vÆ°á»£t giá»›i háº¡n giá» trong tuáº§n',
            'night_streak_limit' => 'QT012: vÆ°á»£t sá»‘ ca Ä‘Ãªm liÃªn tiáº¿p tá»‘i Ä‘a',
        ];
        return implode(', ', array_map(
            static fn (string $reason): string => $labels[$reason] ?? $reason,
            $reasons
        ));
    }

    private function validateDate(string $date): void
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('NgÃ y khÃ´ng há»£p lá»‡.');
        }
    }
}
