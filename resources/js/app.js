import './echo';

/**
 * Tiny helpers shared by every page. No framework needed.
 *
 *  - data-dropdown="id"   on a button toggles the element with that id
 *  - data-confirm="text"  on a form asks before submitting
 *  - window.moodie.fetchJson(url, options) adds CSRF + socket id headers
 */

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-dropdown]');
    const panels = document.querySelectorAll('[data-dropdown-panel]');

    if (toggle) {
        const panel = document.getElementById(toggle.dataset.dropdown);
        const willOpen = panel?.hidden;
        panels.forEach((p) => (p.hidden = true));
        if (panel) panel.hidden = !willOpen;
        toggle.setAttribute('aria-expanded', String(Boolean(willOpen)));
        return;
    }

    if (!event.target.closest('[data-dropdown-panel]')) {
        panels.forEach((p) => (p.hidden = true));
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        document.querySelectorAll('[data-dropdown-panel]').forEach((p) => (p.hidden = true));
    }
});

document.addEventListener('submit', (event) => {
    const message = event.target.dataset?.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

async function fetchJson(url, options = {}) {
    const headers = {
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
        ...(options.headers ?? {}),
    };

    const socketId = window.Echo?.socketId?.();
    if (socketId) headers['X-Socket-ID'] = socketId;

    if (options.body && !(options.body instanceof FormData) && typeof options.body !== 'string') {
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(options.body);
    }

    const response = await fetch(url, { credentials: 'same-origin', ...options, headers });
    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const firstError = data.errors ? Object.values(data.errors)[0]?.[0] : null;
        const error = new Error(firstError || data.message || `Request failed (${response.status})`);
        error.status = response.status;
        error.data = data;
        throw error;
    }

    return data;
}

window.moodie = { fetchJson, csrfToken };
