(() => {
    'use strict';

    const feedback = document.getElementById('leave-feedback');
    const employeeRows = document.getElementById('employee-leave-rows');
    const adminRows = document.getElementById('admin-leave-rows');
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
    let leaveTypes = {};
    let requests = [];
    let isLoading = false;

    const showMessage = (message, isError = false) => {
        if (!feedback) return;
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

    const leaveDateTimeValue = (form, dateName, timeName) => {
        const date = form.elements[dateName].value;
        const time = form.elements[timeName].value;
        return date && time ? `${date}T${time}` : '';
    };

    const updateLeaveDuration = () => {
        const form = document.getElementById('leave-form');
        const startValue = leaveDateTimeValue(form, 'startDate', 'startTime');
        const endValue = leaveDateTimeValue(form, 'endDate', 'endTime');
        const output = document.getElementById('leave-duration');
        if (!startValue || !endValue || Date.parse(endValue) < Date.parse(startValue)) {
            output.textContent = '—';
            return;
        }
        const dayNumber = (value) => {
            const [year, month, day] = value.slice(0, 10).split('-').map(Number);
            return Date.UTC(year, month - 1, day) / 86400000;
        };
        output.textContent = `${dayNumber(endValue) - dayNumber(startValue) + 1} ngày`;
    };

    const createStatus = (status, stage = null) => {
        const badge = document.createElement('span');
        badge.className = `overtime-status overtime-status-${status}`;
        badge.textContent = stageLabels[stage] || statusLabels[status];
        return badge;
    };

    const actionsFor = (request) => {
        if (request.workflow_stage === 'hr_intake' && permissions.includes('leave.receive')) {
            return [['receive', 'Tiếp nhận', 'overtime-button overtime-button-approve']];
        }
        if (request.workflow_stage === 'department_confirmation' && permissions.includes('leave.confirm')) {
            return [
                ['confirm', 'Xác nhận', 'overtime-button overtime-button-approve'],
                ['reject', 'Từ chối', 'overtime-button overtime-button-reject'],
            ];
        }
        if (request.workflow_stage === 'executive_approval' && permissions.includes('leave.approve')) {
            return [
                ['approve', 'Phê duyệt', 'overtime-button overtime-button-approve'],
                ['reject', 'Từ chối', 'overtime-button overtime-button-reject'],
            ];
        }
        return [];
    };

    const renderEmployeeRequests = () => {
        if (!employeeRows) return;
        employeeRows.replaceChildren();
        if (requests.length === 0) {
            const row = employeeRows.insertRow();
            makeCell(row, permissions.includes('leave.self.view')
                ? 'Bạn chưa có đơn nghỉ phép nào.'
                : 'Bạn chưa được cấp quyền xem danh sách đơn nghỉ phép.');
            row.cells[0].colSpan = 5;
            return;
        }
        requests.forEach((request) => {
            const row = employeeRows.insertRow();
            makeCell(row, `${formatDateTime(request.start)} – ${formatDateTime(request.end)}`);
            makeCell(row, leaveTypes[request.leave_type] || request.leave_type);
            makeCell(row, request.reason, 'overtime-reason');
            row.insertCell().append(createStatus(request.status, request.workflow_stage));
            const actionCell = row.insertCell();
            if (request.status !== 'pending') {
                actionCell.textContent = '—';
                return;
            }
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'overtime-button overtime-button-reject';
            button.dataset.cancelLeaveId = String(request.id);
            button.textContent = 'Hủy đơn';
            actionCell.append(button);
        });
    };

    const renderAdminRequests = () => {
        if (!adminRows) return;
        adminRows.replaceChildren();
        const pendingCount = requests.filter((request) => request.status === 'pending').length;
        document.getElementById('leave-pending-count').textContent = String(pendingCount);
        if (requests.length === 0) {
            const row = adminRows.insertRow();
            makeCell(row, 'Chưa có đơn đăng ký nghỉ phép.');
            row.cells[0].colSpan = 7;
            return;
        }
        requests.forEach((request) => {
            const row = adminRows.insertRow();
            makeCell(row, request.employee_name);
            makeCell(row, formatDateTime(request.start));
            makeCell(row, formatDateTime(request.end));
            makeCell(row, leaveTypes[request.leave_type] || request.leave_type);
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
                button.dataset.leaveAction = action;
                button.dataset.leaveId = String(request.id);
                button.textContent = label;
                actions.append(button);
            });
            actionCell.append(actions);
        });
    };

    const loadRequests = async () => {
        if (employeeRows && !permissions.includes('leave.self.view')) {
            requests = [];
            leaveTypes = {};
            renderEmployeeRequests();
            return true;
        }
        try {
            const result = await window.lumiCineApi('leave', {
                query: employeeRows ? { view: 'self' } : {},
            });
            requests = result.requests;
            leaveTypes = result.types || {};
            renderEmployeeRequests();
            renderAdminRequests();
            return true;
        } catch (error) {
            showMessage(error instanceof Error ? error.message : 'Không thể tải đơn nghỉ phép.', true);
            return false;
        }
    };

    if (employeeRows) {
        const dialog = document.getElementById('leave-dialog');
        const form = document.getElementById('leave-form');
        const openButton = document.getElementById('leave-open-form');
        if (openButton) {
            ['startDate', 'startTime', 'endDate', 'endTime'].forEach((name) => {
                form.elements[name].addEventListener('input', updateLeaveDuration);
                form.elements[name].addEventListener('change', updateLeaveDuration);
            });
            openButton.addEventListener('click', () => {
                const startDate = new Date();
                startDate.setDate(startDate.getDate() + 1);
                const toDateInput = (date) => [
                    date.getFullYear(),
                    String(date.getMonth() + 1).padStart(2, '0'),
                    String(date.getDate()).padStart(2, '0'),
                ].join('-');
                const startValue = toDateInput(startDate);
                form.elements.startDate.value = startValue;
                form.elements.startTime.value = '09:00';
                form.elements.endDate.value = startValue;
                form.elements.endTime.value = '17:00';
                updateLeaveDuration();
                dialog.showModal();
            });
            ['leave-close-form', 'leave-cancel-form'].forEach((id) => {
                document.getElementById(id).addEventListener('click', () => dialog.close());
            });
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const start = leaveDateTimeValue(form, 'startDate', 'startTime');
                const end = leaveDateTimeValue(form, 'endDate', 'endTime');
                const leaveType = form.elements.leaveType.value;
                const reason = form.elements.reason.value.trim();
                if (!reason || reason.length < 5 || !start || !end || !leaveType ||
                    Date.parse(end) < Date.parse(start)) {
                    showMessage('Vui lòng nhập lý do (ít nhất 5 ký tự) và thời gian kết thúc không trước thời gian bắt đầu.', true);
                    return;
                }
                if (Date.parse(start) < Date.now()) {
                    showMessage('Không thể đăng ký nghỉ phép trong quá khứ.', true);
                    return;
                }
                try {
                    await window.lumiCineApi('leave', {
                        method: 'POST',
                        body: { start, end, leaveType, reason },
                    });
                    form.reset();
                    dialog.close();
                    await loadRequests();
                    window.dispatchEvent(new CustomEvent('lumicine:notifications-changed'));
                    showMessage('Đã gửi đơn nghỉ phép để trưởng phòng của bạn xác nhận.');
                } catch (error) {
                    showMessage(error instanceof Error ? error.message : 'Không thể gửi đơn nghỉ phép.', true);
                }
            });
            employeeRows.addEventListener('click', async (event) => {
                const button = event.target.closest('button[data-cancel-leave-id]');
                if (!button || !window.confirm('Bạn có chắc muốn hủy đơn nghỉ phép này?')) return;
                try {
                    await window.lumiCineApi('leave', {
                        method: 'POST',
                        body: { operation: 'cancel', id: Number(button.dataset.cancelLeaveId) },
                    });
                    await loadRequests();
                    showMessage('Đã hủy đơn nghỉ phép.');
                } catch (error) {
                    showMessage(error instanceof Error ? error.message : 'Không thể hủy đơn nghỉ phép.', true);
                }
            });
        }
    }

    if (adminRows) {
        adminRows.addEventListener('click', async (event) => {
            const button = event.target.closest('button[data-leave-action][data-leave-id]');
            if (!button || isLoading) return;
            isLoading = true;
            try {
                await window.lumiCineApi('leave', {
                    method: 'POST',
                    body: {
                        operation: 'workflow',
                        id: Number(button.dataset.leaveId),
                        action: button.dataset.leaveAction,
                    },
                });
                await loadRequests();
                window.dispatchEvent(new CustomEvent('lumicine:notifications-changed'));
                showMessage('Đã cập nhật bước xử lý đơn nghỉ phép.');
            } catch (error) {
                showMessage(error instanceof Error ? error.message : 'Không thể xử lý đơn nghỉ phép.', true);
            } finally {
                isLoading = false;
            }
        });
    }

    loadRequests();
})();
