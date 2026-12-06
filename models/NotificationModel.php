<?php

class NotificationModel
{
    public static function sendToEmployee(
        PDO $pdo,
        int $employeeId,
        string $title,
        string $message,
        string $type,
        ?string $url = null,
        ?string $entityType = null,
        ?int $entityId = null
    ): void {
        try {
            $recipients = $pdo->prepare(
                'SELECT u.id
                 FROM employees e
                 INNER JOIN lumicine_users u
                     ON u.is_active = 1
                    AND (
                        u.employee_id = e.id
                        OR (
                            u.employee_id IS NULL
                            AND BINARY u.employee_code = BINARY e.employee_code
                        )
                    )
                 WHERE e.id = :employee_id
                   AND EXISTS (
                       SELECT 1
                       FROM lumicine_permissions p
                       WHERE p.code = \'notifications.self\'
                         AND (
                             EXISTS (
                                 SELECT 1
                                 FROM lumicine_roles r
                                 INNER JOIN lumicine_role_permissions rp ON rp.role_id = r.id
                                 WHERE r.code = u.role
                                   AND r.is_active = 1
                                   AND rp.permission_id = p.id
                             )
                             OR EXISTS (
                                 SELECT 1
                                 FROM lumicine_user_permissions granted
                                 WHERE granted.user_id = u.id
                                   AND granted.permission_id = p.id
                                   AND granted.effect = \'grant\'
                             )
                         )
                         AND NOT EXISTS (
                             SELECT 1
                             FROM lumicine_user_permissions denied
                             WHERE denied.user_id = u.id
                               AND denied.permission_id = p.id
                               AND denied.effect = \'deny\'
                         )
                   )'
            );
            $recipients->execute(['employee_id' => $employeeId]);
            $insert = $pdo->prepare(
                'INSERT INTO lumicine_notifications
                    (user_id, title, message, type, url, entity_type, entity_id)
                 VALUES
                    (:user_id, :title, :message, :type, :url, :entity_type, :entity_id)'
            );
            foreach ($recipients->fetchAll(PDO::FETCH_COLUMN) as $recipientId) {
                $insert->execute([
                    'user_id' => (int) $recipientId,
                    'title' => $title,
                    'message' => $message,
                    'type' => $type,
                    'url' => $url,
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                ]);
            }
        } catch (Throwable $exception) {
            error_log('LumiCine employee notification failed: ' . $exception->getMessage());
        }
    }

    public static function sendToPermissionRecipients(
        PDO $pdo,
        int $employeeId,
        string $permissionCode,
        string $title,
        string $message,
        string $type,
        ?string $url,
        string $entityType,
        int $entityId
    ): void {
        try {
            $authorization = new AuthorizationModel();
            $users = $pdo->query(
                'SELECT u.id, u.role, COALESCE(u.employee_id, e.id) AS employee_id
                 FROM lumicine_users u
                 LEFT JOIN employees e
                    ON BINARY u.employee_code = BINARY e.employee_code
                 WHERE u.is_active = 1'
            );
            $insert = $pdo->prepare(
                'INSERT INTO lumicine_notifications
                    (user_id, title, message, type, url, entity_type, entity_id)
                 VALUES
                    (:user_id, :title, :message, :type, :url, :entity_type, :entity_id)'
            );
            foreach ($users->fetchAll(PDO::FETCH_ASSOC) as $user) {
                $linkedEmployeeId = $user['employee_id'] === null
                    ? null
                    : (int) $user['employee_id'];
                if ($linkedEmployeeId === $employeeId) {
                    continue;
                }
                if (
                    !$authorization->hasPermission((int) $user['id'], 'notifications.self')
                    || !$authorization->allowsEmployee(
                        (int) $user['id'],
                        (string) $user['role'],
                        $linkedEmployeeId,
                        $permissionCode,
                        'manage',
                        $employeeId
                    )
                ) {
                    continue;
                }
                $insert->execute([
                    'user_id' => (int) $user['id'],
                    'title' => $title,
                    'message' => $message,
                    'type' => $type,
                    'url' => $url,
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                ]);
            }
        } catch (Throwable $exception) {
            error_log('LumiCine workflow notification failed: ' . $exception->getMessage());
        }
    }
}
