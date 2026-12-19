(() => {
    'use strict';

    const employeeTable = document.getElementById('workforce-employee-table');
    const departmentTable = document.getElementById('workforce-department-table');
    const employeeDialog = document.getElementById('employee-dialog');
    const employeeProfileDialog = document.getElementById('employee-profile-dialog');
    const departmentDialog = document.getElementById('department-dialog');
    const employeeForm = document.getElementById('employee-form');
    const departmentForm = document.getElementById('department-form');
    const employeeFeedback = document.getElementById('employee-management-feedback');
    const departmentFeedback = document.getElementById('department-management-feedback');
    const employeeDialogFeedback = document.getElementById('employee-dialog-feedback');
    const employeeProfileFeedback = document.getElementById('employee-profile-feedback');
    const employeeProfileDetails = document.getElementById('employee-profile-details');
    const employeeProfileAttendanceCalendar = document.getElementById('employee-profile-attendance-calendar');
    const employeeProfileAttendanceFeedback = document.getElementById('employee-profile-attendance-feedback');
    const employeeSensitiveProfileForm = document.getElementById('employee-profile-sensitive-form');
    const employeeSensitiveProfileFeedback = document.getElementById('employee-profile-sensitive-feedback');
    const employeeSensitiveProfileSave = document.getElementById('save-employee-sensitive-profile');
    const departmentDialogFeedback = document.getElementById('department-dialog-feedback');
    const departmentSelect = document.getElementById('employee-department');
    const managerSelect = document.getElementById('employee-manager');
    const employeeTypeSelect = document.getElementById('employee-type');
    const hasPermission = (code) => Array.isArray(window.lumiCinePermissions)
        && window.lumiCinePermissions.includes(code);
    let employeePage = 1;
    let employeeSearchTimer = null;
    const employeePerPage = 20;

    const setFeedback = (element, message, state = '') => {
        element.textContent = message;
        element.dataset.state = state;
    };

    const appendCell = (row, value) => {
        const cell = document.createElement('td');
        cell.textContent = value;
        row.append(cell);
        return cell;
    };

    const profileField = (id) => document.getElementById(`employee-profile-${id}`);
    const profileValue = (value) => typeof value === 'string' && value.trim() !== ''
        ? value
        : 'Chưa cập nhật';
    const formatProfileDate = (value) => {
        if (typeof value !== 'string' || value.trim() === '') return 'Chưa cập nhật';
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
        return match ? `${match[3]}/${match[2]}/${match[1]}` : value;
    };
    const renderAttendanceCalendar = (attendance, employeeId, holidayEntries = []) => {
        const periodStart = /^(\d{4})-(\d{2})-(\d{2})$/.exec(attendance?.period?.start || '');
        const periodEnd = /^(\d{4})-(\d{2})-(\d{2})$/.exec(attendance?.period?.end || '');
        if (!periodStart || !periodEnd) {
            throw new Error('Kỳ chấm công không hợp lệ.');
        }

        const startDate = new Date(Date.UTC(Number(periodStart[1]), Number(periodStart[2]) - 1, Number(periodStart[3])));
        const endDate = new Date(Date.UTC(Number(periodEnd[1]), Number(periodEnd[2]) - 1, Number(periodEnd[3])));
        const recordsByDate = new Map((attendance.records || []).map((record) => [record.date, record]));
        const statusLabels = {
            complete: 'Đúng giờ',
            'on-time': 'Đúng giờ',
            late: 'Đi muộn',
            early: 'Về sớm',
            leave: 'Nghỉ phép',
            'partial-leave': 'Nghỉ phép một phần',
            absent: 'Nghỉ không phép',
            incomplete: 'Chưa check-out',
            working: 'Chưa check-out',
            not_started: 'Chưa ghi nhận',
            'holiday-off': 'Nghỉ lễ',
            'holiday-worked': 'Đi làm ngày lễ',
            'makeup-workday': 'Ngày làm bù',
            unrecorded: 'Chưa ghi nhận',
            weekend: 'Cuối tuần',
        };
        const statusClasses = {
            complete: 'on-time',
            'on-time': 'on-time',
            late: 'late',
            early: 'early',
            leave: 'leave',
            'partial-leave': 'partial-leave',
            absent: 'absent',
            incomplete: 'incomplete',
            working: 'incomplete',
            not_started: 'unrecorded',
            'holiday-off': 'holiday-off',
            'holiday-worked': 'holiday-worked',
            'makeup-workday': 'makeup-workday',
            unrecorded: 'unrecorded',
        };
        const holidayEntriesByDate = new Map(holidayEntries.map((holiday) => [holiday.date, holiday]));
        const calendarDays = [];
        const leadingEmptyDays = (startDate.getUTCDay() + 6) % 7;
        for (let index = 0; index < leadingEmptyDays; index += 1) {
            calendarDays.push(null);
        }

        for (const date = new Date(startDate); date <= endDate; date.setUTCDate(date.getUTCDate() + 1)) {
            const dateKey = date.toISOString().slice(0, 10);
            const record = recordsByDate.get(dateKey);
            const calendarEntry = holidayEntriesByDate.get(dateKey);
            const fallbackState = date.getUTCDay() === 0 || date.getUTCDay() === 6
                ? 'weekend'
                : 'unrecorded';
            let state = statusClasses[record?.status] || fallbackState;
            let stateLabel = statusLabels[record?.status] || statusLabels[state] || 'Chưa ghi nhận';
            const isMakeupWorkday = calendarEntry?.type === 'workday';
            const holidayName = calendarEntry?.type === 'holiday' ? calendarEntry.name : '';
            if (isMakeupWorkday) {
                if (!record || record.status === 'not_started') {
                    state = 'makeup-workday';
                    stateLabel = `Ngày làm bù${calendarEntry.name ? ` · ${calendarEntry.name}` : ''}`;
                } else {
                    stateLabel = `Làm bù · ${stateLabel}`;
                }
            } else if (holidayName) {
                if (record && ['absent', 'leave', 'partial-leave', 'incomplete'].includes(record.status)) {
                    stateLabel = statusLabels[record.status];
                } else if (record?.check_in) {
                    state = 'holiday-worked';
                    stateLabel = `Đi làm · ${holidayName}`;
                } else {
                    state = 'holiday-off';
                    stateLabel = `Nghỉ lễ · ${holidayName}`;
                }
            }
            calendarDays.push({
                dateLabel: `${String(date.getUTCDate()).padStart(2, '0')}/${String(date.getUTCMonth() + 1).padStart(2, '0')}`,
                fullDate: formatProfileDate(dateKey),
                state,
                stateLabel,
                checkIn: record?.check_in || '',
                checkOut: record?.check_out || '',
                lateMinutes: Number(record?.late_minutes || 0),
                earlyMinutes: Number(record?.early_minutes || 0),
                holidayName,
                makeupWorkday: isMakeupWorkday,
            });
        }
        while (calendarDays.length % 7 !== 0) {
            calendarDays.push(null);
        }

        document.getElementById('employee-profile-attendance-period').textContent =
            `Kỳ công ${formatProfileDate(attendance.period.start)} – ${formatProfileDate(attendance.period.end)}`;
        employeeProfileAttendanceCalendar.dataset.employeeId = String(employeeId);
        employeeProfileAttendanceCalendar.dataset.periodStart = attendance.period.start;
        employeeProfileAttendanceCalendar.replaceChildren(
            window.lumiCineAttendanceCalendar.create({
                days: calendarDays,
                ariaLabel: `Lịch chấm công ${formatProfileDate(attendance.period.start)} – ${formatProfileDate(attendance.period.end)}`,
            })
        );

        const summary = attendance.summary || {};
        profileField('attendance-metrics').innerHTML =
            `<article><span>Ngày công</span><strong>${Number(summary.worked || 0)}</strong></article>` +
            `<article><span>Đi muộn</span><strong>${Number(summary.late || 0)}</strong></article>` +
            `<article><span>Về sớm</span><strong>${Number(summary.early || 0)}</strong></article>` +
            `<article><span>Nghỉ phép</span><strong>${Number(summary.leave || 0)}</strong></article>` +
            `<article><span>Vắng mặt</span><strong>${Number(summary.absent || 0)}</strong></article>`;
    };
    const loadProfileAttendanceCalendar = async (attendance, employeeId) => {
        try {
            renderAttendanceCalendar(attendance, employeeId);
        } catch (error) {
            setFeedback(employeeProfileAttendanceFeedback, error.message, 'error');
            return;
        }
        setFeedback(employeeProfileAttendanceFeedback, 'Đang tải ngày nghỉ...');

        let holidayData;
        try {
            holidayData = await window.lumiCineAttendanceCalendar.loadHolidays(
                attendance.period.start,
                attendance.period.end,
            );
        } catch (error) {
            setFeedback(employeeProfileAttendanceFeedback, error.message, 'error');
            return;
        }

        renderAttendanceCalendar(attendance, employeeId, holidayData.entries);
        setFeedback(
            employeeProfileAttendanceFeedback,
            holidayData.warnings.join(' '),
            holidayData.warnings.length > 0 ? 'warning' : '',
        );
    };
    const formatProfileDateTime = (value) => {
        if (typeof value !== 'string' || value === '') return '—';
        const match = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})/.exec(value);
        return match ? `${match[1].split('-').reverse().join('/')} ${match[2]}` : value;
    };
    const escapeProfileHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    const statusLabel = (status) => ({
        pending: 'Chờ duyệt',
        approved: 'Đã duyệt',
        rejected: 'Từ chối',
        active: 'Đang hiệu lực',
        expired: 'Hết hạn',
        terminated: 'Đã chấm dứt',
    }[status] || status || 'Chưa xác định');
    const activateProfileTab = (tabName) => {
        document.querySelectorAll('[data-profile-tab]').forEach((button) => {
            button.classList.toggle('active', button.dataset.profileTab === tabName);
        });
        document.querySelectorAll('[data-profile-panel]').forEach((panel) => {
            const active = panel.dataset.profilePanel === tabName;
            panel.hidden = !active;
            panel.classList.toggle('active', active);
        });
    };
    document.querySelectorAll('[data-profile-tab]').forEach((button) => {
        button.addEventListener('click', () => activateProfileTab(button.dataset.profileTab));
    });
    document.querySelectorAll('[data-attendance-period-shift]').forEach((button) => {
        button.addEventListener('click', async () => {
            const start = /^(\d{4})-(\d{2})-(\d{2})$/.exec(
                employeeProfileAttendanceCalendar.dataset.periodStart || ''
            );
            const employeeId = Number(employeeProfileAttendanceCalendar.dataset.employeeId);
            if (!start || !Number.isInteger(employeeId) || employeeId < 1) return;

            const monthShift = Number(button.dataset.attendancePeriodShift);
            const target = new Date(Date.UTC(Number(start[1]), Number(start[2]) - 1 + monthShift, 1));
            const controls = document.querySelectorAll('[data-attendance-period-shift]');
            controls.forEach((control) => { control.disabled = true; });
            setFeedback(employeeProfileAttendanceFeedback, 'Đang tải lịch chấm công...');

            try {
                const result = await window.lumiCineApi('employees', {
                    query: {
                        profileId: employeeId,
                        month: target.getUTCMonth() + 1,
                        year: target.getUTCFullYear(),
                    },
                });
                const attendance = result.profile && result.profile.attendance;
                if (!attendance) {
                    throw new Error('Không thể tải lịch chấm công.');
                }
                await loadProfileAttendanceCalendar(attendance, employeeId);
            } catch (error) {
                setFeedback(employeeProfileAttendanceFeedback, error.message, 'error');
            } finally {
                controls.forEach((control) => { control.disabled = false; });
            }
        });
    });

    const openEmployeeProfile = async (row) => {
        const requestCode = row.dataset.code;
        document.getElementById('employee-profile-title').textContent = `Hồ sơ nhân viên ${requestCode}`;
        employeeProfileDetails.hidden = true;
        setFeedback(employeeProfileFeedback, 'Đang tải hồ sơ nhân viên...');
        employeeProfileDialog.showModal();

        try {
            const result = await window.lumiCineApi('employees', {
                query: { profileId: Number(row.dataset.id) },
            });
            const details = result.profile;
            if (!details || typeof details !== 'object' || !details.profile) {
                throw new Error('Không thể tải hồ sơ nhân viên.');
            }
            const profile = details.profile;
            const permissions = details.permissions || {};
            const isActive = row.dataset.active === '1';
            profileField('title').textContent = `Hồ sơ nhân viên ${profileValue(profile.name)}`;
            profileField('code').textContent = `Mã NV: ${profileValue(profile.employee_code)}`;
            profileField('name').textContent = profileValue(profile.name);
            profileField('personal-name').textContent = profileValue(profile.name);
            profileField('birth-date').textContent = permissions.sensitive === true
                ? formatProfileDate(profile.birth_date)
                : 'Không có quyền xem';
            profileField('department').textContent = profileValue(profile.department);
            profileField('manager').textContent = profileValue(profile.manager_name);
            profileField('position').textContent = profileValue(profile.position);
            profileField('type').textContent = profile.employee_type === 'INTERN'
                ? 'Intern'
                : profile.employee_type === 'PARTTIME' ? 'Part-time' : 'Full-time';
            profileField('hire-date').textContent = formatProfileDate(profile.hire_date);
            profileField('status').textContent = isActive ? 'Đang làm việc' : 'Ngừng hoạt động';
            profileField('status').className = `status-badge ${isActive ? 'status-complete' : 'status-incomplete'}`;
            profileField('subtitle').textContent = `${profileValue(profile.department)} · ${profileValue(profile.position)} · ${isActive ? 'Đang làm việc' : 'Ngừng hoạt động'}`;
            const sensitiveValue = permissions.sensitive === true
                ? profileValue
                : () => 'Không có quyền xem';
            profileField('phone').textContent = sensitiveValue(profile.phone);
            profileField('email').textContent = sensitiveValue(profile.email);
            profileField('work-email').textContent = sensitiveValue(profile.work_email);
            profileField('gender').textContent = sensitiveValue(profile.gender);
            profileField('permanent-address').textContent = sensitiveValue(profile.permanent_address);
            profileField('current-address').textContent = sensitiveValue(profile.current_address);
            profileField('national-id').textContent = sensitiveValue(profile.national_id_number);
            profileField('national-id-issue-date').textContent = permissions.sensitive === true
                ? formatProfileDate(profile.national_id_issue_date)
                : 'Không có quyền xem';
            profileField('national-id-issue-place').textContent = sensitiveValue(profile.national_id_issue_place);
            profileField('emergency-phone').textContent = sensitiveValue(profile.emergency_phone);
            const canManageSensitive = permissions.sensitiveManage === true;
            const hasLinkedAccount = Number(profile.account_linked) === 1;
            employeeSensitiveProfileForm.hidden = !canManageSensitive || !hasLinkedAccount;
            document.getElementById('employee-profile-sensitive-unlinked').hidden =
                !canManageSensitive || hasLinkedAccount;
            setFeedback(employeeSensitiveProfileFeedback, '');
            if (canManageSensitive && hasLinkedAccount) {
                employeeSensitiveProfileForm.elements.workEmail.value = profile.work_email || '';
                employeeSensitiveProfileForm.elements.gender.value = profile.gender || '';
                employeeSensitiveProfileForm.elements.permanentAddress.value = profile.permanent_address || '';
                employeeSensitiveProfileForm.elements.currentAddress.value = profile.current_address || '';
                employeeSensitiveProfileForm.elements.nationalIdNumber.value = profile.national_id_number || '';
                employeeSensitiveProfileForm.elements.nationalIdIssueDate.value = profile.national_id_issue_date || '';
                employeeSensitiveProfileForm.elements.nationalIdIssuePlace.value = profile.national_id_issue_place || '';
                employeeSensitiveProfileForm.elements.emergencyPhone.value = profile.emergency_phone || '';
                employeeSensitiveProfileForm.dataset.employeeId = String(profile.id);
            }
            const avatar = profileField('avatar');
            if (profile.avatar_path) {
                avatar.style.backgroundImage = `url("${profile.avatar_path.replace(/"/g, '%22')}")`;
                avatar.style.backgroundSize = 'cover';
                avatar.textContent = '';
            } else {
                avatar.style.backgroundImage = '';
                avatar.textContent = String(profile.name || 'NV').trim().charAt(0).toUpperCase();
            }

            document.querySelectorAll('[data-profile-module]').forEach((button) => {
                button.hidden = permissions[button.dataset.profileModule] !== true;
            });
            if (document.querySelector('[data-profile-tab].active')?.hidden) activateProfileTab('overview');

            if (details.attendance) {
                loadProfileAttendanceCalendar(details.attendance, profile.id);
            }

            if (details.leave) {
                const leave = details.leave;
                profileField('leave-metrics').innerHTML =
                    `<article><span>Phép được cấp</span><strong>${leave.allocated == null ? 'Chưa cấu hình' : leave.allocated}</strong></article>` +
                    `<article><span>Đã sử dụng</span><strong>${Number(leave.used || 0)} ngày</strong></article>` +
                    `<article><span>Còn lại</span><strong>${leave.remaining == null ? 'Chưa xác định' : leave.remaining}</strong></article>`;
                const leaveRows = document.getElementById('employee-profile-leave-rows');
                leaveRows.innerHTML = leave.history.length
                    ? leave.history.map((request) => `<tr><td>${escapeProfileHtml(formatProfileDateTime(request.start))} - ${escapeProfileHtml(formatProfileDateTime(request.end))}</td><td>${escapeProfileHtml(request.leave_type || '—')}</td><td>${escapeProfileHtml(request.reason || '—')}</td><td>${escapeProfileHtml(request.reviewer_name || '—')}</td><td>${escapeProfileHtml(statusLabel(request.status))}</td></tr>`).join('')
                    : '<tr><td colspan="5">Chưa có đơn nghỉ phép.</td></tr>';
            }

            if (details.overtime) {
                const overtime = details.overtime;
                const hours = Math.floor(Number(overtime.approved_minutes || 0) / 60);
                const minutes = Number(overtime.approved_minutes || 0) % 60;
                profileField('overtime-metrics').innerHTML = `<article><span>Tổng tăng ca đã duyệt</span><strong>${hours} giờ${minutes ? ` ${minutes} phút` : ''}</strong></article>`;
                const overtimeRows = document.getElementById('employee-profile-overtime-rows');
                overtimeRows.innerHTML = overtime.history.length
                    ? overtime.history.map((request) => `<tr><td>${escapeProfileHtml(formatProfileDateTime(request.start))} - ${escapeProfileHtml(formatProfileDateTime(request.end))}</td><td>${escapeProfileHtml(request.reason || '—')}</td><td>${escapeProfileHtml(request.reviewer_name || '—')}</td><td>${escapeProfileHtml(statusLabel(request.status))}</td></tr>`).join('')
                    : '<tr><td colspan="4">Chưa có đơn tăng ca.</td></tr>';
            }

            const contractRows = document.getElementById('employee-profile-contract-rows');
            contractRows.innerHTML = details.contracts && details.contracts.length
                ? details.contracts.map((contract) => `<tr><td>${escapeProfileHtml(contract.contract_number ? `${contract.contract_number} · ` : '')}${escapeProfileHtml(contract.contract_type || '—')}</td><td>${escapeProfileHtml(formatProfileDate(contract.start_date))}</td><td>${escapeProfileHtml(formatProfileDate(contract.end_date))}</td><td>${escapeProfileHtml(statusLabel(contract.status))}</td></tr>`).join('')
                : '<tr><td colspan="4">Chưa có hợp đồng hoặc tài liệu hợp đồng.</td></tr>';
            const editButton = document.getElementById('employee-profile-edit');
            editButton.hidden = permissions.manage !== true;
            editButton.onclick = () => {
                employeeProfileDialog.close();
                openEmployeeDialog(row);
            };
            activateProfileTab('overview');
            employeeProfileDetails.hidden = false;
            setFeedback(employeeProfileFeedback, '');
        } catch (error) {
            setFeedback(employeeProfileFeedback, error.message, 'error');
        }
    };

    const renderEmployees = (employees) => {
        const body = employeeTable.querySelector('tbody');
        body.replaceChildren();
        if (employees.length === 0) {
            const row = document.createElement('tr');
            appendCell(row, 'Chưa có hồ sơ nhân viên.').colSpan = 9;
            body.append(row);
            return;
        }

        employees.forEach((employee) => {
            const active = Number(employee.active) === 1;
            const row = document.createElement('tr');
            row.dataset.employeeRow = '';
            row.dataset.id = String(employee.id);
            row.dataset.code = employee.code;
            row.dataset.name = employee.name;
            row.dataset.position = employee.position;
            row.dataset.employeeType = employee.employee_type;
            row.dataset.departmentId = employee.department_id === null ? '' : String(employee.department_id);
            row.dataset.managerEmployeeId = employee.manager_employee_id
                ? String(employee.manager_employee_id)
                : '';
            row.dataset.email = employee.email || '';
            row.dataset.phone = employee.phone || '';
            row.dataset.hireDate = employee.hire_date || '';
            row.dataset.avatar = employee.avatar_path || '';
            row.dataset.terminationDate = employee.termination_date || '';
            row.dataset.active = active ? '1' : '0';
            const codeCell = document.createElement('td');
            const profileButton = document.createElement('button');
            profileButton.className = 'employee-id-link';
            profileButton.type = 'button';
            profileButton.dataset.viewEmployeeProfile = '';
            profileButton.setAttribute('aria-label', `Xem hồ sơ nhân viên ${employee.code} — ${employee.name}`);
            profileButton.textContent = employee.code;
            codeCell.append(profileButton);
            row.append(codeCell);
            const nameCell = document.createElement('td');
            nameCell.className = 'employee-name-cell';
            if (employee.avatar_path) {
                const avatar = document.createElement('img');
                avatar.className = 'employee-avatar-image';
                avatar.src = employee.avatar_path;
                avatar.alt = '';
                nameCell.append(avatar);
            } else {
                const avatar = document.createElement('span');
                avatar.className = 'avatar employee-avatar';
                avatar.textContent = String(employee.name).trim().slice(0, 1).toUpperCase();
                nameCell.append(avatar);
            }
            const name = document.createElement('strong');
            name.textContent = employee.name;
            nameCell.append(name);
            row.append(nameCell);
            appendCell(row, employee.email || '—');
            appendCell(row, employee.phone || '—');
            appendCell(row, employee.department || 'Chưa phân công');
            appendCell(row, employee.position || '—');
            appendCell(row, employee.hire_date || '—');

            const statusCell = document.createElement('td');
            const status = document.createElement('span');
            status.className = `status-badge ${active ? 'status-complete' : 'status-incomplete'}`;
            status.textContent = active ? 'Đang làm việc' : 'Ngừng hoạt động';
            statusCell.append(status);
            row.append(statusCell);

            const actions = document.createElement('td');
            actions.className = 'workforce-row-actions';
            if (hasPermission('employees.manage')) {
                const editButton = document.createElement('button');
                editButton.className = 'button button-outline';
                editButton.type = 'button';
                editButton.dataset.editEmployee = '';
                editButton.textContent = 'Sửa';
                const statusButton = document.createElement('button');
                statusButton.className = 'button button-light';
                statusButton.type = 'button';
                statusButton.dataset.toggleEmployee = '';
                statusButton.textContent = active ? 'Ngừng hoạt động' : 'Kích hoạt lại';
                actions.append(editButton, statusButton);
            }
            row.append(actions);
            body.append(row);
        });
    };

    const renderDepartments = (departments) => {
        const body = departmentTable.querySelector('tbody');
        body.replaceChildren();
        if (departments.length === 0) {
            const row = document.createElement('tr');
            appendCell(row, 'Chưa có phòng ban.').colSpan = 3;
            body.append(row);
            return;
        }

        departments.forEach((department) => {
            const row = document.createElement('tr');
            row.dataset.departmentRow = '';
            row.dataset.id = String(department.id);
            row.dataset.name = department.name;
            row.dataset.count = String(department.employee_count);
            appendCell(row, department.name);
            appendCell(row, String(department.employee_count));
            const actions = document.createElement('td');
            actions.className = 'workforce-row-actions';
            if (hasPermission('departments.manage')) {
                const editButton = document.createElement('button');
                editButton.className = 'button button-outline';
                editButton.type = 'button';
                editButton.dataset.editDepartment = '';
                editButton.textContent = 'Sửa';
                const deleteButton = document.createElement('button');
                deleteButton.className = 'button button-light';
                deleteButton.type = 'button';
                deleteButton.dataset.deleteDepartment = '';
                deleteButton.textContent = 'Xóa';
                actions.append(editButton, deleteButton);
            }
            row.append(actions);
            body.append(row);
        });
    };

    const loadEmployees = async () => {
        const searchInput = document.getElementById('employee-search');
        const departmentFilter = document.getElementById('employee-department-filter');
        const positionFilter = document.getElementById('employee-position-filter');
        const statusFilter = document.getElementById('employee-status-filter');
        const typeFilter = document.getElementById('employee-type-filter');
        const employeeResult = await window.lumiCineApi('employees', {
            query: {
                includeInactive: 1,
                search: searchInput ? searchInput.value.trim() : '',
                departmentId: departmentFilter ? departmentFilter.value : '',
                position: positionFilter ? positionFilter.value : '',
                status: statusFilter ? statusFilter.value : 'all',
                employeeType: typeFilter ? typeFilter.value : 'all',
                page: employeePage,
                perPage: employeePerPage,
            },
        });
        renderEmployees(employeeResult.employees || []);
        const stats = employeeResult.stats || { total: 0, active: 0, inactive: 0 };
        document.getElementById('employee-stat-total').textContent = String(stats.total);
        document.getElementById('employee-stat-active').textContent = String(stats.active);
        document.getElementById('employee-stat-inactive').textContent = String(stats.inactive);
        const pages = Number(employeeResult.pages || 1);
        const page = Number(employeeResult.page || 1);
        document.getElementById('employee-page-label').textContent =
            `Trang ${page}/${pages} · ${Number(employeeResult.total || 0)} nhân viên`;
        document.getElementById('employee-page-prev').disabled = page <= 1;
        document.getElementById('employee-page-next').disabled = page >= pages;
    };

    const reloadManagementLists = async () => {
        const departmentResult = await window.lumiCineApi('departments');
        await loadEmployees();
        renderDepartments(departmentResult.departments);

        const selectedDepartment = departmentSelect.value;
        departmentSelect.replaceChildren(new Option('Chưa phân công', ''));
        departmentResult.departments.forEach((department) => {
            departmentSelect.add(new Option(department.name, String(department.id)));
        });
        if ([...departmentSelect.options].some((option) => option.value === selectedDepartment)) {
            departmentSelect.value = selectedDepartment;
        }
    };

    const openEmployeeDialog = (row = null) => {
        employeeForm.reset();
        setFeedback(employeeDialogFeedback, '');
        document.getElementById('employee-record-id').value = row ? row.dataset.id : '';
        document.getElementById('employee-dialog-title').textContent = row ? 'Cập nhật nhân viên' : 'Thêm nhân viên';
        document.getElementById('employee-code').value = row ? row.dataset.code : '';
        document.getElementById('employee-name').value = row ? row.dataset.name : '';
        const positionInput = document.getElementById('employee-position');
        positionInput.value = row ? row.dataset.position : '';
        positionInput.readOnly = row !== null && !hasPermission('positions.manage');
        employeeTypeSelect.value = row ? row.dataset.employeeType : 'FULLTIME';
        document.getElementById('employee-termination-date').value = row ? row.dataset.terminationDate : '';
        departmentSelect.value = row ? row.dataset.departmentId : '';
        managerSelect.replaceChildren(new Option('Không có quản lý trực tiếp', ''));
        const visibleEmployees = [...employeeTable.querySelectorAll('tbody tr[data-employee-row]')];
        visibleEmployees.forEach((employeeRow) => {
            if (employeeRow.dataset.id !== (row ? row.dataset.id : '')
                && employeeRow.dataset.active === '1') {
                managerSelect.add(new Option(
                    `${employeeRow.dataset.code} — ${employeeRow.dataset.name}`,
                    employeeRow.dataset.id
                ));
            }
        });
        const currentManagerId = row ? row.dataset.managerEmployeeId : '';
        if (currentManagerId && ![...managerSelect.options].some((option) => option.value === currentManagerId)) {
            managerSelect.add(new Option('Quản lý hiện tại', currentManagerId));
        }
        managerSelect.value = currentManagerId;
        employeeDialog.showModal();
    };

    const openDepartmentDialog = (row = null) => {
        departmentForm.reset();
        setFeedback(departmentDialogFeedback, '');
        document.getElementById('department-record-id').value = row ? row.dataset.id : '';
        document.getElementById('department-dialog-title').textContent = row ? 'Cập nhật phòng ban' : 'Thêm phòng ban';
        document.getElementById('department-name').value = row ? row.dataset.name : '';
        departmentDialog.showModal();
    };

    document.getElementById('add-workforce-employee').addEventListener('click', () => openEmployeeDialog());
    document.getElementById('add-workforce-department').addEventListener('click', () => openDepartmentDialog());
    document.querySelectorAll('[data-close-employee-dialog]').forEach((button) => {
        button.addEventListener('click', () => employeeDialog.close());
    });
    document.querySelectorAll('[data-close-employee-profile]').forEach((button) => {
        button.addEventListener('click', () => employeeProfileDialog.close());
    });
    if (employeeSensitiveProfileForm) {
        employeeSensitiveProfileForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!employeeSensitiveProfileForm.reportValidity()) return;

            employeeSensitiveProfileSave.disabled = true;
            setFeedback(employeeSensitiveProfileFeedback, '');
            const values = Object.fromEntries(new FormData(employeeSensitiveProfileForm).entries());
            try {
                await window.lumiCineApi('employees', {
                    method: 'POST',
                    body: {
                        operation: 'sensitive-profile',
                        id: Number(employeeSensitiveProfileForm.dataset.employeeId),
                        ...values,
                    },
                });
                profileField('work-email').textContent = profileValue(values.workEmail);
                profileField('gender').textContent = profileValue({
                    male: 'Nam',
                    female: 'Nữ',
                    other: 'Khác',
                    prefer_not_to_say: 'Không muốn nêu',
                }[values.gender] || values.gender);
                profileField('permanent-address').textContent = profileValue(values.permanentAddress);
                profileField('current-address').textContent = profileValue(values.currentAddress);
                profileField('national-id').textContent = profileValue(values.nationalIdNumber);
                profileField('national-id-issue-date').textContent = formatProfileDate(values.nationalIdIssueDate);
                profileField('national-id-issue-place').textContent = profileValue(values.nationalIdIssuePlace);
                profileField('emergency-phone').textContent = profileValue(values.emergencyPhone);
                setFeedback(employeeSensitiveProfileFeedback, 'Đã lưu thông tin vào tài khoản nhân viên.', 'success');
            } catch (error) {
                setFeedback(
                    employeeSensitiveProfileFeedback,
                    error instanceof Error ? error.message : 'Không thể lưu thông tin cá nhân.',
                    'error'
                );
            } finally {
                employeeSensitiveProfileSave.disabled = false;
            }
        });
    }
    document.querySelectorAll('[data-close-department-dialog]').forEach((button) => {
        button.addEventListener('click', () => departmentDialog.close());
    });

    employeeTable.addEventListener('click', async (event) => {
        const button = event.target.closest('button');
        const row = button && button.closest('[data-employee-row]');
        if (!row) return;
        if (button.hasAttribute('data-view-employee-profile')) {
            await openEmployeeProfile(row);
            return;
        }
        if (button.hasAttribute('data-edit-employee')) {
            openEmployeeDialog(row);
            return;
        }
        if (!button.hasAttribute('data-toggle-employee')) return;

        const nextActive = row.dataset.active !== '1';
        const actionText = nextActive ? 'kích hoạt lại' : 'ngừng hoạt động';
        if (!window.confirm(`Bạn có chắc muốn ${actionText} nhân viên ${row.dataset.name}?`)) return;
        button.disabled = true;
        setFeedback(employeeFeedback, '');
        try {
            await window.lumiCineApi('employees', {
                method: 'POST',
                body: { operation: 'status', id: Number(row.dataset.id), active: nextActive },
            });
            await reloadManagementLists();
            setFeedback(employeeFeedback, nextActive ? 'Đã kích hoạt nhân viên.' : 'Đã ngừng hoạt động nhân viên.', 'success');
        } catch (error) {
            setFeedback(employeeFeedback, error.message, 'error');
        } finally {
            button.disabled = false;
        }
    });

    departmentTable.addEventListener('click', async (event) => {
        const button = event.target.closest('button');
        const row = button && button.closest('[data-department-row]');
        if (!row) return;
        if (button.hasAttribute('data-edit-department')) {
            openDepartmentDialog(row);
            return;
        }
        if (!button.hasAttribute('data-delete-department')) return;
        if (!window.confirm(`Xóa phòng ban "${row.dataset.name}"? Phòng ban đang có nhân viên sẽ không thể xóa.`)) return;

        button.disabled = true;
        setFeedback(departmentFeedback, '');
        try {
            await window.lumiCineApi('departments', {
                method: 'POST',
                body: { operation: 'delete', id: Number(row.dataset.id) },
            });
            await reloadManagementLists();
            setFeedback(departmentFeedback, 'Đã xóa phòng ban.', 'success');
        } catch (error) {
            setFeedback(departmentFeedback, error.message, 'error');
        } finally {
            button.disabled = false;
        }
    });

    employeeForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!employeeForm.reportValidity()) return;

        const saveButton = document.getElementById('save-workforce-employee');
        saveButton.disabled = true;
        setFeedback(employeeFeedback, '');
        setFeedback(employeeDialogFeedback, '');
        const id = document.getElementById('employee-record-id').value;
        try {
            await window.lumiCineApi('employees', {
                method: 'POST',
                body: {
                    operation: 'save',
                    id: id ? Number(id) : undefined,
                    code: document.getElementById('employee-code').value,
                    name: document.getElementById('employee-name').value,
                    position: document.getElementById('employee-position').value,
                    employeeType: employeeTypeSelect.value,
                    departmentId: departmentSelect.value || null,
                    managerEmployeeId: managerSelect.value || null,
                    terminationDate: document.getElementById('employee-termination-date').value || null,
                },
            });
            employeeDialog.close();
            await reloadManagementLists();
            setFeedback(employeeFeedback, id ? 'Đã cập nhật hồ sơ nhân viên.' : 'Đã thêm nhân viên.', 'success');
        } catch (error) {
            setFeedback(employeeDialogFeedback, error.message, 'error');
        } finally {
            saveButton.disabled = false;
        }
    });

    departmentForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!departmentForm.reportValidity()) return;

        const saveButton = document.getElementById('save-workforce-department');
        saveButton.disabled = true;
        setFeedback(departmentFeedback, '');
        setFeedback(departmentDialogFeedback, '');
        const id = document.getElementById('department-record-id').value;
        try {
            await window.lumiCineApi('departments', {
                method: 'POST',
                body: {
                    operation: 'save',
                    id: id ? Number(id) : undefined,
                    name: document.getElementById('department-name').value,
                },
            });
            departmentDialog.close();
            await reloadManagementLists();
            setFeedback(departmentFeedback, id ? 'Đã cập nhật phòng ban.' : 'Đã thêm phòng ban.', 'success');
        } catch (error) {
            setFeedback(departmentDialogFeedback, error.message, 'error');
        } finally {
            saveButton.disabled = false;
        }
    });

    const resetAndLoadEmployees = () => {
        employeePage = 1;
        loadEmployees().catch((error) => setFeedback(employeeFeedback, error.message, 'error'));
    };
    document.getElementById('employee-search').addEventListener('input', () => {
        window.clearTimeout(employeeSearchTimer);
        employeeSearchTimer = window.setTimeout(resetAndLoadEmployees, 300);
    });
    document.getElementById('employee-department-filter').addEventListener('change', resetAndLoadEmployees);
    document.getElementById('employee-position-filter').addEventListener('change', resetAndLoadEmployees);
    document.getElementById('employee-status-filter').addEventListener('change', resetAndLoadEmployees);
    document.getElementById('employee-type-filter').addEventListener('change', resetAndLoadEmployees);
    document.getElementById('employee-page-prev').addEventListener('click', () => {
        employeePage = Math.max(1, employeePage - 1);
        loadEmployees().catch((error) => setFeedback(employeeFeedback, error.message, 'error'));
    });
    document.getElementById('employee-page-next').addEventListener('click', () => {
        employeePage += 1;
        loadEmployees().catch((error) => setFeedback(employeeFeedback, error.message, 'error'));
    });
    loadEmployees().catch((error) => setFeedback(employeeFeedback, error.message, 'error'));
})();
