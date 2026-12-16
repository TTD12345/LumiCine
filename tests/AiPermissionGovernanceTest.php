<?php

require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../models/BaseModel.php';
require_once __DIR__ . '/../models/AiPermissionModel.php';
require_once __DIR__ . '/../models/AuthorizationModel.php';

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    DB_HOST,
    DB_PORT,
    DB_NAME
);
$pdo = new PDO($dsn, DB_USERNAME, DB_PASSWORD, DB_OPTIONS);

$requiredTables = [
    'quyen_ai',
    'quyen_ai_theo_vai_tro',
    'quyen_ai_theo_nguoi_dung',
    'pham_vi_du_lieu_ai',
    'chinh_sach_truong_ai',
    'ghi_nhan_dong_y_ai',
    'nhat_ky_truy_cap_ai',
    'cau_hinh_he_thong_ai',
];

foreach ($requiredTables as $table) {
    $statement = $pdo->prepare(
        'SELECT 1
         FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = :table_name'
    );
    $statement->execute(['table_name' => $table]);
    if ($statement->fetchColumn() === false) {
        throw new RuntimeException("Missing AI governance table: {$table}");
    }
}

$ai = new AiPermissionModel();
$fieldPolicies = [
    'full_name' => 'deny',
    'national_id' => 'deny',
    'personal_phone' => 'deny',
    'bank_account' => 'deny',
    'salary_detail' => 'deny',
    'health_record' => 'deny',
    'face_image' => 'deny',
    'fingerprint' => 'deny',
    'gps_location' => 'deny',
];
foreach ($fieldPolicies as $fieldKey => $expectedPolicy) {
    $policy = $ai->fieldPolicy($fieldKey);
    if ($policy === null || $policy['policy'] !== $expectedPolicy) {
        throw new RuntimeException("Field policy mismatch: {$fieldKey}");
    }
}

$permissionCount = (int) $pdo->query(
    'SELECT COUNT(*) FROM quyen_ai WHERE is_active = 1'
)->fetchColumn();
if ($permissionCount < 15) {
    throw new RuntimeException('AI permission catalog was not seeded completely.');
}

$anyRolePermission = (int) $pdo->query(
    'SELECT COUNT(*) FROM quyen_ai_theo_vai_tro'
)->fetchColumn();
if ($anyRolePermission === 0) {
    throw new RuntimeException('AI role permissions were not seeded.');
}

$runtimeSettings = (int) $pdo->query(
    'SELECT COUNT(*) FROM cau_hinh_he_thong_ai'
)->fetchColumn();
if ($runtimeSettings < 3) {
    throw new RuntimeException('AI runtime settings were not seeded.');
}

echo "AI permission, scope, consent and field-policy governance tables passed.\n";
