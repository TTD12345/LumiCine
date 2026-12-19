<?php

class RoleChangeProposalModel extends BaseModel
{
    private const MANAGEMENT_ROLES = ['director', 'chairman', 'hr'];

    public function isHr(int $userId): bool
    {
        return $this->primaryRole($userId) === 'hr';
    }

    public function isDirector(int $userId): bool
    {
        return $this->primaryRole($userId) === 'director';
    }

    public function isChairman(int $userId): bool
    {
        return $this->primaryRole($userId) === 'chairman';
    }

    public function requireHr(int $userId): void
    {
        if (!$this->isHr($userId)) {
            throw new DomainException('Chỉ tài khoản HR được lập đề xuất thay đổi vai trò.');
        }
    }

    public function listForUser(int $userId, bool $isReviewer): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.target_user_id, p.proposal_type, p.status,
                    p.old_roles, p.new_roles, p.old_scope_role, p.new_scope_role,
                    p.proposed_by, p.reviewed_by, p.decision_note,
                    p.submitted_at, p.decided_at, p.created_at,
                    target.username AS target_username,
                    target.role AS target_scope_role,
                    target.is_active AS target_is_active,
                    creator.display_name AS proposer_name,
                    reviewer.display_name AS reviewer_name
             FROM lumicine_role_change_proposals p
             JOIN nguoi_dung target ON target.id = p.target_user_id
             LEFT JOIN nguoi_dung creator ON creator.id = p.proposed_by
             LEFT JOIN nguoi_dung reviewer ON reviewer.id = p.reviewed_by
             WHERE (:reviewer_view = 1 OR p.proposed_by = :creator_id)
               AND (:hide_drafts = 0 OR p.status <> \'draft\')
             ORDER BY CASE WHEN p.status = \'pending\' THEN 0 ELSE 1 END,
                      p.created_at DESC, p.id DESC'
        );
        $statement->execute([
            'reviewer_view' => $isReviewer ? 1 : 0,
            'hide_drafts' => $isReviewer ? 1 : 0,
            'creator_id' => $userId,
        ]);
        $proposals = $statement->fetchAll();
        $roleNames = $this->roleNames();

