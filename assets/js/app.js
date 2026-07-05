(function () {
    'use strict';

    function csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function showToast(message, type = 'info') {
        const container = document.getElementById('toastContainer');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `toast text-bg-light toast-${type}`;
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', 'assertive');
        toast.setAttribute('aria-atomic', 'true');
        toast.innerHTML = `<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>`;
        toast.querySelector('.toast-body').textContent = message;
        container.appendChild(toast);

        const instance = new bootstrap.Toast(toast, { delay: 4200 });
        toast.addEventListener('hidden.bs.toast', () => toast.remove());
        instance.show();
    }

    async function apiPost(url, data = {}) {
        const form = data instanceof FormData ? data : new FormData();
        if (!(data instanceof FormData)) {
            Object.entries(data).forEach(([key, value]) => form.append(key, value));
        }
        if (!form.has('csrf_token')) {
            form.append('csrf_token', csrfToken());
        }

        const response = await fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrfToken(), 'Accept': 'application/json' },
            body: form,
        });
        const payload = await response.json().catch(() => ({ success: false, message: 'Invalid server response.' }));
        if (!response.ok && payload.success !== false) {
            payload.success = false;
            payload.message = payload.message || 'Request failed.';
        }
        return payload;
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>'"]/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;' }[char]));
    }

    async function setDarkMode(enabled) {
        document.documentElement.setAttribute('data-bs-theme', enabled ? 'dark' : 'light');
        return apiPost('api/preferences.php', { action: 'set_dark_mode', enabled: enabled ? '1' : '0' });
    }

    window.showToast = showToast;
    window.apiPost = apiPost;
    window.escapeHtml = escapeHtml;
    window.csrfToken = csrfToken;

    document.addEventListener('DOMContentLoaded', () => {
        (window.initialToasts || []).forEach((toast) => showToast(toast.message, toast.type));

        const darkModeToggle = document.getElementById('darkModeToggle');
        darkModeToggle?.addEventListener('change', async () => {
            const enabled = darkModeToggle.checked;
            darkModeToggle.disabled = true;
            const result = await setDarkMode(enabled).catch(() => ({ success: false, message: 'Unable to save dark mode preference.' }));
            darkModeToggle.disabled = false;
            if (!result.success) {
                darkModeToggle.checked = !enabled;
                document.documentElement.setAttribute('data-bs-theme', darkModeToggle.checked ? 'dark' : 'light');
                showToast(result.message || 'Unable to save dark mode preference.', 'error');
            }
        });
    });
}());
