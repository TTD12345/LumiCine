(() => {
    'use strict';

    const list = document.getElementById('notification-list');
    if (!list || typeof window.lumiCineApi !== 'function') return;

    const typeFilter = document.getElementById('notification-type');
    const statusFilter = document.getElementById('notification-status');
    const searchInput = document.getElementById('notification-search');
    const totalLabel = document.getElementById('notification-total');
    const pages = document.getElementById('notification-pages');
    const markAllButton = document.getElementById('mark-all-read');
    const confirmDialog = document.getElementById('notification-confirm');
    const confirmDeleteButton = document.getElementById('confirm-delete');
    const typeNames = {
        schedule: 'Phân ca',
        overtime: 'Tăng ca',
        leave: 'Nghỉ phép',
        attendance: 'Chấm công',
        system: 'Hệ thống',
    };
    const icons = {
        schedule: 'bi-calendar2-week',
        overtime: 'bi-clock-history',
        leave: 'bi-calendar2-minus',
        attendance: 'bi-fingerprint',
        system: 'bi-info-circle',
    };
    let currentPage = 1;
    let pageCount = 1;
    let pendingDeleteId = null;
    let searchTimer = null;

    const categoryFor = (type) => {
        if (type.startsWith('schedule')) return 'schedule';
        if (type.startsWith('overtime')) return 'overtime';
        if (type.startsWith('leave')) return 'leave';
        if (type.startsWith('attendance')) return 'attendance';
        return 'system';
    };
    const safePath = (value) => {
        if (typeof value !== 'string' || !value.startsWith('?action=')) return '?action=notifications';
        return value;
    };
    const formatDateTime = (value) => {
        const date = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return String(value || '');
        return new Intl.DateTimeFormat('vi-VN', {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(date);
    };
    const setState = (message, isError = false) => {
        list.replaceChildren();
        const state = document.createElement('p');
        state.className = `notification-state${isError ? ' is-error' : ''}`;
        state.textContent = message;
        list.append(state);
    };
    const changePage = (page) => {
        currentPage = page;
        loadNotifications();
    };
    const renderPages = () => {
        pages.replaceChildren();
        const previous = document.createElement('button');
        previous.type = 'button';
        previous.className = 'notification-page-button';
        previous.textContent = '‹';
        previous.setAttribute('aria-label', 'Trang trước');
        previous.disabled = currentPage <= 1;
        previous.addEventListener('click', () => changePage(currentPage - 1));
        pages.append(previous);

        const first = Math.max(1, currentPage - 2);
        const last = Math.min(pageCount, currentPage + 2);
        for (let page = first; page <= last; page += 1) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'notification-page-button';
            button.textContent = String(page);
            if (page === currentPage) button.setAttribute('aria-current', 'page');
            button.addEventListener('click', () => changePage(page));
            pages.append(button);
        }

        const next = document.createElement('button');
        next.type = 'button';
        next.className = 'notification-page-button';
        next.textContent = '›';
        next.setAttribute('aria-label', 'Trang sau');
        next.disabled = currentPage >= pageCount;
        next.addEventListener('click', () => changePage(currentPage + 1));
        pages.append(next);
    };
    const updateBadge = () => window.dispatchEvent(new Event('lumicine:notifications-read'));
    const markRead = async (id) => {
        await window.lumiCineApi('notifications', {
            method: 'POST',
            body: { operation: 'mark-read', id },
        });
        updateBadge();
        await loadNotifications();
    };
    const renderNotification = (notification) => {
        const category = categoryFor(String(notification.type || ''));
        const entry = document.createElement('article');
        entry.className = `notification-entry${Number(notification.unread) ? ' is-unread' : ''}`;
        const icon = document.createElement('span');
        icon.className = `notification-entry-icon ${category}`;
        const iconElement = document.createElement('i');
        iconElement.className = `bi ${icons[category]}`;
        iconElement.setAttribute('aria-hidden', 'true');
        icon.append(iconElement);

        const copy = document.createElement('div');
        copy.className = 'notification-entry-copy';
        const title = document.createElement('strong');
        title.textContent = notification.title;
        const type = document.createElement('small');
        type.textContent = `${typeNames[category]} · ${Number(notification.unread) ? 'Chưa đọc' : 'Đã đọc'}`;
        const message = document.createElement('p');
        message.textContent = notification.message;
        const timestamp = document.createElement('small');
        timestamp.textContent = formatDateTime(notification.created_at);
        copy.append(title, type, message, timestamp);

        const actions = document.createElement('div');
        actions.className = 'notification-entry-actions';
        if (Number(notification.unread)) {
            const readButton = document.createElement('button');
            readButton.type = 'button';
            readButton.className = 'notification-mark-read';
            readButton.setAttribute('aria-label', 'Đánh dấu đã đọc');
            readButton.title = 'Đánh dấu đã đọc';
            readButton.innerHTML = '<i class="bi bi-check2" aria-hidden="true"></i>';
            readButton.addEventListener('click', async () => {
                readButton.disabled = true;
                try {
                    await markRead(Number(notification.id));
                } catch (error) {
                    readButton.disabled = false;
                    window.alert(error instanceof Error ? error.message : 'Không thể đánh dấu đã đọc.');
                }
            });
            actions.append(readButton);
        }
        const deleteButton = document.createElement('button');
        deleteButton.type = 'button';
        deleteButton.className = 'notification-delete';
        deleteButton.setAttribute('aria-label', 'Xóa thông báo');
        deleteButton.title = 'Xóa thông báo';
        deleteButton.innerHTML = '<i class="bi bi-trash3" aria-hidden="true"></i>';
        deleteButton.addEventListener('click', () => {
            pendingDeleteId = Number(notification.id);
            confirmDialog.showModal();
        });
        actions.append(deleteButton);

        if (notification.url) {
            const openLink = document.createElement('a');
            openLink.href = safePath(notification.url);
            openLink.setAttribute('aria-label', 'Mở nội dung liên quan');
            openLink.title = 'Mở nội dung liên quan';
            openLink.innerHTML = '<i class="bi bi-arrow-up-right" aria-hidden="true"></i>';
            openLink.addEventListener('click', async (event) => {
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
                window.location.assign(openLink.href);
            });
            actions.append(openLink);
        }
        entry.append(icon, copy, actions);
        return entry;
    };
    const loadNotifications = async () => {
        setState('Đang tải thông báo...');
        totalLabel.textContent = '';
        pages.replaceChildren();
        try {
            const result = await window.lumiCineApi('notifications', {
                query: {
                    type: typeFilter.value,
                    status: statusFilter.value,
                    search: searchInput.value.trim(),
                    page: currentPage,
                    perPage: 20,
                },
            });
            pageCount = Number(result.pages) || 1;
            if (currentPage > pageCount) {
                currentPage = pageCount;
                return loadNotifications();
            }
            list.replaceChildren();
            if (!result.notifications || result.notifications.length === 0) {
                setState('Không có thông báo phù hợp với bộ lọc.');
            } else {
                result.notifications.forEach((notification) => list.append(renderNotification(notification)));
            }
            totalLabel.textContent = `Hiển thị ${result.total === 0 ? 0 : (currentPage - 1) * result.perPage + 1}–${Math.min(currentPage * result.perPage, result.total)} trong ${result.total} thông báo`;
            renderPages();
        } catch (error) {
            setState(error instanceof Error ? error.message : 'Không thể tải thông báo.', true);
        }
    };

    typeFilter.addEventListener('change', () => {
        currentPage = 1;
        loadNotifications();
    });
    statusFilter.addEventListener('change', () => {
        currentPage = 1;
        loadNotifications();
    });
    searchInput.addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => {
            currentPage = 1;
            loadNotifications();
        }, 250);
    });
    markAllButton.addEventListener('click', async () => {
        markAllButton.disabled = true;
        try {
            await window.lumiCineApi('notifications', {
                method: 'POST',
                body: { operation: 'mark-all-read' },
            });
            updateBadge();
            await loadNotifications();
        } catch (error) {
            window.alert(error instanceof Error ? error.message : 'Không thể đánh dấu tất cả đã đọc.');
        } finally {
            markAllButton.disabled = false;
        }
    });
    confirmDeleteButton.addEventListener('click', async (event) => {
        event.preventDefault();
        if (pendingDeleteId === null) return;
        confirmDeleteButton.disabled = true;
        try {
            await window.lumiCineApi('notifications', {
                method: 'POST',
                body: { operation: 'delete', id: pendingDeleteId },
            });
            pendingDeleteId = null;
            confirmDialog.close();
            updateBadge();
            await loadNotifications();
        } catch (error) {
            window.alert(error instanceof Error ? error.message : 'Không thể xóa thông báo.');
        } finally {
            confirmDeleteButton.disabled = false;
        }
    });

    loadNotifications();
})();
