<?php

require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../configs/helper.php';

spl_autoload_register(static function (string $class): void {
    foreach ([PATH_MODEL . $class . '.php', PATH_CONTROLLER . $class . '.php'] as $file) {
        if (is_readable($file)) {
            require_once $file;
            return;
        }
    }
});

function integrationAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    if (PHP_SAPI === 'cli') {
        echo "PASS: {$message}\n";
    }
}

function integrationConfigGuard(): void
{
    integrationAssert(
        DB_HOST === '127.0.0.1'
            && DB_PORT === '33306'
            && DB_NAME === 'lumicine_rbac_salary_test'
            && DB_USERNAME === 'root'
            && DB_PASSWORD === ''
            && getenv('LUMICINE_TEST_MYSQL_CONFIRM') === 'YES',
        'Test connection is restricted to the isolated loopback database'
    );
}

function integrationPdo(bool $selectDatabase = true): PDO
{
    $database = $selectDatabase ? ';dbname=' . DB_NAME : '';
    $dsn = sprintf(
        'mysql:host=%s;port=%s%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        $database
    );

    return new PDO($dsn, DB_USERNAME, DB_PASSWORD, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
    ]);
}

function integrationCheckServer(PDO $pdo): array
{
    integrationConfigGuard();
    $server = $pdo->query(
        'SELECT VERSION() AS version, @@port AS port, @@datadir AS data_dir'
    )->fetch();
    $expectedDataDir = getenv('LUMICINE_TEST_MYSQL_DATADIR');
    integrationAssert(
        is_array($server)
            && str_starts_with((string) $server['version'], '8.4.3')
            && (int) $server['port'] === 33306
            && is_string($expectedDataDir)
            && strtolower(rtrim(str_replace('/', '\\', (string) $server['data_dir']), '\\'))
                === strtolower(rtrim(str_replace('/', '\\', $expectedDataDir), '\\')),
        'Server is MySQL 8.4.3 on the dedicated test datadir and port'
    );

    return $server;
}

function integrationExtensionArguments(): array
{
    $extensionDir = ini_get('extension_dir');
    integrationAssert(
        is_string($extensionDir)
            && is_file(rtrim($extensionDir, '\\/') . DIRECTORY_SEPARATOR . 'php_pdo_mysql.dll'),
        'Compatible PDO MySQL extension DLL is present'
    );

    return ['-d', 'extension_dir=' . $extensionDir, '-d', 'extension=php_pdo_mysql.dll'];
}

function integrationHttpRequest(int $port, int $userId, array $payload): array
{
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nX-CSRF-Token: salary-lock-integration-test\r\n",
            'content' => json_encode($payload, JSON_THROW_ON_ERROR),
            'ignore_errors' => true,
            'timeout' => 15,
        ],
    ]);
    $body = file_get_contents(
        'http://127.0.0.1:' . $port . '/?action=api&resource=salary&test_user=' . $userId,
        false,
        $context
    );
    $headers = $http_response_header ?? [];
    $status = isset($headers[0])
        && preg_match('/\s(\d{3})\s/', $headers[0], $matches) === 1
        ? (int) $matches[1]
        : null;
    if (!is_string($body) || $status === null) {
        throw new RuntimeException('Salary API request failed to return an HTTP response.');
    }

    return ['status' => $status, 'body' => $body];
}

function integrationStartApiServer(): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    if ($socket === false) {
        throw new RuntimeException('Unable to reserve test API port: ' . $errorMessage);
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    if (!is_string($address) || preg_match('/:(\d+)$/', $address, $matches) !== 1) {
        throw new RuntimeException('Unable to determine test API port.');
    }
    $port = (int) $matches[1];
    $pipes = [];
    $command = array_merge(
        [PHP_BINARY],
        integrationExtensionArguments(),
        ['-S', '127.0.0.1:' . $port, __FILE__]
    );
    $process = proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start the real-model API test server.');
    }
    fclose($pipes[0]);

    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);
        if (is_resource($connection)) {
            fclose($connection);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        proc_terminate($process);
        $serverError = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        throw new RuntimeException('Test API server failed to start: ' . $serverError);
    }

    return ['process' => $process, 'pipes' => $pipes, 'port' => $port];
}

