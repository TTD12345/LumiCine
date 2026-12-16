<?php

class AccountProposalModel extends BaseModel
{
    private const ACTIVATION_TOKEN_LIFETIME_HOURS = 48;

    public function isDirector(int $userId): bool
    {
        return $this->primaryRole($userId) === 'director';
    }

    public function isHr(int $userId): bool
    {
        return $this->primaryRole($userId) === 'hr';
    }

    public function requireHr(int $userId): void
    {
        if (!$this->isHr($userId)) {
            throw new DomainException('Chá»‰ tÃ i khoáº£n HR Ä‘Æ°á»£c láº­p Ä‘á» xuáº¥t tÃ i khoáº£n.');
        }
    }

    public function requireDirector(int $userId): void
    {
        if ($this->primaryRole($userId) !== 'director') {
            throw new DomainException('Chá»‰ GiÃ¡m Ä‘á»‘c Ä‘Æ°á»£c xá»­ lÃ½ Ä‘á» xuáº¥t tÃ i khoáº£n.');
        }
    }

    public function listForUser(int $userId, bool $isDirector): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.proposal_type, p.status, p.employee_id, p.target_user_id,
                    p.proposed_by, p.reviewed_by, p.proposed_changes, p.decision_note,
                    p.submitted_at, p.decided_at, p.created_at,
                    e.employee_code, e.full_name AS employee_name,
                    previous_employee.employee_code AS previous_employee_code,
                    previous_employee.full_name AS previous_employee_name,
                    creator.display_name AS proposer_name,
                    reviewer.display_name AS reviewer_name,
                    target.username AS target_username, target.is_active AS target_is_active
             FROM lumicine_account_proposals p
             JOIN nhan_vien e ON e.id = p.employee_id
             LEFT JOIN nhan_vien previous_employee
               ON previous_employee.id = CAST(JSON_UNQUOTE(
                    JSON_EXTRACT(p.proposed_changes, \'$.previousEmployeeId\')
                  ) AS UNSIGNED)
             LEFT JOIN nguoi_dung creator ON creator.id = p.proposed_by
             LEFT JOIN nguoi_dung reviewer ON reviewer.id = p.reviewed_by
             LEFT JOIN nguoi_dung target ON target.id = p.target_user_id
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
        $roles = $this->roleNames();

        foreach ($proposals as &$proposal) {
            $proposal['id'] = (int) $proposal['id'];
            $proposal['proposed_changes'] = json_decode(
                (string) $proposal['proposed_changes'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $proposal['role_names'] = array_values(array_map(
                static fn (string $code): string => $roles[$code] ?? $code,
                $proposal['proposed_changes']['roles'] ?? []
            ));
            $proposal['events'] = $this->eventsForProposal($proposal['id']);
        }
        unset($proposal);

        return $proposals;
    }

    public function saveProposal(array $payload, int $userId, bool $submit): array
    {
        $this->requireHr($userId);
        $type = $payload['proposalType'] ?? null;
        $changes = $this->normalizeChanges($type, $payload['changes'] ?? null, $userId);
        $proposalId = isset($payload['proposalId'])
            ? filter_var($payload['proposalId'], FILTER_VALIDATE_INT)
            : null;
        if ($proposalId !== null && (!$proposalId || $proposalId < 1)) {
            throw new InvalidArgumentException('Äá» xuáº¥t khÃ´ng há»£p lá»‡.');
        }
        if ($proposalId === null && isset($payload['proposalId'])) {
            throw new InvalidArgumentException('Äá» xuáº¥t khÃ´ng há»£p lá»‡.');
        }

        $isNewProposal = $proposalId === null;
        $this->pdo->beginTransaction();
        try {
            if ($proposalId !== null) {
                $existing = $this->pdo->prepare(
                    'SELECT proposal_type, status
                     FROM lumicine_account_proposals
                     WHERE id = :proposal_id AND proposed_by = :proposer_id
                     FOR UPDATE'
                );
                $existing->execute([
                    'proposal_id' => $proposalId,
                    'proposer_id' => $userId,
                ]);
                $row = $existing->fetch();
                if ($row === false || $row['status'] !== 'draft' || $row['proposal_type'] !== $type) {
                    throw new InvalidArgumentException('Chá»‰ cÃ³ thá»ƒ sá»­a báº£n nhÃ¡p do báº¡n táº¡o.');
                }

                $update = $this->pdo->prepare(
                    'UPDATE lumicine_account_proposals
                     SET employee_id = :employee_id, target_user_id = :target_user_id,
                         proposed_changes = :proposed_changes
                     WHERE id = :proposal_id AND status = \'draft\''
                );
                $update->execute([
                    'employee_id' => $changes['employeeId'],
                    'target_user_id' => $type === 'update' ? $changes['id'] : null,
                    'proposed_changes' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'proposal_id' => $proposalId,
                ]);
            } else {
                $insert = $this->pdo->prepare(
                    'INSERT INTO lumicine_account_proposals
                        (proposal_type, status, employee_id, target_user_id, proposed_by,
                         proposed_changes, submitted_at)
                     VALUES
                        (:proposal_type, :status, :employee_id, :target_user_id, :proposer_id,
                         :proposed_changes, :submitted_at)'
                );
                $insert->execute([
                    'proposal_type' => $type,
                    'status' => 'draft',
                    'employee_id' => $changes['employeeId'],
                    'target_user_id' => $type === 'update' ? $changes['id'] : null,
                    'proposer_id' => $userId,
                    'proposed_changes' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'submitted_at' => null,
                ]);
                $proposalId = (int) $this->pdo->lastInsertId();
            }

            $this->recordEvent(
                $proposalId,
                $isNewProposal ? 'draft_created' : 'draft_updated',
                $isNewProposal ? null : 'draft',
                'draft',
                $userId,
                $changes
            );
            if ($submit) {
                $update = $this->pdo->prepare(
                    'UPDATE lumicine_account_proposals
                     SET status = \'pending\', submitted_at = NOW()
                     WHERE id = :proposal_id AND status = \'draft\''
                );
                $update->execute(['proposal_id' => $proposalId]);
                if ($update->rowCount() !== 1) {
                    throw new InvalidArgumentException('Báº£n nhÃ¡p Ä‘Ã£ thay Ä‘á»•i. HÃ£y táº£i láº¡i trang rá»“i thá»­ láº¡i.');
                }
                $this->recordEvent(
                    $proposalId,
                    'submitted',
                    'draft',
                    'pending',
                    $userId,
                    $changes
                );
            }

            $this->pdo->commit();

            return ['id' => $proposalId, 'status' => $submit ? 'pending' : 'draft'];
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function cancelProposal(int $proposalId, int $userId): void
    {
        $this->requireHr($userId);
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'SELECT status
                 FROM lumicine_account_proposals
                 WHERE id = :proposal_id AND proposed_by = :proposer_id
                 FOR UPDATE'
            );
            $statement->execute(['proposal_id' => $proposalId, 'proposer_id' => $userId]);
            $status = $statement->fetchColumn();
            if (!in_array($status, ['draft', 'pending'], true)) {
                throw new InvalidArgumentException('Chá»‰ cÃ³ thá»ƒ há»§y Ä‘á» xuáº¥t chÆ°a Ä‘Æ°á»£c xá»­ lÃ½.');
            }

            $update = $this->pdo->prepare(
                'UPDATE lumicine_account_proposals
                 SET status = \'cancelled\'
                 WHERE id = :proposal_id AND status = :previous_status'
            );
            $update->execute([
                'proposal_id' => $proposalId,
                'previous_status' => $status,
            ]);
            $this->recordEvent($proposalId, 'cancelled', (string) $status, 'cancelled', $userId, null);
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
    ): ?string {
        $this->requireDirector($directorId);
        if ($decisionNote !== null && lumicineUtf8Length($decisionNote) > 1000) {
            throw new InvalidArgumentException('Ghi chÃº xá»­ lÃ½ khÃ´ng Ä‘Æ°á»£c vÆ°á»£t quÃ¡ 1000 kÃ½ tá»±.');
        }

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'SELECT proposal_type, status, employee_id, target_user_id, proposed_by, proposed_changes
                 FROM lumicine_account_proposals
                 WHERE id = :proposal_id
                 FOR UPDATE'
            );
            $statement->execute(['proposal_id' => $proposalId]);
            $proposal = $statement->fetch();
            if ($proposal === false || $proposal['status'] !== 'pending') {
                throw new InvalidArgumentException('Äá» xuáº¥t khÃ´ng cÃ²n á»Ÿ tráº¡ng thÃ¡i chá» phÃª duyá»‡t.');
            }
            if ((int) $proposal['proposed_by'] === $directorId) {
                throw new DomainException('KhÃ´ng thá»ƒ tá»± phÃª duyá»‡t Ä‘á» xuáº¥t cá»§a chÃ­nh mÃ¬nh.');
            }

            $changes = json_decode((string) $proposal['proposed_changes'], true, 512, JSON_THROW_ON_ERROR);
            $status = $approve ? 'approved' : 'rejected';
            $activationUrl = null;
            $needsActivationLink = false;
            $targetUserId = $proposal['target_user_id'] === null
                ? null
                : (int) $proposal['target_user_id'];
            if ($approve) {
                $accountChanges = [
                    'username' => $changes['username'],
                    'roles' => $changes['roles'],
                    'scopeRole' => $changes['scopeRole'],
                ];
                if ($proposal['proposal_type'] === 'create') {
                    $accountChanges['employeeId'] = (int) $proposal['employee_id'];
                } else {
                    if ($targetUserId === null) {
                        throw new InvalidArgumentException('TÃ i khoáº£n Ä‘á» xuáº¥t Ä‘Ã£ bá»‹ xÃ³a; khÃ´ng thá»ƒ Ã¡p dá»¥ng thay Ä‘á»•i.');
                    }
                    $accountChanges['id'] = $targetUserId;
                    $accountChanges['employeeId'] = (int) $changes['employeeId'];
                    $accountChanges['previousEmployeeId'] = (int) $changes['previousEmployeeId'];
                }
                $targetUserId = (new UserModel())->saveEmployeeAccount(
                    $accountChanges,
                    $directorId,
                    true
                );
                if ($proposal['proposal_type'] === 'create') {
                    $needsActivationLink = true;
                }
            }

            $update = $this->pdo->prepare(
                'UPDATE lumicine_account_proposals
                 SET status = :status, target_user_id = :target_user_id,
                     reviewed_by = :reviewer_id, decided_at = NOW(), decision_note = :decision_note
                 WHERE id = :proposal_id AND status = \'pending\''
            );
            $update->execute([
                'status' => $status,
                'target_user_id' => $targetUserId,
                'reviewer_id' => $directorId,
                'decision_note' => $decisionNote,
                'proposal_id' => $proposalId,
            ]);
            $this->recordEvent(
                $proposalId,
                $status,
                'pending',
                $status,
                $directorId,
                ['changes' => $changes, 'decision_note' => $decisionNote]
            );
            if ($needsActivationLink) {
                $activationUrl = $this->createActivationLink(
                    $targetUserId,
                    $proposalId,
                    $directorId
                );
            }
            $this->pdo->commit();

            return $activationUrl;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function reissueActivationLink(int $accountId, int $directorId): string
    {
        $this->requireDirector($directorId);
        if ($accountId < 1) {
            throw new InvalidArgumentException('TÃ i khoáº£n khÃ´ng há»£p lá»‡.');
        }

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'SELECT p.id
                 FROM nguoi_dung u
                 JOIN lumicine_account_proposals p
                   ON p.target_user_id = u.id AND p.proposal_type = \'create\' AND p.status = \'approved\'
                 WHERE u.id = :user_id AND u.is_active = 0
                 LIMIT 1
                 FOR UPDATE'
            );
            $statement->execute(['user_id' => $accountId]);
            $proposalId = $statement->fetchColumn();
            if ($proposalId === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y tÃ i khoáº£n Ä‘ang chá» kÃ­ch hoáº¡t.');
            }

            $url = $this->createActivationLink($accountId, (int) $proposalId, $directorId);
            $this->pdo->commit();

            return $url;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function normalizeChanges($type, $changes, int $userId): array
    {
        if (!in_array($type, ['create', 'update'], true) || !is_array($changes)) {
            throw new InvalidArgumentException('ThÃ´ng tin Ä‘á» xuáº¥t khÃ´ng há»£p lá»‡.');
        }
        $allowedKeys = $type === 'create'
            ? ['username', 'employeeId', 'roles', 'scopeRole']
            : ['username', 'id', 'employeeId', 'roles', 'scopeRole'];
        if (array_diff(array_keys($changes), $allowedKeys) !== []) {
            throw new InvalidArgumentException('Äá» xuáº¥t chá»©a thÃ´ng tin khÃ´ng Ä‘Æ°á»£c há»— trá»£.');
        }
        $username = $changes['username'] ?? null;
        if (!is_string($username)) {
            throw new InvalidArgumentException('TÃªn Ä‘Äƒng nháº­p khÃ´ng há»£p lá»‡.');
        }
        $username = trim($username);
        if ($username === '' || lumicineUtf8Length($username) > 190) {
            throw new InvalidArgumentException('TÃªn Ä‘Äƒng nháº­p pháº£i cÃ³ tá»« 1 Ä‘áº¿n 190 kÃ½ tá»±.');
        }

        $roles = (new UserModel())->validateEmployeeAccountRoles(
            $changes['roles'] ?? null,
            $changes['scopeRole'] ?? null
        );
        if ($type === 'create') {
            $employeeId = filter_var($changes['employeeId'] ?? null, FILTER_VALIDATE_INT);
            if (!$employeeId || $employeeId < 1 || !$this->employeeCanReceiveAccount((int) $employeeId)) {
                throw new InvalidArgumentException('Chá»n nhÃ¢n viÃªn Ä‘ang lÃ m viá»‡c chÆ°a Ä‘Æ°á»£c cáº¥p tÃ i khoáº£n.');
            }

            return [
                'username' => $username,
                'employeeId' => (int) $employeeId,
                'roles' => $roles,
                'scopeRole' => (string) $changes['scopeRole'],
            ];
        }

        $accountId = filter_var($changes['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$accountId || $accountId < 1 || $accountId === $userId) {
            throw new InvalidArgumentException('TÃ i khoáº£n cáº§n thay Ä‘á»•i khÃ´ng há»£p lá»‡.');
        }
        $account = $this->pdo->prepare(
            'SELECT u.employee_id,
                    COALESCE(direct.id, legacy.id) AS current_employee_id,
                    COALESCE(direct.employee_code, legacy.employee_code) AS current_employee_code,
                    COALESCE(direct.full_name, legacy.full_name) AS current_employee_name
             FROM nguoi_dung u
             LEFT JOIN nhan_vien direct ON direct.id = u.employee_id
             LEFT JOIN nhan_vien legacy
               ON direct.id IS NULL AND BINARY legacy.employee_code = BINARY u.employee_code
             WHERE u.id = :account_id
             LIMIT 1'
        );
        $account->execute(['account_id' => $accountId]);
        $row = $account->fetch();
        $currentEmployeeId = $row['current_employee_id'] ?? null;
        $employeeId = filter_var($changes['employeeId'] ?? null, FILTER_VALIDATE_INT);
        if ($currentEmployeeId === null || !$employeeId || $employeeId < 1) {
            throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y tÃ i khoáº£n Ä‘Ã£ liÃªn káº¿t vá»›i nhÃ¢n viÃªn.');
        }
        if (
            (int) $employeeId !== (int) $currentEmployeeId
            && !$this->employeeCanReceiveAccount((int) $employeeId, (int) $accountId)
        ) {
            throw new InvalidArgumentException('Chá»n nhÃ¢n viÃªn Ä‘ang lÃ m viá»‡c chÆ°a Ä‘Æ°á»£c liÃªn káº¿t vá»›i tÃ i khoáº£n khÃ¡c.');
        }

        return [
            'username' => $username,
            'id' => (int) $accountId,
            'employeeId' => (int) $employeeId,
            'previousEmployeeId' => (int) $currentEmployeeId,
            'previousEmployeeCode' => (string) $row['current_employee_code'],
            'previousEmployeeName' => (string) $row['current_employee_name'],
            'roles' => $roles,
            'scopeRole' => (string) $changes['scopeRole'],
        ];
    }

    private function employeeCanReceiveAccount(int $employeeId, ?int $exceptUserId = null): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM nhan_vien e
             WHERE e.id = :employee_id
               AND e.status = 1
               AND (e.termination_date IS NULL OR e.termination_date > CURDATE())
               AND NOT EXISTS (
                   SELECT 1 FROM nguoi_dung u
                   WHERE (u.employee_id = e.id
                      OR BINARY u.employee_code = BINARY e.employee_code)
                      ' . ($exceptUserId === null ? '' : 'AND u.id <> :except_user_id') . '
               )
             LIMIT 1'
        );
        $parameters = ['employee_id' => $employeeId];
        if ($exceptUserId !== null) {
            $parameters['except_user_id'] = $exceptUserId;
        }
        $statement->execute($parameters);

        return $statement->fetchColumn() !== false;
    }

    private function createActivationLink(int $userId, int $proposalId, int $directorId): string
    {
        $token = bin2hex(random_bytes(32));
        $revoke = $this->pdo->prepare(
            'UPDATE lumicine_account_activation_tokens
             SET used_at = COALESCE(used_at, NOW())
             WHERE user_id = :user_id AND used_at IS NULL'
        );
        $revoke->execute(['user_id' => $userId]);

        $insert = $this->pdo->prepare(
            'INSERT INTO lumicine_account_activation_tokens
                (user_id, proposal_id, token_hash, expires_at, created_by)
             VALUES
                (:user_id, :proposal_id, :token_hash,
                 DATE_ADD(NOW(), INTERVAL 48 HOUR), :creator_id)'
        );
        $insert->execute([
            'user_id' => $userId,
            'proposal_id' => $proposalId,
            'token_hash' => hash('sha256', $token),
            'creator_id' => $directorId,
        ]);
        $this->recordEvent(
            $proposalId,
            'activation_link_issued',
            'approved',
            'approved',
            $directorId,
            ['user_id' => $userId, 'expires_in_hours' => self::ACTIVATION_TOKEN_LIFETIME_HOURS]
        );

        return 'index.php?action=activate-account#token=' . $token;
    }

    private function recordEvent(
        int $proposalId,
        string $action,
        ?string $from,
        string $to,
        int $actorId,
        ?array $details
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_account_proposal_events
                (proposal_id, action, status_from, status_to, actor_user_id, details)
             VALUES
                (:proposal_id, :action, :status_from, :status_to, :actor_id, :details)'
        );
        $statement->execute([
            'proposal_id' => $proposalId,
            'action' => $action,
            'status_from' => $from,
            'status_to' => $to,
            'actor_id' => $actorId,
            'details' => $details === null
                ? null
                : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }

    private function eventsForProposal(int $proposalId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT e.action, e.status_from, e.status_to, e.details, e.created_at,
                    u.display_name AS actor_name
             FROM lumicine_account_proposal_events e
             LEFT JOIN nguoi_dung u ON u.id = e.actor_user_id
             WHERE e.proposal_id = :proposal_id
             ORDER BY e.id'
        );
        $statement->execute(['proposal_id' => $proposalId]);
        $events = $statement->fetchAll();
        foreach ($events as &$event) {
            $event['details'] = $event['details'] === null
                ? null
                : json_decode((string) $event['details'], true, 512, JSON_THROW_ON_ERROR);
        }
        unset($event);

        return $events;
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
