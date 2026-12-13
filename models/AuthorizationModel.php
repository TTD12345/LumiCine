<?php

class AuthorizationModel extends BaseModel
{
    private const COMPANY_SCOPE_ROLES = ['director', 'hr'];
    private const VIEW_ONLY_COMPANY_ROLES = ['chairman', 'deputy_chairman', 'accountant'];
    private const DEPARTMENT_SCOPE_ROLES = ['department_head', 'department_deputy', 'deputy_director'];

    public function hasPermission(int $userId, string $permissionCode): bool
    {
        $effectivePermissionCode = match ($permissionCode) {
            'employee.view_all' => 'employees.view',
            'employee.view_department' => 'employees.view',
            'employee.view_own' => 'employees.view',
            default => $permissionCode,
        };

        $statement = $this->pdo->prepare(
            'SELECT
                EXISTS (
                    SELECT 1
                    FROM lumicine_user_permissions up
                    JOIN lumicine_permissions p ON p.id = up.permission_id
                    WHERE up.user_id = :deny_user_id
                      AND p.code = :deny_code
                      AND up.effect = \'deny\'
                ) AS explicitly_denied,
                EXISTS (
                    SELECT 1
                    FROM lumicine_user_permissions up
                    JOIN lumicine_permissions p ON p.id = up.permission_id
                    WHERE up.user_id = :grant_user_id
                      AND p.code = :grant_code
                      AND up.effect = \'grant\'
                ) AS explicitly_granted,
                EXISTS (
                    SELECT 1
                    FROM lumicine_user_roles ur
                    JOIN lumicine_roles r ON r.id = ur.role_id AND r.is_active = 1
                    JOIN lumicine_role_permissions rp ON rp.role_id = r.id
                    JOIN lumicine_permissions p ON p.id = rp.permission_id
                    WHERE ur.user_id = :secondary_user_id
                      AND p.code = :secondary_code
                )
                OR (
                    NOT EXISTS (
                        SELECT 1 FROM lumicine_user_roles legacy_roles
                        WHERE legacy_roles.user_id = :legacy_roles_user_id
                    )
                    AND EXISTS (
                        SELECT 1
                        FROM lumicine_users u
                        JOIN lumicine_roles r
                          ON r.code = u.role
                         AND r.is_active = 1
                        JOIN lumicine_role_permissions rp ON rp.role_id = r.id
                        JOIN lumicine_permissions p ON p.id = rp.permission_id
                        WHERE u.id = :legacy_user_id
                          AND p.code = :legacy_code
                    )
                ) AS role_granted'
        );
        $statement->execute([
            'deny_user_id' => $userId,
            'deny_code' => $effectivePermissionCode,
            'grant_user_id' => $userId,
            'grant_code' => $effectivePermissionCode,
            'secondary_user_id' => $userId,
            'secondary_code' => $effectivePermissionCode,
            'legacy_roles_user_id' => $userId,
            'legacy_user_id' => $userId,
            'legacy_code' => $effectivePermissionCode,
        ]);
        $result = $statement->fetch();

        return $result !== false
            && (int) $result['explicitly_denied'] === 0
            && ((int) $result['explicitly_granted'] === 1 || (int) $result['role_granted'] === 1);
    }

    public function permissionCodes(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT DISTINCT p.code
             FROM lumicine_permissions p
             WHERE (
                 EXISTS (
                     SELECT 1
                     FROM lumicine_user_roles ur
                     JOIN lumicine_roles r ON r.id = ur.role_id AND r.is_active = 1
                     JOIN lumicine_role_permissions rp ON rp.role_id = r.id
                     WHERE ur.user_id = :secondary_user_id
                       AND rp.permission_id = p.id
                 )
                 OR (
                     NOT EXISTS (
                         SELECT 1 FROM lumicine_user_roles legacy_roles
                         WHERE legacy_roles.user_id = :legacy_roles_user_id
                     )
                     AND EXISTS (
                         SELECT 1
                         FROM lumicine_users u
                         JOIN lumicine_roles r ON r.code = u.role AND r.is_active = 1
                         JOIN lumicine_role_permissions rp ON rp.role_id = r.id
                         WHERE u.id = :legacy_user_id
                           AND rp.permission_id = p.id
                     )
                 )
                 OR EXISTS (
                     SELECT 1
                     FROM lumicine_user_permissions up
                     WHERE up.user_id = :grant_user_id
                       AND up.permission_id = p.id
                       AND up.effect = \'grant\'
                 )
             )
             AND NOT EXISTS (
                 SELECT 1 FROM lumicine_user_permissions denied
                 WHERE denied.user_id = :deny_user_id
                   AND denied.permission_id = p.id
                   AND denied.effect = \'deny\'
             )'
        );
        $statement->execute([
            'secondary_user_id' => $userId,
            'legacy_roles_user_id' => $userId,
            'legacy_user_id' => $userId,
            'grant_user_id' => $userId,
            'deny_user_id' => $userId,
        ]);

