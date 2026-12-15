/**
 * Class whiteboard (FR-33 to FR-35), drawn with Fabric.js.
 *
 *  - Live: presence channel "course.{id}.board". Each local change is sent to the others with
 *    whisper('change', {action, object}); lecturer lock/clear arrive as ".board.changed".
 *  - Saved: PUT the whole canvas two seconds after the last local change (whispers are not stored).
 *  - Fallback: when Reverb is down, GET the board every 5 s, like the class chat.
 *
 * Every object carries id, user_id and user_name, so the board knows who added it.
 * Text is drawn on the canvas, never inserted as HTML.
 */
import { Canvas, Ellipse, FabricObject, PencilBrush, Rect, Textbox, util } from 'fabric';

const root = document.getElementById('whiteboard');

if (root) {
    FabricObject.customProperties = ['id', 'user_id', 'user_name'];

    // Logical board size; the canvas is zoomed to fit the card, so coordinates match on every screen.
    const BOARD_W = 1600;
    const BOARD_H = 600;
    const SAVE_DELAY_MS = 2000;
    const POLL_MS = 5000;
    const WHISPER_MAX = 9000; // Reverb's default max message size is 10 000 bytes

    const cfg = {
        courseId: Number(root.dataset.courseId),
        userId: Number(root.dataset.userId),
        userName: root.dataset.userName,
        canManage: root.dataset.canManage === '1',
        boardUrl: root.dataset.boardUrl,
        lockUrl: root.dataset.lockUrl,
        clearUrl: root.dataset.clearUrl,
        fileName: root.dataset.fileName,
    };
    const t = JSON.parse(document.getElementById('wb-i18n').textContent);
    const initial = JSON.parse(document.getElementById('wb-data').textContent);

    const els = {
        stage: document.getElementById('wb-stage'),
        toolbar: document.getElementById('wb-toolbar'),
        tools: document.getElementById('wb-tools'),
        color: document.getElementById('wb-color'),
        undo: document.getElementById('wb-undo'),
        exportBtn: document.getElementById('wb-export'),
        lockBtn: document.getElementById('wb-lock'),
        clearBtn: document.getElementById('wb-clear'),
        lockedBadge: document.getElementById('wb-locked'),
        status: document.getElementById('wb-status'),
        online: document.getElementById('wb-online'),
        info: document.getElementById('wb-info'),
    };
    const defaultInfo = els.info.textContent.trim();

    let locked = root.dataset.locked === '1';
    let version = root.dataset.version || null;
    let tool = 'select';
    let channel = null;
    let live = false;
    let saveTimer = null;
    let saving = false;
    let dirty = false;
    let reloadOthersAfterSave = false;
    /** Undo stack of this user's own actions: {type: 'add'|'remove'|'modify', id, before?} */
    const undoStack = [];
    let beforeEdit = null;
    /** user id => member info from the presence channel ({id, name, initials, can_manage}) */
    const members = new Map();

    // ---- Canvas -------------------------------------------------------------

    const canvas = new Canvas('wb-canvas', {
        backgroundColor: '#ffffff',
        preserveObjectStacking: true,
    });
    canvas.freeDrawingBrush = new PencilBrush(canvas);
    canvas.freeDrawingBrush.width = 3;
    canvas.freeDrawingBrush.decimate = 2;

    function fit() {
        const width = els.stage.clientWidth;
        canvas.setDimensions({ width, height: Math.round((width * BOARD_H) / BOARD_W) });
        canvas.setZoom(width / BOARD_W);
        canvas.requestRenderAll();
    }
    new ResizeObserver(fit).observe(els.stage);
    fit();

    const byId = (id) => canvas.getObjects().find((o) => o.id === id);
    const serialize = (obj) => obj.toObject();
    const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`);
    const canEdit = () => !locked || cfg.canManage;

    function tag(obj) {
        obj.set({ id: uuid(), user_id: cfg.userId, user_name: cfg.userName });
        return obj;
    }

    /** Selectable/evented flags depend on the tool and the lock. */
    function applyInteractivity(obj) {
        const editable = canEdit();
        obj.set({
            selectable: editable && tool === 'select',
            evented: editable && (tool === 'select' || tool === 'eraser'),
            hoverCursor: tool === 'eraser' ? 'not-allowed' : 'move',
        });
    }

    async function loadCanvas(json) {
        undoStack.length = 0;
        beforeEdit = null;
        canvas.discardActiveObject();
        if (json && Array.isArray(json.objects)) {
            await canvas.loadFromJSON(json);
        } else {
            canvas.clear();
        }
        canvas.backgroundColor = '#ffffff';
        canvas.getObjects().forEach(applyInteractivity);
        canvas.requestRenderAll();
    }

    // ---- Tools ----------------------------------------------------------------

    function setTool(name) {
        tool = canEdit() ? name : 'select';
        els.tools.querySelectorAll('[data-tool]').forEach((b) => b.classList.toggle('is-active', b.dataset.tool === tool));

        canvas.isDrawingMode = tool === 'pen' && canEdit();
        canvas.selection = tool === 'select' && canEdit();
        canvas.skipTargetFind = !canEdit() || !['select', 'eraser'].includes(tool);
        canvas.defaultCursor = ['text', 'rect', 'ellipse', 'sticky'].includes(tool) ? 'crosshair' : 'default';
        if (tool !== 'select') canvas.discardActiveObject();
        canvas.freeDrawingBrush.color = els.color.value;
        canvas.getObjects().forEach(applyInteractivity);
        canvas.requestRenderAll();
    }

    function applyLockUi() {
        els.lockedBadge.hidden = !locked;
        const disabled = !canEdit();
        els.toolbar.querySelectorAll('#wb-tools button, #wb-color, #wb-undo').forEach((el) => (el.disabled = disabled));
        els.tools.classList.toggle('opacity-50', disabled);
        if (els.lockBtn) els.lockBtn.querySelector('span').textContent = locked ? els.lockBtn.dataset.unlock : els.lockBtn.dataset.lock;
        if (disabled) showInfo(t.locked);
        setTool(tool);
    }

    els.tools.addEventListener('click', (e) => {
        const button = e.target.closest('[data-tool]');
        if (button) setTool(button.dataset.tool);
    });

    els.color.addEventListener('input', () => {
        canvas.freeDrawingBrush.color = els.color.value;
        // Recolour the selected items too.
        const active = canvas.getActiveObjects();
        if (!active.length || !canEdit()) return;
        // Items inside a multi-selection have relative coordinates; release them first.
        if (active.length > 1) canvas.discardActiveObject();
        for (const obj of active) {
            const before = serialize(obj);
            if (obj.type === 'textbox' && obj.backgroundColor) obj.set('backgroundColor', els.color.value);
            else if (obj.type === 'textbox') obj.set('fill', els.color.value);
            else obj.set('stroke', els.color.value);
            localChange('modify', obj, before);
        }
        canvas.requestRenderAll();
    });

    // ---- Creating, editing and erasing ------------------------------------------

    canvas.on('path:created', ({ path }) => {
        tag(path);
        applyInteractivity(path);
        localChange('add', path);
    });

    canvas.on('mouse:down', (opt) => {
        if (!canEdit()) return;
        const point = opt.scenePoint ?? canvas.getScenePoint(opt.e);

        if (tool === 'eraser') {
            if (opt.target) removeLocal(opt.target);
            return;
        }
        if (tool === 'select') {
            beforeEdit = opt.target ? { id: opt.target.id, json: serialize(opt.target) } : null;
            return;
        }

        const color = els.color.value;
        let obj = null;
        if (tool === 'rect') {
            obj = new Rect({ left: point.x, top: point.y, width: 180, height: 110, fill: 'transparent', stroke: color, strokeWidth: 3 });
        } else if (tool === 'ellipse') {
            obj = new Ellipse({ left: point.x, top: point.y, rx: 90, ry: 55, fill: 'transparent', stroke: color, strokeWidth: 3 });
        } else if (tool === 'text') {
            obj = new Textbox(t.newText, { left: point.x, top: point.y, width: 240, fontSize: 28, fill: color, fontFamily: 'system-ui, sans-serif' });
        } else if (tool === 'sticky') {
            obj = new Textbox(t.newNote, {
                left: point.x, top: point.y, width: 200, fontSize: 20, fill: '#1c1c1e', backgroundColor: '#fff3a3',
                padding: 12, fontFamily: 'system-ui, sans-serif',
            });
        }
        if (!obj) return;

        tag(obj);
        canvas.add(obj);
        localChange('add', obj);
        setTool('select');
        canvas.setActiveObject(obj);
        if (obj instanceof Textbox) {
            beforeEdit = { id: obj.id, json: serialize(obj) };
            obj.enterEditing();
            obj.selectAll();
        }
        canvas.requestRenderAll();
    });

    canvas.on('object:modified', ({ target }) => {
        if (!target) return;
        // A drag of several selected items reports the selection; send each item.
        const objects = target.type === 'activeselection' ? target.getObjects() : [target];
        if (objects.length > 1) {
            canvas.discardActiveObject(); // so item coordinates are absolute again
            objects.forEach((o) => localChange('modify', o, null));
        } else {
            localChange('modify', target, beforeEdit?.id === target.id ? beforeEdit.json : null);
        }
        beforeEdit = null;
    });

    canvas.on('text:editing:entered', ({ target }) => {
        beforeEdit = { id: target.id, json: serialize(target) };
    });
    canvas.on('text:editing:exited', ({ target }) => {
        if (beforeEdit?.id === target.id && beforeEdit.json.text !== target.text) {
            localChange('modify', target, beforeEdit.json);
        }
        beforeEdit = null;
    });

    canvas.on('selection:created', showAuthor);
    canvas.on('selection:updated', showAuthor);
    canvas.on('selection:cleared', () => showInfo(locked && !canEdit() ? t.locked : defaultInfo));

    function showAuthor() {
        const obj = canvas.getActiveObject();
        if (obj?.user_name) showInfo(t.addedBy.replace(':name', obj.user_name));
    }

    function showInfo(text) {
        els.info.textContent = text;
    }

    function removeLocal(obj) {
        const json = serialize(obj);
        canvas.remove(obj);
        localChange('remove', obj, json);
    }

    document.addEventListener('keydown', (e) => {
        if (!['Delete', 'Backspace'].includes(e.key) || !canEdit()) return;
        if (e.target.closest('input, textarea, [contenteditable]')) return;
        const active = canvas.getActiveObjects();
        if (!active.length || active.some((o) => o.isEditing)) return;
        e.preventDefault();
        canvas.discardActiveObject();
        active.forEach(removeLocal);
        canvas.requestRenderAll();
    });

    // ---- Undo (own actions only) ---------------------------------------------

    els.undo.addEventListener('click', async () => {
        if (!canEdit()) return;
        const step = undoStack.pop();
        if (!step) return;

        canvas.discardActiveObject();
        const current = byId(step.id);
        if (step.type === 'add' && current) {
            canvas.remove(current);
            send('remove', { id: step.id });
        } else if (step.type === 'remove' && !current) {
            const [obj] = await util.enlivenObjects([step.before]);
            applyInteractivity(obj);
            canvas.add(obj);
            send('add', serialize(obj));
        } else if (step.type === 'modify' && current && step.before) {
            const [obj] = await util.enlivenObjects([step.before]);
            replaceObject(current, obj);
            send('modify', serialize(obj));
        }
        canvas.requestRenderAll();
        scheduleSave();
    });

    // ---- Local changes: whisper now, save soon ----------------------------------

    function localChange(action, obj, before = null) {
        if (action === 'add') undoStack.push({ type: 'add', id: obj.id });
        if (action === 'remove') undoStack.push({ type: 'remove', id: obj.id, before });
        if (action === 'modify' && before) undoStack.push({ type: 'modify', id: obj.id, before });
        if (undoStack.length > 100) undoStack.shift();

        send(action, action === 'remove' ? { id: obj.id } : serialize(obj));
        scheduleSave();
    }

    function send(action, object) {
        if (!channel || !live) return;
        const payload = { action, object, user_id: cfg.userId };
        if (JSON.stringify(payload).length > WHISPER_MAX) {
            // Too big for one WebSocket message: the others reload the board once it is saved.
            reloadOthersAfterSave = true;
            return;
        }
        channel.whisper('change', payload);
    }

    function scheduleSave() {
        dirty = true;
        clearTimeout(saveTimer);
        saveTimer = setTimeout(save, SAVE_DELAY_MS);
    }

    async function save() {
        if (saving) return scheduleSave();
        if (!canEdit()) {
            dirty = false;
            return;
        }
        saving = true;
        dirty = false;
        showInfo(t.saving);
        try {
            const res = await window.moodie.fetchJson(cfg.boardUrl, { method: 'PUT', body: { canvas: canvas.toObject() } });
            version = String(res.version ?? version);
            showInfo(t.saved);
            if (reloadOthersAfterSave && channel && live) {
                channel.whisper('change', { action: 'reload', user_id: cfg.userId });
            }
            reloadOthersAfterSave = false;
        } catch (err) {
            if (err.status === 423) {
                locked = true;
                applyLockUi();
            } else {
                showInfo(err.status === 422 ? err.message : t.saveFailed);
                dirty = true;
                clearTimeout(saveTimer);
                saveTimer = setTimeout(save, POLL_MS);
            }
        } finally {
            saving = false;
        }
    }

    // ---- Remote changes -------------------------------------------------------

    function replaceObject(current, next) {
        const index = canvas.getObjects().indexOf(current);
        canvas.remove(current);
        applyInteractivity(next);
        canvas.insertAt(index, next);
    }

    async function applyRemote({ action, object, user_id: from }) {
        // While locked, only lecturers' changes count (students cannot save anyway).
        if (locked && !members.get(from)?.can_manage) return;

        if (action === 'reload') return refresh(true);
        if (action === 'remove') {
            const current = byId(object.id);
            if (current) {
                if (canvas.getActiveObjects().includes(current)) canvas.discardActiveObject();
                canvas.remove(current);
            }
        } else if (action === 'add' || action === 'modify') {
            const current = byId(object.id);
            if (current?.isEditing) return; // never overwrite text someone is typing here
            const [obj] = await util.enlivenObjects([object]);
            if (current) {
                if (canvas.getActiveObjects().includes(current)) canvas.discardActiveObject();
                replaceObject(current, obj);
            } else {
                applyInteractivity(obj);
                canvas.add(obj);
            }
        }
        canvas.requestRenderAll();
    }

    /** Load the saved board. Skipped while this user has unsaved work, so nothing local is lost. */
    async function refresh(force = false) {
        try {
            const res = await window.moodie.fetchJson(cfg.boardUrl);
            if (res.is_locked !== locked) {
                locked = res.is_locked;
                applyLockUi();
            }
            const changed = String(res.version ?? '') !== String(version ?? '');
            const busy = dirty || saving || canvas.getActiveObject()?.isEditing || canvas._isCurrentlyDrawing;
            if ((changed || force) && !busy) {
                version = String(res.version ?? '');
                await loadCanvas(res.canvas);
            }
            if (!live) setStatus('polling');
        } catch {
            setStatus('offline');
        }
    }

    // ---- Lecturer tools: lock, clear, export -----------------------------------

    els.lockBtn?.addEventListener('click', async () => {
        try {
            const res = await window.moodie.fetchJson(cfg.lockUrl, { method: 'POST' });
            locked = res.is_locked;
            applyLockUi();
            showInfo(locked ? t.lockedBy.replace(':name', cfg.userName) : t.unlockedBy.replace(':name', cfg.userName));
        } catch (err) {
            showInfo(err.message);
        }
    });

    els.clearBtn?.addEventListener('click', async () => {
        if (!window.confirm(t.confirmClear)) return;
        try {
            clearTimeout(saveTimer);
            dirty = false;
            const res = await window.moodie.fetchJson(cfg.clearUrl, { method: 'POST' });
            version = String(res.version ?? '');
            await loadCanvas(null);
        } catch (err) {
            showInfo(err.message);
        }
    });

    els.exportBtn.addEventListener('click', () => {
        canvas.discardActiveObject();
        canvas.requestRenderAll();
        const link = document.createElement('a');
        link.href = canvas.toDataURL({ format: 'png', multiplier: BOARD_W / canvas.getWidth() });
        link.download = cfg.fileName;
        link.click();
    });

    // ---- Presence, live updates and the polling fallback ------------------------

    function setStatus(state) {
        const labels = { live: els.status.dataset.online, polling: els.status.dataset.polling, offline: els.status.dataset.offline };
        const tones = { live: 'badge-green', polling: 'badge-blue', offline: 'badge-orange' };
        els.status.textContent = labels[state];
        els.status.className = `badge ${tones[state]}`;
    }

    function renderOnline() {
        els.online.replaceChildren(
            ...[...members.values()].slice(0, 8).map((m) => {
                const dot = document.createElement('span');
                dot.className = 'inline-flex h-7 w-7 items-center justify-center rounded-full border-2 border-white bg-ios-blue/15 text-[11px] font-semibold text-ios-blue';
                dot.textContent = m.initials;
                dot.title = m.name;
                return dot;
            }),
        );
    }

    let pollTimer = null;
    function startPolling() {
        live = false;
        if (pollTimer) return;
        setStatus('polling');
        pollTimer = setInterval(() => refresh(), POLL_MS);
    }
    function stopPolling() {
        clearInterval(pollTimer);
        pollTimer = null;
    }

    if (window.Echo) {
        channel = window.Echo.join(`course.${cfg.courseId}.board`)
            .here((users) => {
                members.clear();
                users.forEach((u) => members.set(u.id, u));
                renderOnline();
            })
            .joining((u) => {
                members.set(u.id, u);
                renderOnline();
            })
            .leaving((u) => {
                members.delete(u.id);
                renderOnline();
            })
            .listenForWhisper('change', (payload) => applyRemote(payload))
            .listen('.board.changed', async ({ action, is_locked: isLocked, by }) => {
                if (action === 'cleared') {
                    clearTimeout(saveTimer);
                    dirty = false;
                    await loadCanvas(null);
                    showInfo(t.clearedBy.replace(':name', by));
                } else {
                    locked = isLocked;
                    applyLockUi();
                    showInfo((locked ? t.lockedBy : t.unlockedBy).replace(':name', by));
                }
            });

        const connection = window.Echo.connector?.pusher?.connection;
        if (connection) {
            const onState = (state) => {
                if (state === 'connected') {
                    const wasPolling = Boolean(pollTimer);
                    stopPolling();
                    live = true;
                    setStatus('live');
                    if (wasPolling) refresh(); // catch up on anything missed while offline
                } else if (['unavailable', 'failed', 'disconnected'].includes(state)) {
                    startPolling();
                }
            };
            onState(connection.state);
            connection.bind('state_change', ({ current }) => onState(current));
            setTimeout(() => connection.state !== 'connected' && startPolling(), 3000);
        } else {
            startPolling();
        }
    } else {
        startPolling();
    }

    // Save unsaved work when the page is closed.
    window.addEventListener('beforeunload', () => {
        if (dirty && canEdit()) {
            fetch(cfg.boardUrl, {
                method: 'PUT',
                keepalive: true,
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.moodie.csrfToken() },
                body: JSON.stringify({ canvas: canvas.toObject() }),
            });
        }
    });

    // ---- Start ------------------------------------------------------------------

    loadCanvas(initial.canvas).then(applyLockUi);
}
