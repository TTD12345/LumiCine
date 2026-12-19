<?php

class ApiController
{
    private ?AuthorizationModel $authorizationModel = null;

    public function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');

        $user = $_SESSION['user'] ?? null;
        if (!is_array($user) || !isset($user['id'], $user['role'])) {
            $this->respond(['error' => 'Phiên đăng nhập đã hết hạn.'], 401);
        }

        try {
            $userIsActive = (new UserModel())->isUserActive((int) $user['id']);
        } catch (Throwable $exception) {
            error_log('LumiCine API account status check failed: ' . $exception->getMessage());
            $this->respond([
                'error' => 'Không thể xác minh trạng thái tài khoản.',
            ], 500);
        }
        if (!$userIsActive) {
            $this->invalidateCurrentSession();
            $this->respond(['error' => 'Tài khoản không hoạt động hoặc phiên đăng nhập đã hết hạn.'], 401);
        }

        $resource = $_GET['resource'] ?? '';
        if (!is_string($resource)) {
            $this->respond(['error' => 'Yêu cầu không hợp lệ.'], 400);
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $crudResource = in_array($resource, ['recruitment', 'candidates'], true);
        $allowedMethods = $crudResource
            ? ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']
            : ['GET', 'POST'];
        if (!in_array($method, $allowedMethods, true)) {
            header('Allow: ' . implode(', ', $allowedMethods));
            $this->respond(['error' => 'Phương thức không được hỗ trợ.'], 405);
        }
        if ($method !== 'GET' && !$this->validCsrfToken()) {
            $this->respond(['error' => 'Yêu cầu không hợp lệ hoặc phiên đã hết hạn.'], 400);
        }

        try {
            if ($resource === 'change-password') {
                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? 'change';
                if ($operation === 'keep') {
                    $dontShowAgain = $payload['dontShowAgain'] ?? null;
                    if (!is_bool($dontShowAgain)) {
                        throw new InvalidArgumentException('Lựa chọn nhắc đổi mật khẩu không hợp lệ.');
                    }

                    (new UserModel())->dismissEmployeePasswordPrompt(
                        (int) $user['id'],
                        $dontShowAgain
                    );
                    $_SESSION['user']['must_change_password'] = false;
                    $this->respond(['success' => true]);
                }
                if ($operation !== 'change') {
                    throw new InvalidArgumentException('Thao tác đổi mật khẩu không hợp lệ.');
                }

                $currentPassword = $payload['currentPassword'] ?? null;
                $newPassword = $payload['newPassword'] ?? null;
                $confirmation = $payload['confirmation'] ?? null;
                if (
                    ($currentPassword !== null && !is_string($currentPassword))
                    || !is_string($newPassword)
                    || !is_string($confirmation)
                ) {
                    throw new InvalidArgumentException('Thông tin đổi mật khẩu không hợp lệ.');
                }

                (new UserModel())->changeEmployeePassword(
                    (int) $user['id'],
                    $currentPassword,
                    $newPassword,
                    $confirmation
                );
                $_SESSION['user']['must_change_password'] = false;
                $this->respond(['success' => true]);
            }
            if (!empty($user['must_change_password'])) {
                $this->respond([
                    'error' => 'Bạn cần đổi mật khẩu trước khi sử dụng chức năng này.',
                ], 403);
            }

            $workforce = new WorkforceModel();
            $linkedEmployeeId = $workforce->findEmployeeIdByUserEmployeeId(
                isset($user['employee_id']) ? (int) $user['employee_id'] : null
            ) ?? $workforce->findEmployeeIdByCode(
                isset($user['employee_code']) && is_string($user['employee_code'])
                    ? $user['employee_code']
                    : null
            );
            $authorization = new AuthorizationModel();
            $this->authorizationModel = $authorization;
            $scope = $authorization->scopeForUser(
                (int) $user['id'],
                (string) $user['role'],
                $linkedEmployeeId
            );
            $scopeDepartmentIds = $scope['company'] ? null : $scope['department_ids'];
            $scopeEmployeeIds = $scope['company']
                ? null
                : array_values(array_unique(array_merge(
                    $scope['employee_ids'],
                    $linkedEmployeeId === null ? [] : [$linkedEmployeeId]
                )));

            if ($resource === 'notification-count') {
                $this->requirePermission((int) $user['id'], 'notifications.self');
                $this->respond([
                    'count' => $workforce->unreadNotificationsCount((int) $user['id']),
                ]);
            }
            if ($resource === 'notifications') {
                $this->requirePermission((int) $user['id'], 'notifications.self');
                if ($method === 'GET') {
                    $type = $_GET['type'] ?? 'all';
                    $status = $_GET['status'] ?? 'all';
                    $search = $_GET['search'] ?? '';
                    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
                    $perPage = filter_var($_GET['perPage'] ?? $_GET['limit'] ?? 20, FILTER_VALIDATE_INT);
                    if (
                        !is_string($type)
                        || !is_string($status)
                        || !is_string($search)
                        || $page === false
                        || $page < 1
                        || $page > 100000
                        || $perPage === false
                        || $perPage < 1
                    ) {
                        throw new InvalidArgumentException('Bộ lọc thông báo không hợp lệ.');
                    }
                    $result = $workforce->searchNotifications((int) $user['id'], [
                        'type' => $type,
                        'status' => $status,
                        'search' => $search,
                        'page' => $page,
                        'perPage' => $perPage,
                    ], $scopeDepartmentIds, $scopeEmployeeIds);
                    $this->respond($result);
                }

                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? '';
                if ($operation === 'mark-all-read' || ($operation === 'mark-read' && !isset($payload['id']))) {
                    $workforce->markNotificationsRead((int) $user['id']);
                    $this->respond(['success' => true]);
                }
                $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                if ($id === false || $id === null || $id < 1) {
                    throw new InvalidArgumentException('Thông báo không hợp lệ.');
                }
                if ($operation === 'mark-read') {
                    if (!$workforce->markNotificationRead((int) $user['id'], (int) $id)) {
                        $this->respond(['error' => 'Không tìm thấy thông báo.'], 404);
                    }
                    $this->respond(['success' => true]);
                }
                if ($operation === 'delete') {
                    if (!$workforce->deleteNotification((int) $user['id'], (int) $id)) {
                        $this->respond(['error' => 'Không tìm thấy thông báo.'], 404);
                    }
                    $this->respond(['success' => true]);
                }
                throw new InvalidArgumentException('Thao tác thông báo không hợp lệ.');
            }

            if ($resource === 'positions') {
                if ($method !== 'GET') {
                    header('Allow: GET');
                    $this->respond(['error' => 'Phương thức không được hỗ trợ.'], 405);
                }
                $this->requirePermission((int) $user['id'], 'positions.view');
                $this->respond([
                    'positions' => $workforce->listPositions($scopeDepartmentIds, $scopeEmployeeIds),
                ]);
            }

            if ($resource === 'employees') {
                if ($method === 'GET') {
                    $this->requirePermission((int) $user['id'], 'employees.view');
                    if (array_key_exists('profileId', $_GET)) {
                        $profileId = filter_var($_GET['profileId'], FILTER_VALIDATE_INT);
                        if ($profileId === false || $profileId < 1) {
                            throw new InvalidArgumentException('Mã hồ sơ nhân viên không hợp lệ.');
                        }
                        $this->requireEmployeeAccess(
                            $authorization,
                            $user,
                            $linkedEmployeeId,
                            'employees.view',
                            'view',
                            (int) $profileId
                        );
                        $attendanceMonth = null;
                        $attendanceYear = null;
                        if (array_key_exists('month', $_GET) || array_key_exists('year', $_GET)) {
                            if (!array_key_exists('month', $_GET) || !array_key_exists('year', $_GET)) {
                                throw new InvalidArgumentException('Tháng bảng công không hợp lệ.');
                            }
                            $attendanceMonth = filter_var($_GET['month'], FILTER_VALIDATE_INT);
                            $attendanceYear = filter_var($_GET['year'], FILTER_VALIDATE_INT);
                            if ($attendanceMonth === false || $attendanceYear === false) {
                                throw new InvalidArgumentException('Tháng bảng công không hợp lệ.');
                            }
                        }
                        $details = $workforce->employeeProfileDetails(
                            (int) $profileId,
                            $attendanceMonth === null ? null : (int) $attendanceMonth,
                            $attendanceYear === null ? null : (int) $attendanceYear
                        );
                        $canViewAttendance = $authorization->hasPermission((int) $user['id'], 'attendance.view')
                            || $authorization->hasPermission((int) $user['id'], 'timesheet.view');
                        $canViewLeave = $authorization->hasPermission((int) $user['id'], 'leave.view');
                        $canViewOvertime = $authorization->hasPermission((int) $user['id'], 'overtime.view');
                        $canViewContracts = $authorization->hasPermission((int) $user['id'], 'contracts.view');
                        $canViewSensitiveProfile = $authorization->hasPermission(
                            (int) $user['id'],
                            'employees.sensitive.view'
                        ) || (int) $profileId === $linkedEmployeeId;
                        $canManage = $authorization->hasPermission((int) $user['id'], 'employees.manage');
                        if (!$canViewAttendance) {
                            unset($details['attendance']);
                        }
                        if (!$canViewLeave) {
                            unset($details['leave']);
                        }
                        if (!$canViewOvertime) {
                            unset($details['overtime']);
                        }
                        if (!$canViewSensitiveProfile) {
                            unset(
                                $details['profile']['birth_date'],
                                $details['profile']['phone'],
                                $details['profile']['email'],
                                $details['profile']['work_email'],
                                $details['profile']['gender'],
                                $details['profile']['permanent_address'],
                                $details['profile']['current_address'],
                                $details['profile']['national_id_number'],
                                $details['profile']['national_id_issue_date'],
                                $details['profile']['national_id_issue_place'],
                                $details['profile']['emergency_phone']
                            );
                        }
                        $details['contracts'] = $canViewContracts
                            ? (new HrmModulesModel())->contracts(
                                (int) $profileId,
                                $scopeDepartmentIds,
                                $scopeEmployeeIds
                            )
                            : [];
                        $details['permissions'] = [
                            'attendance' => $canViewAttendance,
                            'leave' => $canViewLeave,
                            'overtime' => $canViewOvertime,
                            'contracts' => $canViewContracts,
                            'manage' => $canManage,
                            'sensitive' => $canViewSensitiveProfile,
                            'sensitiveManage' => $canManage && $canViewSensitiveProfile,
                        ];
                        $this->respond(['profile' => $details]);
                    }
                    $includeInactive = ($_GET['includeInactive'] ?? '') === '1';
                    $hasEmployeeFilters = array_key_exists('search', $_GET)
                        || array_key_exists('departmentId', $_GET)
                        || array_key_exists('position', $_GET)
                        || array_key_exists('status', $_GET)
                        || array_key_exists('employeeType', $_GET)
                        || array_key_exists('page', $_GET)
                        || array_key_exists('perPage', $_GET);
                    if (!$includeInactive && !$hasEmployeeFilters) {
                        $this->respond([
                            'employees' => $workforce->listEmployees($scopeDepartmentIds, $scopeEmployeeIds),
                        ]);
                    }
                    $search = $_GET['search'] ?? '';
                    $departmentId = $_GET['departmentId'] ?? null;
                    $position = $_GET['position'] ?? '';
                    $status = $_GET['status'] ?? 'all';
                    $employeeType = $_GET['employeeType'] ?? 'all';
                    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
                    $perPage = filter_var($_GET['perPage'] ?? 20, FILTER_VALIDATE_INT);
                    if (
                        !is_string($search)
                        || ($departmentId !== null && !is_string($departmentId) && !is_int($departmentId))
                        || !is_string($position)
                        || !is_string($status)
                        || !is_string($employeeType)
                        || $page === false
                        || $page < 1
                        || $perPage === false
                        || $perPage < 1
                    ) {
                        throw new InvalidArgumentException('Thông tin lọc nhân viên không hợp lệ.');
                    }

                    $result = $workforce->searchManagedEmployees(
                        $scopeDepartmentIds,
                        $scopeEmployeeIds,
                        [
                            'search' => $search,
                            'departmentId' => $departmentId,
                            'position' => $position,
                            'employeeType' => $employeeType,
                            'status' => $includeInactive
                                ? $status
                                : 'active',
                            'page' => $page,
                            'perPage' => $perPage,
                        ]
                    );
                    $this->respond($result);
                }

                $payload = $this->readPayload();
                $this->requirePermission((int) $user['id'], 'employees.manage');
                $operation = $payload['operation'] ?? 'save';
                if ($operation === 'sensitive-profile') {
                    $this->requirePermission((int) $user['id'], 'employees.sensitive.view');
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    if ($id === false || $id < 1) {
                        throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                    }
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'employees.manage',
                        'manage',
                        (int) $id
                    );
                    $workforce->saveEmployeeAccountProfile((int) $id, $payload);
                    $this->respond(['success' => true]);
                }
                if ($operation === 'status') {
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    $active = $payload['active'] ?? null;
                    if (!$id || $id < 1 || !is_bool($active)) {
                        throw new InvalidArgumentException('Thông tin trạng thái nhân viên không hợp lệ.');
                    }
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'employees.manage',
                        'manage',
                        (int) $id
                    );
                    $workforce->setEmployeeActive($id, $active);
                    $this->respond(['success' => true]);
                }
                if ($operation !== 'save') {
                    throw new InvalidArgumentException('Thao tác nhân viên không hợp lệ.');
                }
                $targetId = null;
                if (isset($payload['id'])) {
                    $targetId = filter_var($payload['id'], FILTER_VALIDATE_INT);
                    if (!$targetId || $targetId < 1) {
                        throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                    }
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'employees.manage',
                        'manage',
                        (int) $targetId
                    );
                }
                $targetDepartmentId = filter_var($payload['departmentId'] ?? null, FILTER_VALIDATE_INT);
                if ($targetDepartmentId && $targetDepartmentId > 0) {
                    $this->requireDepartmentAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'employees.manage',
                        'manage',
                        (int) $targetDepartmentId
                    );
                } elseif (!$scope['company']) {
                    $this->respond(['error' => 'Không có quyền gán nhân viên ngoài phạm vi được cấp.'], 403);
                }

                $position = $payload['position'] ?? '';
                if (!is_string($position)) {
                    throw new InvalidArgumentException('Chức vụ nhân viên không hợp lệ.');
                }
                $position = trim($position);
                $currentPosition = $targetId === null
                    ? ''
                    : $workforce->employeePosition((int) $targetId);
                if ($currentPosition === null) {
                    $this->respond(['error' => 'Không tìm thấy hồ sơ nhân viên.'], 404);
                }
                if ($targetId !== null && $position !== $currentPosition) {
                    $this->requirePermission((int) $user['id'], 'positions.manage');
                }
                $managerEmployeeId = $payload['managerEmployeeId'] ?? null;
                if ($managerEmployeeId !== null && $managerEmployeeId !== '') {
                    $managerEmployeeId = filter_var($managerEmployeeId, FILTER_VALIDATE_INT);
                    if ($managerEmployeeId === false || $managerEmployeeId < 1) {
                        throw new InvalidArgumentException('Quản lý trực tiếp không hợp lệ.');
                    }
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'employees.manage',
                        'manage',
                        (int) $managerEmployeeId
                    );
                }

                $this->respond(['id' => $workforce->saveEmployee($payload)], 201);
            }
            if ($resource === 'departments') {
                if ($method === 'GET') {
                    $this->requirePermission((int) $user['id'], 'departments.view');
                    $this->respond(['departments' => $workforce->listDepartments($scopeDepartmentIds)]);
                }

                $payload = $this->readPayload();
                $this->requirePermission((int) $user['id'], 'departments.manage');
                $operation = $payload['operation'] ?? 'save';
                if ($operation === 'delete') {
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$id || $id < 1) {
                        throw new InvalidArgumentException('Phòng ban không hợp lệ.');
                    }
                    $this->requireDepartmentAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'departments.manage',
                        'manage',
                        (int) $id
                    );
                    $workforce->deleteDepartment($id);
                    $this->respond(['success' => true]);
                }
                if ($operation !== 'save') {
                    throw new InvalidArgumentException('Thao tác phòng ban không hợp lệ.');
                }
                if ($isChairman) {
                    if (empty($scope['company'])) {
                        $this->respond(['error' => 'Chức năng này yêu cầu phạm vi toàn công ty.'], 403);
                    }
                } else {
                    $this->requireCompanyScope($scope);
                }

                $this->respond(['id' => $workforce->saveDepartment($payload)], 201);
            }
            if ($resource === 'user-mappings') {
                if ($method === 'GET') {
                    $this->requirePermission((int) $user['id'], 'accounts.view');
                    if (!$scope['company']) {
                        $this->respond(['error' => 'Không có quyền xem liên kết tài khoản toàn công ty.'], 403);
                    }
                    $this->respond(['accounts' => $workforce->listEmployeeAccountMappings()]);
                }

                $this->requirePermission((int) $user['id'], 'accounts.manage');
                $this->requireCompanyScope($scope);
                $this->respond([
                    'error' => 'Thay đổi liên kết tài khoản phải được lập thành đề xuất và Giám đốc phê duyệt.',
                ], 403);
            }
            if ($resource === 'role-change-proposals') {
                $proposals = new RoleChangeProposalModel();
                $userId = (int) $user['id'];
                if ($method === 'GET') {
                    $isDirector = $proposals->isDirector($userId);
                    $isChairman = $proposals->isChairman($userId);
                    if ($isDirector) {
                        $this->requirePermission($userId, 'role_changes.approve');
                    } elseif ($isChairman) {
                        $this->requirePermission($userId, 'role_changes.approve_chairman');
                    } else {
                        $this->requirePermission($userId, 'role_changes.propose');
                        $proposals->requireHr($userId);
                    }
                    if ($isChairman) {
                        if (empty($scope['company'])) {
                            $this->respond(['error' => 'Chức năng này yêu cầu phạm vi toàn công ty.'], 403);
                        }
                    } else {
                        $this->requireCompanyScope($scope);
                    }
                    $this->respond([
                        'proposals' => $proposals->listForUser(
                            $userId,
                            $isDirector || $isChairman
                        ),
                    ]);
                }

                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? null;
                if (in_array($operation, ['save_draft', 'submit', 'cancel'], true)) {
                    $this->requirePermission($userId, 'role_changes.propose');
                    $proposals->requireHr($userId);
                    $this->requireCompanyScope($scope);
                    if ($operation === 'cancel') {
                        $proposalId = filter_var(
                            $payload['proposalId'] ?? null,
                            FILTER_VALIDATE_INT
                        );
                        if (!$proposalId || $proposalId < 1) {
                            throw new InvalidArgumentException('Đề xuất vai trò không hợp lệ.');
                        }
                        $proposals->cancelProposal((int) $proposalId, $userId);
                        $this->respond(['success' => true]);
                    }
                    $this->respond([
                        'proposal' => $proposals->saveProposal(
                            $payload,
                            $userId,
                            $operation === 'submit'
                        ),
                    ], $operation === 'submit' ? 201 : 200);
                }

                if (in_array($operation, ['approve', 'reject'], true)) {
                    if (!$this->hasAnyPermission($authorization, $userId, [
                        'role_changes.approve',
                        'role_changes.approve_chairman',
                    ])) {
                        $this->respond(['error' => 'Bạn không có quyền xử lý đề xuất vai trò.'], 403);
                    }
                    if ($proposals->isChairman($userId)) {
                        if (empty($scope['company'])) {
                            $this->respond(['error' => 'Chức năng này yêu cầu phạm vi toàn công ty.'], 403);
                        }
                    } else {
                        $this->requireCompanyScope($scope);
                    }
                    $proposalId = filter_var(
                        $payload['proposalId'] ?? null,
                        FILTER_VALIDATE_INT
                    );
                    $note = $payload['decisionNote'] ?? null;
                    if (
                        !$proposalId || $proposalId < 1
                        || ($note !== null && !is_string($note))
                    ) {
                        throw new InvalidArgumentException('Thông tin xử lý đề xuất vai trò không hợp lệ.');
                    }
                    $proposals->reviewProposal(
                        (int) $proposalId,
                        $userId,
                        $operation === 'approve',
                        $note
                    );
                    $this->respond(['success' => true]);
                }

                throw new InvalidArgumentException('Thao tác đề xuất vai trò không hợp lệ.');
            }
            if ($resource === 'employee-account-proposals') {
                $proposals = new AccountProposalModel();
                $userId = (int) $user['id'];
                if ($method === 'GET') {
                    $isDirector = $proposals->isDirector($userId);
                    $this->requirePermission(
                        $userId,
                        $isDirector ? 'accounts.approve' : 'accounts.propose'
                    );
                    if ($isDirector) {
                        $proposals->requireDirector($userId);
                    } else {
                        $proposals->requireHr($userId);
                    }
                    $this->requireCompanyScope($scope);
                    $this->respond([
                        'proposals' => $proposals->listForUser($userId, $isDirector),
                    ]);
                }

                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? null;
                if (in_array($operation, ['save_draft', 'submit', 'cancel'], true)) {
                    $this->requirePermission($userId, 'accounts.propose');
                    $proposals->requireHr($userId);
                    $this->requireCompanyScope($scope);
                    if ($operation === 'cancel') {
                        $proposalId = filter_var($payload['proposalId'] ?? null, FILTER_VALIDATE_INT);
                        if (!$proposalId || $proposalId < 1) {
                            throw new InvalidArgumentException('Đề xuất không hợp lệ.');
                        }
                        $proposals->cancelProposal((int) $proposalId, $userId);
                        $this->respond(['success' => true]);
                    }

                    $this->respond([
                        'proposal' => $proposals->saveProposal(
                            $payload,
                            $userId,
                            $operation === 'submit'
                        ),
                    ], $operation === 'submit' ? 201 : 200);
                }

                if (in_array($operation, ['approve', 'reject', 'activation_link'], true)) {
                    $this->requirePermission($userId, 'accounts.approve');
                    $proposals->requireDirector($userId);
                    $this->requireCompanyScope($scope);
                    if ($operation === 'activation_link') {
                        $accountId = filter_var($payload['accountId'] ?? null, FILTER_VALIDATE_INT);
                        if (!$accountId || $accountId < 1) {
                            throw new InvalidArgumentException('Tài khoản không hợp lệ.');
                        }
                        $this->respond([
                            'activationUrl' => $proposals->reissueActivationLink((int) $accountId, $userId),
                        ]);
                    }

                    $proposalId = filter_var($payload['proposalId'] ?? null, FILTER_VALIDATE_INT);
                    $note = $payload['decisionNote'] ?? null;
                    if (
                        !$proposalId || $proposalId < 1
                        || ($note !== null && !is_string($note))
                    ) {
                        throw new InvalidArgumentException('Thông tin xử lý đề xuất không hợp lệ.');
                    }
                    $activationUrl = $proposals->reviewProposal(
                        (int) $proposalId,
                        $userId,
                        $operation === 'approve',
                        $note
                    );
                    $response = ['success' => true];
                    if ($activationUrl !== null) {
                        $response['activationUrl'] = $activationUrl;
                    }
                    $this->respond($response);
                }

                throw new InvalidArgumentException('Thao tác đề xuất tài khoản không hợp lệ.');
            }
            if ($resource === 'employee-accounts') {
                $this->requirePermission((int) $user['id'], 'accounts.manage');
                $this->requireCompanyScope($scope);
                $accounts = new UserModel();
                if ($method === 'GET') {
                    $this->respond([
                        'accounts' => $accounts->listEmployeeAccounts(),
                        'employees' => $accounts->listEmployeesWithoutAccounts(),
                    ]);
                }

                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? 'save';
                if ($operation === 'delete') {
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$id || $id < 1) {
                        throw new InvalidArgumentException('Tài khoản cần xóa không hợp lệ.');
                    }
                    $accounts->deleteEmployeeAccount($id, (int) $user['id']);
                    $this->respond(['success' => true]);
                }

                throw new DomainException('Tạo hoặc sửa tài khoản phải được gửi dưới dạng đề xuất để Giám đốc phê duyệt.');
            }
            if ($resource === 'schedule-proposals') {
                $proposals = new ScheduleProposalModel();
                $userId = (int) $user['id'];
                if ($method === 'GET') {
                    $isDirector = $proposals->isDirector($userId);
                    $this->requirePermission(
                        $userId,
                        $isDirector ? 'schedule.approve' : 'schedule.propose'
                    );
                    if ($isDirector) {
                        $proposals->requireDirector($userId);
                    } else {
                        $proposals->requireHr($userId);
                    }
                    $this->requireCompanyScope($scope);
                    $this->respond([
                        'proposals' => $proposals->listForUser($userId, $isDirector),
                    ]);
                }

                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? null;
                if (in_array($operation, ['save_draft', 'submit', 'cancel'], true)) {
                    $this->requirePermission($userId, 'schedule.propose');
                    $proposals->requireHr($userId);
                    $this->requireCompanyScope($scope);
                    if ($operation === 'cancel') {
                        $proposalId = filter_var(
                            $payload['proposalId'] ?? null,
                            FILTER_VALIDATE_INT
                        );
                        if (!$proposalId || $proposalId < 1) {
                            throw new InvalidArgumentException('Đề xuất phân ca không hợp lệ.');
                        }
                        $proposals->cancelProposal((int) $proposalId, $userId);
                        $this->respond(['success' => true]);
                    }
                    $this->respond([
                        'proposal' => $proposals->saveProposal(
                            $payload,
                            $userId,
                            $operation === 'submit'
                        ),
                    ], $operation === 'submit' ? 201 : 200);
                }

                if (in_array($operation, ['approve', 'reject'], true)) {
                    $this->requirePermission($userId, 'schedule.approve');
                    $proposals->requireDirector($userId);
                    $this->requireCompanyScope($scope);
                    $proposalId = filter_var(
                        $payload['proposalId'] ?? null,
                        FILTER_VALIDATE_INT
                    );
                    $note = $payload['decisionNote'] ?? null;
                    if (
                        !$proposalId || $proposalId < 1
                        || ($note !== null && !is_string($note))
                    ) {
                        throw new InvalidArgumentException('Thông tin xử lý đề xuất không hợp lệ.');
                    }
                    $proposals->reviewProposal(
                        (int) $proposalId,
                        $userId,
                        $operation === 'approve',
                        $note
                    );
                    $this->respond(['success' => true]);
                }

                throw new InvalidArgumentException('Thao tác đề xuất phân ca không hợp lệ.');
            }
            if ($resource === 'schedule') {
                $date = $_GET['date'] ?? '';
                if ($method === 'GET') {
                    $includeInactive = ($_GET['includeInactive'] ?? '') === '1';
                    if (!is_string($date)) {
                        throw new InvalidArgumentException('Ngày không hợp lệ.');
                    }
                    $canViewScopedSchedule = $authorization->hasPermission((int) $user['id'], 'shifts.view');
                    if ($canViewScopedSchedule) {
                        if ($includeInactive) {
                            $this->requirePermission((int) $user['id'], 'shifts.manage');
                        }
                    } else {
                        if ($linkedEmployeeId === null) {
                            $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                        }
                        $this->requirePermission((int) $user['id'], 'dashboard.view');
                        if (!$this->hasAnyPermission($authorization, (int) $user['id'], [
                            'attendance.self.view', 'timesheet.self.view', 'leave.self.view',
                            'leave.submit', 'overtime.self.view', 'overtime.submit', 'profile.self.view',
                        ])) {
                            $this->respond(['error' => 'Bạn không có quyền xem lịch cá nhân.'], 403);
                        }
                    }
                    $fromDate = $_GET['from'] ?? null;
                    $toDate = $_GET['to'] ?? null;
                    if ($fromDate !== null || $toDate !== null) {
                        if (!is_string($fromDate) || !is_string($toDate)) {
                            throw new InvalidArgumentException('Khoảng ngày không hợp lệ.');
                        }
                        $departmentId = null;
                        if (isset($_GET['departmentId']) && $_GET['departmentId'] !== '') {
                            $departmentId = filter_var($_GET['departmentId'], FILTER_VALIDATE_INT);
                            if (!$departmentId || $departmentId < 1) {
                                throw new InvalidArgumentException('Phòng ban không hợp lệ.');
                            }
                            if (
                                !$canViewScopedSchedule
                                || !$authorization->allowsDepartment(
                                    (int) $user['id'],
                                    (string) $user['role'],
                                    $linkedEmployeeId,
                                    'shifts.view',
                                    'view',
                                    (int) $departmentId
                                )
                            ) {
                                $this->respond(['error' => 'Bạn không có quyền xem lịch của phòng ban này.'], 403);
                            }
                        }
                        $selectedEmployeeId = null;
                        if (isset($_GET['employeeId']) && $_GET['employeeId'] !== '') {
                            $selectedEmployeeId = filter_var($_GET['employeeId'], FILTER_VALIDATE_INT);
                            if (!$selectedEmployeeId || $selectedEmployeeId < 1) {
                                throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                            }
                            if (
                                $canViewScopedSchedule
                                && !$authorization->allowsEmployee(
                                    (int) $user['id'],
                                    (string) $user['role'],
                                    $linkedEmployeeId,
                                    'shifts.view',
                                    'view',
                                    (int) $selectedEmployeeId
                                )
                            ) {
                                $this->respond(['error' => 'Bạn không có quyền xem lịch của nhân viên này.'], 403);
                            }
                        }
                        $shiftId = null;
                        if (isset($_GET['shiftId']) && $_GET['shiftId'] !== '') {
                            $shiftId = filter_var($_GET['shiftId'], FILTER_VALIDATE_INT);
                            if (!$shiftId || $shiftId < 1) {
                                throw new InvalidArgumentException('Ca làm việc không hợp lệ.');
                            }
                        }
                        $assignments = $workforce->listAssignmentsRange(
                            $fromDate,
                            $toDate,
                            $canViewScopedSchedule ? null : $linkedEmployeeId,
                            $departmentId,
                            $selectedEmployeeId,
                            $shiftId,
                            $canViewScopedSchedule ? $scopeDepartmentIds : [],
                            $canViewScopedSchedule ? $scopeEmployeeIds : [$linkedEmployeeId]
                        );
                    } else {
                        $assignments = $workforce->listAssignments(
                            $date,
                            $canViewScopedSchedule ? null : $linkedEmployeeId,
                            !$canViewScopedSchedule,
                            $canViewScopedSchedule
                                && $authorization->hasPermission((int) $user['id'], 'shift.assign'),
                            $canViewScopedSchedule ? $scopeDepartmentIds : [],
                            $canViewScopedSchedule ? $scopeEmployeeIds : [$linkedEmployeeId]
                        );
                    }
                    $this->respond([
                        'assignments' => $assignments,
                        'shiftTypes' => $workforce->listShiftTypes($includeInactive),
                    ]);
                }
                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? 'save';
                $scheduleProposals = new ScheduleProposalModel();
                if (
                    $scheduleProposals->isHr((int) $user['id'])
                    || $scheduleProposals->isDirector((int) $user['id'])
                ) {
                    $this->respond([
                        'error' => 'Thay đổi phân ca phải được lập thành đề xuất và Giám đốc phê duyệt.',
                    ], 403);
                }
                if ($operation === 'shift-status') {
                    $this->requirePermission((int) $user['id'], 'shifts.manage');
                    $this->requireCompanyScope($scope);
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    $active = $payload['active'] ?? null;
                    if (!$id || $id < 1 || !is_bool($active)) {
                        throw new InvalidArgumentException('Thông tin trạng thái ca làm việc không hợp lệ.');
                    }
                    $workforce->setShiftTypeActive($id, $active);
                    $this->respond([
                        'success' => true,
                        'shiftTypes' => $workforce->listShiftTypes(true),
                    ]);
                }
                if ($operation === 'cancel') {
                    $this->requirePermission((int) $user['id'], 'shift.assign');
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$id || $id < 1) {
                        throw new InvalidArgumentException('Ca làm việc không hợp lệ.');
                    }
                    $assignmentEmployeeId = $authorization->assignmentEmployeeId((int) $id);
                    if ($assignmentEmployeeId === null) {
                        $this->respond(['error' => 'Không tìm thấy ca được yêu cầu.'], 404);
                    }
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'shift.assign',
                        'manage',
                        $assignmentEmployeeId
                    );
                    $workforce->cancelAssignment($id);
                    $this->respond(['success' => true]);
                }
                $this->requirePermission((int) $user['id'], 'shift.assign');
                $targetEmployeeId = filter_var($payload['employeeId'] ?? null, FILTER_VALIDATE_INT);
                if (!$targetEmployeeId || $targetEmployeeId < 1) {
                    throw new InvalidArgumentException('Nhân viên cần phân ca không hợp lệ.');
                }
                $this->requireEmployeeAccess(
                    $authorization,
                    $user,
                    $linkedEmployeeId,
                    'shift.assign',
                    'manage',
                    (int) $targetEmployeeId
                );
                $this->respond(['assignment' => $workforce->saveAssignment($payload)], 201);
            }
            if ($resource === 'schedule-planner') {
                $this->requirePermission((int) $user['id'], 'schedule.rules.manage');
                if ($method === 'GET') {
                    if (empty($scope['company'])) {
                        $this->respond(['error' => 'Quy tắc tự động phân ca chỉ được xem ở phạm vi toàn công ty.'], 403);
                    }
                } else {
                    $this->requireCompanyScope($scope);
                }
                $planner = new SchedulePlanner();
                if ($method === 'GET') {
                    $this->respond($planner->configuration());
                }

                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? '';
                if ($operation === 'save-rule') {
                    $this->respond($planner->saveRequirement($payload));
                }
                if ($operation === 'save-rule-settings') {
                    $this->respond($planner->saveRuleSettings($payload));
                }
                if ($operation === 'set-rule-status') {
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    $active = $payload['active'] ?? null;
                    if (!$id || $id < 1 || !is_bool($active)) {
                        throw new InvalidArgumentException('Thông tin trạng thái quy tắc không hợp lệ.');
                    }
                    $this->respond($planner->setRequirementStatus($id, $active));
                }
                if ($operation === 'delete-rule') {
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$id || $id < 1) {
                        throw new InvalidArgumentException('Quy tắc phân ca không hợp lệ.');
                    }
                    $this->respond($planner->deleteRequirement($id));
                }
                if ($operation === 'save-policy') {
                    $this->respond($planner->savePolicy($payload));
                }
                if ($operation === 'preview') {
                    $this->respond($planner->preview($payload));
                }
                if ($operation === 'confirm') {
                    $this->respond($planner->confirm($payload));
                }
                throw new InvalidArgumentException('Thao tác tự động phân ca không hợp lệ.');
            }
            if ($resource === 'attendance') {
                if ($linkedEmployeeId === null) {
                    $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                }
                if ($method === 'GET') {
                    $this->requirePermission((int) $user['id'], 'attendance.self.view');
                    $date = $_GET['date'] ?? '';
                    if (!is_string($date)) {
                        throw new InvalidArgumentException('Ngày không hợp lệ.');
                    }
                    $this->respond([
                        'record' => $workforce->getAttendance($linkedEmployeeId, $date),
                        'history' => $workforce->attendanceHistory($linkedEmployeeId),
                        'face' => $workforce->faceProfileStatus($linkedEmployeeId),
                    ]);
                }
                $this->requirePermission((int) $user['id'], 'attendance.self');
                $payload = $this->readPayload();
                $date = $payload['date'] ?? null;
                if (!is_string($date)) {
                    throw new InvalidArgumentException('Ngày chấm công không hợp lệ.');
                }
                $operation = $payload['operation'] ?? 'punch';
                if ($operation === 'enroll') {
                    $descriptors = $payload['descriptors'] ?? $payload['descriptor'] ?? null;
                    if (!is_array($descriptors)) {
                        throw new InvalidArgumentException('Chưa nhận diện được khuôn mặt.');
                    }
                    $workforce->enrollFace($linkedEmployeeId, $descriptors);
                    $this->respond([
                        'success' => true,
                        'face' => $workforce->faceProfileStatus($linkedEmployeeId),
                    ]);
                }
                if ($operation === 'verify') {
                    $descriptor = $payload['descriptor'] ?? null;
                    if (!is_array($descriptor)) {
                        throw new InvalidArgumentException('Chưa nhận diện được khuôn mặt.');
                    }
                    if (!$workforce->verifyFace($linkedEmployeeId, $descriptor)) {
                        throw new InvalidArgumentException('Sai khuôn mặt. Vui lòng thử lại hoặc căn chỉnh đèn.');
                    }
                    $this->respond(['success' => true]);
                }
                if ($resource === 'attendance-management') {
                    $this->requirePermission((int) $user['id'], 'attendance.manage');
                    $payload = $this->readPayload();
                    $employeeId = filter_var($payload['employeeId'] ?? null, FILTER_VALIDATE_INT);
                    $date = $payload['date'] ?? null;
                    $checkIn = $payload['checkIn'] ?? null;
                    $checkOut = $payload['checkOut'] ?? null;
                    $status = $payload['status'] ?? null;
                    if (
                        !$employeeId || $employeeId < 1
                        || !is_string($date)
                        || ($checkIn !== null && !is_string($checkIn))
                        || ($checkOut !== null && !is_string($checkOut))
                        || !is_string($status)
                    ) {
                        throw new InvalidArgumentException('Thông tin chấm công không hợp lệ.');
                    }
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'attendance.manage',
                        'manage',
                        (int) $employeeId
                    );
                    $this->respond([
                        'attendance' => $workforce->saveAttendanceManagement(
                            (int) $employeeId,
                            $date,
                            $checkIn,
                            $checkOut,
                            $status
                        ),
                    ]);
                }
                $descriptor = $payload['descriptor'] ?? null;
                if (!is_array($descriptor)) {
                    throw new InvalidArgumentException('Vui lòng xác thực khuôn mặt trước khi chấm công.');
                }
                if (!$workforce->verifyFace($linkedEmployeeId, $descriptor)) {
                    throw new InvalidArgumentException('Sai khuôn mặt. Chấm công đã bị hủy.');
                }
                $this->respond($workforce->punch($linkedEmployeeId, $date));
            }
            if ($resource === 'employee-timesheet') {
                if ($linkedEmployeeId === null) {
                    $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                }
                $this->requirePermission((int) $user['id'], 'timesheet.self.view');
                $month = filter_var($_GET['month'] ?? null, FILTER_VALIDATE_INT);
                $year = filter_var($_GET['year'] ?? null, FILTER_VALIDATE_INT);
                if (!$month || !$year) {
                    throw new InvalidArgumentException('Tháng bảng công không hợp lệ.');
                }
                $this->respond($workforce->employeeTimesheet(
                    $linkedEmployeeId,
                    $month,
                    $year,
                    $workforce->payrollStartDay()
                ));
            }
            if ($resource === 'employee-profile') {
                if ($linkedEmployeeId === null) {
                    $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                }
                if ($method === 'GET') {
                    $this->requirePermission((int) $user['id'], 'profile.self.view');
                    $this->respond(['profile' => $workforce->employeeProfile($linkedEmployeeId)]);
                }
                $this->requirePermission((int) $user['id'], 'profile.self.update');
                $payload = $this->readPayload();
                $phone = $payload['phone'] ?? null;
                $email = $payload['email'] ?? null;
                if (!is_string($phone) || !is_string($email)) {
                    throw new InvalidArgumentException('Thông tin liên hệ không hợp lệ.');
                }
                $workforce->saveEmployeeProfile($linkedEmployeeId, $phone, $email);
                $this->respond(['success' => true]);
            }
            if ($resource === 'overtime') {
                if ($method === 'GET') {
                    if (($_GET['view'] ?? '') === 'self') {
                        if ($linkedEmployeeId === null) {
                            $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                        }
                        $this->requirePermission((int) $user['id'], 'overtime.self.view');
                        $this->respond([
                            'requests' => $workforce->overtimeRequests($linkedEmployeeId),
                        ]);
                    }
                    $canViewScoped = $authorization->hasPermission((int) $user['id'], 'overtime.view');
                    if (!$canViewScoped && $linkedEmployeeId === null) {
                        $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                    }
                    if (!$canViewScoped) {
                        $this->requirePermission((int) $user['id'], 'overtime.self.view');
                    }
                    $this->respond([
                        'requests' => $workforce->overtimeRequests(
                            $canViewScoped ? null : $linkedEmployeeId,
                            $canViewScoped ? $scopeDepartmentIds : [],
                            $canViewScoped ? $scopeEmployeeIds : []
                        ),
                    ]);
                }
                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? 'submit';
                if ($operation === 'workflow') {
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    $action = $payload['action'] ?? '';
                    if (!$id || $id < 1 || !is_string($action)) {
                        throw new InvalidArgumentException('Thông tin xử lý đơn tăng ca không hợp lệ.');
                    }
                    $targetEmployeeId = $authorization->overtimeEmployeeId((int) $id);
                    if ($targetEmployeeId === null) {
                        $this->respond(['error' => 'Không tìm thấy đơn tăng ca.'], 404);
                    }
                    $stage = $workforce->overtimeWorkflowStage((int) $id);
                    if ($stage === null) {
                        $this->respond(['error' => 'Đơn tăng ca đã được xử lý.'], 409);
                    }
                    $stagePermissions = [
                        'hr_intake' => ['overtime.receive', ['receive']],
                        'department_confirmation' => ['overtime.confirm', ['confirm', 'reject']],
                        'executive_approval' => ['overtime.approve', ['approve', 'reject']],
                    ];
                    if (
                        !isset($stagePermissions[$stage])
                        || !in_array($action, $stagePermissions[$stage][1], true)
                    ) {
                        $this->respond(['error' => 'Thao tác không phù hợp với bước xử lý đơn tăng ca.'], 403);
                    }
                    $permission = $stagePermissions[$stage][0];
                    $this->requirePermission((int) $user['id'], $permission);
                    if ($linkedEmployeeId !== null && $targetEmployeeId === $linkedEmployeeId) {
                        $this->respond(['error' => 'Không thể tự xử lý đơn tăng ca của chính mình.'], 403);
                    }
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        $permission,
                        'manage',
                        $targetEmployeeId
                    );
                    $workforce->advanceOvertimeWorkflow(
                        (int) $id,
                        $action,
                        (int) $user['id'],
                        $linkedEmployeeId
                    );
                    $this->respond(['success' => true, 'workflowStage' => $workforce->overtimeWorkflowStage((int) $id)]);
                }
                if ($linkedEmployeeId === null) {
                    $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                }
                $this->requirePermission((int) $user['id'], 'overtime.submit');
                $start = $payload['start'] ?? null;
                $end = $payload['end'] ?? null;
                $reason = $payload['reason'] ?? null;
                if (!is_string($start) || !is_string($end) || !is_string($reason)) {
                    throw new InvalidArgumentException('Thông tin đơn tăng ca không hợp lệ.');
                }
                $workforce->submitOvertime(
                    $linkedEmployeeId,
                    $start,
                    $end,
                    $reason
                );
                $this->respond(['success' => true], 201);
            }
            if ($resource === 'leave') {
                if ($method === 'GET') {
                    if (($_GET['view'] ?? '') === 'self') {
                        if ($linkedEmployeeId === null) {
                            $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                        }
                        $this->requirePermission((int) $user['id'], 'leave.self.view');
                        $this->respond([
                            'requests' => $workforce->leaveRequests($linkedEmployeeId),
                            'types' => $workforce->leaveTypes(),
                        ]);
                    }
                    $canViewScoped = $authorization->hasPermission((int) $user['id'], 'leave.view');
                    if (!$canViewScoped && $linkedEmployeeId === null) {
                        $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                    }
                    if (!$canViewScoped) {
                        $this->requirePermission((int) $user['id'], 'leave.self.view');
                    }
                    $this->respond([
                        'requests' => $workforce->leaveRequests(
                            $canViewScoped ? null : $linkedEmployeeId,
                            $canViewScoped ? $scopeDepartmentIds : [],
                            $canViewScoped ? $scopeEmployeeIds : []
                        ),
                        'types' => $workforce->leaveTypes(),
                    ]);
                }
                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? 'submit';
                if ($operation === 'workflow') {
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    $action = $payload['action'] ?? '';
                    if (!$id || $id < 1 || !is_string($action)) {
                        throw new InvalidArgumentException('Thông tin xử lý đơn nghỉ phép không hợp lệ.');
                    }
                    $targetEmployeeId = $authorization->leaveEmployeeId((int) $id);
                    if ($targetEmployeeId === null) {
                        $this->respond(['error' => 'Không tìm thấy đơn nghỉ phép.'], 404);
                    }
                    $stage = $workforce->leaveWorkflowStage((int) $id);
                    if ($stage === null) {
                        $this->respond(['error' => 'Đơn nghỉ phép đã được xử lý.'], 409);
                    }
                    $stagePermissions = [
                        'hr_intake' => ['leave.receive', ['receive']],
                        'department_confirmation' => ['leave.confirm', ['confirm', 'reject']],
                        'executive_approval' => ['leave.approve', ['approve', 'reject']],
                    ];
                    if (
                        !isset($stagePermissions[$stage])
                        || !in_array($action, $stagePermissions[$stage][1], true)
                    ) {
                        $this->respond(['error' => 'Thao tác không phù hợp với bước xử lý đơn nghỉ phép.'], 403);
                    }
                    $permission = $stagePermissions[$stage][0];
                    $this->requirePermission((int) $user['id'], $permission);
                    if ($linkedEmployeeId !== null && $targetEmployeeId === $linkedEmployeeId) {
                        $this->respond(['error' => 'Không thể tự xử lý đơn nghỉ phép của chính mình.'], 403);
                    }
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        $permission,
                        'manage',
                        $targetEmployeeId
                    );
                    $workforce->advanceLeaveWorkflow(
                        (int) $id,
                        $action,
                        (int) $user['id'],
                        $linkedEmployeeId
                    );
                    $this->respond(['success' => true, 'workflowStage' => $workforce->leaveWorkflowStage((int) $id)]);
                }
                if ($operation === 'cancel') {
                    $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$id || $id < 1) {
                        throw new InvalidArgumentException('Đơn nghỉ phép không hợp lệ.');
                    }
                    if ($linkedEmployeeId === null) {
                        $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                    }
                    $this->requirePermission((int) $user['id'], 'leave.submit');
                    $workforce->cancelLeave($id, $linkedEmployeeId);
                    $this->respond(['success' => true]);
                }
                if ($linkedEmployeeId === null) {
                    $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                }
                $this->requirePermission((int) $user['id'], 'leave.submit');
                $start = $payload['start'] ?? null;
                $end = $payload['end'] ?? null;
                $reason = $payload['reason'] ?? null;
                $leaveType = $payload['leaveType'] ?? null;
                if (
                    !is_string($start)
                    || !is_string($end)
                    || !is_string($reason)
                    || !is_string($leaveType)
                ) {
                    throw new InvalidArgumentException('Thông tin đơn nghỉ phép không hợp lệ.');
                }
                $workforce->submitLeave($linkedEmployeeId, $start, $end, $reason, $leaveType);
                $this->respond(['success' => true], 201);
            }
            if ($resource === 'contracts') {
                $this->requirePermission(
                    (int) $user['id'],
                    $method === 'GET' ? 'contracts.view' : 'contracts.manage'
                );
                $module = new HrmModulesModel();
                if ($method === 'GET') {
                    $employeeId = filter_var($_GET['employeeId'] ?? 0, FILTER_VALIDATE_INT);
                    $employeeType = $_GET['employeeType'] ?? 'all';
                    if ($employeeId === false || $employeeId < 0) {
                        throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                    }
                    if (
                        !is_string($employeeType)
                        || !in_array($employeeType, ['all', 'FULLTIME', 'INTERN', 'PARTTIME'], true)
                    ) {
                        throw new InvalidArgumentException('Loại hình nhân viên không hợp lệ.');
                    }
                    if ($employeeId > 0) {
                        $this->requireEmployeeAccess(
                            $authorization,
                            $user,
                            $linkedEmployeeId,
                            'contracts.view',
                            'view',
                            $employeeId
                        );
                    }
                    $this->respond([
                        'contracts' => $module->contracts(
                            $employeeId,
                            $scopeDepartmentIds,
                            $scopeEmployeeIds,
                            $employeeType
                        ),
                    ]);
                }
                $payload = $this->readPayload();
                $employeeId = filter_var($payload['employeeId'] ?? null, FILTER_VALIDATE_INT);
                if (!$employeeId || $employeeId < 1) {
                    throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                }
                $this->requireEmployeeAccess(
                    $authorization,
                    $user,
                    $linkedEmployeeId,
                    'contracts.manage',
                    'manage',
                    $employeeId
                );
                $this->respond(['id' => $module->saveContract($payload)], 201);
            }
            if ($resource === 'salary') {
                $module = new HrmModulesModel();
                if ($method === 'GET') {
                    $canViewScopedSalary = $authorization->hasPermission(
                        (int) $user['id'],
                        'salary.view'
                    );
                    $isSelf = !$canViewScopedSalary;
                    $this->requirePermission(
                        (int) $user['id'],
                        $isSelf ? 'salary.self.view' : 'salary.view'
                    );
                    $employeeId = filter_var($_GET['employeeId'] ?? 0, FILTER_VALIDATE_INT);
                    $employeeType = $_GET['employeeType'] ?? 'all';
                    if ($employeeId === false || $employeeId < 0) {
                        throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                    }
                    if (
                        !is_string($employeeType)
                        || !in_array($employeeType, ['all', 'FULLTIME', 'INTERN', 'PARTTIME'], true)
                    ) {
                        throw new InvalidArgumentException('Loại hình nhân viên không hợp lệ.');
                    }
                    if ($isSelf) {
                        if ($employeeId > 0 && $employeeId !== $linkedEmployeeId) {
                            $this->respond(['error' => 'Bạn không có quyền xem bảng lương này.'], 403);
                        }
                        $employeeId = $linkedEmployeeId;
                    } elseif ($employeeId > 0) {
                        $this->requireEmployeeAccess(
                            $authorization,
                            $user,
                            $linkedEmployeeId,
                            'salary.view',
                            'view',
                            $employeeId
                        );
                    }
                    if ($employeeId === null) {
                        $this->respond(['error' => 'Tài khoản chưa được liên kết với hồ sơ nhân viên.'], 403);
                    }
                    $this->respond([
                        'salary' => $module->salaryPeriods(
                            $employeeId,
                            $scopeDepartmentIds,
                            $scopeEmployeeIds,
                            $isSelf,
                            $employeeType
                        ),
                    ]);
                }
                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? 'calculate';
                if ($operation === 'lock') {
                    $this->requirePermission((int) $user['id'], 'salary.lock');
                    $salaryId = filter_var($payload['salaryId'] ?? null, FILTER_VALIDATE_INT);
                    if (!$salaryId || $salaryId < 1) {
                        throw new InvalidArgumentException('Phiếu lương không hợp lệ.');
                    }
                    $targetEmployeeId = $authorization->salaryEmployeeId((int) $salaryId);
                    if ($targetEmployeeId === null) {
                        $this->respond(['error' => 'Không tìm thấy phiếu lương.'], 404);
                    }
                    if ($linkedEmployeeId !== null && $targetEmployeeId === $linkedEmployeeId) {
                        $this->respond(['error' => 'Bạn không thể duyệt hoặc khóa phiếu lương của chính mình.'], 403);
                    }
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'salary.lock',
                        'manage',
                        $targetEmployeeId
                    );
                    $module->lockSalary($salaryId, (int) $user['id'], $linkedEmployeeId);
                    $this->respond(['success' => true]);
                }
                $this->requirePermission((int) $user['id'], 'salary.manage');
                $employeeId = filter_var($payload['employeeId'] ?? 0, FILTER_VALIDATE_INT);
                if ($employeeId === false || $employeeId < 0) {
                    throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                }
                if ($employeeId > 0) {
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'salary.manage',
                        'manage',
                        $employeeId
                    );
                }
                $periodStart = $payload['periodStart'] ?? null;
                $periodEnd = $payload['periodEnd'] ?? null;
                if (!is_string($periodStart) || !is_string($periodEnd)) {
                    throw new InvalidArgumentException('Kỳ lương không hợp lệ.');
                }
                $count = $module->calculateSalary(
                    $employeeId ?: 0,
                    $periodStart,
                    $periodEnd,
                    $scopeDepartmentIds,
                    $scopeEmployeeIds
                );
                $this->respond(['success' => true, 'count' => $count]);
            }
            if ($resource === 'salary-export') {
                if ($method !== 'GET') {
                    header('Allow: GET');
                    $this->respond(['error' => 'Phương thức không được hỗ trợ.'], 405);
                }
                $this->requirePermission((int) $user['id'], 'salary.view');
                $this->requirePermission((int) $user['id'], 'salary.export');
                $employeeId = filter_var($_GET['employeeId'] ?? 0, FILTER_VALIDATE_INT);
                if ($employeeId === false || $employeeId < 0) {
                    throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                }
                if ($employeeId > 0) {
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'salary.view',
                        'export',
                        $employeeId
                    );
                }
                $rows = (new HrmModulesModel())->salaryPeriods(
                    $employeeId,
                    $scopeDepartmentIds,
                    $scopeEmployeeIds
                );
                $output = fopen('php://temp', 'w+');
                if ($output === false) {
                    throw new RuntimeException('Không thể tạo tệp xuất bảng lương.');
                }
                $csvRows = [["\xEF\xBB\xBF" . 'Mã nhân viên',
                    'Họ tên',
                    'Từ kỳ',
                    'Đến kỳ',
                    'Lương cơ bản',
                    'Tổng lương',
                    'Thực lĩnh',
                    'Trạng thái',
                ]];
                foreach ($rows as $row) {
                    $csvRows[] = [
                        $row['employee_code'],
                        $row['full_name'],
                        $row['period_start'],
                        $row['period_end'],
                        $row['base_salary'],
                        $row['gross_salary'],
                        $row['net_salary'],
                        $row['status'],
                    ];
                }
                foreach ($csvRows as $csvRow) {
                    if (fputcsv($output, $csvRow, ',', '"', '\\') === false) {
                        fclose($output);
                        throw new RuntimeException('Không thể ghi đầy đủ tệp xuất bảng lương.');
                    }
                }
                rewind($output);
                $csv = stream_get_contents($output);
                fclose($output);
                if ($csv === false) {
                    throw new RuntimeException('Không thể đọc tệp xuất bảng lương.');
                }
                http_response_code(200);
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="lumicine-salary-export.csv"');
                echo $csv;
                exit;
            }
            if ($resource === 'recruitment') {
                if ($method === 'GET') {
                    $this->requirePermission((int) $user['id'], 'recruitment.view');
                    $module = new HrmModulesModel();
                    $this->respond([
                        'recruitment' => $module->recruitmentList($scopeDepartmentIds),
                    ]);
                }
                if (
                    !$authorization->hasPermission((int) $user['id'], 'recruitment.manage')
                    && !$authorization->hasPermission((int) $user['id'], 'recruitment.propose')
                    && !$authorization->hasPermission((int) $user['id'], 'recruitment.review')
                    && !$authorization->hasPermission((int) $user['id'], 'recruitment.approve')
                ) {
                    $this->requirePermission((int) $user['id'], 'recruitment.propose');
                }
                $module = new HrmModulesModel();
                $payload = $this->readPayload();
                $operation = $payload['operation'] ?? 'propose';
                if ($method === 'POST' && $operation === 'workflow') {
                    $recruitmentId = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    $decision = $payload['decision'] ?? '';
                    if (!$recruitmentId || $recruitmentId < 1 || !is_string($decision)) {
                        throw new InvalidArgumentException('Thông tin xử lý đề xuất tuyển dụng không hợp lệ.');
                    }
                    if (!$module->recruitmentExists((int) $recruitmentId)) {
                        $this->respond(['error' => 'Không tìm thấy đề xuất tuyển dụng.'], 404);
                    }
                    $status = $module->recruitmentStatus((int) $recruitmentId);
                    $permissionByStatus = [
                        'proposed' => ['recruitment.review', ['review', 'reject']],
                        'reviewed' => ['recruitment.approve', ['approve', 'reject']],
                    ];
                    if (
                        $status === null
                        || !isset($permissionByStatus[$status])
                        || !in_array($decision, $permissionByStatus[$status][1], true)
                    ) {
                        $this->respond(['error' => 'Thao tác không phù hợp với bước tuyển dụng hiện tại.'], 409);
                    }
                    $permission = $permissionByStatus[$status][0];
                    $this->requirePermission((int) $user['id'], $permission);
                    $departmentId = $module->recruitmentDepartmentId((int) $recruitmentId);
                    if ($departmentId === null) {
                        $this->respond(['error' => 'Đề xuất phải thuộc một phòng ban.'], 403);
                    }
                    $this->requireDepartmentAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        $permission,
                        'manage',
                        $departmentId
                    );
                    $nextStatus = $module->transitionRecruitment(
                        (int) $recruitmentId,
                        $decision,
                        (int) $user['id']
                    );
                    $this->respond(['success' => true, 'status' => $nextStatus]);
                }

                if ($method === 'POST' && $operation === 'close') {
                    $this->requirePermission((int) $user['id'], 'recruitment.manage');
                    $recruitmentId = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$recruitmentId || $recruitmentId < 1 || !$module->recruitmentExists((int) $recruitmentId)) {
                        $this->respond(['error' => 'Không tìm thấy vị trí tuyển dụng.'], 404);
                    }
                    $departmentId = $module->recruitmentDepartmentId((int) $recruitmentId);
                    if ($departmentId === null) {
                        $this->requireCompanyScope($scope);
                    } else {
                        $this->requireDepartmentAccess(
                            $authorization,
                            $user,
                            $linkedEmployeeId,
                            'recruitment.manage',
                            'manage',
                            $departmentId
                        );
                    }
                    $module->closeRecruitment((int) $recruitmentId, (int) $user['id']);
                    $this->respond(['success' => true, 'status' => 'closed']);
                }

                if ($method === 'POST' && $operation === 'propose') {
                    $this->requirePermission((int) $user['id'], 'recruitment.propose');
                    if (array_key_exists('id', $payload)) {
                        throw new InvalidArgumentException('Không gửi ID khi tạo đề xuất tuyển dụng.');
                    }
                    $rawDepartmentId = $payload['departmentId'] ?? null;
                    $departmentId = filter_var($rawDepartmentId, FILTER_VALIDATE_INT);
                    if (!$departmentId || $departmentId < 1) {
                        throw new InvalidArgumentException('Đề xuất tuyển dụng phải thuộc một phòng ban.');
                    }
                    $this->requireDepartmentAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'recruitment.propose',
                        'manage',
                        $departmentId
                    );
                    $this->respond([
                        'id' => $module->proposeRecruitment($payload, (int) $user['id']),
                        'status' => 'proposed',
                    ], 201);
                }

                $this->requirePermission((int) $user['id'], 'recruitment.manage');
                if ($method === 'DELETE') {
                    $recruitmentId = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$recruitmentId || $recruitmentId < 1 || !$module->recruitmentExists((int) $recruitmentId)) {
                        $this->respond(['error' => 'Không tìm thấy vị trí tuyển dụng.'], 404);
                    }
                    $existingDepartmentId = $module->recruitmentDepartmentId((int) $recruitmentId);
                    if ($existingDepartmentId === null) {
                        $this->requireCompanyScope($scope);
                    } else {
                        $this->requireDepartmentAccess(
                            $authorization,
                            $user,
                            $linkedEmployeeId,
                            'recruitment.manage',
                            'manage',
                            $existingDepartmentId
                        );
                    }
                    $module->cancelRecruitment((int) $recruitmentId, (int) $user['id']);
                    $this->respond(['success' => true, 'status' => 'cancelled']);
                }
                if (in_array($method, ['PUT', 'PATCH'], true)) {
                    $this->respond([
                        'error' => 'Không thể sửa trực tiếp đề xuất hoặc vị trí đã qua phê duyệt; hãy gửi đề xuất mới.',
                    ], 405);
                }
                $this->respond(['error' => 'Thao tác tuyển dụng không hợp lệ.'], 405);
            }
            if ($resource === 'candidates') {
                if ($method === 'GET') {
                    $this->requirePermission((int) $user['id'], 'recruitment.manage');
                    $module = new HrmModulesModel();
                    $recruitmentId = filter_var($_GET['recruitmentId'] ?? null, FILTER_VALIDATE_INT);
                    if (!$recruitmentId || $recruitmentId < 1) {
                        throw new InvalidArgumentException('Đợt tuyển dụng không hợp lệ.');
                    }
                    if (!$module->recruitmentExists((int) $recruitmentId)) {
                        $this->respond(['error' => 'Không tìm thấy đợt tuyển dụng.'], 404);
                    }
                    $departmentId = $module->recruitmentDepartmentId((int) $recruitmentId);
                    if ($departmentId === null && !$scope['company']) {
                        $this->respond(['error' => 'Không có quyền xem đợt tuyển dụng toàn công ty.'], 403);
                    }
                    if ($departmentId !== null) {
                        $this->requireDepartmentAccess(
                            $authorization,
                            $user,
                            $linkedEmployeeId,
                            'recruitment.manage',
                            'manage',
                            $departmentId
                        );
                    }
                    $this->respond(['candidates' => $module->candidates($recruitmentId)]);
                }
                $this->requirePermission((int) $user['id'], 'recruitment.manage');
                $module = new HrmModulesModel();
                $payload = $this->readPayload();
                if ($method === 'DELETE') {
                    $candidateId = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$candidateId || $candidateId < 1) {
                        throw new InvalidArgumentException('Ứng viên không hợp lệ.');
                    }
                    $recruitmentId = $module->candidateRecruitmentId((int) $candidateId);
                    if ($recruitmentId === null) {
                        $this->respond(['error' => 'Không tìm thấy ứng viên.'], 404);
                    }
                    $departmentId = $module->recruitmentDepartmentId($recruitmentId);
                    if ($departmentId === null) {
                        $this->requireCompanyScope($scope);
                    }
                    if ($departmentId !== null) {
                        $this->requireDepartmentAccess(
                            $authorization,
                            $user,
                            $linkedEmployeeId,
                            'recruitment.manage',
                            'manage',
                            $departmentId
                        );
                    }
                    if (!$module->deleteCandidate((int) $candidateId)) {
                        $this->respond(['error' => 'Không tìm thấy ứng viên.'], 404);
                    }
                    $this->respond(['success' => true]);
                }

                $candidateId = null;
                if (in_array($method, ['PUT', 'PATCH'], true)) {
                    $candidateId = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
                    if (!$candidateId || $candidateId < 1) {
                        throw new InvalidArgumentException('Ứng viên không hợp lệ.');
                    }
                    $existingRecruitmentId = $module->candidateRecruitmentId((int) $candidateId);
                    if ($existingRecruitmentId === null) {
                        $this->respond(['error' => 'Không tìm thấy ứng viên.'], 404);
                    }
                    $existingDepartmentId = $module->recruitmentDepartmentId($existingRecruitmentId);
                    if ($existingDepartmentId === null) {
                        $this->requireCompanyScope($scope);
                    }
                    if ($existingDepartmentId !== null) {
                        $this->requireDepartmentAccess(
                            $authorization,
                            $user,
                            $linkedEmployeeId,
                            'recruitment.manage',
                            'manage',
                            $existingDepartmentId
                        );
                    }
                } elseif (array_key_exists('id', $payload)) {
                    throw new InvalidArgumentException('Không gửi ID khi tạo ứng viên.');
                }
                $recruitmentId = filter_var($payload['recruitmentId'] ?? null, FILTER_VALIDATE_INT);
                if (!$recruitmentId || $recruitmentId < 1) {
                    throw new InvalidArgumentException('Đợt tuyển dụng không hợp lệ.');
                }
                if (!$module->recruitmentExists((int) $recruitmentId)) {
                    $this->respond(['error' => 'Không tìm thấy đợt tuyển dụng.'], 404);
                }
                $departmentId = $module->recruitmentDepartmentId((int) $recruitmentId);
                if ($departmentId === null) {
                    $this->requireCompanyScope($scope);
                }
                if ($departmentId !== null) {
                    $this->requireDepartmentAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'recruitment.manage',
                        'manage',
                        $departmentId
                    );
                }
                if ($candidateId !== null) {
                    $payload['id'] = $candidateId;
                }
                $this->respond(
                    ['id' => $module->saveCandidate($payload)],
                    $method === 'POST' ? 201 : 200
                );
            }
            if ($resource === 'rewards' || $resource === 'disciplinary') {
                $permission = $resource === 'rewards' ? 'rewards' : 'disciplinary';
                $this->requirePermission(
                    (int) $user['id'],
                    $permission . ($method === 'GET' ? '.view' : '.manage')
                );
                $module = new HrmModulesModel();
                if ($method === 'GET') {
                    $employeeId = filter_var($_GET['employeeId'] ?? 0, FILTER_VALIDATE_INT);
                    if ($employeeId === false || $employeeId < 0) {
                        throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                    }
                    if ($employeeId > 0) {
                        $this->requireEmployeeAccess(
                            $authorization,
                            $user,
                            $linkedEmployeeId,
                            $permission . '.view',
                            'view',
                            $employeeId
                        );
                    }
                    $this->respond([
                        'records' => $module->rewardsAndDisciplinary(
                            $employeeId,
                            $scopeDepartmentIds,
                            $scopeEmployeeIds
                        ),
                    ]);
                }
                $payload = $this->readPayload();
                $employeeId = filter_var($payload['employeeId'] ?? null, FILTER_VALIDATE_INT);
                if (!$employeeId || $employeeId < 1) {
                    throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                }
                $this->requireEmployeeAccess(
                    $authorization,
                    $user,
                    $linkedEmployeeId,
                    $permission . '.manage',
                    'manage',
                    $employeeId
                );
                $id = $resource === 'rewards'
                    ? $module->saveReward($payload, (int) $user['id'])
                    : $module->saveDisciplinary($payload, (int) $user['id']);
                $this->respond(['id' => $id], 201);
            }
            if ($resource === 'user-permissions') {
                $this->requirePermission((int) $user['id'], 'permissions.manage');
                $this->requireCompanyScope($scope);
                if ($method === 'GET') {
                    $userId = filter_var($_GET['userId'] ?? null, FILTER_VALIDATE_INT);
                    if (!$userId || $userId < 1) {
                        throw new InvalidArgumentException('Người dùng không hợp lệ.');
                    }
                    if (!$authorization->userExists((int) $userId)) {
                        $this->respond(['error' => 'Không tìm thấy người dùng.'], 404);
                    }
                    $this->respond([
                        'permissions' => $authorization->permissionCodes((int) $userId),
                        'overrides' => $authorization->userPermissionOverrides((int) $userId),
                    ]);
                }
                $payload = $this->readPayload();
                $userId = filter_var($payload['userId'] ?? null, FILTER_VALIDATE_INT);
                $permissionCode = $payload['permissionCode'] ?? null;
                $effect = $payload['effect'] ?? null;
                if (
                    !$userId
                    || $userId < 1
                    || !is_string($permissionCode)
                    || !is_string($effect)
                ) {
                    throw new InvalidArgumentException('Thông tin phân quyền không hợp lệ.');
                }
                if (!$authorization->userExists((int) $userId)) {
                    $this->respond(['error' => 'Không tìm thấy người dùng.'], 404);
                }
                $authorization->setUserPermission((int) $userId, $permissionCode, $effect);
                $authorization->log(
                    (int) $user['id'],
                    'user_permission.' . $effect,
                    'user',
                    (string) $userId,
                    null,
                    ['permission' => $permissionCode, 'effect' => $effect]
                );
                $this->respond([
                    'success' => true,
                    'permissions' => $authorization->permissionCodes((int) $userId),
                    'overrides' => $authorization->userPermissionOverrides((int) $userId),
                ]);
            }
            if ($resource === 'management-scopes') {
                $this->requirePermission((int) $user['id'], 'scopes.manage');
                $this->requireCompanyScope($scope);
                if ($method === 'GET') {
                    $userId = filter_var($_GET['userId'] ?? null, FILTER_VALIDATE_INT);
                    if (!$userId || $userId < 1) {
                        throw new InvalidArgumentException('Người dùng không hợp lệ.');
                    }
                    if (!$authorization->userExists((int) $userId)) {
                        $this->respond(['error' => 'Không tìm thấy người dùng.'], 404);
                    }
                    $this->respond([
                        'departments' => $authorization->managedDepartmentIds($userId),
                        'employees' => $authorization->managedEmployeeIds($userId),
                        'company' => $authorization->hasCompanyScope($userId),
                    ]);
                }
                $payload = $this->readPayload();
                $userId = filter_var($payload['userId'] ?? null, FILTER_VALIDATE_INT);
                $departments = $payload['departments'] ?? [];
                $employees = $payload['employees'] ?? [];
                if (!$userId || $userId < 1 || !is_array($departments) || !is_array($employees)) {
                    throw new InvalidArgumentException('Phạm vi quản lý không hợp lệ.');
                }
                if (!$authorization->userExists((int) $userId)) {
                    $this->respond(['error' => 'Không tìm thấy người dùng.'], 404);
                }
                $authorization->setScopes($userId, $departments, $employees);
                $authorization->log(
                    (int) $user['id'],
                    'management_scopes.updated',
                    'user',
                    (string) $userId,
                    null,
                    ['departments' => $departments, 'employees' => $employees]
                );
                $this->respond(['success' => true]);
            }
            if ($resource === 'holidays') {
                $year = filter_var($_GET['year'] ?? null, FILTER_VALIDATE_INT);
                if ($method === 'GET') {
                    if (!$year || $year < 2020 || $year > 2100) {
                        throw new InvalidArgumentException('Năm không hợp lệ.');
                    }
                    $this->respond(['holidays' => $workforce->holidays($year)]);
                }
                $this->requirePermission((int) $user['id'], 'attendance.manage');
                $this->requireCompanyScope($scope);
                $payload = $this->readPayload();
                if (($payload['operation'] ?? '') === 'remove') {
                    $date = $payload['date'] ?? null;
                    if (!is_string($date)) {
                        throw new InvalidArgumentException('Ngày không hợp lệ.');
                    }
                    $workforce->removeHoliday($date);
                } else {
                    $date = $payload['date'] ?? null;
                    $name = $payload['name'] ?? null;
                    $type = $payload['type'] ?? null;
                    if (!is_string($date) || !is_string($name) || !is_string($type)) {
                        throw new InvalidArgumentException('Thông tin ngày nghỉ không hợp lệ.');
                    }
                    $workforce->addHoliday(
                        $date,
                        $name,
                        $type
                    );
                }
                $this->respond(['success' => true]);
            }
            if ($resource === 'payroll-settings') {
                $this->requirePermission((int) $user['id'], 'settings.manage');
                $this->requireCompanyScope($scope);
                if ($method === 'GET') {
                    $this->respond(['payrollStartDay' => $workforce->payrollStartDay()]);
                }

                $payload = $this->readPayload();
                $rawStartDay = $payload['payrollStartDay'] ?? null;
                if (!is_int($rawStartDay) && !(is_string($rawStartDay) && ctype_digit($rawStartDay))) {
                    throw new InvalidArgumentException('Ngày bắt đầu kỳ lương không hợp lệ.');
                }
                $startDay = filter_var($rawStartDay, FILTER_VALIDATE_INT);
                if ($startDay === false) {
                    throw new InvalidArgumentException('Ngày bắt đầu kỳ lương không hợp lệ.');
                }
                $workforce->savePayrollStartDay($startDay);
                $this->respond([
                    'success' => true,
                    'payrollStartDay' => $workforce->payrollStartDay(),
                ]);
            }
            if ($resource === 'report') {
                $this->requirePermission((int) $user['id'], 'reports.view');
                $month = filter_var($_GET['month'] ?? null, FILTER_VALIDATE_INT);
                $year = filter_var($_GET['year'] ?? null, FILTER_VALIDATE_INT);
                if (!$month || !$year) {
                    throw new InvalidArgumentException('Kỳ báo cáo không hợp lệ.');
                }
                $this->respond([
                    'employees' => $workforce->attendanceReport(
                        $month,
                        $year,
                        $scopeDepartmentIds,
                        $scopeEmployeeIds
                    ),
                    'payrollStartDay' => $workforce->payrollStartDay(),
                ]);
            }
            if ($resource === 'report-dashboard') {
                $this->requirePermission((int) $user['id'], 'reports.view');
                $from = isset($_GET['from']) && is_string($_GET['from']) ? $_GET['from'] : date('Y-m-01');
                $to = isset($_GET['to']) && is_string($_GET['to']) ? $_GET['to'] : date('Y-m-t');
                $department = null;
                if (isset($_GET['department']) && $_GET['department'] !== '') {
                    $department = filter_var($_GET['department'], FILTER_VALIDATE_INT);
                    if ($department === false || $department < 1) {
                        throw new InvalidArgumentException('Phòng ban không hợp lệ.');
                    }
                    $this->requireDepartmentAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'reports.view',
                        'view',
                        (int) $department
                    );
                }
                $reportDepartmentScope = $department !== null ? [$department] : $scopeDepartmentIds;
                $this->respond([
                    'departments' => $workforce->listDepartments($scopeDepartmentIds),
                    'report' => $workforce->dashboardReport(
                        $from,
                        $to,
                        null,
                        $reportDepartmentScope,
                        $scopeEmployeeIds
                    ),
                ]);
            }
            if ($resource === 'payroll-report') {
                $this->requirePermission((int) $user['id'], 'reports.view');
                $this->requirePermission((int) $user['id'], 'reports.payroll.view');
                $from = isset($_GET['from']) && is_string($_GET['from'])
                    ? $_GET['from']
                    : date('Y-m-01');
                $to = isset($_GET['to']) && is_string($_GET['to'])
                    ? $_GET['to']
                    : date('Y-m-t');
                $employeeId = filter_var($_GET['employeeId'] ?? 0, FILTER_VALIDATE_INT);
                if ($employeeId === false || $employeeId < 0) {
                    throw new InvalidArgumentException('Nhân viên không hợp lệ.');
                }
                if ($employeeId > 0) {
                    $this->requireEmployeeAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'reports.payroll.view',
                        'view',
                        $employeeId
                    );
                }
                $this->respond([
                    'payrollReport' => (new HrmModulesModel())->payrollReport(
                        $from,
                        $to,
                        $employeeId > 0 ? [] : $scopeDepartmentIds,
                        $employeeId > 0 ? [$employeeId] : $scopeEmployeeIds
                    ),
                ]);
            }
            if ($resource === 'report-export') {
                $this->requirePermission((int) $user['id'], 'reports.view');
                $from = isset($_GET['from']) && is_string($_GET['from']) ? $_GET['from'] : date('Y-m-01');
                $to = isset($_GET['to']) && is_string($_GET['to']) ? $_GET['to'] : date('Y-m-t');
                $department = null;
                if (isset($_GET['department']) && $_GET['department'] !== '') {
                    $department = filter_var($_GET['department'], FILTER_VALIDATE_INT);
                    if ($department === false || $department < 1) {
                        throw new InvalidArgumentException('Phòng ban không hợp lệ.');
                    }
                    $this->requireDepartmentAccess(
                        $authorization,
                        $user,
                        $linkedEmployeeId,
                        'reports.view',
                        'view',
                        (int) $department
                    );
                }
                $reportDepartmentScope = $department !== null ? [$department] : $scopeDepartmentIds;
                $result = $workforce->dashboardReport(
                    $from,
                    $to,
                    null,
                    $reportDepartmentScope,
                    $scopeEmployeeIds
                );
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="lumicine-report-' . $from . '-to-' . $to . '.csv"');
                echo "\xEF\xBB\xBF";
                $output = fopen('php://output', 'w');
                fputcsv($output, ['LumiCine - Báo cáo thống kê']);
                fputcsv($output, ['Thời gian báo cáo', $from . ' đến ' . $to]);
                fputcsv($output, []);
                fputcsv($output, ['Tổng nhân viên', 'Tổng ngày công', 'Tổng lượt đi muộn', 'Tổng ngày nghỉ phép']);
                fputcsv($output, [
                    $result['summary']['total_employees'],
                    $result['summary']['total_work_days'],
                    $result['summary']['total_late'],
                    $result['summary']['total_leave_days'],
                ]);
                fputcsv($output, []);
                fputcsv($output, ['Trạng thái tăng ca', 'Số giờ']);
                fputcsv($output, ['Đã duyệt', $result['overtime_totals']['approved_hours']]);
                fputcsv($output, ['Đang chờ duyệt', $result['overtime_totals']['pending_hours']]);
                fputcsv($output, ['Bị từ chối', $result['overtime_totals']['rejected_hours']]);
                fputcsv($output, []);
                fputcsv($output, ['Top nhân viên', 'Ngày công']);
                foreach ($result['top_employees'] as $employee) {
                    fputcsv($output, [$employee['name'], $employee['work_days']]);
                }
                fclose($output);
                exit;
            }

            $this->respond(['error' => 'Không tìm thấy chức năng.'], 404);
        } catch (DomainException $exception) {
            $this->respond(['error' => $exception->getMessage()], 403);
        } catch (InvalidArgumentException $exception) {
            $this->respond(['error' => $exception->getMessage()], 422);
        } catch (Throwable $exception) {
            error_log('LumiCine API error: ' . $exception->getMessage());
            $this->respond([
                'error' => 'Không thể xử lý yêu cầu. Kiểm tra cấu hình database và migration.',
                'detail' => $exception->getMessage(),
            ], 500);
        }
    }

    private function readPayload(): array
    {
        $rawPayload = file_get_contents('php://input');
        $payload = json_decode($rawPayload === false ? '' : $rawPayload, true);
        if (!is_array($payload)) {
            throw new InvalidArgumentException('Dữ liệu gửi lên không hợp lệ.');
        }

        return $payload;
    }

    private function validCsrfToken(): bool
    {
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $expected = $_SESSION['csrf_token'] ?? '';

        return is_string($provided)
            && is_string($expected)
            && $expected !== ''
            && hash_equals($expected, $provided);
    }

    private function invalidateCurrentSession(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_unset();
            session_destroy();

            if (ini_get('session.use_cookies') === '1') {
                $cookie = session_get_cookie_params();
                setcookie(session_name(), '', [
                    'expires' => time() - 42000,
                    'path' => $cookie['path'],
                    'domain' => $cookie['domain'],
                    'secure' => $cookie['secure'],
                    'httponly' => $cookie['httponly'],
                    'samesite' => $cookie['samesite'] ?? 'Lax',
                ]);
            }
        }
    }

    private function requirePermission(int $userId, string $permissionCode): void
    {
        if ($this->authorizationModel === null) {
            throw new LogicException('Authorization model is not initialized.');
        }

        if (!$this->authorizationModel->hasPermission($userId, $permissionCode)) {
            $this->respond(['error' => 'Bạn không có quyền thực hiện thao tác này.'], 403);
        }
    }

    private function hasAnyPermission(
        AuthorizationModel $authorization,
        int $userId,
        array $permissionCodes
    ): bool {
        foreach ($permissionCodes as $permissionCode) {
            if ($authorization->hasPermission($userId, $permissionCode)) {
                return true;
            }
        }

        return false;
    }

    private function requireCompanyScope(array $scope): void
    {
        if (empty($scope['company']) || !empty($scope['view_only'])) {
            $this->respond(['error' => 'Chức năng này yêu cầu phạm vi toàn công ty.'], 403);
        }
    }

    private function requireEmployeeAccess(
        AuthorizationModel $authorization,
        array $user,
        ?int $linkedEmployeeId,
        string $permission,
        string $action,
        int $employeeId
    ): void {
        if (!$authorization->allowsEmployee(
            (int) $user['id'],
            (string) $user['role'],
            $linkedEmployeeId,
            $permission,
            $action,
            $employeeId
        )) {
            $this->respond(['error' => 'Bạn không có quyền thực hiện thao tác với nhân viên ngoài phạm vi.'], 403);
        }
    }

    private function requireDepartmentAccess(
        AuthorizationModel $authorization,
        array $user,
        ?int $linkedEmployeeId,
        string $permission,
        string $action,
        int $departmentId
    ): void {
        if (!$authorization->allowsDepartment(
            (int) $user['id'],
            (string) $user['role'],
            $linkedEmployeeId,
            $permission,
            $action,
            $departmentId
        )) {
            $this->respond(['error' => 'Bạn không có quyền thực hiện thao tác với phòng ban ngoài phạm vi.'], 403);
        }
    }

    private function respond(array $body, int $status = 200): void
    {
        http_response_code($status);
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
