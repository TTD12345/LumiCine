(function () {
    'use strict';

    const config = window.lumiCineAiConfig || {};
    const statusNode = document.getElementById('ai-gemini-status');
    const kpiGrid = document.getElementById('ai-kpi-grid');
    const analysisNode = document.getElementById('ai-analysis');
    const monthNode = document.getElementById('ai-month');
    const yearNode = document.getElementById('ai-year');
    const departmentNode = document.getElementById('ai-department');
    const loadButton = document.getElementById('load-ai-analytics');
    const consentButton = document.getElementById('toggle-ai-consent');
    const chatConsentButton = document.getElementById('toggle-ai-chat-consent');
    const chatForm = document.getElementById('ai-chat-form');
    const chatInput = document.getElementById('ai-chat-input');
    const chatMessages = document.getElementById('ai-chat-messages');
    const sendChatButton = document.getElementById('send-ai-chat');
    const clearChatButton = document.getElementById('clear-ai-chat');
    let analyticsConsent = false;
    let chatConsent = false;
    const conversation = [];
    let departmentChart = null;
    let attendanceChart = null;

    async function request(resource, options) {
        const response = await fetch(`${config.url}&resource=${encodeURIComponent(resource)}`, Object.assign({
            headers: {
                Accept: 'application/json',
                'X-CSRF-Token': config.csrfToken
            },
            credentials: 'same-origin'
        }, options || {}));
        const body = await response.json();
        if (!response.ok) throw new Error(body.error || 'Yêu cầu AI thất bại.');
        return body;
    }

    function kpi(title, value, suffix) {
        const col = document.createElement('div');
        col.className = 'col-6 col-lg-3';
        col.innerHTML = `<div class="card border-0 shadow-sm h-100"><div class="card-body"><small class="text-muted">${title}</small><h3 class="h4 mb-0">${value}${suffix || ''}</h3></div></div>`;
        kpiGrid.appendChild(col);
    }

    async function loadGeminiStatus() {
        if (!statusNode) return;
        try {
            const status = await request('gemini-status');
            statusNode.className = status.ok ? 'alert alert-success' : 'alert alert-danger';
            statusNode.textContent = status.ok
                ? `Gemini ACTIVE — ${status.model}`
                : `Gemini ${status.status} — ${status.error || 'Không thể kết nối.'}`;
        } catch (error) {
            statusNode.className = 'alert alert-danger';
            statusNode.textContent = error.message;
        }
    }

    async function loadAnalyticsConsent() {
        if (!consentButton || !loadButton) return;
        try {
            const status = await request('status');
            analyticsConsent = Boolean(status.consent && status.consent.attendance_analytics);
            consentButton.textContent = analyticsConsent ? 'Thu hồi đồng ý' : 'Đồng ý';
            consentButton.className = analyticsConsent
                ? 'btn btn-outline-danger'
                : 'btn btn-outline-primary';
            loadButton.disabled = !analyticsConsent;
            if (analyticsConsent) {
                await loadAnalytics();
            } else {
                kpiGrid.innerHTML = '<div class="col-12"><div class="alert alert-warning">Cần đồng ý xử lý dữ liệu thống kê trước khi tạo phân tích.</div></div>';
                analysisNode.textContent = 'Chưa có đồng ý xử lý dữ liệu.';
            }
        } catch (error) {
            consentButton.textContent = 'Không thể kiểm tra';
            consentButton.disabled = true;
            window.alert(error.message);
        }
    }

    async function loadChatConsent() {
        try {
            const status = await request('status');
            chatConsent = Boolean(status.consent && status.consent.ai_chat);
            chatConsentButton.textContent = chatConsent ? 'Thu hồi đồng ý' : 'Đồng ý trò chuyện';
            chatConsentButton.className = chatConsent
                ? 'btn btn-outline-danger'
                : 'btn btn-outline-primary';
            sendChatButton.disabled = !chatConsent;
        } catch (error) {
            chatConsentButton.textContent = 'Không thể kiểm tra';
            chatConsentButton.disabled = true;
            window.alert(error.message);
        }
    }

    function appendChatMessage(role, text) {
        const message = document.createElement('div');
        message.className = role === 'user'
            ? 'ms-auto p-3 rounded bg-primary text-white'
            : 'me-auto p-3 rounded bg-light border';
        message.style.maxWidth = '85%';
        message.style.whiteSpace = 'pre-wrap';
        message.textContent = text;
        chatMessages.appendChild(message);
        message.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        return message;
    }

    async function toggleChatConsent() {
        chatConsentButton.disabled = true;
        try {
            await request('consent', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': config.csrfToken
                },
                body: JSON.stringify({
                    purpose: 'ai_chat',
                    granted: !chatConsent
                })
            });
            await loadChatConsent();
            if (!chatConsent) {
                chatMessages.replaceChildren();
                conversation.length = 0;
                appendChatMessage('assistant', 'Đã thu hồi đồng ý. Bạn cần đồng ý lại trước khi gửi câu hỏi.');
            }
        } catch (error) {
            window.alert(error.message);
        } finally {
            chatConsentButton.disabled = false;
        }
    }

    async function sendChat(event) {
        event.preventDefault();
        const question = chatInput.value.trim();
        if (!chatConsent || !question || sendChatButton.disabled) return;

        chatInput.value = '';
        if (conversation.length === 0) chatMessages.replaceChildren();
        conversation.push({ role: 'user', text: question });
        appendChatMessage('user', question);
        const pending = appendChatMessage('assistant', 'Đang suy nghĩ...');
        sendChatButton.disabled = true;
        chatInput.disabled = true;
        try {
            const data = await request('chat', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': config.csrfToken
                },
                body: JSON.stringify({
                    question,
                    history: conversation.slice(0, -1).slice(-8)
                })
            });
            pending.textContent = data.reply;
            conversation.push({ role: 'assistant', text: data.reply });
        } catch (error) {
            pending.textContent = error.message;
            conversation.pop();
            if (error.message.includes('đồng ý')) {
                chatConsent = false;
                await loadChatConsent();
            }
        } finally {
            chatInput.disabled = false;
            sendChatButton.disabled = !chatConsent;
            chatInput.focus();
        }
    }

    async function toggleConsent() {
        consentButton.disabled = true;
        try {
            await request('consent', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': config.csrfToken
                },
                body: JSON.stringify({
                    purpose: 'attendance_analytics',
                    granted: !analyticsConsent
                })
            });
            await loadAnalyticsConsent();
        } catch (error) {
            window.alert(error.message);
        } finally {
            consentButton.disabled = false;
        }
    }

    async function loadAnalytics() {
        if (!loadButton || !analyticsConsent) {
            if (!kpiGrid || !analysisNode) return;
            kpiGrid.innerHTML = '<div class="col-12"><div class="alert alert-warning">Cần đồng ý xử lý dữ liệu thống kê trước khi tạo phân tích.</div></div>';
            analysisNode.textContent = 'Chưa có đồng ý xử lý dữ liệu.';
            return;
        }
        loadButton.disabled = true;
        kpiGrid.replaceChildren();
        try {
            const departmentId = departmentNode.value;
            const departmentQuery = departmentId ? `&departmentId=${encodeURIComponent(departmentId)}` : '';
            const data = await request(`analytics&month=${encodeURIComponent(monthNode.value)}&year=${encodeURIComponent(yearNode.value)}${departmentQuery}`);
            const summary = data.summary;

            const selectedDepartment = departmentNode.value;
            departmentNode.innerHTML = '<option value="">Tất cả trong phạm vi</option>';
            summary.employees.by_department.forEach(item => {
                const option = document.createElement('option');
                option.value = String(item.department_id);
                option.textContent = item.department_name;
                departmentNode.appendChild(option);
            });
            if (selectedDepartment) departmentNode.value = selectedDepartment;
            kpi('Tổng nhân viên', summary.employees.total);
            kpi('Đi muộn', summary.attendance.late_records);
            kpi('Tỷ lệ đi muộn', summary.attendance.late_rate, '%');
            kpi('Đơn nghỉ chờ duyệt', summary.leave.pending_requests);
            kpi('Đơn OT chờ duyệt', summary.overtime.pending_requests);
            kpi('Tổng phút OT', summary.overtime.overtime_minutes);

            const departmentLabels = summary.employees.by_department.map(item => item.department_name);
            const departmentValues = summary.employees.by_department.map(item => item.employee_count);
            if (departmentChart) departmentChart.destroy();
            departmentChart = new Chart(document.getElementById('aiDepartmentChart'), {
                type: 'bar',
                data: { labels: departmentLabels, datasets: [{ label: 'Nhân viên', data: departmentValues, backgroundColor: '#2874c8' }] },
                options: { responsive: true, maintainAspectRatio: true }
            });

            if (attendanceChart) attendanceChart.destroy();
            attendanceChart = new Chart(document.getElementById('aiAttendanceChart'), {
                type: 'doughnut',
                data: {
                    labels: ['Đúng giờ', 'Đi muộn', 'Vắng'],
                    datasets: [{ data: [
                        summary.attendance.present_records - summary.attendance.late_records,
                        summary.attendance.late_records,
                        summary.attendance.absent_records
                    ], backgroundColor: ['#42a56a', '#f3b64a', '#d95c5c'] }]
                },
                options: { responsive: true, maintainAspectRatio: true }
            });

            if (data.gemini.status === 'ACTIVE') {
                analysisNode.textContent = data.gemini.analysis;
            } else {
                analysisNode.textContent = `Gemini ${data.gemini.status}: ${data.gemini.error || 'Không thể phân tích.'}`;
            }
        } catch (error) {
            if (error.message.includes('đồng ý')) {
                analyticsConsent = false;
                consentButton.textContent = 'Đồng ý';
                consentButton.className = 'btn btn-outline-primary';
                loadButton.disabled = true;
            }
            kpiGrid.innerHTML = `<div class="col-12"><div class="alert alert-danger">${error.message}</div></div>`;
        } finally {
            loadButton.disabled = !analyticsConsent;
        }
    }

    if (consentButton) consentButton.addEventListener('click', toggleConsent);
    if (loadButton) loadButton.addEventListener('click', loadAnalytics);
    chatConsentButton.addEventListener('click', toggleChatConsent);
    chatForm.addEventListener('submit', sendChat);
    clearChatButton.addEventListener('click', () => {
        chatMessages.replaceChildren();
        conversation.length = 0;
        appendChatMessage('assistant', 'Xin chào! Hãy hỏi tôi về chính sách hoặc quy trình nhân sự.');
    });
    loadGeminiStatus();
    loadAnalyticsConsent();
    loadChatConsent();
})();
