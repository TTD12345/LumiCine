# RBAC Security Review

**Review date:** 2026-12-01  
**Status:** Final baseline achieved; no open CRITICAL or HIGH findings.

## Finding and resolution

| # | Severity | File | Lines | Vulnerability | Confidence |
|---|----------|------|-------|---------------|------------|
| 1 | 🟠 HIGH | `models/AuthorizationModel.php`, `controllers/ApiController.php` | `AuthorizationModel.php:9-21`; `ApiController.php:11-38` | A disabled account could continue using its existing API session because account status was checked at login only. **Fixed:** the API now checks `lumicine_users.is_active` on each request, clears and destroys the session if inactive, expires its cookie, and returns 401. | 9/10 |

## Verification

- Account active with sufficient permission: API request succeeds.
- Account disabled after login: normal, administrative, and sensitive API requests return 401; the session is cleared.
- Account enabled again: a newly authenticated session works; a disabled session must authenticate again.
- Forged `active`, `is_active`, `role`, and `scope` request fields do not override the database status check.
- Account-status lookup failures fail closed with HTTP 500; no permission or data-scope rules were changed.

## Test results

- PHP syntax checks for changed PHP files: PASS.
- `tests/RbacApiPermissionTest.php`: PASS, including the account-status regressions.
- `tests/RbacPermissionMatrixTest.php`: PASS.
- `tests/WorkScheduleTest.php`: PASS.
- `tests/SchedulePlanningEngineTest.php`: PASS.
- `git diff --check`: PASS.
- `tests/RbacSalaryLockMySqlIntegrationTest.php`: NOT RUN. Its explicit isolated-MySQL confirmation and datadir configuration are not present in this environment.

## Audit coverage

No additional issues were substantiated in the reviewed IDOR/resource scopes, role escalation, grant/deny precedence, data scopes, mass assignment, direct API authorization, export/payroll reports, self-approval, permission/scope management, SQL injection, dynamic SQL, or sensitive-operation transaction handling.

The authentication schema represents disabled accounts with `lumicine_users.is_active`; it has no separate locked-account field.