        return array_column($statement->fetchAll(), 'code');
    }

    public function scopeForUser(int $userId, string $role, ?int $employeeId): array
    {
        $roleStatement = $this->pdo->prepare(
            'SELECT u.role
             FROM lumicine_users u
             WHERE u.id = :user_id
             LIMIT 1'
        );
        $roleStatement->execute(['user_id' => $userId]);
        $primaryRole = $roleStatement->fetchColumn();
        if (!is_string($primaryRole) || $primaryRole === '') {
            $primaryRole = $role;
        }

        $companyScopeRoles = array_values(array_unique(array_merge(
            self::COMPANY_SCOPE_ROLES,
            self::VIEW_ONLY_COMPANY_ROLES
        )));
        // Secondary roles grant permissions, but cannot widen the primary role's data scope.
        $scope = [
            'company' => in_array($primaryRole, $companyScopeRoles, true),
            'view_only' => in_array($primaryRole, self::VIEW_ONLY_COMPANY_ROLES, true),
            'department_ids' => [],
            'employee_ids' => [],
            'self_employee_id' => $employeeId,
        ];

        if ($employeeId !== null && in_array($primaryRole, self::DEPARTMENT_SCOPE_ROLES, true)) {
            $departmentId = $this->departmentIdForEmployee($employeeId);
            if ($departmentId !== null) {
                $scope['department_ids'][] = $departmentId;
            }
        }

        $statement = $this->pdo->prepare(
            'SELECT scope_type, department_id, employee_id
             FROM lumicine_management_scopes
             WHERE user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);
        foreach ($statement->fetchAll() as $row) {
            if ($row['scope_type'] === 'company') {
                $scope['company'] = true;
                $scope['view_only'] = false;
            } elseif (in_array($row['scope_type'], ['department', 'managed_departments'], true)
                && $row['department_id'] !== null) {
                $scope['department_ids'][] = (int) $row['department_id'];
            } elseif ($row['scope_type'] === 'employee' && $row['employee_id'] !== null) {
                $scope['employee_ids'][] = (int) $row['employee_id'];
            } elseif ($row['scope_type'] === 'self' && $employeeId !== null) {
                $scope['employee_ids'][] = $employeeId;
            } elseif ($row['scope_type'] === 'view_only') {
                $scope['view_only'] = true;
            }
        }

        $scope['department_ids'] = array_values(array_unique($scope['department_ids']));
        $scope['employee_ids'] = array_values(array_unique($scope['employee_ids']));

        return $scope;
    }

    public function allowsEmployee(
        int $userId,
        string $role,
        ?int $linkedEmployeeId,
        string $permissionCode,
        string $action,
        int $targetEmployeeId
    ): bool {
        if (!$this->hasPermission($userId, $permissionCode)) {
            return false;
        }
        $scope = $this->scopeForUser($userId, $role, $linkedEmployeeId);
        $writeAction = !in_array($action, ['view', 'read', 'export'], true);
        if (
            $writeAction
            && $scope['view_only']
            && !in_array($permissionCode, ['salary.manage', 'salary.lock', 'employees.manage'], true)
        ) {
            return false;
        }

        $targetDepartmentId = $this->departmentIdForEmployee($targetEmployeeId);
        if ($scope['company']) {
            return true;
        }
        if (in_array($targetEmployeeId, $scope['employee_ids'], true)
            || $targetEmployeeId === $scope['self_employee_id']) {
            return true;
        }
        return $targetDepartmentId !== null
            && in_array($targetDepartmentId, $scope['department_ids'], true);
    }

    public function allowsDepartment(
        int $userId,
        string $role,
        ?int $linkedEmployeeId,
        string $permissionCode,
        string $action,
        int $departmentId
    ): bool {
        if (!$this->hasPermission($userId, $permissionCode)) {
            return false;
        }
        $scope = $this->scopeForUser($userId, $role, $linkedEmployeeId);
        if (
            !in_array($action, ['view', 'read', 'export'], true)
            && $scope['view_only']
            && !in_array($permissionCode, ['salary.manage', 'salary.lock', 'employees.manage'], true)
        ) {
            return false;
        }

        return $scope['company'] || in_array($departmentId, $scope['department_ids'], true);
    }

    public function employeeDepartmentId(int $employeeId): ?int
    {
        return $this->departmentIdForEmployee($employeeId);
    }

    public function assignmentEmployeeId(int $assignmentId): ?int
    {
        return $this->entityEmployeeId(
            'SELECT employee_id FROM shift_assignments WHERE id = :id LIMIT 1',
            $assignmentId
        );
    }

    public function leaveEmployeeId(int $requestId): ?int
    {
        return $this->entityEmployeeId(
            'SELECT employee_id FROM lumicine_leave_requests WHERE id = :id LIMIT 1',
            $requestId
        );
    }

    public function overtimeEmployeeId(int $requestId): ?int
    {
        $statement = $this->pdo->prepare(
            'SELECT COALESCE(o.employee_id, a.employee_id)
             FROM overtime_requests o
             LEFT JOIN attendance_records c ON c.id = o.attendance_record_id
             LEFT JOIN shift_assignments a ON a.id = c.shift_assignment_id
             WHERE o.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $requestId]);
        $employeeId = $statement->fetchColumn();

        return $employeeId === false || $employeeId === null ? null : (int) $employeeId;
    }

    public function salaryEmployeeId(int $salaryId): ?int
    {
        return $this->entityEmployeeId(
            'SELECT employee_id FROM lumicine_salary WHERE id = :id LIMIT 1',
            $salaryId
        );
    }

    public function contractEmployeeId(int $contractId): ?int
    {
        return $this->entityEmployeeId(
            'SELECT employee_id FROM lumicine_contracts WHERE id = :id LIMIT 1',
            $contractId
        );
    }

    private function entityEmployeeId(string $sql, int $id): ?int
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute(['id' => $id]);
        $employeeId = $statement->fetchColumn();

        return $employeeId === false || $employeeId === null ? null : (int) $employeeId;
    }

    public function hasCompanyScope(int $userId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM lumicine_users
             WHERE id = :user_id
               AND role IN (\'director\', \'hr\', \'chairman\', \'accountant\')
             UNION
             SELECT 1
             FROM lumicine_management_scopes
             WHERE user_id = :scope_user_id AND scope_type = \'company\'
             LIMIT 1'
        );
        $statement->execute([
            'user_id' => $userId,
            'scope_user_id' => $userId,
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function managedDepartmentIds(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT department_id FROM lumicine_management_scopes
             WHERE user_id = :user_id
               AND scope_type IN (\'department\',\'managed_departments\')
               AND department_id IS NOT NULL'
        );
        $statement->execute(['user_id' => $userId]);

        return array_map(static fn (array $row): int => (int) $row['department_id'], $statement->fetchAll());
    }

    public function managedEmployeeIds(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT employee_id FROM lumicine_management_scopes
             WHERE user_id = :scope_user_id
               AND scope_type = \'employee\'
               AND employee_id IS NOT NULL
             UNION
             SELECT report.id AS employee_id
             FROM lumicine_users u
             INNER JOIN employees manager
                 ON manager.id = COALESCE(
                     u.employee_id,
                     (
                         SELECT legacy.id
                         FROM employees legacy
                         WHERE BINARY legacy.employee_code = BINARY u.employee_code
                         LIMIT 1
                     )
                 )
             INNER JOIN employees report ON report.manager_employee_id = manager.id
             WHERE u.id = :manager_user_id AND u.is_active = 1'
        );
        $statement->execute([
            'scope_user_id' => $userId,
            'manager_user_id' => $userId,
        ]);

        return array_map(static fn (array $row): int => (int) $row['employee_id'], $statement->fetchAll());
    }

    public function setScopes(int $userId, array $departmentIds, array $employeeIds = []): void
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('Người dùng không hợp lệ.');
        }

        $this->pdo->beginTransaction();
        try {
            $delete = $this->pdo->prepare('DELETE FROM lumicine_management_scopes WHERE user_id = :user_id');
            $delete->execute(['user_id' => $userId]);
            $departmentInsert = $this->pdo->prepare(
                'INSERT INTO lumicine_management_scopes (user_id, department_id, scope_type)
                 VALUES (:user_id, :department_id, \'managed_departments\')'
            );
            foreach (array_unique($departmentIds) as $departmentId) {
                $departmentId = filter_var($departmentId, FILTER_VALIDATE_INT);
                if ($departmentId === false || $departmentId < 1) {
                    throw new InvalidArgumentException('Phạm vi phòng ban không hợp lệ.');
                }
                $departmentInsert->execute(['user_id' => $userId, 'department_id' => $departmentId]);
            }
            $employeeInsert = $this->pdo->prepare(
                'INSERT INTO lumicine_management_scopes (user_id, employee_id, scope_type)
                 VALUES (:user_id, :employee_id, \'employee\')'
            );
            foreach (array_unique($employeeIds) as $employeeId) {
                $employeeId = filter_var($employeeId, FILTER_VALIDATE_INT);
                if ($employeeId === false || $employeeId < 1) {
                    throw new InvalidArgumentException('Phạm vi nhân viên không hợp lệ.');
                }
                $employeeInsert->execute(['user_id' => $userId, 'employee_id' => $employeeId]);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function setUserPermission(int $userId, string $permissionCode, string $effect): void
    {
        if (!in_array($effect, ['grant', 'deny'], true)) {
            throw new InvalidArgumentException('Hiệu lực quyền không hợp lệ.');
        }
        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_user_permissions (user_id, permission_id, effect)
             SELECT :user_id, id, :effect FROM lumicine_permissions WHERE code = :code
             ON DUPLICATE KEY UPDATE effect = VALUES(effect)'
        );
        $statement->execute([
            'user_id' => $userId,
            'effect' => $effect,
            'code' => $permissionCode,
        ]);
        if ($statement->rowCount() === 0) {
            $check = $this->pdo->prepare('SELECT 1 FROM lumicine_permissions WHERE code = :code');
            $check->execute(['code' => $permissionCode]);
            if ($check->fetchColumn() === false) {
                throw new InvalidArgumentException('Không tìm thấy quyền cần cấp.');
            }
        }
    }

    public function userPermissionOverrides(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.code, up.effect
             FROM lumicine_user_permissions up
             JOIN lumicine_permissions p ON p.id = up.permission_id
             WHERE up.user_id = :user_id
             ORDER BY p.code'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function userExists(int $userId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM lumicine_users WHERE id = :user_id');
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchColumn() !== false;
    }

    private function departmentIdForEmployee(int $employeeId): ?int
    {
        $statement = $this->pdo->prepare('SELECT department_id FROM employees WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $employeeId]);
        $departmentId = $statement->fetchColumn();

        return $departmentId === false || $departmentId === null ? null : (int) $departmentId;
    }

    public function log(
        ?int $userId,
        string $action,
        string $entityType,
        ?string $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_activity_logs
                (user_id, action, entity_type, entity_id, old_values, new_values, ip_address)
             VALUES
                (:user_id, :action, :entity_type, :entity_id, :old_values, :new_values, :ip_address)'
        );
        $statement->execute([
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues === null ? null : json_encode($oldValues, JSON_UNESCAPED_UNICODE),
            'new_values' => $newValues === null ? null : json_encode($newValues, JSON_UNESCAPED_UNICODE),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    }
}
