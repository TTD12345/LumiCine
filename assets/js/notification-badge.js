(() => {
    'use strict';

    const button = document.querySelector('.notification-button');
    const indicator = document.getElementById('notification-indicator');
    if (!button || !indicator || typeof window.lumiCineApi !== 'function') return;

    if (!document.querySelector('link[href*="notifications.css"]')) {
        const stylesheet = document.createElement('link');
        stylesheet.rel = 'stylesheet';
        stylesheet.href = 'assets/css/notifications.css?v=20261204';
        document.head.append(stylesheet);
    }

    const wrapper = document.createElement('div');
    wrapper.className = 'notification-control';
    const dropdown = document.createElement('section');
    dropdown.className = 'notification-dropdown';
    dropdown.id = 'notification-dropdown';
    dropdown.hidden = true;
    dropdown.setAttribute('role', 'dialog');
    dropdown.setAttribute('aria-label', 'Thông báo mới nhất');
    dropdown.innerHTML = '<div class="notification-dropdown-heading"><strong>Thông báo mới nhất</strong></div>'
        + '<div class="notification-dropdown-list" aria-live="polite"></div>'
        + '<a class="notification-dropdown-all" href=""></a>';
    button.parentNode.insertBefore(wrapper, button);
    wrapper.append(button, dropdown);

    const list = dropdown.querySelector('.notification-dropdown-list');
    const allLink = dropdown.querySelector('.notification-dropdown-all');
    allLink.href = button.dataset.notificationUrl || '?action=notifications';
    allLink.textContent = 'Xem tất cả thông báo';
    let previousCount = null;
    let loadingList = false;

    const iconFor = (type) => {
        if (type.startsWith('schedule')) return 'bi-calendar2-week';
        if (type.startsWith('overtime')) return 'bi-clock-history';
        if (type.startsWith('leave')) return 'bi-calendar2-minus';
        if (type.startsWith('attendance')) return 'bi-fingerprint';
        return 'bi-info-circle';
    };
    const safePath = (value) => {
        if (typeof value !== 'string' || !value.startsWith('?action=')) return '?action=notifications';
        return value;
    };
    const formatDate = (value) => {
        const date = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return '';
        return new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short' }).format(date);
    };
    const updateCount = async () => {
        try {
            const result = await window.lumiCineApi('notification-count');
            const count = Number(result.count);
            if (!Number.isInteger(count) || count < 0) {
                throw new Error('Số lượng thông báo không hợp lệ.');
            }
            indicator.textContent = count > 99 ? '99+' : String(count);
            indicator.hidden = count === 0;
            button.setAttribute('aria-label', count > 0 ? `Thông báo, ${count} mục chưa đọc` : 'Thông báo');
            if (previousCount !== null && count > previousCount) {
                const region = document.querySelector('.toast-region, #toast-container');
                if (region) {
                    const toast = document.createElement('div');
                    toast.className = 'notification-arrival-toast';
                    const newCount = count - previousCount;
                    toast.textContent = newCount === 1
                        ? 'Bạn có thông báo mới.'
                        : `Bạn có ${newCount} thông báo mới.`;
                    region.append(toast);
                    window.setTimeout(() => toast.remove(), 5000);
                }
                if (!dropdown.hidden) loadLatest();
            }
            previousCount = count;
        } catch (error) {
            console.error('Không thể cập nhật số lượng thông báo:', error);
        }
    };
    const loadLatest = async () => {
        if (loadingList) return;
        loadingList = true;
        list.replaceChildren();
        const loading = document.createElement('p');
        loading.className = 'notification-dropdown-state';
        loading.textContent = 'Đang tải...';
        list.append(loading);
        try {
            const result = await window.lumiCineApi('notifications', {
                query: { limit: 5, page: 1 },
            });
            list.replaceChildren();
            if (!result.notifications || result.notifications.length === 0) {
                const empty = document.createElement('p');
                empty.className = 'notification-dropdown-state';
                empty.textContent = 'Bạn chưa có thông báo nào.';
                list.append(empty);
                return;
            }
            result.notifications.forEach((notification) => {
                const link = document.createElement('a');
                link.className = `notification-dropdown-item${Number(notification.unread) ? ' is-unread' : ''}`;
                link.href = safePath(notification.url);
                const icon = document.createElement('i');
                icon.className = `bi ${iconFor(String(notification.type || ''))}`;
                icon.setAttribute('aria-hidden', 'true');
                const content = document.createElement('span');
                content.className = 'notification-dropdown-copy';
                const title = document.createElement('strong');
                title.textContent = notification.title;
                const message = document.createElement('span');
                message.textContent = notification.message;
                const timestamp = document.createElement('small');
                timestamp.textContent = formatDate(notification.created_at);
                const status = document.createElement('small');
                status.className = 'notification-dropdown-status';
                status.textContent = Number(notification.unread) ? 'Chưa đọc' : 'Đã đọc';
                content.append(title, message, timestamp, status);
                link.append(icon, content);
                link.addEventListener('click', async (event) => {
                    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                    event.preventDefault();
                    if (Number(notification.unread)) {
                        try {
                            await window.lumiCineApi('notifications', {
                                method: 'POST',
                                body: { operation: 'mark-read', id: Number(notification.id) },
                            });
                        } catch (error) {
                            console.error('Không thể đánh dấu thông báo đã đọc:', error);
                        }
                    }
                    window.location.assign(link.href);
                });
                list.append(link);
            });
        } catch (error) {
            list.replaceChildren();
            const failure = document.createElement('p');
            failure.className = 'notification-dropdown-state is-error';
            failure.textContent = error instanceof Error ? error.message : 'Không thể tải thông báo.';
            list.append(failure);
        } finally {
            loadingList = false;
        }
    };

    button.setAttribute('aria-haspopup', 'dialog');
    button.setAttribute('aria-controls', dropdown.id);
    button.setAttribute('aria-expanded', 'false');
    button.addEventListener('click', () => {
        dropdown.hidden = !dropdown.hidden;
        button.setAttribute('aria-expanded', String(!dropdown.hidden));
        if (!dropdown.hidden) {
            loadLatest();
            updateCount();
        }
    });
    document.addEventListener('click', (event) => {
        if (!wrapper.contains(event.target)) {
            dropdown.hidden = true;
            button.setAttribute('aria-expanded', 'false');
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !dropdown.hidden) {
            dropdown.hidden = true;
            button.setAttribute('aria-expanded', 'false');
            button.focus();
        }
    });

    updateCount();
    window.setInterval(updateCount, 5000);
    window.addEventListener('focus', updateCount);
    window.addEventListener('lumicine:notifications-read', updateCount);
    window.addEventListener('lumicine:notifications-changed', updateCount);
})();
