(() => {
    'use strict';

    const table = document.querySelector('.account-management tbody');
    const proposalsTable = document.getElementById('account-proposals-table');
    const dialog = document.getElementById('employee-account-dialog');
    const form = document.getElementById('employee-account-form');
    const idInput = document.getElementById('employee-account-id');
    const proposalIdInput = document.getElementById('employee-account-proposal-id');
    const proposalTypeInput = document.getElementById('employee-account-proposal-type');
    const employeeField = document.getElementById('account-employee-field');
    const employeeInput = document.getElementById('account-employee');
    const usernameInput = document.getElementById('account-username');
    const roleCheckboxes = form
        ? Array.from(form.querySelectorAll('[data-account-role]'))
        : [];
    const scopeRoleInput = document.getElementById('account-scope-role');
    const title = document.getElementById('employee-account-dialog-title');
    const feedback = document.getElementById('employee-account-dialog-feedback');
    const pageFeedback = document.getElementById('employee-accounts-feedback');
    const proposalsFeedback = document.getElementById('account-proposals-feedback');
    const roleChangeDialog = document.getElementById('role-change-dialog');
    const roleChangeForm = document.getElementById('role-change-form');
    const roleChangeTargetId = document.getElementById('role-change-target-id');
    const roleChangeTargetLabel = document.getElementById('role-change-target-label');
    const roleChangeScopeRole = document.getElementById('role-change-scope-role');
    const roleChangeFeedback = document.getElementById('role-change-feedback');
    const roleChangeRoleCheckboxes = roleChangeForm
        ? Array.from(roleChangeForm.querySelectorAll('[data-role-change-role]'))
        : [];
    const roleChangeProposalsTable = document.getElementById('role-change-proposals-table');
    const roleChangeProposalsFeedback = document.getElementById('role-change-proposals-feedback');
    const saveButton = document.getElementById('save-employee-account');
    const draftButton = document.getElementById('save-account-draft');
    const addButton = document.getElementById('add-employee-account');

    const setFeedback = (element, message, state = '') => {
        if (!element) return;
        element.textContent = message;
        element.dataset.state = state;
    };

    const refreshScopeRoleOptions = (preferredRole = '') => {
        if (!scopeRoleInput) return;

        const selectedRoles = roleCheckboxes
            .filter((checkbox) => checkbox.checked)
            .map((checkbox) => checkbox.value);
        Array.from(scopeRoleInput.options).forEach((option) => {
            if (option.value) option.disabled = !selectedRoles.includes(option.value);
        });

        if (selectedRoles.includes(preferredRole)) {
            scopeRoleInput.value = preferredRole;
        } else if (!selectedRoles.includes(scopeRoleInput.value)) {
            scopeRoleInput.value = selectedRoles[0] || '';
        }
    };

    const setSelectedRoles = (roles, scopeRole) => {
        roleCheckboxes.forEach((checkbox) => {
            checkbox.checked = roles.includes(checkbox.value);
        });
        refreshScopeRoleOptions(scopeRole);
    };

    const refreshRoleChangeScopeOptions = (preferredRole = '') => {
        if (!roleChangeScopeRole) return;
        const selectedRoles = roleChangeRoleCheckboxes
            .filter((checkbox) => checkbox.checked)
            .map((checkbox) => checkbox.value);
        Array.from(roleChangeScopeRole.options).forEach((option) => {
            if (option.value) option.disabled = !selectedRoles.includes(option.value);
        });
        if (selectedRoles.includes(preferredRole)) {
            roleChangeScopeRole.value = preferredRole;
        } else if (!selectedRoles.includes(roleChangeScopeRole.value)) {
            roleChangeScopeRole.value = selectedRoles[0] || '';
        }
    };

    const openRoleChangeDialog = (row) => {
        if (!roleChangeForm) return;
        roleChangeForm.reset();
        roleChangeTargetId.value = row.dataset.id;
        roleChangeTargetLabel.textContent =
            `${row.dataset.employeeLabel} · ${row.dataset.username}`;
        const roles = (row.dataset.roles || '').split(',').filter(Boolean);
        roleChangeRoleCheckboxes.forEach((checkbox) => {
            checkbox.checked = roles.includes(checkbox.value);
        });
        refreshRoleChangeScopeOptions(row.dataset.role);
        setFeedback(roleChangeFeedback, '');
        roleChangeDialog.showModal();
    };

    const clearDynamicEmployeeOptions = () => {
        employeeInput.querySelectorAll('[data-dynamic-employee]').forEach((option) => option.remove());
    };

    const selectEmployee = (employeeId, label) => {
        if (employeeId === undefined || employeeId === null || employeeId === '') {
            employeeInput.value = '';
            return;
        }
        const value = String(employeeId);
        let option = Array.from(employeeInput.options).find((candidate) => candidate.value === value);
        if (!option) {
            option = new Option(label || `Nhân viên #${value}`, value);
            option.dataset.dynamicEmployee = 'true';
            employeeInput.add(option);
        }
        employeeInput.value = value;
    };

    const findAccountRow = (accountId) => Array.from(
        table ? table.querySelectorAll('[data-account-row]') : []
    ).find((row) => row.dataset.id === String(accountId));

    const openForCreate = () => {
        if (!form) return;
        clearDynamicEmployeeOptions();
        form.reset();
        idInput.value = '';
        proposalIdInput.value = '';
        proposalTypeInput.value = 'create';
        title.textContent = 'Đề xuất tài khoản';
        employeeField.hidden = false;
        employeeInput.required = true;
        const employeeRole = roleCheckboxes.find((checkbox) => checkbox.value === 'employee');
        if (employeeRole) employeeRole.checked = true;
        refreshScopeRoleOptions('employee');
        setFeedback(feedback, '');
        dialog.showModal();
    };

    const openForAccountEdit = (row) => {
        if (!form) return;
        clearDynamicEmployeeOptions();
        form.reset();
        idInput.value = row.dataset.id;
        proposalIdInput.value = '';
        proposalTypeInput.value = 'update';
        usernameInput.value = row.dataset.username;
        title.textContent = 'Đề xuất sửa tài khoản';
        employeeField.hidden = false;
        employeeInput.required = true;
        selectEmployee(row.dataset.employeeId, row.dataset.employeeLabel);
        setSelectedRoles((row.dataset.roles || '').split(',').filter(Boolean), row.dataset.role);
        setFeedback(feedback, '');
        dialog.showModal();
    };

    const openForDraft = (row) => {
        if (!form) return;
        let changes;
        try {
            changes = JSON.parse(row.dataset.changes);
        } catch (error) {
            setFeedback(proposalsFeedback, 'Không thể đọc nội dung bản nháp.', 'error');
            return;
        }
        clearDynamicEmployeeOptions();
        form.reset();
        proposalIdInput.value = row.dataset.id;
        proposalTypeInput.value = row.dataset.type;
        title.textContent = 'Sửa bản nháp';
        usernameInput.value = changes.username;
        const isCreate = row.dataset.type === 'create';
        idInput.value = isCreate ? '' : changes.id;
        employeeField.hidden = false;
        employeeInput.required = true;
        if (isCreate) {
            employeeInput.value = String(changes.employeeId);
        } else {
            const accountRow = findAccountRow(changes.id);
            const employeeId = changes.employeeId || (accountRow && accountRow.dataset.employeeId);
            selectEmployee(
                employeeId,
                accountRow && accountRow.dataset.employeeId === String(employeeId)
                    ? accountRow.dataset.employeeLabel
                    : ''
            );
        }
        setSelectedRoles(changes.roles || [], changes.scopeRole || '');
        setFeedback(feedback, '');
        dialog.showModal();
    };

    const proposalPayload = (operation) => {
        const changes = {
            username: usernameInput.value,
            roles: roleCheckboxes.filter((checkbox) => checkbox.checked).map((checkbox) => checkbox.value),
            scopeRole: scopeRoleInput.value,
            employeeId: Number(employeeInput.value),
        };
        if (proposalTypeInput.value !== 'create') {
            changes.id = Number(idInput.value);
        }

        const payload = {
            operation,
            proposalType: proposalTypeInput.value,
            changes,
        };
        if (proposalIdInput.value) payload.proposalId = Number(proposalIdInput.value);
        return payload;
    };

    const saveProposal = async (operation) => {
        if (!form.reportValidity()) return;

        if (saveButton) saveButton.disabled = true;
        if (draftButton) draftButton.disabled = true;
        setFeedback(feedback, '');
        try {
            await window.lumiCineApi('employee-account-proposals', {
                method: 'POST',
                body: proposalPayload(operation),
            });
            dialog.close();
            window.location.reload();
        } catch (error) {
            setFeedback(feedback, error.message, 'error');
        } finally {
            if (saveButton) saveButton.disabled = false;
            if (draftButton) draftButton.disabled = false;
        }
    };

    const showActivationLink = (activationUrl) => {
        setFeedback(proposalsFeedback, '');
        const message = document.createElement('p');
        message.textContent = 'Liên kết kích hoạt dùng một lần, hết hạn sau 48 giờ. Chuyển cho nhân viên qua kênh an toàn: ';
        const input = document.createElement('input');
        input.className = 'account-activation-link';
        input.type = 'text';
        input.readOnly = true;
        input.value = new URL(activationUrl, window.location.href).href;
        input.setAttribute('aria-label', 'Liên kết kích hoạt tài khoản');
        const copyButton = document.createElement('button');
        copyButton.className = 'button button-outline';
        copyButton.type = 'button';
        copyButton.textContent = 'Sao chép liên kết';
        copyButton.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(input.value);
                copyButton.textContent = 'Đã sao chép';
            } catch (error) {
                input.focus();
                input.select();
                copyButton.textContent = 'Đã chọn liên kết để sao chép';
            }
        });
        const link = document.createElement('a');
        link.href = input.value;
        link.textContent = 'Mở liên kết';
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        const container = document.createElement('div');
        container.append(input, copyButton, link);
        proposalsFeedback.append(message, container);
        proposalsFeedback.dataset.state = 'success';
    };

    const reviewProposal = async (row, operation) => {
        let decisionNote = null;
        if (operation === 'reject') {
            decisionNote = window.prompt('Ghi chú từ chối (không bắt buộc):');
            if (decisionNote === null) return;
        } else if (!window.confirm('Phê duyệt đề xuất này?')) {
            return;
        }

        const actionButtons = Array.from(row.querySelectorAll('[data-approve-proposal], [data-reject-proposal]'));
        actionButtons.forEach((button) => {
            button.disabled = true;
        });
        try {
            const result = await window.lumiCineApi('employee-account-proposals', {
                method: 'POST',
                body: {
                    operation,
                    proposalId: Number(row.dataset.id),
                    decisionNote,
                },
            });
            if (result.activationUrl) {
                showActivationLink(result.activationUrl);
                row.dataset.status = 'approved';
                row.cells[3].querySelector('strong').textContent = 'Đã phê duyệt';
                actionButtons.forEach((button) => button.remove());
            } else {
                window.location.reload();
            }
        } catch (error) {
            setFeedback(proposalsFeedback, error.message, 'error');
            actionButtons.forEach((button) => {
                button.disabled = false;
            });
        }
    };

    if (addButton) addButton.addEventListener('click', openForCreate);
    if (form) {
        document.querySelectorAll('[data-close-account-dialog]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });
        roleCheckboxes.forEach((checkbox) => {
            checkbox.addEventListener('change', () => refreshScopeRoleOptions());
        });
        draftButton.addEventListener('click', () => saveProposal('save_draft'));
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            saveProposal('submit');
        });
    }

    if (table) {
        table.addEventListener('click', async (event) => {
            const editButton = event.target.closest('[data-edit-account]');
            if (editButton) {
                openForAccountEdit(editButton.closest('[data-account-row]'));
                return;
            }

            const roleChangeButton = event.target.closest('[data-change-roles]');
            if (roleChangeButton) {
                openRoleChangeDialog(roleChangeButton.closest('[data-account-row]'));
                return;
            }

            const deleteButton = event.target.closest('[data-delete-account]');
            if (deleteButton) {
                const row = deleteButton.closest('[data-account-row]');
                if (!window.confirm(`Xóa tài khoản "${row.dataset.username}"? Hồ sơ nhân viên sẽ được giữ nguyên.`)) {
                    return;
                }

                deleteButton.disabled = true;
                setFeedback(pageFeedback, '');
                try {
                    await window.lumiCineApi('employee-accounts', {
                        method: 'POST',
                        body: { operation: 'delete', id: Number(row.dataset.id) },
                    });
                    window.location.reload();
                } catch (error) {
                    setFeedback(pageFeedback, error.message, 'error');
                    deleteButton.disabled = false;
                }
                return;
            }

            const reissueButton = event.target.closest('[data-reissue-activation]');
            if (reissueButton) {
                reissueButton.disabled = true;
                try {
                    const result = await window.lumiCineApi('employee-account-proposals', {
                        method: 'POST',
                        body: {
                            operation: 'activation_link',
                            accountId: Number(reissueButton.dataset.reissueActivation),
                        },
                    });
                    showActivationLink(result.activationUrl);
                } catch (error) {
                    setFeedback(pageFeedback, error.message, 'error');
                    reissueButton.disabled = false;
                }
            }
        });
    }

    if (proposalsTable) {
        proposalsTable.addEventListener('click', (event) => {
            const row = event.target.closest('[data-proposal-row]');
            if (!row) return;

            if (event.target.closest('[data-edit-proposal]')) {
                openForDraft(row);
            } else if (event.target.closest('[data-cancel-proposal]')) {
                if (!window.confirm('Hủy đề xuất này?')) return;
                window.lumiCineApi('employee-account-proposals', {
                    method: 'POST',
                    body: { operation: 'cancel', proposalId: Number(row.dataset.id) },
                }).then(() => window.location.reload()).catch((error) => {
                    setFeedback(proposalsFeedback, error.message, 'error');
                });
            } else if (event.target.closest('[data-approve-proposal]')) {
                reviewProposal(row, 'approve');
            } else if (event.target.closest('[data-reject-proposal]')) {
                reviewProposal(row, 'reject');
            }
        });
    }

    if (roleChangeForm) {
        roleChangeRoleCheckboxes.forEach((checkbox) => {
            checkbox.addEventListener('change', () => refreshRoleChangeScopeOptions());
        });
        document.querySelectorAll('[data-close-role-change]').forEach((button) => {
            button.addEventListener('click', () => roleChangeDialog.close());
        });
        roleChangeForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!roleChangeForm.reportValidity()) return;
            try {
                await window.lumiCineApi('role-change-proposals', {
                    method: 'POST',
                    body: {
                        operation: 'submit',
                        targetUserId: Number(roleChangeTargetId.value),
                        roles: roleChangeRoleCheckboxes
                            .filter((checkbox) => checkbox.checked)
                            .map((checkbox) => checkbox.value),
                        scopeRole: roleChangeScopeRole.value,
                    },
                });
                roleChangeDialog.close();
                window.location.reload();
            } catch (error) {
                setFeedback(roleChangeFeedback, error.message, 'error');
            }
        });
    }

    if (roleChangeProposalsTable) {
        roleChangeProposalsTable.addEventListener('click', async (event) => {
            const row = event.target.closest('[data-role-change-proposal-row]');
            if (!row) return;
            const approveButton = event.target.closest('[data-approve-role-change]');
            const rejectButton = event.target.closest('[data-reject-role-change]');
            const cancelButton = event.target.closest('[data-cancel-role-change]');
            if (!approveButton && !rejectButton && !cancelButton) return;

            let operation = 'cancel';
            let decisionNote = null;
            if (approveButton) {
                if (!window.confirm('Phê duyệt thay đổi vai trò này?')) return;
                operation = 'approve';
            } else if (rejectButton) {
                decisionNote = window.prompt('Ghi chú từ chối (không bắt buộc):');
                if (decisionNote === null) return;
                operation = 'reject';
            } else if (!window.confirm('Hủy đề xuất thay đổi vai trò này?')) {
                return;
            }

            try {
                await window.lumiCineApi('role-change-proposals', {
                    method: 'POST',
                    body: {
                        operation,
                        proposalId: Number(row.dataset.id),
                        decisionNote,
                    },
                });
                window.location.reload();
            } catch (error) {
                setFeedback(roleChangeProposalsFeedback, error.message, 'error');
            }
        });
    }
})();
