/**
 * Deadline calendar on the dashboard (FR-29).
 * A month grid with a dot under every day that has an assignment due or a quiz closing.
 * Tap a day to list its deadlines; "Show next 7 days" goes back to the default list.
 */

const root = document.getElementById('deadline-calendar');

if (root) {
    const t = JSON.parse(document.getElementById('calendar-i18n').textContent);
    const initial = JSON.parse(document.getElementById('calendar-data').textContent);
    const locale = root.dataset.locale === 'id' ? 'id-ID' : 'en-GB';

    const els = {
        title: document.getElementById('cal-title'),
        weekdays: document.getElementById('cal-weekdays'),
        grid: document.getElementById('cal-grid'),
        day: document.getElementById('cal-day'),
        dayTitle: document.getElementById('cal-day-title'),
        dayList: document.getElementById('cal-day-list'),
        upcoming: document.getElementById('cal-upcoming'),
    };

    const today = initial.today; // "YYYY-MM-DD" in Asia/Jakarta, from the server
    const cache = new Map([[initial.month, initial.events]]);
    let month = initial.month; // "YYYY-MM"
    let selected = null;

    const pad = (n) => String(n).padStart(2, '0');
    const key = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const parseMonth = (m) => m.split('-').map(Number); // [year, month]
    const escapeHtml = (text) =>
        String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    function dotColor(e) {
        if (e.done) return 'bg-ios-green';
        if (e.overdue) return 'bg-ios-red';
        return e.type === 'quiz' ? 'bg-ios-orange' : 'bg-ios-blue';
    }

    function eventsByDate() {
        const map = new Map();
        for (const list of cache.values()) {
            for (const e of list) {
                if (!map.has(e.date)) map.set(e.date, new Map());
                map.get(e.date).set(e.id, e); // months overlap at the edges; ids keep it unique
            }
        }
        return map;
    }

    // Weekday header, Monday first. 1 Jan 2024 was a Monday.
    const weekdayFmt = new Intl.DateTimeFormat(locale, { weekday: 'short' });
    els.weekdays.innerHTML = Array.from({ length: 7 }, (_, i) => `<span class="py-1">${escapeHtml(weekdayFmt.format(new Date(2024, 0, 1 + i)).replace('.', ''))}</span>`).join('');

    function render() {
        const [y, m] = parseMonth(month);
        const first = new Date(y, m - 1, 1);
        els.title.textContent = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(first);

        const offset = (first.getDay() + 6) % 7; // Monday = 0
        const daysInMonth = new Date(y, m, 0).getDate();
        const cells = Math.ceil((offset + daysInMonth) / 7) * 7;
        const byDate = eventsByDate();
        const labelFmt = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long' });

        let html = '';
        for (let i = 0; i < cells; i++) {
            const d = new Date(y, m - 1, 1 - offset + i);
            const k = key(d);
            const inMonth = d.getMonth() === m - 1;
            const events = [...(byDate.get(k)?.values() ?? [])];
            const isToday = k === today;
            const isSelected = k === selected;

            const numberCls = [
                'mx-auto flex h-8 w-8 items-center justify-center rounded-full text-[14px] tabular-nums transition',
                isSelected ? 'bg-ios-blue text-white font-semibold' : isToday ? 'text-ios-blue font-bold ring-1 ring-ios-blue/40' : inMonth ? 'text-ios-label' : 'text-ios-tertiary/60',
                !isSelected ? 'group-hover:bg-ios-fill-soft' : '',
            ].join(' ');

            const dots = events.slice(0, 3).map((e) => `<span class="h-1.5 w-1.5 rounded-full ${dotColor(e)} ${inMonth ? '' : 'opacity-50'}"></span>`).join('');
            const label = `${labelFmt.format(d)}${events.length ? `, ${events.length} ${t.deadlines}` : ''}`;

            html += `<button type="button" role="gridcell" data-date="${k}" aria-label="${escapeHtml(label)}" aria-pressed="${isSelected}"
                class="group flex flex-col items-center gap-0.5 rounded-ios-sm py-0.5 focus-visible:outline-2 focus-visible:outline-ios-blue">
                <span class="${numberCls}">${d.getDate()}</span>
                <span class="flex h-1.5 items-center gap-0.5">${dots}</span>
            </button>`;
        }
        els.grid.innerHTML = html;
    }

    function renderDay() {
        if (!selected) {
            els.day.hidden = true;
            els.upcoming.hidden = false;
            return;
        }

        const [y, m, d] = selected.split('-').map(Number);
        els.dayTitle.textContent = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(y, m - 1, d));

        const events = [...(eventsByDate().get(selected)?.values() ?? [])].sort((a, b) => a.time.localeCompare(b.time));
        els.dayList.innerHTML = events.length
            ? events.map((e) => {
                const tone = e.done ? 'bg-ios-green/15 text-ios-green' : e.overdue ? 'bg-ios-red/10 text-ios-red' : e.type === 'quiz' ? 'bg-ios-orange/15 text-ios-orange' : 'bg-ios-blue/10 text-ios-blue';
                const status = e.done ? `<p class="text-[12px] text-[#248a3d]">${escapeHtml(t.submitted)}</p>` : e.overdue ? `<p class="text-[12px] text-ios-red">${escapeHtml(t.pastDue)}</p>` : '';
                return `<a href="${escapeHtml(e.url)}" class="list-row list-row-link items-start">
                    <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-[11px] font-bold ${tone}">${escapeHtml(e.time)}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[15px] font-medium">${escapeHtml(e.title)}</p>
                        <p class="text-[13px] text-ios-secondary">${escapeHtml(e.course_code)} · ${escapeHtml(e.type === 'quiz' ? t.quizCloses : t.due)} ${escapeHtml(e.time)} · ${escapeHtml(e.type === 'quiz' ? t.quiz : t.assignment)}</p>
                        ${status}
                    </div></a>`;
            }).join('')
            : `<p class="px-4 py-6 text-center text-[14px] text-ios-tertiary">${escapeHtml(t.nothingThatDay)}</p>`;

        els.day.hidden = false;
        els.upcoming.hidden = true;
    }

    async function goTo(newMonth) {
        month = newMonth;
        render(); // show the grid at once; dots fill in when the data arrives
        if (!cache.has(month)) {
            try {
                const res = await window.moodie.fetchJson(`${root.dataset.eventsUrl}?month=${month}`);
                cache.set(res.month, res.events);
                if (res.month === month) render();
            } catch {
                /* keep the empty month; the user can try again */
            }
        }
    }

    function shift(delta) {
        const [y, m] = parseMonth(month);
        const d = new Date(y, m - 1 + delta, 1);
        goTo(`${d.getFullYear()}-${pad(d.getMonth() + 1)}`);
    }

    root.addEventListener('click', (e) => {
        const action = e.target.closest('[data-cal]')?.dataset.cal;
        if (action === 'prev') return shift(-1);
        if (action === 'next') return shift(1);
        if (action === 'today') {
            selected = null;
            renderDay();
            return goTo(today.slice(0, 7));
        }

        const day = e.target.closest('[data-date]')?.dataset.date;
        if (day) {
            selected = selected === day ? null : day;
            if (day.slice(0, 7) !== month) goTo(day.slice(0, 7));
            else render();
            renderDay();
        }
    });

    els.day.addEventListener('click', (e) => {
        if (e.target.closest('[data-cal="clear"]')) {
            selected = null;
            render();
            renderDay();
        }
    });

    render();
}
