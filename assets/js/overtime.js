(() => {
    'use strict';

    const feedback = document.getElementById('overtime-feedback');
    const employeeRows = document.getElementById('employee-overtime-rows');
    const adminRows = document.getElementById('admin-overtime-rows');
    const permissions = Array.isArray(window.lumiCinePermissions)
        ? window.lumiCinePermissions
        : [];
    const statusLabels = {
        pending: 'Chờ duyệt',
        approved: 'Đã duyệt',
        rejected: 'Từ chối',
    };
    const stageLabels = {
        hr_intake: 'Chờ HR tiếp nhận',
        department_confirmation: 'Chờ trưởng phòng xác nhận',
        executive_approval: 'Chờ phê duyệt',
    };
    let requests = [];
    let isLoading = false;

    const showMessage = (message, isError = false) => {
        feedback.textContent = message;
        feedback.classList.toggle('error', isError);
    };

    const makeCell = (row, text, className = '') => {
        const cell = row.insertCell();
        if (className) cell.className = className;
        cell.textContent = text;
        return cell;
    };

    const formatDateTime = (value) => new Intl.DateTimeFormat('vi-VN', {
        dateStyle: 'short',
        timeStyle: 'short',
    }).format(new Date(value));

    const createStatus = (status, stage = null) => {
        const badge = document.createElement('span');
        badge.className = `overtime-status overtime-status-${status}`;
        badge.textContent = stageLabels[stage] || statusLabels[status];
        return badge;
    };

    const actionsFor = (request) => {
        if (request.workflow_stage === 'hr_intake' && permissions.includes('overtime.receive')) {
            return [['receive', 'Tiếp nhận', 'overtime-button overtime-button-approve']];
        }
        if (request.workflow_stage === 'department_confirmation' && permissions.includes('overtime.confirm')) {
            return [
                ['confirm', 'Xác nhận', 'overtime-button overtime-button-approve'],
                ['reject', 'Từ chối', 'overtime-button overtime-button-reject'],
            ];
        }
        if (request.workflow_stage === 'executive_approval' && permissions.includes('overtime.approve')) {
            return [
                ['approve', 'Phê duyệt', 'overtime-button overtime-button-approve'],
                ['reject', 'Từ chối', 'overtime-button overtime-button-reject'],
            ];
        }
        return [];
    };

    const overlapsAdministrativeHours = (start, end) => {
        const date = new Date(start.getFullYear(), start.getMonth(), start.getDate());
        const lastDate = new Date(end.getFullYear(), end.getMonth(), end.getDate());
        while (date <= lastDate) {
            const workStart = new Date(date.getFullYear(), date.getMonth(), date.getDate(), 8, 0, 0);
            const workEnd = new Date(date.getFullYear(), date.getMonth(), date.getDate(), 17, 0, 0);
            if (start < workEnd && end > workStart) return true;
            date.setDate(date.getDate() + 1);
        }
        return false;
    };

    const updateOvertimeDuration = () => {
        const start = Date.parse(document.getElementById('overtime-form').elements.start.value);
        const end = Date.parse(document.getElementById('overtime-form').elements.end.value);
        const output = document.getElementById('overtime-duration');
        if (!Number.isFinite(start) || !Number.isFinite(end) || end <= start) {
            output.textContent = '—';
            return;
        }
        const minutes = Math.floor((end - start) / 60000);
        output.textContent = `${Math.floor(minutes / 60)} giờ${minutes % 60 ? ` ${minutes % 60} phút` : ''}`;
    };

    const renderEmployeeRequests = () => {
        if (!employeeRows) return;
        employeeRows.replaceChildren();
        if (requests.length === 0) {
            const row = employeeRows.insertRow();
            makeCell(row, permissions.includes('overtime.self.view')
                ? 'Bạn chưa có đơn đăng ký tăng ca nào.'
                : 'Bạn chưa được cấp quyền xem danh sách đơn tăng ca.');
            row.cells[0].colSpan = 3;
            return;
        }

        requests.slice().reverse().forEach((request) => {
            const row = employeeRows.insertRow();
            makeCell(row, `${formatDateTime(request.start)} – ${formatDateTime(request.end)}`);
            makeCell(row, request.reason, 'overtime-reason');
            row.insertCell().append(createStatus(request.status, request.workflow_stage));
        });
    };

    const renderAdminRequests = () => {
        if (!adminRows) return;
        adminRows.replaceChildren();
        const pendingCount = requests.filter((request) => request.status === 'pending').length;
        document.getElementById('overtime-pending-count').textContent = String(pendingCount);
        if (requests.length === 0) {
            const row = adminRows.insertRow();
            makeCell(row, 'Chưa có đơn đăng ký tăng ca.');
            row.cells[0].colSpan = 6;
            return;
        }

        requests.slice().reverse().forEach((request) => {
            const row = adminRows.insertRow();
            makeCell(row, request.employee_name);
            makeCell(row, formatDateTime(request.start));
            makeCell(row, formatDateTime(request.end));
            makeCell(row, request.reason, 'overtime-reason');
            row.insertCell().append(createStatus(request.status, request.workflow_stage));
            const actionCell = row.insertCell();
            const availableActions = request.status === 'pending' ? actionsFor(request) : [];
            if (availableActions.length === 0) {
                actionCell.textContent = '—';
                return;
            }
            const actions = document.createElement('div');
            actions.className = 'overtime-actions';
            availableActions.forEach(([action, label, className]) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = className;
                button.dataset.workflowAction = action;
                button.dataset.requestId = String(request.id);
                button.textContent = label;
                actions.append(button);
            });
            actionCell.append(actions);
        });
    };

    const render = () => {
        renderEmployeeRequests();
        renderAdminRequests();
    };

    const loadRequests = async () => {
        if (employeeRows && !permissions.includes('overtime.self.view')) {
            requests = [];
            renderEmployeeRequests();
            return true;
        }
        try {
            const result = await window.lumiCineApi('overtime', {
                query: employeeRows ? { view: 'self' } : {},
            });
            requests = result.requests;
            render();
            return true;
        } catch (error) {
            showMessage(error instanceof Error ? error.message : 'Không thể tải đơn tăng ca.', true);
            return false;
        }
    };

    if (employeeRows) {
        const dialog = document.getElementById('overtime-dialog');
        const form = document.getElementById('overtime-form');
        const employeeName = document.getElementById('overtime-employee-name');
        const submitButton = document.getElementById('overtime-open-form');
        if (submitButton) {
            form.elements.start.addEventListener('input', updateOvertimeDuration);
            form.elements.end.addEventListener('input', updateOvertimeDuration);
            submitButton.addEventListener('click', () => {
                const start = new Date();
                start.setHours(start.getHours() + 1, 0, 0, 0);
                const end = new Date(start.getTime() + 60 * 60 * 1000);
                const toLocalInput = (date) => [
                    date.getFullYear(),
                    String(date.getMonth() + 1).padStart(2, '0'),
                    String(date.getDate()).padStart(2, '0'),
                ].join('-') + `T${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
                form.elements.start.value = toLocalInput(start);
                form.elements.end.value = toLocalInput(end);
                updateOvertimeDuration();
                dialog.showModal();
            });
            ['overtime-close-form', 'overtime-cancel-form'].forEach((id) => {
                document.getElementById(id).addEventListener('click', () => dialog.close());
            });
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const start = form.elements.start.value;
                const end = form.elements.end.value;
                const reason = form.elements.reason.value.trim();
                const note = form.elements.note.value.trim();
                if (!reason || reason.length < 5 || !start || !end ||
                    Date.parse(end) <= Date.parse(start)) {
                    showMessage('Vui lòng nhập lý do (ít nhất 5 ký tự) và thời gian kết thúc sau thời gian bắt đầu.', true);
                    return;
                }
                const overtimeStart = new Date(start);
                const overtimeEnd = new Date(end);
                if (overlapsAdministrativeHours(overtimeStart, overtimeEnd)) {
                    showMessage('Chỉ được đăng ký tăng ca ngoài giờ hành chính 08:00 - 17:00.', true);
                    return;
                }

                isLoading = true;
                try {
                    await window.lumiCineApi('overtime', {
                        method: 'POST',
                        body: { start, end, reason: note ? `${reason}\nGhi chú: ${note}` : reason },
                    });
                    form.reset();
                    dialog.close();
                    if (await loadRequests()) {
                        window.dispatchEvent(new CustomEvent('lumicine:notifications-changed'));
                        showMessage('Đã gửi đơn đăng ký tăng ca để quản trị viên xem xét.');
                    } else {
                        showMessage('Đơn đã được gửi, nhưng không thể tải lại danh sách từ database.', true);
                    }
                } catch (error) {
                    showMessage(error instanceof Error ? error.message : 'Không thể gửi đơn tăng ca.', true);
                } finally {
                    isLoading = false;
                }
            });
        } else if (employeeName) {
            employeeName.textContent = 'Chưa liên kết hồ sơ nhân viên';
        }
    }

    if (adminRows) {
        adminRows.addEventListener('click', async (event) => {
            const button = event.target.closest('button[data-workflow-action][data-request-id]');
            if (!button || isLoading) return;
            isLoading = true;
            try {
                await window.lumiCineApi('overtime', {
                    method: 'POST',
                    body: {
                        operation: 'workflow',
                        id: button.dataset.requestId,
                        action: button.dataset.workflowAction,
                    },
                });
                if (await loadRequests()) {
                    window.dispatchEvent(new CustomEvent('lumicine:notifications-changed'));
                    showMessage('Đã cập nhật bước xử lý đơn tăng ca.');
                } else {
                    showMessage('Đơn đã được xử lý, nhưng không thể tải lại danh sách từ database.', true);
                }
            } catch (error) {
                showMessage(error instanceof Error ? error.message : 'Không thể xử lý đơn tăng ca.', true);
            } finally {
                isLoading = false;
            }
        });
    }

    loadRequests();
})();