        foreach ($proposals as &$proposal) {
            $proposal['id'] = (int) $proposal['id'];
            $proposal['target_user_id'] = (int) $proposal['target_user_id'];
            $proposal['old_roles'] = json_decode(
                (string) $proposal['old_roles'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $proposal['new_roles'] = json_decode(
                (string) $proposal['new_roles'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $proposal['old_role_names'] = array_values(array_map(
                static fn (string $code): string => $roleNames[$code] ?? $code,
                $proposal['old_roles']
            ));
            $proposal['new_role_names'] = array_values(array_map(
                static fn (string $code): string => $roleNames[$code] ?? $code,
                $proposal['new_roles']
            ));
            $proposal['events'] = $this->eventsForProposal((int) $proposal['id']);
        }
        unset($proposal);

        return $proposals;
    }

    public function saveProposal(array $payload, int $userId, bool $submit): array
    {
        $this->requireHr($userId);
        $targetUserId = filter_var($payload['targetUserId'] ?? null, FILTER_VALIDATE_INT);
        $proposalId = isset($payload['proposalId'])
            ? filter_var($payload['proposalId'], FILTER_VALIDATE_INT)
            : null;
        if (!$targetUserId || $targetUserId < 1 || $targetUserId === $userId) {
            throw new InvalidArgumentException('Tài khoản cần thay đổi vai trò không hợp lệ.');
        }
        if ($proposalId !== null && (!$proposalId || $proposalId < 1)) {
            throw new InvalidArgumentException('Đề xuất thay đổi vai trò không hợp lệ.');
        }

        $newRoles = (new UserModel())->validateEmployeeAccountRoles(
            $payload['roles'] ?? null,
            $payload['scopeRole'] ?? null
        );
        sort($newRoles);
        $newScopeRole = (string) $payload['scopeRole'];

        $this->pdo->beginTransaction();
        try {
            $target = $this->targetSnapshot((int) $targetUserId);
            $oldRoles = $target['roles'];
            $oldScopeRole = $target['scope_role'];
            if ($oldRoles === $newRoles && $oldScopeRole === $newScopeRole) {
                throw new InvalidArgumentException('Vai trò mới không có thay đổi.');
            }
            $proposalType = $this->proposalType($oldRoles, $newRoles);
            $isNew = $proposalId === null;
            if ($proposalId !== null) {
                $existing = $this->pdo->prepare(
                    'SELECT target_user_id, status, old_roles, old_scope_role
                     FROM lumicine_role_change_proposals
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
                    || (int) $row['target_user_id'] !== (int) $targetUserId
                ) {
                    throw new InvalidArgumentException('Chỉ có thể sửa bản nháp do bạn tạo.');
                }
                $snapshotRoles = json_decode(
                    (string) $row['old_roles'],
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
                if (
                    $snapshotRoles !== $oldRoles
                    || (string) $row['old_scope_role'] !== $oldScopeRole
                ) {
                    throw new InvalidArgumentException('Vai trò hiện tại đã thay đổi. Hãy tạo đề xuất mới.');
                }
                $update = $this->pdo->prepare(
                    'UPDATE lumicine_role_change_proposals
                     SET proposal_type = :proposal_type,
                         old_roles = :old_roles,
                         new_roles = :new_roles,
                         old_scope_role = :old_scope_role,
                         new_scope_role = :new_scope_role
                     WHERE id = :proposal_id AND status = \'draft\''
                );
                $update->execute([
                    'proposal_type' => $proposalType,
                    'old_roles' => json_encode($oldRoles, JSON_UNESCAPED_UNICODE),
                    'new_roles' => json_encode($newRoles, JSON_UNESCAPED_UNICODE),
                    'old_scope_role' => $oldScopeRole,
                    'new_scope_role' => $newScopeRole,
                    'proposal_id' => $proposalId,
                ]);
            } else {
                $insert = $this->pdo->prepare(
                    'INSERT INTO lumicine_role_change_proposals
                        (target_user_id, proposal_type, status, old_roles, new_roles,
                         old_scope_role, new_scope_role, proposed_by, submitted_at)
                     VALUES
                        (:target_user_id, :proposal_type, \'draft\', :old_roles, :new_roles,
                         :old_scope_role, :new_scope_role, :proposer_id, NULL)'
                );
                $insert->execute([
                    'target_user_id' => $targetUserId,
                    'proposal_type' => $proposalType,
                    'old_roles' => json_encode($oldRoles, JSON_UNESCAPED_UNICODE),
                    'new_roles' => json_encode($newRoles, JSON_UNESCAPED_UNICODE),
                    'old_scope_role' => $oldScopeRole,
                    'new_scope_role' => $newScopeRole,
                    'proposer_id' => $userId,
                ]);
                $proposalId = (int) $this->pdo->lastInsertId();
            }

            $details = [
                'oldRoles' => $oldRoles,
                'newRoles' => $newRoles,
                'oldScopeRole' => $oldScopeRole,
                'newScopeRole' => $newScopeRole,
            ];
            $this->recordEvent(
                (int) $proposalId,
                $isNew ? 'draft_created' : 'draft_updated',
                $isNew ? null : 'draft',
                'draft',
                $userId,
                $details
            );
            if ($submit) {
                $submitStatement = $this->pdo->prepare(
                    'UPDATE lumicine_role_change_proposals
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
                    $details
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
                'SELECT status FROM lumicine_role_change_proposals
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
                'UPDATE lumicine_role_change_proposals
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
        int $reviewerId,
        bool $approve,
        ?string $decisionNote
    ): void {
        if ($decisionNote !== null && lumicineUtf8Length($decisionNote) > 1000) {
            throw new InvalidArgumentException('Ghi chú xử lý không được vượt quá 1000 ký tự.');
        }

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'SELECT target_user_id, status, old_roles, new_roles,
                        old_scope_role, new_scope_role, proposed_by
                 FROM lumicine_role_change_proposals
                 WHERE id = :proposal_id
                 FOR UPDATE'
            );
            $statement->execute(['proposal_id' => $proposalId]);
            $proposal = $statement->fetch();
            if ($proposal === false || $proposal['status'] !== 'pending') {
                throw new InvalidArgumentException('Đề xuất không còn ở trạng thái chờ duyệt.');
            }
            $targetUserId = (int) $proposal['target_user_id'];
            if ($reviewerId === $targetUserId) {
                throw new DomainException('Không thể tự phê duyệt thay đổi vai trò của chính mình.');
            }

            $oldRoles = json_decode(
                (string) $proposal['old_roles'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $newRoles = json_decode(
                (string) $proposal['new_roles'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            sort($newRoles);
            $currentTarget = $this->targetSnapshot($targetUserId);
            if (
                $currentTarget['roles'] !== $oldRoles
                || $currentTarget['scope_role'] !== (string) $proposal['old_scope_role']
            ) {
                throw new InvalidArgumentException('Vai trò hiện tại đã thay đổi. Hãy tạo đề xuất mới.');
            }

            $this->assertReviewerCanApprove(
                $reviewerId,
                (string) $proposal['old_scope_role']
            );
            if ($approve) {
                $this->ensureManagementRoleCapacity(
                    $targetUserId,
                    $oldRoles,
                    $newRoles
                );
                (new UserModel($this->pdo))->setEmployeeAccountRoles(
                    $targetUserId,
                    $newRoles,
                    (string) $proposal['new_scope_role'],
                    $reviewerId,
                    true
                );
            }

            $status = $approve ? 'approved' : 'rejected';
            $update = $this->pdo->prepare(
                'UPDATE lumicine_role_change_proposals
                 SET status = :status, reviewed_by = :reviewer_id,
                     decision_note = :decision_note, decided_at = NOW()
                 WHERE id = :proposal_id AND status = \'pending\''
            );
            $update->execute([
                'status' => $status,
                'reviewer_id' => $reviewerId,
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
                $reviewerId,
                [
                    'oldRoles' => $oldRoles,
                    'newRoles' => $newRoles,
                    'oldScopeRole' => $proposal['old_scope_role'],
                    'newScopeRole' => $proposal['new_scope_role'],
                    'decisionNote' => $decisionNote,
                ]
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function assertReviewerCanApprove(int $reviewerId, string $targetScopeRole): void
    {
        $reviewerCheck = $this->pdo->prepare(
            'SELECT is_active FROM nguoi_dung WHERE id = :user_id LIMIT 1'
        );
        $reviewerCheck->execute(['user_id' => $reviewerId]);
        if ((int) $reviewerCheck->fetchColumn() !== 1) {
            throw new DomainException('Người phê duyệt không còn hoạt động.');
        }

        $reviewerRole = $this->primaryRole($reviewerId);
        $authorization = new AuthorizationModel();
        if (in_array($targetScopeRole, ['director', 'chairman'], true)) {
            if (
                $reviewerRole !== 'chairman'
                || !$authorization->hasPermission(
                    $reviewerId,
                    'role_changes.approve_chairman'
                )
            ) {
                throw new DomainException('Chỉ Chủ tịch còn quyền được phê duyệt thay đổi vai trò quản trị.');
            }
            return;
        }

        if (
            $reviewerRole !== 'director'
            || !$authorization->hasPermission($reviewerId, 'role_changes.approve')
        ) {
            throw new DomainException('Chỉ Giám đốc còn quyền được phê duyệt thay đổi vai trò này.');
        }
    }

    private function ensureManagementRoleCapacity(
        int $targetUserId,
        array $oldRoles,
        array $newRoles
    ): void {
        foreach (array_diff($oldRoles, $newRoles) as $removedRole) {
            if (!in_array($removedRole, self::MANAGEMENT_ROLES, true)) {
                continue;
            }
            $statement = $this->pdo->prepare(
                'SELECT COUNT(*)
                 FROM nguoi_dung u
                 JOIN vai_tro_theo_nguoi_dung ur ON ur.user_id = u.id
                 JOIN vai_tro r ON r.id = ur.role_id
                 WHERE u.is_active = 1
                   AND u.id <> :target_user_id
                   AND r.code = :role_code'
            );
            $statement->execute([
                'target_user_id' => $targetUserId,
                'role_code' => $removedRole,
            ]);
            if ((int) $statement->fetchColumn() === 0) {
                throw new DomainException(
                    'Không thể xóa vai trò quản trị cuối cùng khỏi hệ thống.'
                );
            }
        }
    }

    private function targetSnapshot(int $targetUserId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT role, is_active FROM nguoi_dung
             WHERE id = :user_id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['user_id' => $targetUserId]);
        $target = $statement->fetch();
        if ($target === false || (int) $target['is_active'] !== 1) {
            throw new InvalidArgumentException('Tài khoản cần thay đổi vai trò không tồn tại hoặc không hoạt động.');
        }
        $rolesStatement = $this->pdo->prepare(
            'SELECT r.code
             FROM vai_tro_theo_nguoi_dung ur
             JOIN vai_tro r ON r.id = ur.role_id
             WHERE ur.user_id = :user_id
             ORDER BY r.code
             FOR UPDATE'
        );
        $rolesStatement->execute(['user_id' => $targetUserId]);
        $roles = $rolesStatement->fetchAll();
        $roleCodes = array_values(array_map(
            static fn (array $role): string => (string) $role['code'],
            $roles
        ));
        sort($roleCodes);

        return [
            'scope_role' => (string) $target['role'],
            'roles' => $roleCodes,
        ];
    }

    private function proposalType(array $oldRoles, array $newRoles): string
    {
        $added = array_diff($newRoles, $oldRoles);
        $removed = array_diff($oldRoles, $newRoles);
        if ($added !== [] && $removed === []) {
            return 'add';
        }
        if ($added === [] && $removed !== []) {
            return 'remove';
        }

        return 'update';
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
            'INSERT INTO lumicine_role_change_proposal_events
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
             FROM lumicine_role_change_proposal_events e
             LEFT JOIN nguoi_dung u ON u.id = e.actor_user_id
             WHERE e.proposal_id = :proposal_id
             ORDER BY e.id'
        );
        $statement->execute(['proposal_id' => $proposalId]);

        return $statement->fetchAll();
    }

    private function roleNames(): array
    {
        $rows = $this->pdo->query('SELECT code, name FROM vai_tro')->fetchAll();
        $names = [];
        foreach ($rows as $row) {
            $names[(string) $row['code']] = (string) $row['name'];
        }

        return $names;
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
