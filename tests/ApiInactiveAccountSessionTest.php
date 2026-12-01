<?php

class UserModel
{
    public function isUserActive(int $userId): bool
    {
        return (bool) ($GLOBALS['testAccountActive'] ?? false);
    }
}

class AuthorizationModel
{
    public function hasPermission(int $userId, string $permissionCode): bool
    {
        return $permissionCode === 'employees.view';
    }

    public function scopeForUser(int $userId, string $role, ?int $employeeId): array
    {
        return [
            'company' => true,
            'view_only' => false,
            'department_ids' => [],
            'employee_ids' => [],
            'self_employee_id' => $employeeId,
        ];
    }
}

class WorkforceModel
{
    public function findEmployeeIdByUserEmployeeId(?int $userEmployeeId): ?int
    {
        return null;
    }

    public function findEmployeeIdByCode(?string $employeeCode): ?int
    {
        return null;
    }

    public function listEmployees(?array $departmentIds = null, ?array $employeeIds = null): array
    {
        return [['id' => 101]];
    }

    public function listManagedEmployees(?array $departmentIds = null, ?array $employeeIds = null): array
    {
        return $this->listEmployees($departmentIds, $employeeIds);
    }
}

require_once __DIR__ . '/../controllers/ApiController.php';

function runInactiveAccountApiChild(): void
{
    $scenario = $GLOBALS['argv'][2] ?? '';
    $sessionId = $GLOBALS['argv'][3] ?? '';
    $resource = $GLOBALS['argv'][4] ?? '';
    $method = $GLOBALS['argv'][5] ?? 'GET';
    $sessionMode = $GLOBALS['argv'][6] ?? '';

    if (!in_array($scenario, ['active', 'disabled', 'enabled'], true) || $sessionId === '') {
        throw new RuntimeException('Invalid inactive-account test scenario.');
    }

    $GLOBALS['testAccountActive'] = $scenario !== 'disabled';
    session_id($sessionId);
    session_start();
    if ($sessionMode === 'seed') {
        $_SESSION['user'] = ['id' => 77, 'role' => 'hr'];
        $_SESSION['csrf_token'] = 'inactive-account-test';
    }

    $_GET = ['resource' => $resource];
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'inactive-account-test';
    register_shutdown_function(static function (): void {
        echo "\n__HTTP_STATUS__" . http_response_code();
        echo "\n__SESSION_USER_PRESENT__" . (isset($_SESSION['user']) ? '1' : '0');
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            session_destroy();
        }
    });

    (new ApiController())->handle();
}

function seedInactiveAccountSession(string $sessionId): void
{
    session_id($sessionId);
    session_start();
    $_SESSION['user'] = ['id' => 77, 'role' => 'hr'];
    $_SESSION['csrf_token'] = 'inactive-account-test';
    session_write_close();
}

function runInactiveAccountApiScenario(
    string $scenario,
    string $sessionId,
    string $resource,
    string $method,
    string $sessionMode,
    ?array $payload,
    int $expectedStatus,
    string $expectedSessionMarker
): void {
    $process = proc_open(
        [
            PHP_BINARY,
            __FILE__,
            'child',
            $scenario,
            $sessionId,
            $resource,
            $method,
            $sessionMode,
        ],
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        null,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not launch inactive-account API scenario.');
    }

    if ($payload !== null) {
        fwrite($pipes[0], json_encode($payload));
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    if (
        $exitCode !== 0
        || !is_string($output)
        || !is_string($error)
        || preg_match('/__HTTP_STATUS__(\d+)/', $output, $matches) !== 1
        || (int) $matches[1] !== $expectedStatus
        || strpos($output, $expectedSessionMarker) === false
    ) {
        throw new RuntimeException(sprintf(
            '%s expected HTTP %d and %s; got output: %s; error: %s',
            $scenario,
            $expectedStatus,
            $expectedSessionMarker,
            is_string($output) ? $output : '',
            is_string($error) ? $error : ''
        ));
    }

    if ($expectedStatus === 200 && strpos($output, '"id":101') === false) {
        throw new RuntimeException($scenario . ' did not return the authorized API data.');
    }
}

if (($argv[1] ?? '') === 'child') {
    runInactiveAccountApiChild();
    exit;
}

$disabledSessionId = 'rbac-' . bin2hex(random_bytes(16));
$disabledAdminSessionId = 'rbac-' . bin2hex(random_bytes(16));
$disabledSensitiveSessionId = 'rbac-' . bin2hex(random_bytes(16));
$activeSessionId = 'rbac-' . bin2hex(random_bytes(16));
$reenabledSessionId = 'rbac-' . bin2hex(random_bytes(16));

seedInactiveAccountSession($disabledSessionId);
seedInactiveAccountSession($disabledAdminSessionId);
seedInactiveAccountSession($disabledSensitiveSessionId);
seedInactiveAccountSession($activeSessionId);
seedInactiveAccountSession($reenabledSessionId);

runInactiveAccountApiScenario(
    'active',
    $activeSessionId,
    'employees',
    'GET',
    'reuse',
    null,
    200,
    '__SESSION_USER_PRESENT__1'
);
runInactiveAccountApiScenario(
    'disabled',
    $disabledSessionId,
    'employees',
    'POST',
    'reuse',
    [
        'operation' => 'status',
        'id' => 101,
        'active' => true,
        'is_active' => true,
        'role' => 'director',
        'scope' => 'company',
    ],
    401,
    '__SESSION_USER_PRESENT__0'
);
runInactiveAccountApiScenario(
    'disabled',
    $disabledAdminSessionId,
    'management-scopes',
    'GET',
    'reuse',
    null,
    401,
    '__SESSION_USER_PRESENT__0'
);
runInactiveAccountApiScenario(
    'disabled',
    $disabledSensitiveSessionId,
    'salary',
    'GET',
    'reuse',
    null,
    401,
    '__SESSION_USER_PRESENT__0'
);
runInactiveAccountApiScenario(
    'enabled',
    $disabledSessionId,
    'employees',
    'GET',
    'reuse',
    null,
    401,
    '__SESSION_USER_PRESENT__0'
);
runInactiveAccountApiScenario(
    'enabled',
    $reenabledSessionId,
    'employees',
    'GET',
    'reuse',
    null,
    200,
    '__SESSION_USER_PRESENT__1'
);

echo "Inactive-account API session tests passed.\n";
