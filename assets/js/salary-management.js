(() => {
    'use strict';

    const config = window.salaryManagementConfig || {};
    const contractBody = document.getElementById('contract-table-body');
    const salaryBody = document.getElementById('salary-table-body');
    const contractTypeFilter = document.getElementById('contract-type-filter');
    const salaryTypeFilter = document.getElementById('salary-type-filter');
    const contractFeedback = document.getElementById('contract-feedback');
    const salaryFeedback = document.getElementById('salary-feedback');
    const formatCurrency = (value) => new Intl.NumberFormat('vi-VN', {
        style: 'currency',
        currency: 'VND',
        maximumFractionDigits: 0,
    }).format(Number(value || 0));
    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    const feedback = (element, message, error = false) => {
        element.textContent = message;
        element.className = error ? 'mapping-feedback feedback-error' : 'mapping-feedback';
    };

    const loadContracts = async () => {
        if (!config.canViewContracts) {
            contractBody.innerHTML = '<tr><td colspan="10">Không có quyền xem hợp đồng.</td></tr>';
            return;
        }
        try {
            const result = await window.lumiCineApi('contracts', {
                query: { employeeType: contractTypeFilter.value },
            });
            const rows = result.contracts || [];
            contractBody.innerHTML = rows.length
                ? rows.map((contract) => `
                    <tr>
                        <td>${escapeHtml(contract.employee_code)}</td>
                        <td>${escapeHtml(contract.full_name)}</td>
                        <td>${escapeHtml(contract.contract_number || '—')}</td>
                        <td>${escapeHtml(contract.contract_type)}</td>
                        <td>${escapeHtml(contract.start_date)}</td>
                        <td>${escapeHtml(contract.end_date || 'Không thời hạn')}</td>
                        <td>${formatCurrency(contract.hourly_rate)}</td>
                        <td>${escapeHtml(contract.hours_per_day || '—')}</td>
                        <td>${escapeHtml(contract.hours_per_week || '—')}</td>
                        <td>${escapeHtml(contract.status)}</td>
                    </tr>`).join('')
                : '<tr><td colspan="10">Chưa có hợp đồng phù hợp.</td></tr>';
        } catch (error) {
            feedback(contractFeedback, error.message, true);
        }
    };

    const loadSalary = async () => {
        if (!config.canViewSalary) {
            salaryBody.innerHTML = '<tr><td colspan="9">Không có quyền xem bảng lương.</td></tr>';
            return;
        }
        try {
            const result = await window.lumiCineApi('salary', {
                query: { employeeType: salaryTypeFilter.value },
            });
            const rows = result.salary || [];
            salaryBody.innerHTML = rows.length
                ? rows.map((salary) => `
                    <tr data-salary-id="${escapeHtml(salary.id)}">
                        <td>${escapeHtml(salary.employee_code)}</td>
                        <td>${escapeHtml(salary.full_name)}</td>
                        <td>${escapeHtml(salary.employee_type || '—')}</td>
                        <td>${escapeHtml(salary.period_start)} – ${escapeHtml(salary.period_end)}</td>
                        <td>${Number(salary.worked_hours || 0).toFixed(2)} giờ</td>
                        <td>${formatCurrency(salary.hourly_rate)}</td>
                        <td>${formatCurrency(salary.net_salary)}</td>
                        <td>${escapeHtml(salary.status)}</td>
                        <td>${config.canLockSalary && ['draft', 'reviewed'].includes(salary.status)
                            ? '<button type="button" class="button button-light" data-lock-salary>Khóa</button>'
                            : '—'}</td>
                    </tr>`).join('')
                : '<tr><td colspan="9">Chưa có bảng lương phù hợp.</td></tr>';
        } catch (error) {
            feedback(salaryFeedback, error.message, true);
        }
    };

    contractTypeFilter?.addEventListener('change', loadContracts);
    salaryTypeFilter?.addEventListener('change', loadSalary);

    const contractDialog = document.getElementById('contract-dialog');
    const contractForm = document.getElementById('contract-form');
    document.getElementById('open-contract-form')?.addEventListener('click', () => contractDialog.showModal());
    document.getElementById('contract-dialog-close')?.addEventListener('click', () => contractDialog.close());
    document.getElementById('contract-dialog-cancel')?.addEventListener('click', () => contractDialog.close());
    contractForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const values = Object.fromEntries(new FormData(contractForm));
            await window.lumiCineApi('contracts', {
                method: 'POST',
                body: {
                    employeeId: values.employeeId,
                    contractNumber: values.contractNumber,
                    contractType: values.contractType,
                    startDate: values.startDate,
                    endDate: values.endDate || null,
                    basicSalary: values.hourlyRate,
                    hourlyRate: values.hourlyRate,
                    hoursPerDay: values.hoursPerDay,
                    hoursPerWeek: values.hoursPerWeek,
                    status: 'active',
                },
            });
            contractDialog.close();
            contractForm.reset();
            await loadContracts();
            feedback(contractFeedback, 'Đã tạo hợp đồng.');
        } catch (error) {
            feedback(contractFeedback, error.message, true);
        }
    });

    document.getElementById('salary-calculate-form')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const values = Object.fromEntries(new FormData(event.currentTarget));
        try {
            const result = await window.lumiCineApi('salary', {
                method: 'POST',
                body: {
                    operation: 'calculate',
                    employeeId: 0,
                    periodStart: values.periodStart,
                    periodEnd: values.periodEnd,
                },
            });
            await loadSalary();
            feedback(salaryFeedback, `Đã tính lương cho ${result.count} nhân viên.`);
        } catch (error) {
            feedback(salaryFeedback, error.message, true);
        }
    });

    salaryBody?.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-lock-salary]');
        if (!button) return;
        const row = button.closest('[data-salary-id]');
        button.disabled = true;
        try {
            await window.lumiCineApi('salary', {
                method: 'POST',
                body: { operation: 'lock', salaryId: row.dataset.salaryId },
            });
            await loadSalary();
            feedback(salaryFeedback, 'Đã khóa phiếu lương.');
        } catch (error) {
            feedback(salaryFeedback, error.message, true);
        } finally {
            button.disabled = false;
        }
    });

    loadContracts();
    loadSalary();
})();
