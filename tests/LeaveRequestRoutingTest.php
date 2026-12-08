<?php

require_once __DIR__ . '/../models/BaseModel.php';

function lumicineUtf8Length(string $value): int
{
    return strlen($value);
}

class AuthorizationModel
{
    public static array $permissionChecks = [];
    public static array $scopeChecks = [];

    public function hasPermission(int $userId, string $permissionCode): bool
    {
        self::$permissionChecks[] = [$userId, $permissionCode];

        if ($permissionCode === 'notifications.self') {
            return true;
        }

        return in_array($userId, [10, 11], true)
            && $permissionCode === 'leave.confirm';
    }

    public function allowsEmployee(
        int $userId,
        string $role,
        ?int $linkedEmployeeId,
        string $permissionCode,
        string $action,
        int $targetEmployeeId
    ): bool {
        self::$scopeChecks[] = [$userId, $permissionCode, $action, $targetEmployeeId];

        return $this->hasPermission($userId, $permissionCode)
            && $linkedEmployeeId !== null
            && $userId === 10
            && $role === 'department_head'
            && $permissionCode === 'leave.confirm'
            && $action === 'manage'
            && $targetEmployeeId === 42;
    }
}

class LeaveRequestRoutingTestPdo extends PDO
{
    public array $executedStatements = [];
    private bool $transactionActive = false;

    public function __construct()
    {
    }

    public function beginTransaction(): bool
    {
        $this->transactionActive = true;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transactionActive;
    }

    public function commit(): bool
    {
        $this->transactionActive = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->transactionActive = false;
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        unset($options);
        return new LeaveRequestRoutingTestStatement($query, $this);
    }

    public function query(
        mixed $query,
        mixed $fetchMode = null,
        mixed $classname = null,
        mixed $constructorArgs = null,
        mixed ...$fetchModeArgs
    ): PDOStatement|false {
        unset($fetchMode, $classname, $constructorArgs, $fetchModeArgs);
        return new LeaveRequestRoutingTestStatement((string) $query, $this);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        unset($name);
        return '7001';
    }

    public function rowsForQuery(string $query): array
    {
        if (str_contains($query, 'SELECT u.id, u.role')) {
            return [
                ['id' => 10, 'role' => 'department_head', 'employee_id' => 100],
                ['id' => 11, 'role' => 'department_head', 'employee_id' => 200],
                ['id' => 12, 'role' => 'hr', 'employee_id' => 300],
            ];
        }

        return [];
    }

    public function rowForQuery(string $query): array|false
    {
        return str_contains($query, 'SELECT id, full_name FROM employees')
            ? ['id' => 42, 'full_name' => 'Test Employee']
            : false;
    }

    public function recordStatement(string $query, ?array $parameters): void
    {
        $this->executedStatements[] = [
            'query' => $query,
            'parameters' => $parameters ?? [],
        ];
    }
}

class LeaveRequestRoutingTestStatement extends PDOStatement
{
    public function __construct(
        private string $query,
        private LeaveRequestRoutingTestPdo $pdo
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->pdo->recordStatement($this->query, $params);
        return true;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        unset($mode, $cursorOrientation, $cursorOffset);
        return $this->pdo->rowForQuery($this->query);
    }

    public function fetchColumn(int $column = 0): mixed
    {
        unset($column);
        return false;
    }

    public function fetchAll(
        mixed $mode = PDO::FETCH_DEFAULT,
        mixed $class = null,
        mixed $constructorArgs = null,
        mixed ...$args
    ): array
    {
        unset($mode, $class, $constructorArgs, $args);
        return $this->pdo->rowsForQuery($this->query);
    }
}

require_once __DIR__ . '/../models/WorkforceModel.php';

$pdo = new LeaveRequestRoutingTestPdo();
$workforce = (new ReflectionClass(WorkforceModel::class))->newInstanceWithoutConstructor();
$connection = new ReflectionProperty(BaseModel::class, 'pdo');
$connection->setValue($workforce, $pdo);

$start = (new DateTimeImmutable('+2 days 09:00'))->format('Y-m-d\TH:i');
$end = (new DateTimeImmutable('+2 days 17:00'))->format('Y-m-d\TH:i');
$workforce->submitLeave(42, $start, $end, 'Family appointment', 'PHEP_NAM');

$leaveInserts = array_values(array_filter(
    $pdo->executedStatements,
    static fn (array $statement): bool => str_contains($statement['query'], 'INSERT INTO lumicine_leave_requests')
));
if (
    count($leaveInserts) !== 1
    || ($leaveInserts[0]['parameters']['workflow_stage'] ?? null) !== 'department_confirmation'
) {
    throw new RuntimeException('New leave requests must start at department confirmation.');
}

$notificationInserts = array_values(array_filter(
    $pdo->executedStatements,
    static fn (array $statement): bool => str_contains($statement['query'], 'INSERT INTO lumicine_notifications')
));
if (
    count($notificationInserts) !== 1
    || (int) ($notificationInserts[0]['parameters']['user_id'] ?? 0) !== 10
) {
    throw new RuntimeException('Only the department head with leave scope should receive the new leave notification.');
}

if (!in_array([10, 'leave.confirm'], AuthorizationModel::$permissionChecks, true)) {
    throw new RuntimeException('The initial leave notification must target the leave confirmation permission.');
}

echo "New leave requests route to the scoped department head.\n";
