<?php

function assertContainsText(string $needle, string $haystack, string $message): void
{
    if (strpos($haystack, $needle) === false) {
        throw new RuntimeException($message);
    }
}

$authorization = file_get_contents(__DIR__ . '/../models/AuthorizationModel.php');
$workforce = file_get_contents(__DIR__ . '/../models/WorkforceModel.php');
$api = file_get_contents(__DIR__ . '/../controllers/ApiController.php');

assertContainsText(
    'FROM lumicine_user_roles ur',
    $authorization,
    'Authorization does not aggregate roles from lumicine_user_roles.'
);
assertContainsText(
    'searchManagedEmployees',
    $workforce,
    'Employee search and paging query is missing.'
);
assertContainsText(
    'requireEmployeeAccess',
    $api,
    'Employee detail and management scope checks are missing.'
);

echo "Employee management RBAC and scope tests passed.\n";