function integrationStopApiServer(array $server): void
{
    proc_terminate($server['process']);
    stream_get_contents($server['pipes'][1]);
    $serverError = stream_get_contents($server['pipes'][2]);
    fclose($server['pipes'][1]);
    fclose($server['pipes'][2]);
    proc_close($server['process']);
    if (
        strpos($serverError, 'PHP Warning:') !== false
        || strpos($serverError, 'PHP Fatal error:') !== false
        || strpos($serverError, 'Uncaught ') !== false
    ) {
        throw new RuntimeException('Test API server reported an error: ' . $serverError);
    }
}

function integrationStartApiClient(int $port, int $userId, int $salaryId, ?int $claimedEmployeeId = null): array
{
    $payload = ['operation' => 'lock', 'salaryId' => $salaryId];
    if ($claimedEmployeeId !== null) {
        $payload['employeeId'] = $claimedEmployeeId;
    }
    $pipes = [];
    $command = array_merge(
        [PHP_BINARY],
        integrationExtensionArguments(),
        [__FILE__, '--api-client', (string) $port, (string) $userId, json_encode($payload, JSON_THROW_ON_ERROR)]
    );
    $process = proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start concurrent salary API client.');
    }
    fclose($pipes[0]);

    return ['process' => $process, 'pipes' => $pipes];
}

function integrationReadApiClient(array $client): array
{
    $output = stream_get_contents($client['pipes'][1]);
    $error = stream_get_contents($client['pipes'][2]);
    fclose($client['pipes'][1]);
    fclose($client['pipes'][2]);
    $exitCode = proc_close($client['process']);
    $response = is_string($output) ? json_decode($output, true) : null;
    if ($exitCode !== 0 || !is_array($response)) {
        throw new RuntimeException('Concurrent salary API client failed: ' . (string) $error . (string) $output);
    }

    return $response;
}

function integrationInsertSalary(PDO $pdo, int $employeeId, string $month): int
{
    $statement = $pdo->prepare(
        'INSERT INTO luong
            (employee_id, period_start, period_end, base_salary, gross_salary, net_salary, status)
         VALUES
            (:employee_id, :period_start, :period_end, 1000, 1000, 1000, \'draft\')'
    );
    $statement->execute([
        'employee_id' => $employeeId,
        'period_start' => $month . '-01',
        'period_end' => date('Y-m-t', strtotime($month . '-01')),
    ]);

    return (int) $pdo->lastInsertId();
}

if (PHP_SAPI === 'cli-server') {
    integrationConfigGuard();
    $pdo = integrationPdo();
    integrationCheckServer($pdo);
    $userId = filter_var($_GET['test_user'] ?? null, FILTER_VALIDATE_INT);
    if (!$userId || $userId < 1) {
        http_response_code(400);
        exit;
    }
    $statement = $pdo->prepare(
        'SELECT id, role, employee_code, is_active
         FROM nguoi_dung
         WHERE id = :id
         LIMIT 1'
    );
    $statement->execute(['id' => $userId]);
    $user = $statement->fetch();
    if ($user === false || (int) $user['is_active'] !== 1) {
        http_response_code(404);
        exit;
    }

    session_start();
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'role' => (string) $user['role'],
        'employee_id' => null,
        'employee_code' => $user['employee_code'],
    ];
    $_SESSION['csrf_token'] = 'salary-lock-integration-test';
    (new ApiController())->handle();
    exit;
}

if (($argv[1] ?? '') === '--api-client') {
    $port = filter_var($argv[2] ?? null, FILTER_VALIDATE_INT);
    $userId = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT);
    $payload = json_decode($argv[4] ?? '', true);
    if (!$port || !$userId || !is_array($payload)) {
        exit(2);
    }
    $response = integrationHttpRequest($port, $userId, $payload);
    echo json_encode($response, JSON_THROW_ON_ERROR);
    exit;
}

