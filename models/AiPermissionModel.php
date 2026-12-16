<?php

class AiPermissionModel extends BaseModel
{
    public function hasPermission(int $userId, string $permissionCode): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT
                EXISTS (
                    SELECT 1
                    FROM lumicine_ai_user_permissions up
                    JOIN lumicine_ai_permissions p ON p.id = up.permission_id
                    WHERE up.user_id = :deny_user_id
                      AND p.code = :deny_code
                      AND up.effect = \'deny\'
                      AND p.is_active = 1
                ) AS explicitly_denied,
                EXISTS (
                    SELECT 1
                    FROM lumicine_ai_user_permissions up
                    JOIN lumicine_ai_permissions p ON p.id = up.permission_id
                    WHERE up.user_id = :grant_user_id
                      AND p.code = :grant_code
                      AND up.effect = \'grant\'
                      AND p.is_active = 1
                ) AS explicitly_granted,
                EXISTS (
                    SELECT 1
                    FROM lumicine_user_roles ur
                    JOIN lumicine_roles r ON r.id = ur.role_id AND r.is_active = 1
                    JOIN lumicine_ai_role_permissions rp ON rp.role_id = r.id
                    JOIN lumicine_ai_permissions p ON p.id = rp.permission_id
                    WHERE ur.user_id = :role_user_id
                      AND p.code = :role_code
                      AND p.is_active = 1
                )
                OR (
                    NOT EXISTS (
                        SELECT 1 FROM lumicine_user_roles ur WHERE ur.user_id = :legacy_roles_user_id
                    )
                    AND EXISTS (
                        SELECT 1
                        FROM lumicine_users u
                        JOIN lumicine_roles r ON r.code = u.role AND r.is_active = 1
                        JOIN lumicine_ai_role_permissions rp ON rp.role_id = r.id
                        JOIN lumicine_ai_permissions p ON p.id = rp.permission_id
                        WHERE u.id = :legacy_user_id
                          AND p.code = :legacy_code
                          AND p.is_active = 1
                    )
                ) AS role_granted'
        );
        $statement->execute([
            'deny_user_id' => $userId,
            'deny_code' => $permissionCode,
            'grant_user_id' => $userId,
            'grant_code' => $permissionCode,
            'role_user_id' => $userId,
            'role_code' => $permissionCode,
            'legacy_roles_user_id' => $userId,
            'legacy_user_id' => $userId,
            'legacy_code' => $permissionCode,
        ]);
        $result = $statement->fetch();

        return $result !== false
            && (int) $result['explicitly_denied'] === 0
            && ((int) $result['explicitly_granted'] === 1 || (int) $result['role_granted'] === 1);
    }

    public function permissionCodes(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.code
             FROM lumicine_ai_permissions p
             WHERE p.is_active = 1
               AND (
                   EXISTS (
                       SELECT 1
                       FROM lumicine_ai_user_permissions up
                       WHERE up.user_id = :grant_user_id
                         AND up.permission_id = p.id
                         AND up.effect = \'grant\'
                   )
                   OR EXISTS (
                       SELECT 1
                       FROM lumicine_user_roles ur
                       JOIN lumicine_roles r ON r.id = ur.role_id AND r.is_active = 1
                       JOIN lumicine_ai_role_permissions rp ON rp.role_id = r.id
                       WHERE ur.user_id = :role_user_id
                         AND rp.permission_id = p.id
                   )
                   OR (
                       NOT EXISTS (
                           SELECT 1 FROM lumicine_user_roles ur WHERE ur.user_id = :legacy_roles_user_id
                       )
                       AND EXISTS (
                           SELECT 1
                           FROM lumicine_users u
                           JOIN lumicine_roles r ON r.code = u.role AND r.is_active = 1
                           JOIN lumicine_ai_role_permissions rp ON rp.role_id = r.id
                           WHERE u.id = :legacy_user_id
                             AND rp.permission_id = p.id
                       )
                   )
               )
               AND NOT EXISTS (
                   SELECT 1
                   FROM lumicine_ai_user_permissions denied
                   WHERE denied.user_id = :deny_user_id
                     AND denied.permission_id = p.id
                     AND denied.effect = \'deny\'
               )
             ORDER BY p.code'
        );
        $statement->execute([
            'grant_user_id' => $userId,
            'role_user_id' => $userId,
            'legacy_roles_user_id' => $userId,
            'legacy_user_id' => $userId,
            'deny_user_id' => $userId,
        ]);

        return array_column($statement->fetchAll(), 'code');
    }

    public function effectiveScope(int $userId, array $hrmScope, ?int $linkedEmployeeId): array
    {
        $result = [
            'company' => false,
            'department_ids' => [],
            'employee_ids' => [],
            'self_employee_id' => $linkedEmployeeId,
        ];

        $statement = $this->pdo->prepare(
            'SELECT scope_type, department_id, employee_id
             FROM lumicine_ai_data_scopes
             WHERE user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);
        $aiScopes = $statement->fetchAll();

        if ($aiScopes === []) {
            $role = $this->pdo->prepare('SELECT role FROM lumicine_users WHERE id = :user_id');
            $role->execute(['user_id' => $userId]);
            $primaryRole = (string) $role->fetchColumn();
            if (in_array($primaryRole, ['hr', 'director', 'chairman', 'deputy_chairman'], true)
                && !empty($hrmScope['company'])) {
                $result['company'] = true;
            } elseif (in_array($primaryRole, ['department_head', 'department_deputy', 'deputy_director'], true)) {
                $result['department_ids'] = $hrmScope['department_ids'];
            } else {
                $result['employee_ids'] = $linkedEmployeeId === null ? [] : [$linkedEmployeeId];
            }
        } else {
            foreach ($aiScopes as $scope) {
                if ($scope['scope_type'] === 'company' && !empty($hrmScope['company'])) {
                    $result['company'] = true;
                } elseif (in_array($scope['scope_type'], ['department'], true)
                    && $scope['department_id'] !== null) {
                    $departmentId = (int) $scope['department_id'];
                    if (empty($hrmScope['company'])
                        && in_array($departmentId, $hrmScope['department_ids'], true)) {
                        $result['department_ids'][] = $departmentId;
                    } elseif (!empty($hrmScope['company'])) {
                        $result['department_ids'][] = $departmentId;
                    }
                } elseif ($scope['scope_type'] === 'employee'
                    && $scope['employee_id'] !== null) {
                    $employeeId = (int) $scope['employee_id'];
                    if (empty($hrmScope['company'])
                        && in_array($employeeId, $hrmScope['employee_ids'], true)) {
                        $result['employee_ids'][] = $employeeId;
                    } elseif (!empty($hrmScope['company'])) {
                        $result['employee_ids'][] = $employeeId;
                    }
                } elseif ($scope['scope_type'] === 'self' && $linkedEmployeeId !== null) {
                    $result['employee_ids'][] = $linkedEmployeeId;
                }
            }
        }

        $result['department_ids'] = array_values(array_unique($result['department_ids']));
        $result['employee_ids'] = array_values(array_unique($result['employee_ids']));
        return $result;
    }

    public function fieldPolicy(string $fieldKey): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT field_key, name, policy, description
             FROM lumicine_ai_field_policies
             WHERE field_key = :field_key'
        );
        $statement->execute(['field_key' => $fieldKey]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public function consentGranted(int $userId, string $purpose): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT granted
             FROM lumicine_ai_consent_records
             WHERE user_id = :user_id
               AND purpose = :purpose
               AND granted = 1
               AND revoked_at IS NULL'
        );
        $statement->execute(['user_id' => $userId, 'purpose' => $purpose]);
        return $statement->fetchColumn() !== false;
    }

    public function setConsent(int $userId, string $purpose, bool $granted): void
    {
        if (!in_array($purpose, ['ai_chat', 'direct_personal_summary', 'document_retrieval', 'attendance_analytics'], true)) {
            throw new InvalidArgumentException('Mục đích xử lý dữ liệu AI không hợp lệ.');
        }
        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_ai_consent_records
                (user_id, purpose, granted, granted_at, revoked_at, source)
             VALUES
                (:user_id, :purpose, :granted, :granted_at, :revoked_at, \'website\')
             ON DUPLICATE KEY UPDATE
                granted = VALUES(granted),
                granted_at = VALUES(granted_at),
                revoked_at = VALUES(revoked_at),
                source = \'website\''
        );
        $now = date('Y-m-d H:i:s');
        $statement->execute([
            'user_id' => $userId,
            'purpose' => $purpose,
            'granted' => $granted ? 1 : 0,
            'granted_at' => $granted ? $now : null,
            'revoked_at' => $granted ? null : $now,
        ]);
    }

    public function setUserPermission(int $userId, string $permissionCode, string $effect): void
    {
        if (!in_array($effect, ['grant', 'deny'], true)) {
            throw new InvalidArgumentException('Hiệu lực quyền AI không hợp lệ.');
        }
        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_ai_user_permissions (user_id, permission_id, effect)
             SELECT :user_id, id, :effect
             FROM lumicine_ai_permissions
             WHERE code = :code AND is_active = 1
             ON DUPLICATE KEY UPDATE effect = VALUES(effect)'
        );
        $statement->execute([
            'user_id' => $userId,
            'effect' => $effect,
            'code' => $permissionCode,
        ]);
        if ($statement->rowCount() === 0) {
            throw new InvalidArgumentException('Không tìm thấy quyền AI cần cấp.');
        }
    }

    public function setDataScopes(int $userId, array $scopeRows): void
    {
        $this->pdo->beginTransaction();
        try {
            $delete = $this->pdo->prepare(
                'DELETE FROM lumicine_ai_data_scopes WHERE user_id = :user_id'
            );
            $delete->execute(['user_id' => $userId]);
            $insert = $this->pdo->prepare(
                'INSERT INTO lumicine_ai_data_scopes
                    (user_id, scope_type, department_id, employee_id)
                 VALUES (:user_id, :scope_type, :department_id, :employee_id)'
            );
            foreach ($scopeRows as $scope) {
                $type = $scope['scope_type'] ?? null;
                if (!is_string($type) || !in_array($type, ['self', 'department', 'company', 'employee'], true)) {
                    throw new InvalidArgumentException('Phạm vi dữ liệu AI không hợp lệ.');
                }
                $departmentId = isset($scope['department_id']) ? filter_var($scope['department_id'], FILTER_VALIDATE_INT) : null;
                $employeeId = isset($scope['employee_id']) ? filter_var($scope['employee_id'], FILTER_VALIDATE_INT) : null;
                $insert->execute([
                    'user_id' => $userId,
                    'scope_type' => $type,
                    'department_id' => $type === 'department' && $departmentId && $departmentId > 0 ? $departmentId : null,
                    'employee_id' => $type === 'employee' && $employeeId && $employeeId > 0 ? $employeeId : null,
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function listPermissions(): array
    {
        return $this->pdo->query(
            'SELECT id, code, name, module, description
             FROM lumicine_ai_permissions
             WHERE is_active = 1
             ORDER BY module, code'
        )->fetchAll();
    }

    public function listUsers(): array
    {
        return $this->pdo->query(
            'SELECT u.id, u.username, u.display_name, u.role,
                    COALESCE(r.name, u.role) AS role_name
             FROM lumicine_users u
             LEFT JOIN lumicine_roles r ON r.code = u.role
             WHERE u.is_active = 1
             ORDER BY u.display_name, u.username'
        )->fetchAll();
    }

    public function overridesForUser(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.code, up.effect
             FROM lumicine_ai_user_permissions up
             JOIN lumicine_ai_permissions p ON p.id = up.permission_id
             WHERE up.user_id = :user_id
             ORDER BY p.code'
        );
        $statement->execute(['user_id' => $userId]);
        return $statement->fetchAll();
    }

    public function dataScopesForUser(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT scope_type, department_id, employee_id
             FROM lumicine_ai_data_scopes
             WHERE user_id = :user_id
             ORDER BY scope_type, department_id, employee_id'
        );
        $statement->execute(['user_id' => $userId]);
        return $statement->fetchAll();
    }

    public function setSystemSetting(string $key, ?string $value): void
    {
        if (!in_array($key, ['gemini_status', 'gemini_model', 'analytics_status'], true)) {
            throw new InvalidArgumentException('Khóa cấu hình AI không hợp lệ.');
        }
        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_ai_system_settings (setting_key, setting_value)
             VALUES (:key, :value)
             ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_at = CURRENT_TIMESTAMP'
        );
        $statement->execute(['key' => $key, 'value' => $value]);
    }

    public function logAccess(
        ?int $userId,
        string $module,
        string $action,
        array $scope,
        string $permissionResult,
        ?string $reason = null,
        ?string $question = null
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO lumicine_ai_access_logs
                (user_id, module, action, data_scope, permission_result, reason, question_hash, ip_address)
             VALUES
                (:user_id, :module, :action, :data_scope, :permission_result, :reason, :question_hash, :ip_address)'
        );
        $statement->execute([
            'user_id' => $userId,
            'module' => $module,
            'action' => $action,
            'data_scope' => json_encode($scope, JSON_UNESCAPED_UNICODE),
            'permission_result' => $permissionResult,
            'reason' => $reason,
            'question_hash' => $question === null ? null : hash('sha256', $question),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    }
}
