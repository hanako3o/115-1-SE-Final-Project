// 模組二：預約表單的時段條、物品加減、右側摘要。沒有 JS 時表單照樣能用（下拉選單）。
(function () {
    'use strict';

    const form = document.getElementById('bookingForm');
    if (!form) return;

    const roomRadios = Array.from(form.querySelectorAll('input[name="room_id"]'));
    const checkedRoom = () => roomRadios.find((r) => r.checked) || null;
    const date = form.querySelector('#date');
    const startSel = form.querySelector('#start_hour');
    const endSel = form.querySelector('#end_hour');
    const slots = Array.from(form.querySelectorAll('.slot'));
    const message = form.querySelector('#slotMessage');
    const weekLink = form.querySelector('#viewWeek');
    const today = form.dataset.today;
    const nowHour = parseInt(form.dataset.nowHour, 10);
    const open = parseInt(form.dataset.open, 10);
    const close = parseInt(form.dataset.close, 10);

    /** hour -> 'busy' | 'course' | 'past'，可預約的不在表裡 */
    let blocked = {};
    let loadToken = 0;

    const pad = (n) => String(n).padStart(2, '0');

    function selection() {
        const s = parseInt(startSel.value, 10);
        const e = parseInt(endSel.value, 10);
        return Number.isFinite(s) && Number.isFinite(e) && e > s ? { s, e } : null;
    }

    function rangeIsFree(s, e) {
        for (let h = s; h < e; h++) if (blocked[h]) return false;
        return true;
    }

    function setSelection(s, e) {
        startSel.value = String(s);
        endSel.value = String(e);
        render();
    }

    function render() {
        const sel = selection();
        slots.forEach((btn) => {
            const h = parseInt(btn.dataset.hour, 10);
            const state = blocked[h];
            const picked = !!sel && h >= sel.s && h < sel.e && !state;
            btn.classList.toggle('is-busy', state === 'busy');
            btn.classList.toggle('is-course', state === 'course');
            btn.classList.toggle('is-past', state === 'past');
            btn.classList.toggle('is-picked', picked);
            btn.disabled = !!state;
            btn.setAttribute('aria-pressed', picked ? 'true' : 'false');
            const label = { busy: '已預約', course: '上課中', past: '已過' }[state] || (picked ? '已選' : '可預約');
            btn.querySelector('.s').textContent = label;
            btn.setAttribute('aria-label', `${pad(h)}:00 到 ${pad(h + 1)}:00，${label}`);
        });

        if (sel && !rangeIsFree(sel.s, sel.e)) {
            message.textContent = '你選的時段裡有已經被使用的時間，請換一段。';
        } else {
            message.textContent = '';
        }
        updateSummary();
    }

    function updateSummary() {
        const sel = selection();
        const roomText = checkedRoom() ? checkedRoom().dataset.label : '';
        fill('sumRoom', roomText, '還沒選');
        fill('sumDate', date.value ? formatDate(date.value) : '', '還沒選');
        fill('sumTime', sel ? `${pad(sel.s)}:00–${pad(sel.e)}:00（${sel.e - sel.s} 小時）` : '', '還沒選');
        const items = Array.from(form.querySelectorAll('.stepper input'))
            .filter((i) => parseInt(i.value, 10) > 0)
            .map((i) => `${i.dataset.name} × ${parseInt(i.value, 10)}`);
        fill('sumItems', items.join('、'), '不借物品');
        if (weekLink) {
            weekLink.href = form.dataset.calendarUrl + (checkedRoom() ? '?room_id=' + encodeURIComponent(checkedRoom().value) : '');
        }
    }

    function fill(id, text, empty) {
        const el = document.getElementById(id);
        el.textContent = text || empty;
        el.classList.toggle('is-empty', !text);
    }

    function formatDate(value) {
        const d = new Date(value + 'T00:00:00');
        const week = '日一二三四五六'[d.getDay()];
        return `${d.getMonth() + 1} 月 ${d.getDate()} 日（週${week}）`;
    }

    async function loadDay() {
        blocked = {};
        if (date.value === today) {
            for (let h = open; h <= Math.min(nowHour, close - 1); h++) blocked[h] = 'past';
        }
        render();
        if (!checkedRoom() || !date.value) return;

        const token = ++loadToken;
        const strip = form.querySelector('#slotStrip');
        strip.setAttribute('aria-busy', 'true');
        message.classList.add('is-info');
        message.textContent = '正在讀取這天的預約狀況…';
        const next = new Date(date.value + 'T00:00:00');
        next.setDate(next.getDate() + 1);
        const end = `${next.getFullYear()}-${pad(next.getMonth() + 1)}-${pad(next.getDate())}`;
        const url = `${form.dataset.eventsUrl}?room_id=${encodeURIComponent(checkedRoom().value)}&start=${date.value}&end=${end}`;
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (token !== loadToken) return;
            strip.removeAttribute('aria-busy');
            message.classList.remove('is-info');
            message.textContent = '';
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const events = await res.json();
            events.forEach((ev) => {
                const s = parseInt(ev.start.slice(11, 13), 10);
                const e = parseInt(ev.end.slice(11, 13), 10) + (ev.end.slice(14, 16) !== '00' ? 1 : 0);
                for (let h = s; h < e; h++) {
                    if (blocked[h] !== 'past') blocked[h] = ev.kind === 'course' ? 'course' : 'busy';
                }
            });
            render();
        } catch (err) {
            strip.removeAttribute('aria-busy');
            message.classList.remove('is-info');
            message.textContent = '讀不到這天的預約狀況，送出時仍會檢查衝突。';
        }
    }

    slots.forEach((btn) => btn.addEventListener('click', () => {
        const h = parseInt(btn.dataset.hour, 10);
        const sel = selection();
        if (sel && h >= sel.s && h + 1 > sel.e && rangeIsFree(sel.s, h + 1)) {
            setSelection(sel.s, h + 1);            // 往後延長
        } else if (sel && h === sel.e - 1 && sel.e - sel.s > 1) {
            setSelection(sel.s, h);                 // 點最後一格：縮短一小時
        } else {
            setSelection(h, h + 1);                 // 重新選
        }
    }));

    startSel.addEventListener('change', () => {
        if (startSel.value !== '' && (endSel.value === '' || parseInt(endSel.value, 10) <= parseInt(startSel.value, 10))) {
            endSel.value = String(parseInt(startSel.value, 10) + 1);
        }
        render();
    });
    endSel.addEventListener('change', render);
    roomRadios.forEach((r) => r.addEventListener('change', loadDay));
    date.addEventListener('change', loadDay);

    form.querySelectorAll('.stepper').forEach((box) => {
        const input = box.querySelector('input');
        box.querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
            const max = parseInt(input.max, 10);
            const v = (parseInt(input.value, 10) || 0) + parseInt(b.dataset.step, 10);
            input.value = String(Math.max(0, Math.min(max, v)));
            updateSummary();
        }));
        input.addEventListener('input', updateSummary);
    });

    loadDay();
})();
