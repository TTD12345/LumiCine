<?php

class UserModel extends BaseModel
{
    private const EMPLOYEE_ACCOUNT_ROLE_CODES = [
        'employee',
        'accountant',
        'hr',
        'chairman',
        'deputy_chairman',
        'director',
        'deputy_director',
        'department_head',
        'department_deputy',
    ];

    public function isUserActive(int $userId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT is_active
             FROM nguoi_dung
             WHERE id = :user_id
             LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn() === 1;
    }

    public function listEmployeeAccounts(): array
    {
        $accounts = $this->pdo->query(
            'SELECT u.id, u.username, u.display_name, u.employee_code,
                    COALESCE(direct.id, legacy.id) AS employee_id,
                    COALESCE(direct.employee_code, legacy.employee_code, u.employee_code) AS code,
                    COALESCE(direct.full_name, legacy.full_name, u.display_name) AS employee_name,
                    COALESCE(direct.position_title, legacy.position_title, \'\') AS position,
                    u.role, COALESCE(r.name, u.role) AS role_name, u.is_active,
                    EXISTS (
                        SELECT 1
                        FROM lumicine_account_proposals p
                        WHERE p.target_user_id = u.id
                          AND p.proposal_type = \'create\'
                          AND p.status = \'approved\'
                    ) AS pending_activation
             FROM nguoi_dung u
             LEFT JOIN nhan_vien direct ON direct.id = u.employee_id
             LEFT JOIN nhan_vien legacy
                    ON direct.id IS NULL
                   AND BINARY legacy.employee_code = BINARY u.employee_code
             LEFT JOIN vai_tro r ON r.code = u.role
             WHERE COALESCE(direct.id, legacy.id) IS NOT NULL
             ORDER BY employee_name, u.username'
        )->fetchAll();
        if ($accounts === []) {
            return [];
        }

        $rolesByUser = [];
        $roles = $this->pdo->query(
            'SELECT ur.user_id, r.code, r.name
             FROM vai_tro_theo_nguoi_dung ur
             JOIN vai_tro r ON r.id = ur.role_id
             ORDER BY r.name'
        )->fetchAll();
        foreach ($roles as $role) {
            $userId = (int) $role['user_id'];
            $rolesByUser[$userId]['codes'][] = (string) $role['code'];
            $rolesByUser[$userId]['names'][] = (string) $role['name'];
        }

        foreach ($accounts as &$account) {
            $userId = (int) $account['id'];
            $accountRoles = $rolesByUser[$userId] ?? null;
            if ($accountRoles === null) {
                $accountRoles = [
                    'codes' => [(string) $account['role']],
                    'names' => [(string) $account['role_name']],
                ];
            }
            $account['role_codes'] = $accountRoles['codes'];
            $account['role_names'] = $accountRoles['names'];
        }
        unset($account);

        return $accounts;
    }

    public function listEmployeeAccountRoles(): array
    {
        return $this->pdo->query(
            'SELECT code, name
             FROM vai_tro
             WHERE is_active = 1
               AND code IN (\'employee\', \'accountant\', \'hr\', \'chairman\',
                            \'deputy_chairman\', \'director\', \'deputy_director\',
                            \'department_head\', \'department_deputy\')
             ORDER BY name'
        )->fetchAll();
    }

    public function listEmployeesWithoutAccounts(): array
    {
        return $this->pdo->query(
            'SELECT e.id, e.employee_code AS code, e.full_name AS name
             FROM nhan_vien e
             WHERE e.status = 1
               AND (e.termination_date IS NULL OR e.termination_date > CURDATE())
               AND NOT EXISTS (
                   SELECT 1
                   FROM nguoi_dung u
                   WHERE u.employee_id = e.id
                      OR BINARY u.employee_code = BINARY e.employee_code
               )
             ORDER BY e.full_name'
        )->fetchAll();
    }

    public function saveEmployeeAccount(
        array $data,
        int $currentUserId,
        bool $approvedProposal = false
    ): int {
        $id = isset($data['id']) ? filter_var($data['id'], FILTER_VALIDATE_INT) : null;
        $username = $data['username'] ?? null;
        $roleCodes = null;
        $scopeRole = null;

        if (array_key_exists('password', $data)) {
            throw new InvalidArgumentException('Máº­t kháº©u khÃ´ng Ä‘Æ°á»£c quáº£n lÃ½ trong thÃ´ng tin tÃ i khoáº£n.');
        }
        if (array_key_exists('roles', $data)) {
            $roleCodes = $this->validateRoleSelection(
                $data['roles'],
                $data['scopeRole'] ?? null
            );
            $scopeRole = (string) $data['scopeRole'];
        }

        if (
            ($id !== null && (!$id || $id < 1))
            || !is_string($username)
        ) {
            throw new InvalidArgumentException('ThÃ´ng tin tÃ i khoáº£n khÃ´ng há»£p lá»‡.');
        }

        $username = trim($username);
        if ($username === '' || lumicineUtf8Length($username) > 190) {
            throw new InvalidArgumentException('TÃªn Ä‘Äƒng nháº­p pháº£i cÃ³ tá»« 1 Ä‘áº¿n 190 kÃ½ tá»±.');
        }

        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($id !== null) {
                if (!$approvedProposal) {
                    throw new DomainException('Thay Ä‘á»•i tÃ i khoáº£n chá»‰ Ä‘Æ°á»£c Ã¡p dá»¥ng sau khi GiÃ¡m Ä‘á»‘c phÃª duyá»‡t Ä‘á» xuáº¥t.');
                }
                if ($id === $currentUserId) {
                    throw new InvalidArgumentException('KhÃ´ng thá»ƒ tá»± chá»‰nh sá»­a tÃ i khoáº£n Ä‘ang Ä‘Äƒng nháº­p.');
                }
                $employeeId = filter_var($data['employeeId'] ?? null, FILTER_VALIDATE_INT);
                if (!$employeeId || $employeeId < 1) {
                    throw new InvalidArgumentException('Chá»n nhÃ¢n viÃªn há»£p lá»‡.');
                }
                $account = $this->pdo->prepare(
                    'SELECT u.id, u.role,
                            COALESCE(direct.id, legacy.id) AS employee_id
                     FROM nguoi_dung u
                     LEFT JOIN nhan_vien direct ON direct.id = u.employee_id
                     LEFT JOIN nhan_vien legacy
                            ON direct.id IS NULL
                           AND BINARY legacy.employee_code = BINARY u.employee_code
                     WHERE u.id = :id
                       AND COALESCE(direct.id, legacy.id) IS NOT NULL
                     FOR UPDATE'
                );
                if ($ownsTransaction) {
                    $this->pdo->beginTransaction();
                }
                $account->execute(['id' => $id]);
                $accountRow = $account->fetch();
                if ($accountRow === false) {
                    throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y tÃ i khoáº£n nhÃ¢n viÃªn.');
                }
                $expectedEmployeeId = filter_var(
                    $data['previousEmployeeId'] ?? null,
                    FILTER_VALIDATE_INT
                );
                if (
                    !$expectedEmployeeId
                    || (int) $expectedEmployeeId !== (int) $accountRow['employee_id']
                ) {
                    throw new InvalidArgumentException('LiÃªn káº¿t nhÃ¢n viÃªn Ä‘Ã£ thay Ä‘á»•i sau khi láº­p Ä‘á» xuáº¥t. HÃ£y táº¡o Ä‘á» xuáº¥t má»›i.');
                }

                $employeeStatement = $this->pdo->prepare(
                    'SELECT e.id, e.employee_code, e.department_id
                     FROM nhan_vien e
                     WHERE e.id = :employee_id
                       AND (
                           (e.status = 1 AND (e.termination_date IS NULL OR e.termination_date > CURDATE()))
                           OR e.id = :current_employee_id
                       )
                     LIMIT 1
                     FOR UPDATE'
                );
                $employeeStatement->execute([
                    'employee_id' => $employeeId,
                    'current_employee_id' => $accountRow['employee_id'],
                ]);
                $employee = $employeeStatement->fetch();
                if ($employee === false) {
                    throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y nhÃ¢n viÃªn Ä‘ang lÃ m viá»‡c.');
                }

                $accountCheck = $this->pdo->prepare(
                    'SELECT id FROM nguoi_dung
                     WHERE id <> :user_id
                       AND (employee_id = :employee_id
                            OR BINARY employee_code = BINARY :employee_code)
                     LIMIT 1
                     FOR UPDATE'
                );
                $accountCheck->execute([
                    'user_id' => $id,
                    'employee_id' => $employeeId,
                    'employee_code' => $employee['employee_code'],
                ]);
                if ($accountCheck->fetchColumn() !== false) {
                    throw new InvalidArgumentException('NhÃ¢n viÃªn nÃ y Ä‘Ã£ Ä‘Æ°á»£c liÃªn káº¿t vá»›i tÃ i khoáº£n khÃ¡c.');
                }

                $statement = $this->pdo->prepare(
                    'UPDATE nguoi_dung
                     SET username = :username, employee_code = :employee_code, employee_id = :employee_id
                     WHERE id = :id'
                );
                $statement->execute([
                    'username' => $username,
                    'employee_code' => $employee['employee_code'],
                    'employee_id' => $employeeId,
                    'id' => $id,
                ]);
                if ($roleCodes !== null) {
                    $this->replaceEmployeeAccountRoles(
                        (int) $id,
                        $roleCodes,
                        (string) $scopeRole,
                        $employee['department_id'] === null
                            ? null
                            : (int) $employee['department_id'],
                        $currentUserId,
                        (string) $accountRow['role']
                    );
                }

                if ($ownsTransaction) {
                    $this->pdo->commit();
                }
                return (int) $id;
            }

            if (!$approvedProposal) {
                throw new DomainException('TÃ i khoáº£n má»›i chá»‰ Ä‘Æ°á»£c táº¡o sau khi GiÃ¡m Ä‘á»‘c phÃª duyá»‡t Ä‘á» xuáº¥t.');
            }
            $employeeId = filter_var($data['employeeId'] ?? null, FILTER_VALIDATE_INT);
            if (!$employeeId || $employeeId < 1) {
                throw new InvalidArgumentException('Chá»n nhÃ¢n viÃªn há»£p lá»‡.');
            }

            if ($ownsTransaction) {
                $this->pdo->beginTransaction();
            }
            $employeeStatement = $this->pdo->prepare(
                'SELECT e.id, e.employee_code, e.full_name, e.department_id
                 FROM nhan_vien e
                 WHERE e.id = :id
                   AND e.status = 1
                   AND (e.termination_date IS NULL OR e.termination_date > CURDATE())
                 LIMIT 1
                 FOR UPDATE'
            );
            $employeeStatement->execute(['id' => $employeeId]);
            $employee = $employeeStatement->fetch();
            if ($employee === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y nhÃ¢n viÃªn Ä‘ang lÃ m viá»‡c.');
            }

            $accountCheck = $this->pdo->prepare(
                'SELECT id FROM nguoi_dung
                 WHERE employee_id = :employee_id
                    OR BINARY employee_code = BINARY :employee_code
             LIMIT 1
             FOR UPDATE'
            );
            $accountCheck->execute([
                'employee_id' => $employeeId,
                'employee_code' => $employee['employee_code'],
            ]);
            if ($accountCheck->fetchColumn() !== false) {
                throw new InvalidArgumentException('NhÃ¢n viÃªn nÃ y Ä‘Ã£ cÃ³ tÃ i khoáº£n Ä‘Äƒng nháº­p.');
            }

            $roleCodes = $roleCodes ?? ['employee'];
            $scopeRole = $scopeRole ?? 'employee';
            $statement = $this->pdo->prepare(
                'INSERT INTO nguoi_dung
                    (username, display_name, employee_code, employee_id, password_hash, role,
                     must_change_password, is_active)
                 VALUES
                    (:username, :display_name, :employee_code, :employee_id, :password_hash,
                     \'employee\', 0, 0)'
            );
            $statement->execute([
                'username' => $username,
                'display_name' => $employee['full_name'],
                'employee_code' => $employee['employee_code'],
                'employee_id' => $employeeId,
                'password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
            ]);

            $newId = (int) $this->pdo->lastInsertId();
            $this->replaceEmployeeAccountRoles(
                $newId,
                $roleCodes,
                $scopeRole,
                $employee['department_id'] === null ? null : (int) $employee['department_id'],
                $currentUserId,
                'employee'
            );
            if ($ownsTransaction) {
                $this->pdo->commit();
            }

            return $newId;
        } catch (PDOException $exception) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($exception->getCode() === '23000') {
                throw new InvalidArgumentException('TÃªn Ä‘Äƒng nháº­p Ä‘Ã£ tá»“n táº¡i hoáº·c nhÃ¢n viÃªn Ä‘Ã£ Ä‘Æ°á»£c cáº¥p tÃ i khoáº£n.');
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function deleteEmployeeAccount(int $id, int $currentUserId): void
    {
        if ($id < 1 || $id === $currentUserId) {
            throw new InvalidArgumentException('TÃ i khoáº£n cáº§n xÃ³a khÃ´ng há»£p lá»‡.');
        }

        $statement = $this->pdo->prepare(
            'DELETE FROM nguoi_dung WHERE id = :id AND role = \'employee\''
        );
        $statement->execute(['id' => $id]);
        if ($statement->rowCount() === 0) {
            throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y tÃ i khoáº£n nhÃ¢n viÃªn.');
        }
    }

    public function setEmployeeAccountRole(
        int $accountId,
        string $role,
        int $currentUserId,
        bool $approvedProposal = false
    ): void
    {
        if (!$approvedProposal) {
            throw new DomainException('Thay đổi vai trò chỉ được áp dụng sau khi được phê duyệt.');
        }
        $account = $this->pdo->prepare(
            'SELECT role FROM nguoi_dung WHERE id = :id LIMIT 1'
        );
        $account->execute(['id' => $accountId]);
        $previousScopeRole = $account->fetchColumn();
        $roles = array_column($this->rolesForUser($accountId), 'code');
        $roles = array_values(array_filter(
            $roles,
            static fn (string $assignedRole): bool => $assignedRole !== $previousScopeRole
                && in_array($assignedRole, self::EMPLOYEE_ACCOUNT_ROLE_CODES, true)
        ));
        $roles[] = $role;

        $this->setEmployeeAccountRoles(
            $accountId,
            array_values(array_unique($roles)),
            $role,
            $currentUserId,
            true
        );
    }

    public function setEmployeeAccountRoles(
        int $accountId,
        array $roles,
        string $scopeRole,
        int $currentUserId,
        bool $approvedProposal = false
    ): void {
        if (!$approvedProposal) {
            throw new DomainException('Thay đổi vai trò chỉ được áp dụng sau khi được phê duyệt.');
        }
        $roleCodes = $this->validateRoleSelection($roles, $scopeRole);
        if ($accountId < 1 || $accountId === $currentUserId) {
            throw new InvalidArgumentException('Vai trÃ² tÃ i khoáº£n khÃ´ng há»£p lá»‡.');
        }
        $ownsTransaction = !$this->pdo->inTransaction();
        if ($ownsTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $account = $this->pdo->prepare(
                'SELECT u.role,
                        COALESCE(direct.department_id, legacy.department_id) AS department_id
                 FROM nguoi_dung u
                 LEFT JOIN nhan_vien direct ON direct.id = u.employee_id
                 LEFT JOIN nhan_vien legacy
                    ON direct.id IS NULL
                   AND BINARY legacy.employee_code = BINARY u.employee_code
                 WHERE u.id = :id
                   AND COALESCE(direct.id, legacy.id) IS NOT NULL
                 FOR UPDATE'
            );
            $account->execute(['id' => $accountId]);
            $accountRow = $account->fetch();
            if ($accountRow === false) {
                throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y tÃ i khoáº£n Ä‘Ã£ liÃªn káº¿t vá»›i nhÃ¢n viÃªn.');
            }
            $this->replaceEmployeeAccountRoles(
                $accountId,
                $roleCodes,
                $scopeRole,
                $accountRow['department_id'] === null ? null : (int) $accountRow['department_id'],
                $currentUserId,
                (string) $accountRow['role']
            );

            if ($ownsTransaction) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function validateEmployeeAccountRoles($roles, $scopeRole): array
    {
        return $this->validateRoleSelection($roles, $scopeRole);
    }

    public function activateEmployeeAccount(string $token, string $password, string $confirmation): void
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            throw new InvalidArgumentException('LiÃªn káº¿t kÃ­ch hoáº¡t khÃ´ng há»£p lá»‡ hoáº·c Ä‘Ã£ háº¿t háº¡n.');
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            throw new InvalidArgumentException('Máº­t kháº©u má»›i pháº£i cÃ³ tá»« 8 Ä‘áº¿n 72 byte.');
        }
        if (!hash_equals($password, $confirmation)) {
            throw new InvalidArgumentException('Máº­t kháº©u xÃ¡c nháº­n khÃ´ng khá»›p.');
        }

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'SELECT t.id, t.user_id
                 FROM lumicine_account_activation_tokens t
                 JOIN nguoi_dung u ON u.id = t.user_id
                 WHERE t.token_hash = :token_hash
                   AND t.used_at IS NULL
                   AND t.expires_at > NOW()
                   AND u.is_active = 0
                 LIMIT 1
                 FOR UPDATE'
            );
            $statement->execute(['token_hash' => hash('sha256', $token)]);
            $activation = $statement->fetch();
            if ($activation === false) {
                throw new InvalidArgumentException('LiÃªn káº¿t kÃ­ch hoáº¡t khÃ´ng há»£p lá»‡ hoáº·c Ä‘Ã£ háº¿t háº¡n.');
            }

            $updateUser = $this->pdo->prepare(
                'UPDATE nguoi_dung
                 SET password_hash = :password_hash, must_change_password = 0, is_active = 1
                 WHERE id = :user_id AND is_active = 0'
            );
            $updateUser->execute([
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'user_id' => (int) $activation['user_id'],
            ]);
            if ($updateUser->rowCount() !== 1) {
                throw new InvalidArgumentException('LiÃªn káº¿t kÃ­ch hoáº¡t khÃ´ng há»£p lá»‡ hoáº·c Ä‘Ã£ háº¿t háº¡n.');
            }

            $consumeToken = $this->pdo->prepare(
                'UPDATE lumicine_account_activation_tokens
                 SET used_at = NOW()
                 WHERE id = :token_id AND used_at IS NULL'
            );
            $consumeToken->execute(['token_id' => (int) $activation['id']]);
            if ($consumeToken->rowCount() !== 1) {
                throw new InvalidArgumentException('LiÃªn káº¿t kÃ­ch hoáº¡t khÃ´ng há»£p lá»‡ hoáº·c Ä‘Ã£ háº¿t háº¡n.');
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function rolesForUser(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT r.code, r.name
             FROM vai_tro_theo_nguoi_dung ur
             JOIN vai_tro r ON r.id = ur.role_id
             WHERE ur.user_id = :user_id
             ORDER BY r.name'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    private function validateRoleSelection($roles, $scopeRole): array
    {
        if (!is_array($roles) || $roles === [] || !is_string($scopeRole)) {
            throw new InvalidArgumentException('HÃ£y chá»n Ã­t nháº¥t má»™t vai trÃ² vÃ  vai trÃ² chÃ­nh xÃ¡c Ä‘á»‹nh pháº¡m vi.');
        }

        $roleCodes = [];
        foreach ($roles as $role) {
            if (
                !is_string($role)
                || !in_array($role, self::EMPLOYEE_ACCOUNT_ROLE_CODES, true)
                || in_array($role, $roleCodes, true)
            ) {
                throw new InvalidArgumentException('Danh sÃ¡ch vai trÃ² tÃ i khoáº£n khÃ´ng há»£p lá»‡.');
            }
            $roleCodes[] = $role;
        }
        if (!in_array($scopeRole, $roleCodes, true)) {
            throw new InvalidArgumentException('Vai trÃ² chÃ­nh pháº£i náº±m trong danh sÃ¡ch vai trÃ² Ä‘Ã£ chá»n.');
        }

        return $roleCodes;
    }

    private function replaceEmployeeAccountRoles(
        int $accountId,
        array $roleCodes,
        string $scopeRole,
        ?int $departmentId,
        int $currentUserId,
        string $previousScopeRole
    ): void {
        if (
            $departmentId === null
            && array_intersect($roleCodes, ['department_head', 'department_deputy']) !== []
        ) {
            throw new InvalidArgumentException('HÃ£y phÃ¢n nhÃ¢n viÃªn vÃ o phÃ²ng ban trÆ°á»›c khi cáº¥p vai trÃ² quáº£n lÃ½ phÃ²ng ban.');
        }

        $roleIds = [];
        $roleStatement = $this->pdo->prepare(
            'SELECT id FROM vai_tro
             WHERE code = :role AND is_active = 1
             LIMIT 1'
        );
        foreach ($roleCodes as $roleCode) {
            $roleStatement->execute(['role' => $roleCode]);
            $roleId = $roleStatement->fetchColumn();
            if ($roleId === false) {
                throw new InvalidArgumentException('Vai trÃ² khÃ´ng tá»“n táº¡i hoáº·c Ä‘Ã£ bá»‹ vÃ´ hiá»‡u hÃ³a.');
            }
            $roleIds[] = (int) $roleId;
        }

        $oldRolesQuery = $this->pdo->prepare(
            'SELECT r.code
             FROM vai_tro_theo_nguoi_dung ur
             JOIN vai_tro r ON r.id = ur.role_id
             WHERE ur.user_id = :user_id
             ORDER BY r.code'
        );
        $oldRolesQuery->execute(['user_id' => $accountId]);
        $oldRoles = array_column($oldRolesQuery->fetchAll(), 'code');

        $updateScopeRole = $this->pdo->prepare(
            'UPDATE nguoi_dung SET role = :role WHERE id = :id'
        );
        $updateScopeRole->execute(['role' => $scopeRole, 'id' => $accountId]);

        $deleteRoles = $this->pdo->prepare(
            'DELETE FROM vai_tro_theo_nguoi_dung WHERE user_id = :user_id'
        );
        $deleteRoles->execute(['user_id' => $accountId]);

        $insertRole = $this->pdo->prepare(
            'INSERT INTO vai_tro_theo_nguoi_dung (user_id, role_id)
             VALUES (:user_id, :role_id)'
        );
        foreach ($roleIds as $roleId) {
            $insertRole->execute(['user_id' => $accountId, 'role_id' => $roleId]);
        }

        sort($oldRoles);
        $newRoles = $roleCodes;
        sort($newRoles);
        if ($oldRoles !== $newRoles || $previousScopeRole !== $scopeRole) {
            $activity = $this->pdo->prepare(
                'INSERT INTO nhat_ky_hoat_dong
                    (user_id, action, entity_type, entity_id, old_values, new_values, ip_address)
                 VALUES
                    (:user_id, \'employee_account.roles_changed\', \'user\', :entity_id,
                     :old_values, :new_values, :ip_address)'
            );
            $activity->execute([
                'user_id' => $currentUserId,
                'entity_id' => (string) $accountId,
                'old_values' => json_encode([
                    'roles' => $oldRoles,
                    'scope_role' => $previousScopeRole,
                ], JSON_UNESCAPED_UNICODE),
                'new_values' => json_encode([
                    'roles' => $newRoles,
                    'scope_role' => $scopeRole,
                ], JSON_UNESCAPED_UNICODE),
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        }
    }

    public function changeEmployeePassword(
        int $userId,
        ?string $currentPassword,
        string $newPassword,
        string $confirmation
    ): void {
        if ($userId < 1) {
            throw new InvalidArgumentException('TÃ i khoáº£n khÃ´ng há»£p lá»‡.');
        }
        if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            throw new InvalidArgumentException('Máº­t kháº©u má»›i pháº£i cÃ³ tá»« 8 Ä‘áº¿n 72 byte.');
        }
        if (!hash_equals($newPassword, $confirmation)) {
            throw new InvalidArgumentException('Máº­t kháº©u xÃ¡c nháº­n khÃ´ng khá»›p.');
        }

        $account = $this->pdo->prepare(
            'SELECT password_hash, must_change_password
             FROM nguoi_dung
             WHERE id = :id AND is_active = 1
             LIMIT 1'
        );
        $account->execute(['id' => $userId]);
        $accountRow = $account->fetch();
        if ($accountRow === false) {
            throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y tÃ i khoáº£n nhÃ¢n viÃªn.');
        }
        $passwordHash = $accountRow['password_hash'] ?? null;
        $mustChangePassword = (int) ($accountRow['must_change_password'] ?? 0) === 1;
        if (
            !is_string($passwordHash)
            || (!$mustChangePassword
                && (!is_string($currentPassword) || !password_verify($currentPassword, $passwordHash)))
        ) {
            throw new InvalidArgumentException('Máº­t kháº©u hiá»‡n táº¡i khÃ´ng Ä‘Ãºng.');
        }
        if (password_verify($newPassword, $passwordHash)) {
            throw new InvalidArgumentException('Máº­t kháº©u má»›i pháº£i khÃ¡c máº­t kháº©u hiá»‡n táº¡i.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE nguoi_dung
             SET password_hash = :password_hash, must_change_password = 0
             WHERE id = :id
               AND is_active = 1
               AND must_change_password = :must_change_password
               AND password_hash = :current_hash'
        );
        $statement->execute([
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'id' => $userId,
            'must_change_password' => $mustChangePassword ? 1 : 0,
            'current_hash' => $passwordHash,
        ]);
        if ($statement->rowCount() !== 1) {
            throw new InvalidArgumentException('TÃ i khoáº£n Ä‘Ã£ thay Ä‘á»•i. HÃ£y Ä‘Äƒng nháº­p láº¡i rá»“i thá»­ láº¡i.');
        }
    }

    public function dismissEmployeePasswordPrompt(int $userId, bool $dontShowAgain): void
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('TÃ i khoáº£n khÃ´ng há»£p lá»‡.');
        }

        $account = $this->pdo->prepare(
            'SELECT must_change_password
             FROM nguoi_dung
             WHERE id = :id AND is_active = 1
             LIMIT 1'
        );
        $account->execute(['id' => $userId]);
        $mustChangePassword = $account->fetchColumn();
        if ($mustChangePassword === false) {
            throw new InvalidArgumentException('KhÃ´ng tÃ¬m tháº¥y tÃ i khoáº£n nhÃ¢n viÃªn Ä‘ang hoáº¡t Ä‘á»™ng.');
        }

        if ($dontShowAgain && (int) $mustChangePassword === 1) {
            $statement = $this->pdo->prepare(
                'UPDATE nguoi_dung
                 SET must_change_password = 0
                 WHERE id = :id
                   AND is_active = 1
                   AND must_change_password = 1'
            );
            $statement->execute(['id' => $userId]);
            if ($statement->rowCount() !== 1) {
                throw new InvalidArgumentException('Tráº¡ng thÃ¡i tÃ i khoáº£n Ä‘Ã£ thay Ä‘á»•i. HÃ£y táº£i láº¡i trang rá»“i thá»­ láº¡i.');
            }
        }
    }

    public function findByUsername(string $username): ?array
    {
        $column = $this->pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = \'nguoi_dung\'
               AND COLUMN_NAME = \'employee_id\''
        );
        $column->execute();
        $employeeIdColumn = (int) $column->fetchColumn() > 0
            ? 'employee_id'
            : 'NULL AS employee_id';
        $statement = $this->pdo->prepare(
            'SELECT id, username, display_name, employee_code, ' . $employeeIdColumn
            . ', password_hash, role, is_active, must_change_password
               FROM nguoi_dung
               WHERE username = :username
               LIMIT 1'
        );
        $statement->execute(['username' => $username]);
        $user = $statement->fetch();

        if ($user === false) {
            return null;
        }

        $user['roles'] = $this->rolesForUser((int) $user['id']);
        if ($user['roles'] === []) {
            $user['roles'][] = [
                'code' => (string) $user['role'],
                'name' => (string) $user['role'],
            ];
        }

        return $user;
    }
}
