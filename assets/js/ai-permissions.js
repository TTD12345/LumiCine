(function () {
    'use strict';

    const config = window.lumiCineAiConfig || {};
    const userSelect = document.getElementById('ai-user-select');
    const saveButton = document.getElementById('save-ai-overrides');
    const permissionChecks = Array.from(document.querySelectorAll('.ai-permission-check'));
    let effectivePermissions = [];
    let overrides = [];

    async function request(resource, options) {
        const settings = Object.assign({
            headers: {
                'Accept': 'application/json',
                'X-CSRF-Token': config.csrfToken
            },
            credentials: 'same-origin'
        }, options || {});
        const response = await fetch(`${config.url}&resource=${encodeURIComponent(resource)}`, settings);
        const body = await response.json();
        if (!response.ok) {
            throw new Error(body.error || 'Yêu cầu AI không hợp lệ.');
        }
        return body;
    }

    async function loadUser(userId) {
        if (!userId) {
            permissionChecks.forEach(check => { check.checked = false; });
            saveButton.disabled = true;
            return;
        }
        const data = await request(`permissions&userId=${encodeURIComponent(userId)}`);
        effectivePermissions = data.effective || [];
        overrides = data.overrides || [];
        const overrideMap = Object.fromEntries(overrides.map(item => [item.code, item.effect]));
        permissionChecks.forEach(check => {
            check.checked = effectivePermissions.includes(check.value);
            check.dataset.wasChecked = check.checked ? '1' : '0';
            check.dataset.override = overrideMap[check.value] || '';
        });
        saveButton.disabled = false;
    }

    userSelect.addEventListener('change', function () {
        loadUser(this.value).catch(error => window.alert(error.message));
    });

    saveButton.addEventListener('click', async function () {
        const userId = Number(userSelect.value);
        if (!userId) return;
        saveButton.disabled = true;
        try {
            for (const check of permissionChecks) {
                const checked = check.checked;
                const wasChecked = check.dataset.wasChecked === '1';
                const override = check.dataset.override || '';
                if (checked && !wasChecked && override !== 'grant') {
                    await request('permissions', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': config.csrfToken },
                        body: JSON.stringify({ operation: 'permission', userId, permissionCode: check.value, effect: 'grant' })
                    });
                } else if (!checked && wasChecked) {
                    await request('permissions', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': config.csrfToken },
                        body: JSON.stringify({ operation: 'permission', userId, permissionCode: check.value, effect: 'deny' })
                    });
                }
            }
            await loadUser(String(userId));
        } catch (error) {
            window.alert(error.message);
        } finally {
            saveButton.disabled = !userId;
        }
    });
})();
