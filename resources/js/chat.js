/**
 * Class chat (FR-36 to FR-38).
 * Renders messages, sends new ones, and listens on private channel "course.{id}.chat" for live changes.
 * All user text is escaped before it touches innerHTML.
 */

const root = document.getElementById('chat');

if (root) {
    const cfg = {
        courseId: Number(root.dataset.courseId),
        userId: Number(root.dataset.userId),
        canModerate: root.dataset.canModerate === '1',
        storeUrl: root.dataset.storeUrl,
        messagesUrl: root.dataset.messagesUrl,
        readUrl: root.dataset.readUrl,
        baseUrl: root.dataset.baseUrl,
        maxBytes: Number(root.dataset.maxKb) * 1024,
    };
    const t = JSON.parse(document.getElementById('chat-i18n').textContent);
    const initial = JSON.parse(document.getElementById('chat-data').textContent);

    const els = {
        scroll: document.getElementById('chat-scroll'),
        list: document.getElementById('chat-list'),
        empty: document.getElementById('chat-empty'),
        loadMore: document.getElementById('chat-load-more'),
        form: document.getElementById('chat-form'),
        input: document.getElementById('chat-input'),
        send: document.getElementById('chat-send'),
        file: document.getElementById('chat-file'),
        filePreview: document.getElementById('chat-file-preview'),
        fileName: document.getElementById('chat-file-name'),
        fileClear: document.getElementById('chat-file-clear'),
        error: document.getElementById('chat-error'),
        pinned: document.getElementById('chat-pinned'),
        pinnedList: document.getElementById('chat-pinned-list'),
        status: document.getElementById('chat-status'),
    };

    /** id => message object, in display order via `order`. */
    const messages = new Map();
    let order = [];
    let hasMore = root.dataset.hasMore === '1';
    let newBelow = 0;

    // ---- Rendering ------------------------------------------------------

    const escapeHtml = (text) =>
        String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    const linkify = (escaped) =>
        escaped.replace(/\bhttps?:\/\/[^\s<]+[^\s<.,;:!?)\]'"]/g, (url) => `<a href="${url}" target="_blank" rel="noopener noreferrer">${url}</a>`);

    const formatSize = (bytes) => (bytes > 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

    function canEdit(m) {
        return m.user.id === cfg.userId && !m.is_deleted;
    }
    function canDelete(m) {
        return !m.is_deleted && (m.user.id === cfg.userId || cfg.canModerate);
    }

    function avatarHtml(user) {
        return user.avatar_url
            ? `<img src="${escapeHtml(user.avatar_url)}" alt="" class="h-7 w-7 shrink-0 rounded-full object-cover">`
            : `<span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-ios-fill text-[11px] font-semibold text-ios-secondary">${escapeHtml(user.initials)}</span>`;
    }

    function roleBadge(user) {
        if (user.role === 'lecturer') return `<span class="badge badge-indigo">${escapeHtml(t.lecturer)}</span>`;
        if (user.role === 'admin') return `<span class="badge badge-gray">${escapeHtml(t.admin)}</span>`;
        return '';
    }

    function fileHtml(file, mine) {
        if (!file) return '';
        if (file.is_image) {
            return `<a href="${escapeHtml(file.url)}" target="_blank" rel="noopener" class="mt-1 block"><img src="${escapeHtml(file.url)}" alt="${escapeHtml(file.name)}" loading="lazy" class="max-h-56 rounded-[10px] object-cover"></a>`;
        }
        const tone = mine ? 'bg-white/20 text-white' : 'bg-ios-fill-soft text-ios-label';
        return `<a href="${escapeHtml(file.url)}" class="mt-1 flex items-center gap-2 rounded-[8px] px-2.5 py-2 no-underline ${tone}">
            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Zm0 0v5h5"/></svg>
            <span class="min-w-0"><span class="block truncate text-[14px] font-medium">${escapeHtml(file.name)}</span><span class="text-[11px] opacity-75">${file.size ? formatSize(file.size) : ''}</span></span></a>`;
    }

    function actionsHtml(m) {
        const buttons = [];
        if (cfg.canModerate && !m.is_deleted) buttons.push(`<button type="button" data-act="pin" class="hover:text-ios-blue">${escapeHtml(m.is_pinned ? t.unpin : t.pin)}</button>`);
        if (canEdit(m) && m.body !== null) buttons.push(`<button type="button" data-act="edit" class="hover:text-ios-blue">${escapeHtml(t.edit)}</button>`);
        if (canDelete(m)) buttons.push(`<button type="button" data-act="delete" class="hover:text-ios-red">${escapeHtml(t.delete)}</button>`);
        if (!buttons.length) return '';
        return `<span class="chat-actions hidden gap-2 text-ios-tertiary group-hover:inline-flex group-focus-within:inline-flex">${buttons.join('')}</span>`;
    }

    function rowHtml(m, showHeader) {
        const mine = m.user.id === cfg.userId;
        const bubble = m.is_deleted
            ? `<div class="chat-bubble">${escapeHtml(t.deleted)}</div>`
            : `<div class="chat-bubble">${m.body ? linkify(escapeHtml(m.body)) : ''}${fileHtml(m.file, mine)}</div>`;
        const meta = `<div class="mt-0.5 flex items-center gap-2 px-1 text-[11px] text-ios-tertiary ${mine ? 'justify-end' : ''}">
            ${m.is_pinned ? '<span title="pinned">📌</span>' : ''}<span>${escapeHtml(m.time)}</span>${m.edited && !m.is_deleted ? `<span>· ${escapeHtml(t.edited)}</span>` : ''}${actionsHtml(m)}</div>`;

        if (mine) {
            return `<div class="flex flex-col items-end">${bubble}${meta}</div>`;
        }
        return `<div class="flex items-end gap-2">
            <div class="w-7 shrink-0">${showHeader ? avatarHtml(m.user) : ''}</div>
            <div class="flex min-w-0 flex-1 flex-col items-start">
                ${showHeader ? `<div class="mb-0.5 flex items-center gap-1.5 px-1 text-[12px] font-medium text-ios-secondary">${escapeHtml(m.user.name)} ${roleBadge(m.user)}</div>` : ''}
                ${bubble}${meta}
            </div></div>`;
    }

    /** Re-render the whole list. Message counts are small (pages of 50), so this stays fast and simple. */
    function render({ keepScroll = false } = {}) {
        const prevHeight = els.scroll.scrollHeight;
        const prevTop = els.scroll.scrollTop;

        let html = '';
        let lastDate = null;
        let prev = null;
        for (const id of order) {
            const m = messages.get(id);
            if (m.date !== lastDate) {
                html += `<li class="py-2 text-center"><span class="rounded-full bg-ios-fill px-2.5 py-0.5 text-[11px] font-medium text-ios-secondary">${escapeHtml(m.date)}</span></li>`;
                lastDate = m.date;
                prev = null;
            }
            const sameAuthor = prev && prev.user.id === m.user.id && new Date(m.created_at) - new Date(prev.created_at) < 5 * 60 * 1000;
            const cls = m.user.id === cfg.userId ? 'chat-mine' : 'chat-theirs';
            html += `<li data-id="${m.id}" class="group ${cls} ${m.is_deleted ? 'chat-deleted' : ''} ${sameAuthor ? '-mt-1' : ''}" tabindex="-1">${rowHtml(m, !sameAuthor)}</li>`;
            prev = m;
        }
        els.list.innerHTML = html;
        els.empty.hidden = order.length > 0;
        els.loadMore.hidden = !hasMore;

        if (keepScroll) {
            els.scroll.scrollTop = prevTop + (els.scroll.scrollHeight - prevHeight);
        }
        renderPinned();
    }

    function renderPinned() {
        const pinned = [...messages.values()].filter((m) => m.is_pinned && !m.is_deleted);
        // Pinned messages older than the loaded page come from the initial payload.
        for (const p of initial.pinned) {
            if (!messages.has(p.id) && p.is_pinned) pinned.push(p);
        }
        els.pinned.hidden = pinned.length === 0;
        els.pinnedList.innerHTML = pinned
            .map((m) => `<li class="truncate"><button type="button" data-jump="${m.id}" class="text-left hover:underline"><span class="font-medium">${escapeHtml(m.user.name)}:</span> ${escapeHtml(m.body ?? m.file?.name ?? '')}</button></li>`)
            .join('');
    }

    function upsert(m, { prepend = false } = {}) {
        const exists = messages.has(m.id);
        messages.set(m.id, m);
        if (!exists) {
            if (prepend) order.unshift(m.id);
            else order.push(m.id);
            order.sort((a, b) => a - b);
        }
        // Keep the pinned list in sync for messages outside the loaded page.
        const i = initial.pinned.findIndex((p) => p.id === m.id);
        if (i >= 0) initial.pinned[i] = m;
        else if (m.is_pinned) initial.pinned.push(m);
        return !exists;
    }

    // ---- Scrolling & read state -------------------------------------------

    const nearBottom = () => els.scroll.scrollHeight - els.scroll.scrollTop - els.scroll.clientHeight < 120;
    const scrollToBottom = () => (els.scroll.scrollTop = els.scroll.scrollHeight);

    let readTimer = null;
    function markRead() {
        clearTimeout(readTimer);
        readTimer = setTimeout(() => {
            const lastId = order[order.length - 1];
            if (lastId) window.moodie.fetchJson(cfg.readUrl, { method: 'POST', body: { last_id: lastId } }).catch(() => {});
        }, 600);
    }

    const newPill = document.createElement('button');
    newPill.type = 'button';
    newPill.className = 'btn btn-primary btn-sm absolute bottom-24 left-1/2 z-10 -translate-x-1/2 shadow-lg';
    newPill.hidden = true;
    root.style.position = 'relative';
    root.appendChild(newPill);
    newPill.addEventListener('click', () => {
        scrollToBottom();
        newBelow = 0;
        newPill.hidden = true;
        markRead();
    });
    els.scroll.addEventListener('scroll', () => {
        if (nearBottom() && newBelow) {
            newBelow = 0;
            newPill.hidden = true;
            markRead();
        }
    });

    // ---- Sending ------------------------------------------------------------

    function showError(message) {
        els.error.textContent = message;
        els.error.hidden = !message;
    }

    function autosize() {
        els.input.style.height = 'auto';
        els.input.style.height = `${Math.min(els.input.scrollHeight, 160)}px`;
    }

    els.input.addEventListener('input', autosize);
    els.input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
            e.preventDefault();
            els.form.requestSubmit();
        }
    });

    els.file.addEventListener('change', () => {
        const f = els.file.files[0];
        if (f && f.size > cfg.maxBytes) {
            showError(t.tooBig);
            els.file.value = '';
        } else {
            showError('');
        }
        els.filePreview.hidden = !els.file.files[0];
        els.fileName.textContent = els.file.files[0]?.name ?? '';
    });
    els.fileClear.addEventListener('click', () => {
        els.file.value = '';
        els.filePreview.hidden = true;
    });

    els.form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const body = els.input.value.trim();
        const file = els.file.files[0];
        if (!body && !file) return;

        const data = new FormData();
        if (body) data.append('body', body);
        if (file) data.append('file', file);

        els.send.disabled = true;
        showError('');
        try {
            const res = await window.moodie.fetchJson(cfg.storeUrl, { method: 'POST', body: data });
            upsert(res.message);
            render();
            scrollToBottom();
            els.input.value = '';
            els.file.value = '';
            els.filePreview.hidden = true;
            autosize();
        } catch (err) {
            showError(err.status === 429 || err.status === 422 ? err.message : t.sendFailed);
        } finally {
            els.send.disabled = false;
            els.input.focus();
        }
    });

    // ---- Message actions ----------------------------------------------------

    els.list.addEventListener('click', async (e) => {
        const li = e.target.closest('li[data-id]');
        if (!li) return;
        const id = Number(li.dataset.id);
        const m = messages.get(id);
        const act = e.target.closest('[data-act]')?.dataset.act;

        // Tap a message on touch screens to reveal its actions.
        if (!act) {
            li.querySelector('.chat-actions')?.classList.toggle('!inline-flex');
            return;
        }

        try {
            if (act === 'delete') {
                if (!window.confirm(t.confirmDelete)) return;
                const res = await window.moodie.fetchJson(`${cfg.baseUrl}/${id}`, { method: 'DELETE' });
                upsert(res.message);
                render({ keepScroll: true });
            } else if (act === 'pin') {
                const res = await window.moodie.fetchJson(`${cfg.baseUrl}/${id}/pin`, { method: 'POST' });
                upsert(res.message);
                render({ keepScroll: true });
            } else if (act === 'edit') {
                startEdit(li, m);
            }
        } catch (err) {
            showError(err.message);
        }
    });

    function startEdit(li, m) {
        const bubble = li.querySelector('.chat-bubble');
        bubble.outerHTML = `<form class="chat-edit flex w-full max-w-[78%] flex-col gap-1.5">
            <textarea class="input text-[15px]" rows="2" maxlength="2000">${escapeHtml(m.body)}</textarea>
            <span class="flex justify-end gap-2"><button type="button" data-cancel class="btn btn-secondary btn-sm">${escapeHtml(t.cancel)}</button>
            <button class="btn btn-primary btn-sm">${escapeHtml(t.save)}</button></span></form>`;
        const form = li.querySelector('.chat-edit');
        const area = form.querySelector('textarea');
        area.focus();
        form.querySelector('[data-cancel]').addEventListener('click', () => render({ keepScroll: true }));
        form.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const body = area.value.trim();
            if (!body) return;
            try {
                const res = await window.moodie.fetchJson(`${cfg.baseUrl}/${m.id}`, { method: 'PATCH', body: { body } });
                upsert(res.message);
                render({ keepScroll: true });
            } catch (err) {
                showError(err.message);
            }
        });
    }

    els.pinnedList.addEventListener('click', (e) => {
        const id = e.target.closest('[data-jump]')?.dataset.jump;
        const li = id && els.list.querySelector(`li[data-id="${id}"]`);
        if (li) {
            li.scrollIntoView({ block: 'center', behavior: 'smooth' });
            li.classList.add('bg-ios-yellow/20');
            setTimeout(() => li.classList.remove('bg-ios-yellow/20'), 1500);
        }
    });

    // ---- Older messages -------------------------------------------------------

    els.loadMore.addEventListener('click', async () => {
        els.loadMore.disabled = true;
        try {
            const res = await window.moodie.fetchJson(`${cfg.messagesUrl}?before=${order[0] ?? 0}`);
            res.messages.forEach((m) => upsert(m, { prepend: true }));
            hasMore = res.has_more;
            render({ keepScroll: true });
        } finally {
            els.loadMore.disabled = false;
        }
    });

    // ---- Live updates over Reverb, with polling as a fallback ---------------

    function setStatus(state) {
        const labels = { live: els.status.dataset.online, polling: els.status.dataset.polling, offline: els.status.dataset.offline };
        const tones = { live: 'badge-green', polling: 'badge-blue', offline: 'badge-orange' };
        els.status.textContent = labels[state];
        els.status.className = `badge ${tones[state]}`;
    }

    /** Merge a batch of messages from the server and keep scroll / unread state right. */
    function applyBatch(batch) {
        // Never wipe a message the user is editing; the next update will catch up.
        if (els.list.querySelector('.chat-edit')) return;

        const wasNearBottom = nearBottom();
        let added = 0;
        let changed = false;
        for (const m of batch) {
            const before = messages.get(m.id);
            if (!before || JSON.stringify(before) !== JSON.stringify(m)) changed = true;
            if (upsert(m)) added++;
        }
        if (!changed) return;

        render({ keepScroll: !(added && wasNearBottom) });
        if (!added) return;

        const mineOnly = batch.every((m) => m.user.id === cfg.userId);
        if (wasNearBottom || mineOnly) {
            scrollToBottom();
            markRead();
        } else {
            newBelow += added;
            newPill.textContent = `${t.newMessages} (${newBelow}) ↓`;
            newPill.hidden = false;
        }
    }

    // Polling: when the WebSocket is down (Reverb stopped, blocked network), fetch the latest page every 5 s.
    const POLL_MS = 5000;
    let pollTimer = null;

    async function poll() {
        try {
            const res = await window.moodie.fetchJson(cfg.messagesUrl);
            applyBatch(res.messages);
            if (pollTimer) setStatus('polling');
        } catch {
            setStatus('offline');
        }
    }

    function startPolling() {
        if (pollTimer) return;
        setStatus('polling');
        pollTimer = setInterval(poll, POLL_MS);
    }

    function stopPolling() {
        clearInterval(pollTimer);
        pollTimer = null;
    }

    if (window.Echo) {
        window.Echo.private(`course.${cfg.courseId}.chat`).listen('.chat.message', ({ message }) => {
            applyBatch([message]);
        });

        const connection = window.Echo.connector?.pusher?.connection;
        if (connection) {
            const onState = (state) => {
                if (state === 'connected') {
                    const wasPolling = Boolean(pollTimer);
                    stopPolling();
                    setStatus('live');
                    if (wasPolling) poll(); // catch up on anything missed while offline
                } else if (['unavailable', 'failed', 'disconnected'].includes(state)) {
                    startPolling();
                }
            };
            onState(connection.state);
            connection.bind('state_change', ({ current }) => onState(current));
            // Still not connected after 3 s (e.g. Reverb not started): fall back to polling.
            setTimeout(() => connection.state !== 'connected' && startPolling(), 3000);
        } else {
            startPolling();
        }
    } else {
        startPolling();
    }

    // ---- Start ---------------------------------------------------------------

    initial.messages.forEach((m) => upsert(m));
    render();
    scrollToBottom();
    autosize();
}
