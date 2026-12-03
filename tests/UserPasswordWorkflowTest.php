<?php

require_once __DIR__ . '/../models/BaseModel.php';
require_once __DIR__ . '/../models/UserModel.php';

class PasswordWorkflowTestPdo extends PDO
{
    public int $updates = 0;
    public string $role = 'department_head';
    private string $passwordHash;

    public function __construct()
    {
        $this->passwordHash = password_hash('temporary-password', PASSWORD_DEFAULT);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new PasswordWorkflowTestStatement($query, $this);
    }

    public function accountRow(string $query): array|false
    {
        if (str_contains($query, "role = 'employee'") && $this->role !== 'employee') {
            return false;
        }

        return [
            'password_hash' => $this->passwordHash,
            'must_change_password' => 1,
        ];
    }

    public function accountFlag(string $query): int|false
    {
        if (str_contains($query, "role = 'employee'") && $this->role !== 'employee') {
            return false;
        }

        return 1;
    }

    public function recordUpdate(string $query): int
    {
        if (str_contains($query, "role = 'employee'") && $this->role !== 'employee') {
            return 0;
        }

        $this->updates++;
        return 1;
    }
}

class PasswordWorkflowTestStatement extends PDOStatement
{
    public function __construct(
        private string $query,
        private PasswordWorkflowTestPdo $pdo
    ) {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->pdo->accountRow($this->query);
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->pdo->accountFlag($this->query);
    }

    public function rowCount(): int
    {
        return $this->pdo->recordUpdate($this->query);
    }
}

function passwordWorkflowModel(PasswordWorkflowTestPdo $pdo): UserModel
{
    $model = (new ReflectionClass(UserModel::class))->newInstanceWithoutConstructor();
    $connection = new ReflectionProperty(BaseModel::class, 'pdo');
    $connection->setAccessible(true);
    $connection->setValue($model, $pdo);

    return $model;
}

$keepPasswordPdo = new PasswordWorkflowTestPdo();
passwordWorkflowModel($keepPasswordPdo)->dismissEmployeePasswordPrompt(12, false);

$dismissPromptPdo = new PasswordWorkflowTestPdo();
passwordWorkflowModel($dismissPromptPdo)->dismissEmployeePasswordPrompt(12, true);
if ($dismissPromptPdo->updates !== 1) {
    throw new RuntimeException('An active manager account should be able to dismiss its password prompt.');
}

$changePasswordPdo = new PasswordWorkflowTestPdo();
passwordWorkflowModel($changePasswordPdo)->changeEmployeePassword(
    12,
    null,
    'a-new-password',
    'a-new-password'
);
if ($changePasswordPdo->updates !== 1) {
    throw new RuntimeException('An active manager account should be able to change its required password.');
}

echo "Password prompt and password change work for active management accounts.\n";
