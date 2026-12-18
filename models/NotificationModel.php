<?php

class NotificationModel
{
    public static function normalizeForDisplay(array $notifications): array
    {
        foreach ($notifications as &$notification) {
            if (!is_array($notification)) {
                continue;
            }
            foreach (['title', 'message'] as $field) {
                if (isset($notification[$field]) && is_string($notification[$field])) {
                    $notification[$field] = self::repairLegacyMojibake($notification[$field]);
                }
            }
        }
        unset($notification);

        return $notifications;
    }

    private static function repairLegacyMojibake(string $text): string
    {
        if (preg_match('/(?:Ã|á[»º]|Ä|Æ|Â)/u', $text) !== 1) {
            return $text;
        }

        $parts = preg_split('/([ \t\r\n]+)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $text;
        }

        foreach ($parts as &$part) {
            if (preg_match('/(?:Ã|á[»º]|Ä|Æ|Â)/u', $part) !== 1) {
                continue;
            }

            $legacyCharacters = [
                '€' => '80',
                '‚' => '82',
                'ƒ' => '83',
                '„' => '84',
                '…' => '85',
                '†' => '86',
                '‡' => '87',
                'ˆ' => '88',
                '‰' => '89',
                'Š' => '8A',
                '‹' => '8B',
                'Œ' => '8C',
                'Ž' => '8E',
                '‘' => '91',
                '’' => '92',
                '“' => '93',
                '”' => '94',
                '•' => '95',
                '–' => '96',
                '—' => '97',
                '˜' => '98',
                '™' => '99',
                'š' => '9A',
                '›' => '9B',
                'œ' => '9C',
                'ž' => '9E',
                'Ÿ' => '9F',
            ];
            $legacyBytes = [];
            foreach ($legacyCharacters as $character => $byte) {
                $placeholder = 'LUMICINECP1252BYTE' . $byte;
                $part = str_replace($character, $placeholder, $part);
                $legacyBytes[$placeholder] = chr(hexdec($byte));
            }
            if (preg_match('/[^\x00-\xFF]/u', $part) === 1) {
                continue;
            }

            $decoded = iconv('UTF-8', 'ISO-8859-1', $part);
            if ($decoded !== false) {
                $decoded = strtr($decoded, $legacyBytes);
                if (preg_match('//u', $decoded) === 1) {
                    $part = $decoded;
                }
            }
        }
        unset($part);

        return implode('', $parts);
    }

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
                 FROM nhan_vien e
                 INNER JOIN nguoi_dung u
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
                       FROM quyen p
                       WHERE p.code = \'notifications.self\'
                         AND (
                             EXISTS (
                                 SELECT 1
                                 FROM vai_tro r
                                 INNER JOIN quyen_theo_vai_tro rp ON rp.role_id = r.id
                                 WHERE r.code = u.role
                                   AND r.is_active = 1
                                   AND rp.permission_id = p.id
                             )
                             OR EXISTS (
                                 SELECT 1
                                 FROM quyen_theo_nguoi_dung granted
                                 WHERE granted.user_id = u.id
                                   AND granted.permission_id = p.id
                                   AND granted.effect = \'grant\'
                             )
                         )
                         AND NOT EXISTS (
                             SELECT 1
                             FROM quyen_theo_nguoi_dung denied
                             WHERE denied.user_id = u.id
                               AND denied.permission_id = p.id
                               AND denied.effect = \'deny\'
                         )
                   )'
            );
            $recipients->execute(['employee_id' => $employeeId]);
            $insert = $pdo->prepare(
                'INSERT INTO thong_bao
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
                 FROM nguoi_dung u
                 LEFT JOIN nhan_vien e
                    ON BINARY u.employee_code = BINARY e.employee_code
                 WHERE u.is_active = 1'
            );
            $insert = $pdo->prepare(
                'INSERT INTO thong_bao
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
