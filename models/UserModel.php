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
             FROM lumicine_users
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
                    u.role, COALESCE(r.name, u.role) AS role_name
             FROM lumicine_users u
             LEFT JOIN employees direct ON direct.id = u.employee_id
             LEFT JOIN employees legacy
                    ON direct.id IS NULL
                   AND BINARY legacy.employee_code = BINARY u.employee_code
             LEFT JOIN lumicine_roles r ON r.code = u.role
             WHERE COALESCE(direct.id, legacy.id) IS NOT NULL
             ORDER BY employee_name, u.username'
        )->fetchAll();
        if ($accounts === []) {
            return [];
        }

        $rolesByUser = [];
        $roles = $this->pdo->query(
            'SELECT ur.user_id, r.code, r.name
             FROM lumicine_user_roles ur
             JOIN lumicine_roles r ON r.id = ur.role_id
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
             FROM lumicine_roles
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
             FROM employees e
             WHERE e.status = 1
               AND (e.termination_date IS NULL OR e.termination_date > CURDATE())
               AND NOT EXISTS (
                   SELECT 1
                   FROM lumicine_users u
                   WHERE u.employee_id = e.id
                      OR BINARY u.employee_code = BINARY e.employee_code
               )
             ORDER BY e.full_name'
        )->fetchAll();
    }

    public function saveEmployeeAccount(array $data, int $currentUserId): int
    {
        $id = isset($data['id']) ? filter_var($data['id'], FILTER_VALIDATE_INT) : null;
        $username = $data['username'] ?? null;
        $password = $data['password'] ?? '';
        $roleCodes = null;
        $scopeRole = null;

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
            || !is_string($password)
        ) {
            throw new InvalidArgumentException('Thông tin tài khoản không hợp lệ.');
        }

        $username = trim($username);
        if ($username === '' || lumicineUtf8Length($username) > 190) {
            throw new InvalidArgumentException('Tên đăng nhập phải có từ 1 đến 190 ký tự.');
        }
        if ($password !== '' && (strlen($password) < 8 || strlen($password) > 72)) {
            throw new InvalidArgumentException('Mật khẩu phải có từ 8 đến 72 byte.');
        }

        try {
            if ($id !== null) {
                if ($id === $currentUserId) {
                    throw new InvalidArgumentException('Không thể tự chỉnh sửa tài khoản đang đăng nhập.');
                }
                $account = $this->pdo->prepare(
                    'SELECT u.id, u.role,
                            COALESCE(direct.department_id, legacy.department_id) AS department_id
                     FROM lumicine_users u
                     LEFT JOIN employees direct ON direct.id = u.employee_id
                     LEFT JOIN employees legacy
                            ON direct.id IS NULL
                           AND BINARY legacy.employee_code = BINARY u.employee_code
                     WHERE u.id = :id
                       AND COALESCE(direct.id, legacy.id) IS NOT NULL
                     FOR UPDATE'
                );
                $this->pdo->beginTransaction();
                $account->execute(['id' => $id]);
                $accountRow = $account->fetch();
                if ($accountRow === false) {
                    throw new InvalidArgumentException('Không tìm thấy tài khoản nhân viên.');
                }

                if ($password === '') {
                    $statement = $this->pdo->prepare(
                        'UPDATE lumicine_users SET username = :username WHERE id = :id'
                    );
                    $statement->execute(['username' => $username, 'id' => $id]);
                } else {
                    $statement = $this->pdo->prepare(
                        'UPDATE lumicine_users
                         SET username = :username,
                             password_hash = :password_hash,
                             must_change_password = 1
                         WHERE id = :id'
                    );
                    $statement->execute([
                        'username' => $username,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'id' => $id,
                    ]);
                }
                if ($roleCodes !== null) {
                    $this->replaceEmployeeAccountRoles(
                        (int) $id,
                        $roleCodes,
                        (string) $scopeRole,
                        $accountRow['department_id'] === null
                            ? null
                            : (int) $accountRow['department_id'],
                        $currentUserId,
                        (string) $accountRow['role']
                    );
                }

                $this->pdo->commit();
                return (int) $id;
            }

            $employeeId = filter_var($data['employeeId'] ?? null, FILTER_VALIDATE_INT);
            if (!$employeeId || $employeeId < 1 || $password === '') {
                throw new InvalidArgumentException('Chọn nhân viên và nhập mật khẩu có ít nhất 8 ký tự.');
            }

            $employeeStatement = $this->pdo->prepare(
                'SELECT e.id, e.employee_code, e.full_name, e.department_id
                 FROM employees e
                 WHERE e.id = :id
                   AND e.status = 1
                   AND (e.termination_date IS NULL OR e.termination_date > CURDATE())
                 LIMIT 1'
            );
            $employeeStatement->execute(['id' => $employeeId]);
            $employee = $employeeStatement->fetch();
            if ($employee === false) {
                throw new InvalidArgumentException('Không tìm thấy nhân viên đang làm việc.');
            }

            $accountCheck = $this->pdo->prepare(
                'SELECT id FROM lumicine_users
                 WHERE employee_id = :employee_id
                    OR BINARY employee_code = BINARY :employee_code
                 LIMIT 1'
            );
            $accountCheck->execute([
                'employee_id' => $employeeId,
                'employee_code' => $employee['employee_code'],
            ]);
            if ($accountCheck->fetchColumn() !== false) {
                throw new InvalidArgumentException('Nhân viên này đã có tài khoản đăng nhập.');
            }

            $roleCodes = $roleCodes ?? ['employee'];
            $scopeRole = $scopeRole ?? 'employee';
            $this->pdo->beginTransaction();
            $statement = $this->pdo->prepare(
                'INSERT INTO lumicine_users
                    (username, display_name, employee_code, employee_id, password_hash, role, must_change_password)
                 VALUES
                    (:username, :display_name, :employee_code, :employee_id, :password_hash, \'employee\', 1)'
            );
            $statement->execute([
                'username' => $username,
                'display_name' => $employee['full_name'],
                'employee_code' => $employee['employee_code'],
                'employee_id' => $employeeId,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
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
            $this->pdo->commit();

            return $newId;
        } catch (PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($exception->getCode() === '23000') {
                throw new InvalidArgumentException('Tên đăng nhập đã tồn tại hoặc nhân viên đã được cấp tài khoản.');
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function deleteEmployeeAccount(int $id, int $currentUserId): void
    {
        if ($id < 1 || $id === $currentUserId) {
            throw new InvalidArgumentException('Tài khoản cần xóa không hợp lệ.');
        }

        $statement = $this->pdo->prepare(
            'DELETE FROM lumicine_users WHERE id = :id AND role = \'employee\''
        );
        $statement->execute(['id' => $id]);
        if ($statement->rowCount() === 0) {
            throw new InvalidArgumentException('Không tìm thấy tài khoản nhân viên.');
        }
    }

    public function setEmployeeAccountRole(int $accountId, string $role, int $currentUserId): void
    {
        $account = $this->pdo->prepare(
            'SELECT role FROM lumicine_users WHERE id = :id LIMIT 1'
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
            $currentUserId
        );
    }

    public function setEmployeeAccountRoles(
        int $accountId,
        array $roles,
        string $scopeRole,
        int $currentUserId
    ): void {
        $roleCodes = $this->validateRoleSelection($roles, $scopeRole);
        if ($accountId < 1 || $accountId === $currentUserId) {
            throw new InvalidArgumentException('Vai trò tài khoản không hợp lệ.');
        }
        $this->pdo->beginTransaction();
        try {
            $account = $this->pdo->prepare(
                'SELECT u.role,
                        COALESCE(direct.department_id, legacy.department_id) AS department_id
                 FROM lumicine_users u
                 LEFT JOIN employees direct ON direct.id = u.employee_id
                 LEFT JOIN employees legacy
                    ON direct.id IS NULL
                   AND BINARY legacy.employee_code = BINARY u.employee_code
                 WHERE u.id = :id
                   AND COALESCE(direct.id, legacy.id) IS NOT NULL
                 FOR UPDATE'
            );
            $account->execute(['id' => $accountId]);
            $accountRow = $account->fetch();
            if ($accountRow === false) {
                throw new InvalidArgumentException('Không tìm thấy tài khoản đã liên kết với nhân viên.');
            }
            $this->replaceEmployeeAccountRoles(
                $accountId,
                $roleCodes,
                $scopeRole,
                $accountRow['department_id'] === null ? null : (int) $accountRow['department_id'],
                $currentUserId,
                (string) $accountRow['role']
            );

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
             FROM lumicine_user_roles ur
             JOIN lumicine_roles r ON r.id = ur.role_id
             WHERE ur.user_id = :user_id
             ORDER BY r.name'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    private function validateRoleSelection($roles, $scopeRole): array
    {
        if (!is_array($roles) || $roles === [] || !is_string($scopeRole)) {
            throw new InvalidArgumentException('Hãy chọn ít nhất một vai trò và vai trò chính xác định phạm vi.');
        }

        $roleCodes = [];
        foreach ($roles as $role) {
            if (
                !is_string($role)
                || !in_array($role, self::EMPLOYEE_ACCOUNT_ROLE_CODES, true)
                || in_array($role, $roleCodes, true)
            ) {
                throw new InvalidArgumentException('Danh sách vai trò tài khoản không hợp lệ.');
            }
            $roleCodes[] = $role;
        }
        if (!in_array($scopeRole, $roleCodes, true)) {
            throw new InvalidArgumentException('Vai trò chính phải nằm trong danh sách vai trò đã chọn.');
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
            throw new InvalidArgumentException('Hãy phân nhân viên vào phòng ban trước khi cấp vai trò quản lý phòng ban.');
        }

        $roleIds = [];
        $roleStatement = $this->pdo->prepare(
            'SELECT id FROM lumicine_roles
             WHERE code = :role AND is_active = 1
             LIMIT 1'
        );
        foreach ($roleCodes as $roleCode) {
            $roleStatement->execute(['role' => $roleCode]);
            $roleId = $roleStatement->fetchColumn();
            if ($roleId === false) {
                throw new InvalidArgumentException('Vai trò không tồn tại hoặc đã bị vô hiệu hóa.');
            }
            $roleIds[] = (int) $roleId;
        }

        $oldRolesQuery = $this->pdo->prepare(
            'SELECT r.code
             FROM lumicine_user_roles ur
             JOIN lumicine_roles r ON r.id = ur.role_id
             WHERE ur.user_id = :user_id
             ORDER BY r.code'
        );
        $oldRolesQuery->execute(['user_id' => $accountId]);
        $oldRoles = array_column($oldRolesQuery->fetchAll(), 'code');

        $updateScopeRole = $this->pdo->prepare(
            'UPDATE lumicine_users SET role = :role WHERE id = :id'
        );
        $updateScopeRole->execute(['role' => $scopeRole, 'id' => $accountId]);

        $deleteRoles = $this->pdo->prepare(
            'DELETE FROM lumicine_user_roles WHERE user_id = :user_id'
        );
        $deleteRoles->execute(['user_id' => $accountId]);

        $insertRole = $this->pdo->prepare(
            'INSERT INTO lumicine_user_roles (user_id, role_id)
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
                'INSERT INTO lumicine_activity_logs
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
            throw new InvalidArgumentException('Tài khoản không hợp lệ.');
        }
        if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            throw new InvalidArgumentException('Mật khẩu mới phải có từ 8 đến 72 byte.');
        }
        if (!hash_equals($newPassword, $confirmation)) {
            throw new InvalidArgumentException('Mật khẩu xác nhận không khớp.');
        }

        $account = $this->pdo->prepare(
            'SELECT password_hash, must_change_password
             FROM lumicine_users
             WHERE id = :id AND is_active = 1
             LIMIT 1'
        );
        $account->execute(['id' => $userId]);
        $accountRow = $account->fetch();
        if ($accountRow === false) {
            throw new InvalidArgumentException('Không tìm thấy tài khoản nhân viên.');
        }
        $passwordHash = $accountRow['password_hash'] ?? null;
        $mustChangePassword = (int) ($accountRow['must_change_password'] ?? 0) === 1;
        if (
            !is_string($passwordHash)
            || (!$mustChangePassword
                && (!is_string($currentPassword) || !password_verify($currentPassword, $passwordHash)))
        ) {
            throw new InvalidArgumentException('Mật khẩu hiện tại không đúng.');
        }
        if (password_verify($newPassword, $passwordHash)) {
            throw new InvalidArgumentException('Mật khẩu mới phải khác mật khẩu hiện tại.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE lumicine_users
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
            throw new InvalidArgumentException('Tài khoản đã thay đổi. Hãy đăng nhập lại rồi thử lại.');
        }
    }

    public function dismissEmployeePasswordPrompt(int $userId, bool $dontShowAgain): void
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('Tài khoản không hợp lệ.');
        }

        $account = $this->pdo->prepare(
            'SELECT must_change_password
             FROM lumicine_users
             WHERE id = :id AND is_active = 1
             LIMIT 1'
        );
        $account->execute(['id' => $userId]);
        $mustChangePassword = $account->fetchColumn();
        if ($mustChangePassword === false) {
            throw new InvalidArgumentException('Không tìm thấy tài khoản nhân viên đang hoạt động.');
        }

        if ($dontShowAgain && (int) $mustChangePassword === 1) {
            $statement = $this->pdo->prepare(
                'UPDATE lumicine_users
                 SET must_change_password = 0
                 WHERE id = :id
                   AND is_active = 1
                   AND must_change_password = 1'
            );
            $statement->execute(['id' => $userId]);
            if ($statement->rowCount() !== 1) {
                throw new InvalidArgumentException('Trạng thái tài khoản đã thay đổi. Hãy tải lại trang rồi thử lại.');
            }
        }
    }

    public function findByUsername(string $username): ?array
    {
        $column = $this->pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = \'lumicine_users\'
               AND COLUMN_NAME = \'employee_id\''
        );
        $column->execute();
        $employeeIdColumn = (int) $column->fetchColumn() > 0
            ? 'employee_id'
            : 'NULL AS employee_id';
        $statement = $this->pdo->prepare(
            'SELECT id, username, display_name, employee_code, ' . $employeeIdColumn
            . ', password_hash, role, is_active, must_change_password
               FROM lumicine_users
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