if (($argv[1] ?? '') === '--salary-lock-worker') {
    integrationConfigGuard();
    $pdo = integrationPdo();
    integrationCheckServer($pdo);
    $salaryId = filter_var($argv[2] ?? null, FILTER_VALIDATE_INT);
    $approverId = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT);
    $approverEmployeeId = filter_var($argv[4] ?? null, FILTER_VALIDATE_INT);
    if (!$salaryId || !$approverId || !$approverEmployeeId) {
        exit(2);
    }
    try {
        (new HrmModulesModel())->lockSalary($salaryId, $approverId, $approverEmployeeId);
        echo "LOCKED\n";
    } catch (InvalidArgumentException $exception) {
        echo "REJECTED\n";
    }
    exit;
}

if (PHP_SAPI !== 'cli') {
    throw new RuntimeException('Run this integration test from the PHP CLI.');
}

integrationConfigGuard();
$admin = integrationPdo(false);
$serverInfo = integrationCheckServer($admin);
integrationAssert(PDO::getAvailableDrivers() === ['mysql'], 'PHP PDO MySQL driver is loaded');

$safeDatabaseName = '`' . DB_NAME . '`';
if (getenv('LUMICINE_TEST_MYSQL_RESET') === 'YES') {
    $admin->exec('DROP DATABASE IF EXISTS ' . $safeDatabaseName);
}
$admin->exec(
    'CREATE DATABASE IF NOT EXISTS ' . $safeDatabaseName
        . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
);
$pdo = integrationPdo();
$existingTables = (int) $pdo->query(
    'SELECT COUNT(*)
     FROM INFORMATION_SCHEMA.TABLES
     WHERE TABLE_SCHEMA = DATABASE()'
)->fetchColumn();
integrationAssert($existingTables === 0, 'Dedicated salary-lock test database is empty before setup');

