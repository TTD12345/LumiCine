(() => {
    'use strict';

    const tokenInput = document.getElementById('activation-token');
    if (!tokenInput) return;

    const token = tokenInput.value || new URLSearchParams(window.location.hash.slice(1)).get('token') || '';
    const validToken = /^[a-f0-9]{64}$/.test(token);
    if (validToken) {
        tokenInput.value = token;
    } else {
        document.getElementById('activation-link-error').hidden = false;
        document.getElementById('activate-account-submit').disabled = true;
    }
    window.history.replaceState(null, '', `${window.location.pathname}${window.location.search}`);
})();
