<?php

class ScheduleProposalModel extends BaseModel
{
    public function isHr(int $userId): bool
    {
        return $this->primaryRole($userId) === 'hr';
    }

    public function isDirector(int $userId): bool
    {
        return $this->primaryRole($userId) === 'director';
    }

    public function requireHr(int $userId): void
    {
        if (!$this->isHr($userId)) {
            throw new DomainException('Chỉ tài khoản HR được lập đề xuất phân ca.');
        }
    }

    public function requireDirector(int $userId): void
    {
        if (!$this->isDirector($userId)) {
            throw new DomainException('Chỉ Giám đốc được xử lý đề xuất phân ca.');
        }
    }

    public function listForUser(int $userId, bool $isDirector): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.proposal_type, p.status, p.employee_id,
                    p.target_assignment_id, p.proposed_by, p.reviewed_by,
                    p.proposed_changes, p.decision_note, p.submitted_at,
                    p.decided_at, p.created_at,
                    e.employee_code, e.full_name AS employee_name,
                    creator.display_name AS proposer_name,
                    reviewer.display_name AS reviewer_name
             FROM lumicine_schedule_proposals p
             JOIN nhan_vien e ON e.id = p.employee_id
             LEFT JOIN nguoi_dung creator ON creator.id = p.proposed_by
             LEFT JOIN nguoi_dung reviewer ON reviewer.id = p.reviewed_by
             WHERE (:director_view = 1 OR p.proposed_by = :creator_id)
               AND (:hide_drafts = 0 OR p.status <> \'draft\')
             ORDER BY CASE WHEN p.status = \'pending\' THEN 0 ELSE 1 END,
                      p.created_at DESC, p.id DESC'
        );
        $statement->execute([
            'director_view' => $isDirector ? 1 : 0,
            'hide_drafts' => $isDirector ? 1 : 0,
            'creator_id' => $userId,
        ]);
        $proposals = $statement->fetchAll();
        foreach ($proposals as &$proposal) {
            $proposal['id'] = (int) $proposal['id'];
            $proposal['target_assignment_id'] = $proposal['target_assignment_id'] === null
                ? null
                : (int) $proposal['target_assignment_id'];
            $proposal['proposed_changes'] = json_decode(
                (string) $proposal['proposed_changes'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $proposal['events'] = $this->eventsForProposal((int) $proposal['id']);
        }
        unset($proposal);

        return $proposals;
    }

    public function saveProposal(array $payload, int $userId, bool $submit): array
    {
        $this->requireHr($userId);
        $type = $payload['proposalType'] ?? null;
        $changes = $this->normalizeChanges($type, $payload['changes'] ?? null);
        $proposalId = isset($payload['proposalId'])
            ? filter_var($payload['proposalId'], FILTER_VALIDATE_INT)
            : null;
        if ($proposalId !== null && (!$proposalId || $proposalId < 1)) {
            throw new InvalidArgumentException('Đề xuất phân ca không hợp lệ.');
        }
        if ($proposalId === null && isset($payload['proposalId'])) {
            throw new InvalidArgumentException('Đề xuất phân ca không hợp lệ.');
        }

        $this->pdo->beginTransaction();
        try {
            $isNew = $proposalId === null;
            if ($proposalId !== null) {
                $existing = $this->pdo->prepare(
                    'SELECT proposal_type, status
                     FROM lumicine_schedule_proposals
                     WHERE id = :proposal_id AND proposed_by = :proposer_id
                     FOR UPDATE'
                );
                $existing->execute([
                    'proposal_id' => $proposalId,
                    'proposer_id' => $userId,
                ]);
                $row = $existing->fetch();
                if (
                    $row === false
                    || $row['status'] !== 'draft'
                    || $row['proposal_type'] !== $type
                ) {
                    throw new InvalidArgumentException('Chỉ có thể sửa bản nháp do bạn tạo.');
                }
                $update = $this->pdo->prepare(
                    'UPDATE lumicine_schedule_proposals
                     SET employee_id = :employee_id,
                         target_assignment_id = :target_assignment_id,
                         proposed_changes = :proposed_changes
                     WHERE id = :proposal_id AND status = \'draft\''
                );
                $update->execute([
                    'employee_id' => $changes['employeeId'],
                    'target_assignment_id' => $changes['assignmentId'],
                    'proposed_changes' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'proposal_id' => $proposalId,
                ]);
            } else {
                $insert = $this->pdo->prepare(
                    'INSERT INTO lumicine_schedule_proposals
                        (proposal_type, status, employee_id, target_assignment_id,
                         proposed_by, proposed_changes, submitted_at)
                     VALUES
                        (:proposal_type, :status, :employee_id, :target_assignment_id,
                         :proposer_id, :proposed_changes, :submitted_at)'
                );
                $insert->execute([
                    'proposal_type' => $type,
                    'status' => 'draft',
                    'employee_id' => $changes['employeeId'],
                    'target_assignment_id' => $changes['assignmentId'],
                    'proposer_id' => $userId,
                    'proposed_changes' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'submitted_at' => null,
                ]);
                $proposalId = (int) $this->pdo->lastInsertId();
            }

            $this->recordEvent(
                (int) $proposalId,
                $isNew ? 'draft_created' : 'draft_updated',
                $isNew ? null : 'draft',
                'draft',
                $userId,
                $changes
            );
            if ($submit) {
                $submitStatement = $this->pdo->prepare(
                    'UPDATE lumicine_schedule_proposals
                     SET status = \'pending\', submitted_at = NOW()
                     WHERE id = :proposal_id AND status = \'draft\''
                );
                $submitStatement->execute(['proposal_id' => $proposalId]);
                if ($submitStatement->rowCount() !== 1) {
                    throw new InvalidArgumentException('Bản nháp đã thay đổi. Hãy tải lại trang.');
                }
                $this->recordEvent(
                    (int) $proposalId,
                    'submitted',
                    'draft',
                    'pending',
                    $userId,
                    $changes
                );
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        return ['id' => (int) $proposalId, 'status' => $submit ? 'pending' : 'draft'];
    }

    public function cancelProposal(int $proposalId, int $userId): void
    {
        $this->requireHr($userId);
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'SELECT status FROM lumicine_schedule_proposals
                 WHERE id = :proposal_id AND proposed_by = :proposer_id
                 FOR UPDATE'
            );
            $statement->execute([
                'proposal_id' => $proposalId,
                'proposer_id' => $userId,
            ]);
            $row = $statement->fetch();
            if ($row === false || !in_array($row['status'], ['draft', 'pending'], true)) {
                throw new InvalidArgumentException('Chỉ có thể hủy bản nháp hoặc đề xuất đang chờ duyệt.');
            }
            $previousStatus = (string) $row['status'];
            $update = $this->pdo->prepare(
                'UPDATE lumicine_schedule_proposals
                 SET status = \'cancelled\', decided_at = NOW()
                 WHERE id = :proposal_id AND status = :previous_status'
            );
            $update->execute([
                'proposal_id' => $proposalId,
                'previous_status' => $previousStatus,
            ]);
            $this->recordEvent(
                $proposalId,
                'cancelled',
                $previousStatus,
                'cancelled',
                $userId,
                null
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function reviewProposal(
        int $proposalId,
        int $directorId,
        bool $approve,
        ?string $decisionNote
    ): void {
        $this->requireDirector($directorId);
        if ($decisionNote !== null && mb_strlen($decisionNote) > 1000) {
            throw new InvalidArgumentException('Ghi chú xử lý quá dài.');
        }

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'SELECT proposal_type, status, employee_id, target_assignment_id,
                        proposed_by, proposed_changes
                 FROM lumicine_schedule_proposals
                 WHERE id = :proposal_id
                 FOR UPDATE'
            );
            $statement->execute(['proposal_id' => $proposalId]);
            $proposal = $statement->fetch();
            if ($proposal === false || $proposal['status'] !== 'pending') {
                throw new InvalidArgumentException('Đề xuất không còn ở trạng thái chờ duyệt.');
            }
            if ((int) $proposal['proposed_by'] === $directorId) {
                throw new DomainException('Không thể tự phê duyệt đề xuất của chính mình.');
            }

            $changes = json_decode(
                (string) $proposal['proposed_changes'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $status = $approve ? 'approved' : 'rejected';
            if ($approve) {
                $this->applyProposal(
                    (string) $proposal['proposal_type'],
                    (int) $proposal['employee_id'],
                    $proposal['target_assignment_id'] === null
                        ? null
                        : (int) $proposal['target_assignment_id'],
                    $changes
                );
            }
            $update = $this->pdo->prepare(
                'UPDATE lumicine_schedule_proposals
                 SET status = :status, reviewed_by = :reviewer_id,
                     decision_note = :decision_note, decided_at = NOW()
                 WHERE id = :proposal_id AND status = \'pending\''
            );
            $update->execute([
                'status' => $status,
                'reviewer_id' => $directorId,
                'decision_note' => $decisionNote,
                'proposal_id' => $proposalId,
            ]);
            if ($update->rowCount() !== 1) {
                throw new InvalidArgumentException('Đề xuất đã thay đổi. Hãy tải lại trang.');
            }
            $this->recordEvent(
                $proposalId,
                $approve ? 'approved' : 'rejected',
                'pending',
                $status,
                $directorId,
                $decisionNote === null ? null : ['decisionNote' => $decisionNote]
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function applyProposal(
        string $type,
        int $employeeId,
        ?int $assignmentId,
        array $changes
    ): void {
        if ($assignmentId !== null) {
            $assignmentCheck = $this->pdo->prepare(
                'SELECT employee_id FROM phan_ca
                 WHERE id = :assignment_id AND status = \'DA_PHAN\'
                 FOR UPDATE'
            );
            $assignmentCheck->execute(['assignment_id' => $assignmentId]);
            $assignmentRow = $assignmentCheck->fetch();
            if (
                $assignmentRow === false
                || (int) $assignmentRow['employee_id'] !== $employeeId
            ) {
                throw new InvalidArgumentException('Ca làm việc không thuộc nhân viên đề xuất.');
            }
        }
        if ($type === 'cancel') {
            $this->cancelAssignment($assignmentId);
            return;
        }

        $employee = $this->pdo->prepare(
            'SELECT employee_type FROM nhan_vien
             WHERE id = :employee_id AND status = 1
               AND (termination_date IS NULL OR termination_date > CURDATE())
             FOR UPDATE'
        );
        $employee->execute(['employee_id' => $employeeId]);
        $employeeRow = $employee->fetch();
        if (
            $employeeRow === false
            || !in_array($employeeRow['employee_type'], ['INTERN', 'PARTTIME'], true)
        ) {
            throw new InvalidArgumentException('Chỉ nhân viên Intern hoặc Part-time được phân ca.');
        }

        $shift = $this->pdo->prepare(
            'SELECT shift_name, start_at, end_at FROM ca_lam_viec
             WHERE id = :shift_id AND status = 1 LIMIT 1'
        );
        $shift->execute(['shift_id' => $changes['shiftId']]);
        $shiftRow = $shift->fetch();
        if ($shiftRow === false) {
            throw new InvalidArgumentException('Loại ca làm việc không tồn tại.');
        }

        $date = (string) $changes['date'];
        $start = (string) $shiftRow['start_at'];
        $end = (string) $shiftRow['end_at'];
        $shiftMinutes = $this->shiftMinutes($date, $start, $end);
        if ($employeeRow['employee_type'] === 'PARTTIME') {
            $contract = $this->pdo->prepare(
                'SELECT hours_per_day, hours_per_week
                 FROM hop_dong
                 WHERE employee_id = :employee_id
                   AND status = \'active\'
                   AND start_date <= :contract_start_date
                   AND (end_date IS NULL OR end_date >= :contract_end_date)
                 ORDER BY start_date DESC LIMIT 1'
            );
            $contract->execute([
                'employee_id' => $employeeId,
                'contract_start_date' => $date,
                'contract_end_date' => $date,
            ]);
            $contractRow = $contract->fetch();
            if ($contractRow === false) {
                throw new InvalidArgumentException('Nhân viên Part-time chưa có hợp đồng hoạt động.');
            }
            $hoursPerDay = (float) ($contractRow['hours_per_day'] ?? 0);
            $hoursPerWeek = (float) ($contractRow['hours_per_week'] ?? 0);
            if ($hoursPerDay <= 0 || $hoursPerWeek <= 0) {
                throw new InvalidArgumentException('Hợp đồng Part-time chưa có giới hạn giờ làm việc.');
            }
            if ($shiftMinutes > $hoursPerDay * 60) {
                throw new InvalidArgumentException('Ca làm việc vượt quá giờ làm việc mỗi ngày.');
            }
            $weekStart = (new DateTimeImmutable($date))->modify('monday this week')->format('Y-m-d');
            $weekEnd = (new DateTimeImmutable($date))->modify('sunday this week')->format('Y-m-d');
            $week = $this->pdo->prepare(
                'SELECT COALESCE(SUM(
                    TIMESTAMPDIFF(
                        MINUTE,
                        TIMESTAMP(a.work_date, s.start_at),
                        TIMESTAMP(
                            CASE WHEN s.end_at <= s.start_at
                                THEN DATE_ADD(a.work_date, INTERVAL 1 DAY)
                                ELSE a.work_date
                            END,
                            s.end_at
                        )
                    )
                ), 0)
                 FROM phan_ca a
                 JOIN ca_lam_viec s ON s.id = a.shift_id
                 WHERE a.employee_id = :employee_id
                   AND a.status = \'DA_PHAN\'
                   AND a.work_date BETWEEN :week_start AND :week_end
                   AND (:week_excluded_id_start = 0 OR a.id <> :week_excluded_id_end)'
            );
            $week->execute([
                'employee_id' => $employeeId,
                'week_start' => $weekStart,
                'week_end' => $weekEnd,
                'week_excluded_id_start' => $assignmentId ?? 0,
                'week_excluded_id_end' => $assignmentId ?? 0,
            ]);
            if ((int) $week->fetchColumn() + $shiftMinutes > $hoursPerWeek * 60) {
                throw new InvalidArgumentException('Tổng giờ phân ca vượt quá giới hạn theo tuần.');
            }
        }

        $overlap = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM phan_ca a
             JOIN ca_lam_viec s ON s.id = a.shift_id
             WHERE a.employee_id = :employee_id
               AND a.status = \'DA_PHAN\'
               AND a.work_date = :overlap_work_date_filter
               AND (:overlap_excluded_id_start = 0 OR a.id <> :overlap_excluded_id_end)
               AND TIMESTAMP(:overlap_work_date_start, :overlap_start_at_value) <
                   TIMESTAMP(
                       CASE WHEN s.end_at <= s.start_at
                           THEN DATE_ADD(a.work_date, INTERVAL 1 DAY)
                           ELSE a.work_date
                       END,
                       s.end_at
                   )
               AND TIMESTAMP(
                       CASE WHEN :overlap_end_at_compare <= :overlap_start_at_compare
                           THEN DATE_ADD(:overlap_work_date_end_then, INTERVAL 1 DAY)
                           ELSE :overlap_work_date_end_else
                       END,
                       :overlap_end_at_value
                   ) > TIMESTAMP(a.work_date, s.start_at)'
        );
        $overlap->execute([
            'employee_id' => $employeeId,
            'overlap_work_date_filter' => $date,
            'overlap_work_date_start' => $date,
            'overlap_work_date_end_then' => $date,
            'overlap_work_date_end_else' => $date,
            'overlap_start_at_value' => $start,
            'overlap_start_at_compare' => $start,
            'overlap_end_at_compare' => $end,
            'overlap_end_at_value' => $end,
            'overlap_excluded_id_start' => $assignmentId ?? 0,
            'overlap_excluded_id_end' => $assignmentId ?? 0,
        ]);
        if ((int) $overlap->fetchColumn() > 0) {
            throw new InvalidArgumentException('Ca làm việc bị trùng thời gian.');
        }

        if ($type === 'create') {
            $insert = $this->pdo->prepare(
                'INSERT INTO phan_ca (employee_id, shift_id, work_date, location, status)
                 VALUES (:employee_id, :shift_id, :work_date, :location, \'DA_PHAN\')'
            );
            $insert->execute([
                'employee_id' => $employeeId,
                'shift_id' => $changes['shiftId'],
                'work_date' => $date,
                'location' => $changes['location'],
            ]);
        } elseif ($type === 'update') {
            if ($assignmentId === null) {
                throw new InvalidArgumentException('Đề xuất cập nhật thiếu ca làm việc.');
            }
            $update = $this->pdo->prepare(
                'UPDATE phan_ca
                 SET employee_id = :employee_id, shift_id = :shift_id,
                     work_date = :work_date, location = :location
                 WHERE id = :assignment_id AND status = \'DA_PHAN\''
            );
            $update->execute([
                'employee_id' => $employeeId,
                'shift_id' => $changes['shiftId'],
                'work_date' => $date,
                'location' => $changes['location'],
                'assignment_id' => $assignmentId,
            ]);
            if ($update->rowCount() !== 1) {
                throw new InvalidArgumentException('Ca làm việc không còn tồn tại.');
            }
        } else {
            throw new InvalidArgumentException('Loại đề xuất phân ca không hợp lệ.');
        }
    }

    private function cancelAssignment(?int $assignmentId): void
    {
        if ($assignmentId === null) {
            throw new InvalidArgumentException('Đề xuất hủy thiếu ca làm việc.');
        }
        $attendance = $this->pdo->prepare(
            'SELECT COUNT(*) FROM cham_cong WHERE shift_assignment_id = :assignment_id'
        );
        $attendance->execute(['assignment_id' => $assignmentId]);
        if ((int) $attendance->fetchColumn() > 0) {
            throw new InvalidArgumentException('Không thể hủy ca đã có dữ liệu chấm công.');
        }
        $update = $this->pdo->prepare(
            'UPDATE phan_ca SET status = \'HUY\'
             WHERE id = :assignment_id AND status = \'DA_PHAN\''
        );
        $update->execute(['assignment_id' => $assignmentId]);
        if ($update->rowCount() !== 1) {
            throw new InvalidArgumentException('Ca làm việc không còn tồn tại.');
        }
    }

    private function normalizeChanges($type, $changes): array
    {
        if (!in_array($type, ['create', 'update', 'cancel'], true) || !is_array($changes)) {
            throw new InvalidArgumentException('Thông tin đề xuất phân ca không hợp lệ.');
        }
        $employeeId = filter_var($changes['employeeId'] ?? null, FILTER_VALIDATE_INT);
        $assignmentId = isset($changes['assignmentId'])
            ? filter_var($changes['assignmentId'], FILTER_VALIDATE_INT)
            : null;
        if (!$employeeId || $employeeId < 1) {
            throw new InvalidArgumentException('Nhân viên không hợp lệ.');
        }
        if (
            $type !== 'create'
            && (!$assignmentId || $assignmentId < 1)
        ) {
            throw new InvalidArgumentException('Ca làm việc cần điều chỉnh không hợp lệ.');
        }
        if ($type === 'cancel') {
            return ['employeeId' => (int) $employeeId, 'assignmentId' => (int) $assignmentId];
        }

        $shiftId = filter_var($changes['shiftId'] ?? null, FILTER_VALIDATE_INT);
        $date = $changes['date'] ?? null;
        $location = $changes['location'] ?? null;
        if (
            !$shiftId || $shiftId < 1
            || !is_string($date)
            || !is_string($location)
        ) {
            throw new InvalidArgumentException('Thông tin ca làm việc không hợp lệ.');
        }
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $parsedDate === false
            || $parsedDate->format('Y-m-d') !== $date
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        ) {
            throw new InvalidArgumentException('Ngày làm việc không hợp lệ.');
        }
        $location = trim($location);
        if ($location === '' || mb_strlen($location) > 100) {
            throw new InvalidArgumentException('Địa điểm làm việc không hợp lệ.');
        }

        return [
            'employeeId' => (int) $employeeId,
            'assignmentId' => $assignmentId === null ? null : (int) $assignmentId,
            'shiftId' => (int) $shiftId,
            'date' => $date,
            'location' => $location,
        ];
    }

    private function shiftMinutes(string $date, string $start, string $end): int
    {
        $startAt = new DateTimeImmutable($date . ' ' . $start);
        $endAt = new DateTimeImmutable($date . ' ' . $end);
        if ($endAt <= $startAt) {
            $endAt = $endAt->modify('+1 day');
        }

        return (int) (($endAt->getTimestamp() - $startAt->getTimestamp()) / 60);
    }

    private function recordEvent(
        int $proposalId,
        string $action,
        ?string $statusFrom,
        string $statusTo,
        int $actorId,
        ?array $details
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_schedule_proposal_events
                (proposal_id, action, status_from, status_to, actor_user_id, details)
             VALUES
                (:proposal_id, :action, :status_from, :status_to, :actor_id, :details)'
        );
        $statement->execute([
            'proposal_id' => $proposalId,
            'action' => $action,
            'status_from' => $statusFrom,
            'status_to' => $statusTo,
            'actor_id' => $actorId,
            'details' => $details === null
                ? null
                : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }

    private function eventsForProposal(int $proposalId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT e.action, e.status_from, e.status_to, e.created_at,
                    u.display_name AS actor_name
             FROM lumicine_schedule_proposal_events e
             LEFT JOIN nguoi_dung u ON u.id = e.actor_user_id
             WHERE e.proposal_id = :proposal_id
             ORDER BY e.id'
        );
        $statement->execute(['proposal_id' => $proposalId]);

        return $statement->fetchAll();
    }

    private function primaryRole(int $userId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT role FROM nguoi_dung WHERE id = :user_id LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);
        $role = $statement->fetchColumn();

        return is_string($role) ? $role : null;
    }
}