$pdo->exec(
    'CREATE TABLE phong_ban (
        id INT NOT NULL AUTO_INCREMENT,
        ten_phong_ban VARCHAR(100) NOT NULL,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
$pdo->exec(
    'CREATE TABLE nhan_vien (
        id INT NOT NULL AUTO_INCREMENT,
        ma_nhan_vien VARCHAR(32) NOT NULL,
        ho_ten VARCHAR(100) NOT NULL,
        ma_phong_ban INT NULL,
        chuc_vu VARCHAR(100) NULL,
        trang_thai TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id),
        UNIQUE KEY uq_test_employee_code (ma_nhan_vien),
        KEY idx_test_employee_department (ma_phong_ban)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
$schemaFiles = [
    __DIR__ . '/../database/schema.sql',
    __DIR__ . '/../database/migrations/2026-12-01-add-rbac-and-hrm-modules.sql',
    __DIR__ . '/../database/migrations/2026-12-01-enforce-rbac.sql',
    __DIR__ . '/../database/migrations/2026-12-06-refactor-hr-attendance-workflows.sql',
    __DIR__ . '/../database/migrations/2026-12-09-enable-multiple-user-roles.sql',
    __DIR__ . '/../database/migrations/2026-12-15-rename-tables-vietnamese.sql',
];
foreach ($schemaFiles as $schemaFile) {
    $sql = file_get_contents($schemaFile);
    if (!is_string($sql)) {
        throw new RuntimeException('Cannot read integration schema: ' . basename($schemaFile));
    }
    $pdo->exec($sql);
    integrationAssert(true, 'Applied ' . basename($schemaFile) . ' to MySQL');
}

$pdo->exec(
    "INSERT INTO phong_ban (id, department_name) VALUES
        (10, 'Test Department A'), (20, 'Test Department B')"
);
$employeeInsert = $pdo->prepare(
    'INSERT INTO nhan_vien (id, employee_code, full_name, department_id, status)
     VALUES (:id, :code, :name, :department_id, 1)'
);
foreach ([
    [101, 'IT-E101', 'Integration Owner', 10],
    [102, 'IT-E102', 'Integration Department Head', 10],
    [103, 'IT-E103', 'Integration Accountant', 20],
    [104, 'IT-E104', 'Integration Unauthorized User', 10],
] as [$id, $code, $name, $departmentId]) {
    $employeeInsert->execute([
        'id' => $id,
        'code' => $code,
        'name' => $name,
        'department_id' => $departmentId,
    ]);
}

$userInsert = $pdo->prepare(
    'INSERT INTO nguoi_dung
        (username, display_name, employee_code, password_hash, role, is_active)
     VALUES (:username, :display_name, :employee_code, \'integration-test-hash\', :role, 1)'
);
$users = [];
foreach ([
    'self' => ['salary-lock-self', 'Self Salary Owner', 'IT-E101', 'employee'],
    'head' => ['salary-lock-head', 'Scoped Department Head', 'IT-E102', 'department_head'],
    'accountant' => ['salary-lock-accountant', 'Salary Accountant', 'IT-E103', 'accountant'],
    'unauthorized' => ['salary-lock-no-permission', 'No Salary Lock Permission', 'IT-E104', 'employee'],
] as $key => [$username, $displayName, $employeeCode, $role]) {
    $userInsert->execute([
        'username' => $username,
        'display_name' => $displayName,
        'employee_code' => $employeeCode,
        'role' => $role,
    ]);
    $users[$key] = (int) $pdo->lastInsertId();
}

$multiRoleMigration = file_get_contents(
    __DIR__ . '/../database/migrations/2026-12-09-enable-multiple-user-roles.sql'
);
if (!is_string($multiRoleMigration)) {
    throw new RuntimeException('Cannot read the multi-role integration migration.');
}
$pdo->exec(
    'ALTER TABLE vai_tro_theo_nguoi_dung
     ADD UNIQUE KEY uq_integration_user_roles_user_id (user_id)'
);
$existingSecondaryRole = $pdo->prepare(
    'INSERT INTO vai_tro_theo_nguoi_dung (user_id, role_id)
     SELECT :user_id, id FROM vai_tro WHERE code = \'accountant\''
);
$existingSecondaryRole->execute(['user_id' => $users['head']]);
$pdo->exec($multiRoleMigration);
$backfilledPrimaryRoles = (int) $pdo->query(
    'SELECT COUNT(*)
     FROM nguoi_dung u
     JOIN vai_tro r ON r.code = u.role
     JOIN vai_tro_theo_nguoi_dung ur ON ur.user_id = u.id AND ur.role_id = r.id'
)->fetchColumn();
integrationAssert(
    $backfilledPrimaryRoles === count($users),
    'Multi-role migration preserves every existing user primary role in the pivot'
);
$preservedSecondaryRole = $pdo->prepare(
    'SELECT COUNT(*)
     FROM vai_tro_theo_nguoi_dung ur
     JOIN vai_tro r ON r.id = ur.role_id
     WHERE ur.user_id = :user_id AND r.code = \'accountant\''
);
$preservedSecondaryRole->execute(['user_id' => $users['head']]);
integrationAssert(
    (int) $preservedSecondaryRole->fetchColumn() === 1,
    'Multi-role migration retains an existing secondary role assignment'
);
$uniqueUserRolePairCount = (int) $pdo->query(
    'SELECT COUNT(*)
     FROM (
         SELECT INDEX_NAME
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = \'vai_tro_theo_nguoi_dung\'
           AND NON_UNIQUE = 0
         GROUP BY INDEX_NAME
         HAVING COUNT(*) = 2
            AND SUM(COLUMN_NAME = \'user_id\') = 1
            AND SUM(COLUMN_NAME = \'role_id\') = 1
     ) role_pair_indexes'
)->fetchColumn();
$standaloneUserUniqueCount = (int) $pdo->query(
    'SELECT COUNT(*)
     FROM (
         SELECT INDEX_NAME
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = \'vai_tro_theo_nguoi_dung\'
           AND NON_UNIQUE = 0
           AND INDEX_NAME <> \'PRIMARY\'
         GROUP BY INDEX_NAME
         HAVING COUNT(*) = 1
            AND MAX(COLUMN_NAME = \'user_id\') = 1
     ) standalone_user_indexes'
)->fetchColumn();
integrationAssert(
    $uniqueUserRolePairCount > 0 && $standaloneUserUniqueCount === 0,
    'Multi-role migration enforces unique user-role pairs without standalone user uniqueness'
);

$multiRoleUserInsert = $pdo->prepare(
    'INSERT INTO nguoi_dung
        (username, display_name, password_hash, role, is_active)
     VALUES (\'multi-role-scope-test\', \'Multi-role Scope Test\', \'integration-test-hash\', \'employee\', 1)'
);
$multiRoleUserInsert->execute();
$multiRoleUserId = (int) $pdo->lastInsertId();
$assignRole = $pdo->prepare(
    'INSERT INTO vai_tro_theo_nguoi_dung (user_id, role_id)
     SELECT :user_id, id FROM vai_tro WHERE code = :role'
);
foreach (['employee', 'accountant'] as $roleCode) {
    $assignRole->execute(['user_id' => $multiRoleUserId, 'role' => $roleCode]);
}
$multiRoleAuthorization = new AuthorizationModel();
$multiRolePermissions = $multiRoleAuthorization->permissionCodes($multiRoleUserId);
$multiRoleScope = $multiRoleAuthorization->scopeForUser($multiRoleUserId, 'employee', null);
integrationAssert(
    in_array('salary.view', $multiRolePermissions, true)
        && !$multiRoleScope['company']
        && !$multiRoleAuthorization->hasCompanyScope($multiRoleUserId),
    'Secondary role permissions are aggregated without widening the primary employee data scope'
);

$grant = $pdo->prepare(
    'INSERT INTO quyen_theo_nguoi_dung (user_id, permission_id, effect)
     SELECT :user_id, id, \'grant\'
     FROM quyen
     WHERE code = \'salary.lock\''
);
$grant->execute(['user_id' => $users['self']]);
$grant->execute(['user_id' => $users['head']]);
$salaryIds = [
    'self' => integrationInsertSalary($pdo, 101, '2026-01'),
    'head_in_scope' => integrationInsertSalary($pdo, 101, '2026-02'),
    'out_of_scope' => integrationInsertSalary($pdo, 103, '2026-03'),
    'accountant_other' => integrationInsertSalary($pdo, 104, '2026-04'),
    'unauthorized_other' => integrationInsertSalary($pdo, 102, '2026-05'),
    'concurrent' => integrationInsertSalary($pdo, 101, '2026-06'),
];

$server = integrationStartApiServer();
try {
    $selfResponse = integrationHttpRequest($server['port'], $users['self'], [
        'operation' => 'lock',
        'salaryId' => $salaryIds['self'],
    ]);
    integrationAssert(
        $selfResponse['status'] === 403
            && strpos($selfResponse['body'], 'khÃ´ng thá»ƒ duyá»‡t hoáº·c khÃ³a phiáº¿u lÆ°Æ¡ng cá»§a chÃ­nh mÃ¬nh') !== false,
        'Self-lock request returns 403 through the real API and AuthorizationModel'
    );

    $headResponse = integrationHttpRequest($server['port'], $users['head'], [
        'operation' => 'lock',
        'salaryId' => $salaryIds['head_in_scope'],
    ]);
    integrationAssert(
        $headResponse['status'] === 200 && strpos($headResponse['body'], '"success":true') !== false,
        'Department-head user grant can lock another employee in the same department'
    );

    $accountantResponse = integrationHttpRequest($server['port'], $users['accountant'], [
        'operation' => 'lock',
        'salaryId' => $salaryIds['accountant_other'],
    ]);
    integrationAssert(
        $accountantResponse['status'] === 200 && strpos($accountantResponse['body'], '"success":true') !== false,
        'Accountant role permission can lock another employee within company scope'
    );

    $deniedResponse = integrationHttpRequest($server['port'], $users['unauthorized'], [
        'operation' => 'lock',
        'salaryId' => $salaryIds['unauthorized_other'],
    ]);
    integrationAssert(
        $deniedResponse['status'] === 403,
        'User without salary.lock receives 403'
    );

    $scopeResponse = integrationHttpRequest($server['port'], $users['head'], [
        'operation' => 'lock',
        'salaryId' => $salaryIds['out_of_scope'],
    ]);
    integrationAssert(
        $scopeResponse['status'] === 403,
        'Department head cannot lock salary outside the managed department'
    );

    $idorResponse = integrationHttpRequest($server['port'], $users['head'], [
        'operation' => 'lock',
        'salaryId' => $salaryIds['out_of_scope'],
        'employeeId' => 101,
    ]);
    integrationAssert(
        $idorResponse['status'] === 403,
        'Changing salary ID and supplying an in-scope employee ID does not bypass scope'
    );
} finally {
    integrationStopApiServer($server);
}

$inspectableModel = new class extends HrmModulesModel {
    public function hasActiveTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }
};
try {
    $inspectableModel->lockSalary($salaryIds['self'], $users['self'], 101);
    throw new RuntimeException('Direct model self-lock unexpectedly succeeded.');
} catch (DomainException $exception) {
    integrationAssert(
        !$inspectableModel->hasActiveTransaction(),
        'Model rejects self-approval and rolls its transaction back'
    );
}

$salaryState = $pdo->prepare(
    'SELECT employee_id, status, approved_by
     FROM luong
     WHERE id = :id'
);
$salaryState->execute(['id' => $salaryIds['self']]);
$selfState = $salaryState->fetch();
integrationAssert(
    $selfState !== false && $selfState['status'] === 'draft' && $selfState['approved_by'] === null,
    'Self-lock denial leaves salary unchanged'
);
$salaryState->execute(['id' => $salaryIds['head_in_scope']]);
$headState = $salaryState->fetch();
integrationAssert(
    $headState !== false
        && $headState['status'] === 'locked'
        && (int) $headState['approved_by'] === $users['head'],
    'Successful API lock committed status and approver to MySQL'
);

$pdo->beginTransaction();
$lockRow = $pdo->prepare(
    'SELECT id FROM luong WHERE id = :id FOR UPDATE'
);
$lockRow->execute(['id' => $salaryIds['concurrent']]);
$lockRow->fetch();
$clients = [];
try {
    $serverA = integrationStartApiServer();
    $serverB = integrationStartApiServer();
    $clients[] = integrationStartApiClient(
        $serverA['port'],
        $users['accountant'],
        $salaryIds['concurrent']
    );
    $clients[] = integrationStartApiClient(
        $serverB['port'],
        $users['accountant'],
        $salaryIds['concurrent']
    );

    $waitCount = 0;
    for ($attempt = 0; $attempt < 40; $attempt++) {
        $waitCount = (int) $pdo->query(
            'SELECT COUNT(*) FROM performance_schema.data_lock_waits'
        )->fetchColumn();
        if ($waitCount > 0) {
            break;
        }
        usleep(100000);
    }
    $pdo->commit();
    $concurrentResponses = [
        integrationReadApiClient($clients[0]),
        integrationReadApiClient($clients[1]),
    ];
    integrationAssert(
        $waitCount > 0,
        'SELECT FOR UPDATE caused concurrent API requests to wait on the salary row'
    );
    $statuses = array_column($concurrentResponses, 'status');
    sort($statuses);
    integrationAssert(
        $statuses === [200, 422],
        'Concurrent duplicate lock requests produce one commit and one already-locked rejection'
    );
    $salaryState->execute(['id' => $salaryIds['concurrent']]);
    $concurrentState = $salaryState->fetch();
    integrationAssert(
        $concurrentState !== false && $concurrentState['status'] === 'locked',
        'Concurrent lock winner committed the salary state in MySQL'
    );
    integrationStopApiServer($serverA);
    integrationStopApiServer($serverB);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($clients as $client) {
        if (is_resource($client['process'])) {
            proc_terminate($client['process']);
        }
    }
    if (isset($serverA)) {
        integrationStopApiServer($serverA);
    }
    if (isset($serverB)) {
        integrationStopApiServer($serverB);
    }
    throw $exception;
}

echo 'MySQL version: ' . $serverInfo['version'] . PHP_EOL;
echo 'Database: ' . DB_NAME . ' on 127.0.0.1:33306' . PHP_EOL;
echo "Salary lock MySQL integration tests passed.\n";
