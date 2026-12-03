(() => {
    'use strict';

    const rows = document.getElementById('recruitment-rows');
    const feedback = document.getElementById('recruitment-feedback');
    const permissions = Array.isArray(window.lumiCinePermissions)
        ? window.lumiCinePermissions
        : [];
    const statusLabels = {
        draft: 'Bản nháp',
        proposed: 'Chờ Phó Giám đốc xem xét',
        reviewed: 'Chờ Giám đốc phê duyệt',
        open: 'Đang tuyển',
        closed: 'Đã đóng',
        cancelled: 'Đã hủy',
        rejected: 'Bị từ chối',
    };
    const candidateStatuses = {
        new: 'Mới',
        screening: 'Sàng lọc',
        interview: 'Phỏng vấn',
        offered: 'Đề nghị nhận việc',
        hired: 'Đã tuyển',
        rejected: 'Từ chối',
    };
    const proposalDialog = document.getElementById('recruitment-dialog');
    const proposalForm = document.getElementById('recruitment-form');
    const candidateDialog = document.getElementById('recruitment-candidates-dialog');
    const candidateForm = document.getElementById('recruitment-candidate-form');
    const candidateRows = document.getElementById('recruitment-candidate-rows');
    let activeRecruitmentId = null;
    let loading = false;

    const showMessage = (message, isError = false) => {
        if (!feedback) return;
        feedback.textContent = message;
        feedback.classList.toggle('error', isError);
    };

    const makeCell = (row, value) => {
        const cell = row.insertCell();
        cell.textContent = value === null || value === undefined ? '—' : String(value);
        return cell;
    };

    const addAction = (container, label, action, id, className = 'button button-outline') => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.dataset.recruitmentAction = action;
        button.dataset.recruitmentId = String(id);
        button.textContent = label;
        container.append(button);
    };

    const rowActions = (item) => {
        const actions = document.createElement('div');
        actions.className = 'workforce-row-actions';
        if (item.status === 'proposed' && permissions.includes('recruitment.review')) {
            addAction(actions, 'Xem xét', 'review', item.id, 'button button-outline');
            addAction(actions, 'Từ chối', 'reject', item.id, 'button button-light');
        } else if (item.status === 'reviewed' && permissions.includes('recruitment.approve')) {
            addAction(actions, 'Phê duyệt', 'approve', item.id, 'button button-primary');
            addAction(actions, 'Từ chối', 'reject', item.id, 'button button-light');
        } else if (item.status === 'open' && permissions.includes('recruitment.manage')) {
            addAction(actions, 'Ứng viên', 'candidates', item.id, 'button button-outline');
            addAction(actions, 'Đóng tuyển', 'close', item.id, 'button button-light');
        }
        return actions;
    };

    const renderRecruitment = (items) => {
        rows.replaceChildren();
        if (items.length === 0) {
            const row = rows.insertRow();
            makeCell(row, 'Chưa có đề xuất hoặc vị trí tuyển dụng trong phạm vi của bạn.');
            row.cells[0].colSpan = 6;
            return;
        }
        items.forEach((item) => {
            const row = rows.insertRow();
            makeCell(row, item.position_name);
            makeCell(row, item.department_name || 'Toàn công ty');
            makeCell(row, item.quantity);
            makeCell(row, item.candidate_count);
            makeCell(row, statusLabels[item.status] || item.status);
            const actionCell = row.insertCell();
            const actions = rowActions(item);
            if (actions.childElementCount === 0) {
                actionCell.textContent = '—';
            } else {
                actionCell.append(actions);
            }
        });
    };

    const loadRecruitment = async () => {
        try {
            const result = await window.lumiCineApi('recruitment');
            renderRecruitment(result.recruitment || []);
            return true;
        } catch (error) {
            showMessage(error instanceof Error ? error.message : 'Không thể tải dữ liệu tuyển dụng.', true);
            return false;
        }
    };

    const renderCandidates = (candidates) => {
        candidateRows.replaceChildren();
        if (candidates.length === 0) {
            const row = candidateRows.insertRow();
            makeCell(row, 'Chưa có ứng viên.');
            row.cells[0].colSpan = 5;
            return;
        }
        candidates.forEach((candidate) => {
            const row = candidateRows.insertRow();
            makeCell(row, candidate.full_name);
            makeCell(row, candidate.email);
            makeCell(row, candidate.phone);
            makeCell(row, candidateStatuses[candidate.status] || candidate.status);
            const actionCell = row.insertCell();
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'button button-light';
            button.dataset.candidateId = String(candidate.id);
            button.textContent = 'Xóa';
            actionCell.append(button);
        });
    };

    const loadCandidates = async () => {
        const result = await window.lumiCineApi('candidates', {
            query: { recruitmentId: activeRecruitmentId },
        });
        renderCandidates(result.candidates || []);
    };

    rows.addEventListener('click', async (event) => {
        const button = event.target.closest('button[data-recruitment-action]');
        if (!button || loading) return;
        const id = Number(button.dataset.recruitmentId);
        const action = button.dataset.recruitmentAction;
        loading = true;
        try {
            if (action === 'candidates') {
                activeRecruitmentId = id;
                document.getElementById('recruitment-candidates-title').textContent = 'Ứng viên';
                await loadCandidates();
                candidateDialog.showModal();
            } else if (action === 'close') {
                await window.lumiCineApi('recruitment', {
                    method: 'POST',
                    body: { operation: 'close', id },
                });
                await loadRecruitment();
                showMessage('Đã đóng vị trí tuyển dụng.');
            } else {
                await window.lumiCineApi('recruitment', {
                    method: 'POST',
                    body: { operation: 'workflow', id, decision: action },
                });
                await loadRecruitment();
                showMessage(action === 'review'
                    ? 'Đã chuyển đề xuất sang bước phê duyệt.'
                    : action === 'approve'
                        ? 'Đã phê duyệt và mở vị trí tuyển dụng.'
                        : 'Đã từ chối đề xuất tuyển dụng.');
            }
        } catch (error) {
            showMessage(error instanceof Error ? error.message : 'Không thể xử lý tuyển dụng.', true);
        } finally {
            loading = false;
        }
    });

    if (proposalDialog && proposalForm) {
        document.querySelectorAll('[data-close-recruitment]').forEach((button) => {
            button.addEventListener('click', () => proposalDialog.close());
        });
        document.getElementById('recruitment-open-form').addEventListener('click', () => proposalDialog.showModal());
        proposalForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const formData = new FormData(proposalForm);
            try {
                await window.lumiCineApi('recruitment', {
                    method: 'POST',
                    body: {
                        operation: 'propose',
                        departmentId: Number(formData.get('departmentId')),
                        positionName: String(formData.get('positionName') || '').trim(),
                        quantity: Number(formData.get('quantity')),
                        description: String(formData.get('description') || '').trim(),
                    },
                });
                proposalForm.reset();
                proposalDialog.close();
                await loadRecruitment();
                showMessage('Đã gửi đề xuất tuyển dụng.');
            } catch (error) {
                showMessage(error instanceof Error ? error.message : 'Không thể gửi đề xuất.', true);
            }
        });
    }

    if (candidateDialog && candidateForm) {
        document.querySelectorAll('[data-close-candidates]').forEach((button) => {
            button.addEventListener('click', () => candidateDialog.close());
        });
        candidateForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const formData = new FormData(candidateForm);
            try {
                await window.lumiCineApi('candidates', {
                    method: 'POST',
                    body: {
                        recruitmentId: activeRecruitmentId,
                        fullName: String(formData.get('fullName') || '').trim(),
                        email: String(formData.get('email') || '').trim(),
                        phone: String(formData.get('phone') || '').trim(),
                        cvUrl: String(formData.get('cvUrl') || '').trim(),
                    },
                });
                candidateForm.reset();
                await loadCandidates();
                await loadRecruitment();
                document.getElementById('candidate-feedback').textContent = 'Đã thêm ứng viên.';
            } catch (error) {
                document.getElementById('candidate-feedback').textContent =
                    error instanceof Error ? error.message : 'Không thể thêm ứng viên.';
            }
        });
        candidateRows.addEventListener('click', async (event) => {
            const button = event.target.closest('button[data-candidate-id]');
            if (!button || loading) return;
            loading = true;
            try {
                await window.lumiCineApi('candidates', {
                    method: 'DELETE',
                    body: { id: Number(button.dataset.candidateId) },
                });
                await loadCandidates();
                await loadRecruitment();
            } catch (error) {
                document.getElementById('candidate-feedback').textContent =
                    error instanceof Error ? error.message : 'Không thể xóa ứng viên.';
            } finally {
                loading = false;
            }
        });
    }

    loadRecruitment();
})();
