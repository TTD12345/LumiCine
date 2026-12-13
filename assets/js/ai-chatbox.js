(function () {
    'use strict';

    const widget = document.getElementById('ai-chat-widget');
    if (!widget) return;

    const config = {
        apiUrl: widget.dataset.apiUrl || '',
        csrfToken: widget.dataset.csrfToken || ''
    };
    const launcher = document.getElementById('ai-chat-launcher');
    const panel = document.getElementById('ai-chat-panel');
    const closeButton = document.getElementById('ai-chat-close');
    const clearButton = document.getElementById('ai-chat-clear');
    const messages = document.getElementById('ai-chat-messages');
    const form = document.getElementById('ai-chat-form');
    const input = document.getElementById('ai-chat-input');
    const sendButton = document.getElementById('ai-chat-send');
    const consentCard = document.getElementById('ai-chat-privacy');
    const consentButton = document.getElementById('ai-chat-consent');
    const statusNode = document.getElementById('ai-chat-status');
    const suggestions = Array.from(widget.querySelectorAll('[data-ai-question]'));
    const conversation = [];
    let consentGranted = false;
    let busy = false;

    function apiUrl(resource) {
        const url = new URL(config.apiUrl, window.location.href);
        url.searchParams.set('resource', resource);
        return url.toString();
    }

    async function request(resource, options) {
        const settings = Object.assign({
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-CSRF-Token': config.csrfToken
            }
        }, options || {});
        const response = await fetch(apiUrl(resource), settings);
        let body;
        try {
            body = await response.json();
        } catch (error) {
            throw new Error('Máy chủ trả về phản hồi không hợp lệ.');
        }
        if (!response.ok) {
            const failure = new Error(body.error || 'Không thể xử lý câu hỏi.');
            failure.status = response.status;
            failure.consentRequired = body.consent_required || null;
            throw failure;
        }
        return body;
    }

    function showStatus(message) {
        statusNode.textContent = message;
        statusNode.hidden = !message;
    }

    function scrollToLatest() {
        messages.scrollTop = messages.scrollHeight;
    }

    function addMessage(role, text, source, pending) {
        const article = document.createElement('article');
        article.className = `ai-chat-message ${role === 'user' ? 'ai-chat-message-user' : 'ai-chat-message-assistant'}`;
        if (pending) article.classList.add('ai-chat-message-pending');

        const paragraph = document.createElement('p');
        paragraph.textContent = text;
        article.appendChild(paragraph);
        if (source) {
            const note = document.createElement('small');
            note.textContent = `Nguồn: ${source}`;
            article.appendChild(note);
        }
        messages.appendChild(article);
        scrollToLatest();
        return paragraph;
    }

    function updateSendState() {
        sendButton.disabled = busy || !consentGranted || input.value.trim() === '';
        input.disabled = busy;
        consentButton.disabled = busy;
    }

    function setConsent(granted) {
        consentGranted = granted;
        consentButton.textContent = granted ? 'Thu hồi đồng ý' : 'Đồng ý';
        consentButton.setAttribute('aria-pressed', granted ? 'true' : 'false');
        consentButton.classList.toggle('is-granted', granted);
        updateSendState();
    }

    async function loadConsent() {
        try {
            const status = await request('status');
            if (!Array.isArray(status.permissions) || !status.permissions.includes('ai.chat.use')) {
                showStatus('Tài khoản không còn quyền sử dụng trợ lý AI.');
                launcher.disabled = true;
                sendButton.disabled = true;
                return;
            }
            setConsent(Boolean(status.consent && status.consent.ai_chat));
            showStatus('');
        } catch (error) {
            setConsent(false);
            showStatus(error.message);
            consentButton.disabled = true;
        }
    }

    async function toggleConsent() {
        consentButton.disabled = true;
        showStatus('');
        try {
            const nextConsent = !consentGranted;
            await request('consent', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': config.csrfToken
                },
                body: JSON.stringify({ purpose: 'ai_chat', granted: nextConsent })
            });
            setConsent(nextConsent);
            if (!nextConsent) {
                conversation.length = 0;
                messages.replaceChildren();
                addMessage('assistant', 'Đã thu hồi đồng ý. Bạn cần đồng ý lại trước khi trò chuyện.');
            }
        } catch (error) {
            showStatus(error.message);
        } finally {
            consentButton.disabled = false;
            updateSendState();
        }
    }

    async function sendQuestion(question) {
        const text = (question || input.value).trim();
        if (!text || busy) return;
        if (!consentGranted) {
            showStatus('Hãy đọc thông tin quyền riêng tư và đồng ý trước khi gửi câu hỏi.');
            return;
        }

        input.value = '';
        input.style.height = '';
        showStatus('');
        conversation.push({ role: 'user', text: text });
        addMessage('user', text);
        const answerNode = addMessage('assistant', 'Đang tra cứu…', null, true);
        busy = true;
        updateSendState();

        try {
            const data = await request('chat', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': config.csrfToken
                },
                body: JSON.stringify({ question: text })
            });
            answerNode.textContent = data.reply;
            const article = answerNode.parentElement;
            article.classList.remove('ai-chat-message-pending');
            if (data.source) {
                const note = document.createElement('small');
                note.textContent = `Nguồn: ${data.source}`;
                article.appendChild(note);
            }
            conversation.push({ role: 'assistant', text: data.reply });
        } catch (error) {
            answerNode.textContent = error.message;
            answerNode.parentElement.classList.remove('ai-chat-message-pending');
            if (error.consentRequired === 'ai_chat') {
                setConsent(false);
            }
            if (error.status === 401) {
                showStatus('Phiên đăng nhập đã hết hạn. Hãy đăng nhập lại để tiếp tục.');
            }
        } finally {
            busy = false;
            updateSendState();
            input.focus();
            scrollToLatest();
        }
    }

    function setOpen(open) {
        panel.hidden = !open;
        launcher.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            loadConsent();
            input.focus();
        } else {
            launcher.focus();
        }
    }

    launcher.addEventListener('click', () => setOpen(panel.hidden));
    closeButton.addEventListener('click', () => setOpen(false));
    clearButton.addEventListener('click', () => {
        conversation.length = 0;
        messages.replaceChildren();
        addMessage('assistant', 'Xin chào! Bạn muốn tra cứu thông tin nào?');
    });
    consentButton.addEventListener('click', toggleConsent);
    form.addEventListener('submit', event => {
        event.preventDefault();
        sendQuestion(input.value);
    });
    input.addEventListener('input', () => {
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, 110)}px`;
        updateSendState();
    });
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            sendQuestion(input.value);
        }
    });
    suggestions.forEach(button => {
        button.addEventListener('click', () => sendQuestion(button.dataset.aiQuestion));
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !panel.hidden) setOpen(false);
    });
    updateSendState();
})();
