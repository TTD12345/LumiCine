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
    const departmentDialogFeedback = document.getElementById('department-dialog-feedback');
    const departmentSelect = document.getElementById('employee-department');
    const managerSelect = document.getElementById('employee-manager');
    const employeeTypeSelect = document.getElementById('employee-type');
    const hasPermission = (code) => Array.isArray(window.lumiCinePermissions)
        && window.lumiCinePermissions.includes(code);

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
            const profile = result.profile;
            if (!profile || typeof profile !== 'object') {
                throw new Error('Không thể tải hồ sơ nhân viên.');
            }

            profileField('code').textContent = profileValue(profile.employee_code);
            profileField('name').textContent = profileValue(profile.name);
            profileField('birth-date').textContent = formatProfileDate(profile.birth_date);
            profileField('department').textContent = profileValue(profile.department);
            profileField('manager').textContent = profileValue(profile.manager_name);
            profileField('position').textContent = profileValue(profile.position);
            profileField('type').textContent = row.dataset.employeeType === 'INTERN' ? 'Intern' : 'Fulltime';
            profileField('hire-date').textContent = formatProfileDate(profile.hire_date);
            profileField('termination-date').textContent = formatProfileDate(row.dataset.terminationDate);
            profileField('status').textContent = row.dataset.active === '1' ? 'Đang làm việc' : 'Ngừng hoạt động';
            profileField('phone').textContent = profileValue(profile.phone);
            profileField('email').textContent = profileValue(profile.email);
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
            appendCell(row, 'Chưa có hồ sơ nhân viên.').colSpan = 8;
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
            appendCell(row, employee.name);
            appendCell(row, employee.department || 'Chưa phân công');
            appendCell(row, employee.position || '—');
            appendCell(row, employee.employee_type === 'INTERN' ? 'Intern' : 'Fulltime');
            appendCell(row, employee.termination_date || '—');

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

    const reloadManagementLists = async () => {
        const [employeeResult, departmentResult] = await Promise.all([
            window.lumiCineApi('employees', { query: { includeInactive: 1 } }),
            window.lumiCineApi('departments'),
        ]);
        renderEmployees(employeeResult.employees);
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
        document.getElementById('employee-position').value = row ? row.dataset.position : '';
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
})();
