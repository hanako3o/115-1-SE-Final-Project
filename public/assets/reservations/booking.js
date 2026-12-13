// 模組二：預約表單。順序是 ① 日期和時段 → ② 教室（只列出那個時段能不能借）→ ③ 用途和器材。
// 沒有 JS 時三步都直接可以填，送出時伺服器照樣檢查衝突與庫存。
(function () {
    'use strict';

    const form = document.getElementById('bookingForm');
    if (!form) return;

    const $ = (sel) => form.querySelector(sel);
    const date = $('#date');
    const startSel = $('#start_period');
    const endSel = $('#end_period');
    const slots = Array.from(form.querySelectorAll('.slot'));
    const slotMessage = $('#slotMessage');
    const roomFields = $('#roomFields');
    const roomLock = $('#roomLock');
    const roomTools = $('#roomTools');
    const roomCount = $('#roomCount');
    const roomMessage = $('#roomMessage');
    const onlyFree = $('#onlyFree');
    const detailFields = $('#detailFields');
    const detailLock = $('#detailLock');
    const weekLink = $('#viewWeek');
    const roomRadios = Array.from(form.querySelectorAll('input[name="room_id"]'));
    const itemRows = Array.from(form.querySelectorAll('.rsv-item-list li'));
    const today = form.dataset.today;
    const nowTime = form.dataset.now;   // 'HH:MM'，台北時間
    // 節次：[{ code, start: 'HH:MM', end: 'HH:MM' }]，順序同時段條
    const periods = slots.map((b) => ({ code: b.dataset.period, start: b.dataset.start, end: b.dataset.end }));
    const indexOf = (code) => periods.findIndex((p) => p.code === code);

    const checkedRoom = () => roomRadios.find((r) => r.checked) || null;
    let roomStates = null;   // { 房間ID: { state, text } }；null 表示還沒查到
    let loadToken = 0;
    let wantedRoom = checkedRoom() ? checkedRoom().value : null;   // 從空間頁、週視圖帶進來的教室

    // 選到的節次（含頭含尾，用時段條上的順序表示）
    function selection() {
        const s = indexOf(startSel.value);
        const e = indexOf(endSel.value);
        return s >= 0 && e >= s ? { s, e } : null;
    }

    const isPast = (i) => date.value === today && periods[i].start <= nowTime;

    // ---------- ① 時段條 ----------
    function renderSlots() {
        const sel = selection();
        slots.forEach((btn, i) => {
            const past = isPast(i);
            const picked = !!sel && i >= sel.s && i <= sel.e && !past;
            btn.classList.toggle('is-past', past);
            btn.classList.toggle('is-picked', picked);
            btn.disabled = past;
            btn.setAttribute('aria-pressed', picked ? 'true' : 'false');
            // 畫面上只顯示時間；狀態用顏色表示（已選深藍、已過灰色加刪除線），報讀軟體另外念出狀態
            const label = past ? '已過' : (picked ? '已選' : '可選');
            btn.setAttribute('aria-label', `${periods[i].code} 節，${periods[i].start} 到 ${periods[i].end}，${label}`);
        });
    }

    function setSelection(s, e) {
        startSel.value = periods[s].code;
        endSel.value = periods[e].code;
        changed();
    }

    slots.forEach((btn, i) => btn.addEventListener('click', () => {
        const sel = selection();
        if (sel && i > sel.e) {
            setSelection(sel.s, i);                 // 往後連續借到這一節
        } else if (sel && i === sel.e && sel.e > sel.s) {
            setSelection(sel.s, i - 1);             // 點最後一節：少借一節
        } else {
            setSelection(i, i);                     // 重新選
        }
    }));

    startSel.addEventListener('change', () => {
        if (startSel.value !== '' && (endSel.value === '' || indexOf(endSel.value) < indexOf(startSel.value))) {
            endSel.value = startSel.value;
        }
        changed();
    });
    endSel.addEventListener('change', changed);
    date.addEventListener('change', changed);

    // ---------- ② 教室 ----------
    function lock(fields, note, locked) {
        fields.disabled = locked;
        fields.classList.toggle('is-locked', locked);
        note.hidden = !locked;
    }

    function renderRooms() {
        let free = 0;
        roomRadios.forEach((radio) => {
            const card = radio.closest('.rsv-room');
            const stateEl = card.querySelector('.rsv-room-state');
            const info = roomStates ? roomStates[radio.value] : null;
            const unavailable = !!info && info.state !== 'free';
            if (info && !unavailable) free++;
            radio.disabled = unavailable;
            card.classList.toggle('is-unavailable', unavailable);
            card.classList.toggle('is-free', !!info && !unavailable);
            card.hidden = unavailable && onlyFree.checked;
            stateEl.hidden = !info;
            stateEl.textContent = info ? info.text : '';
            stateEl.className = 'rsv-room-state' + (info ? ' is-' + info.state : '');
        });
        roomTools.hidden = !roomStates || Object.keys(roomStates).length === 0;
        roomCount.textContent = roomStates ? `這個時段有 ${free} 間可以借。` : '';
    }

    function applyRoomStates() {
        roomMessage.textContent = '';
        const wanted = wantedRoom && roomStates ? roomStates[wantedRoom] : null;
        const radio = wantedRoom ? roomRadios.find((r) => r.value === wantedRoom) : null;
        if (radio && wanted && wanted.state === 'free') {
            radio.checked = true;
        } else if (radio && wanted) {
            radio.checked = false;
            roomMessage.textContent = `你原本選的 ${radio.dataset.label} 這個時段不能借：${wanted.text}。請改選其他教室或換時段。`;
        }
        renderRooms();
    }

    roomRadios.forEach((r) => r.addEventListener('change', () => {
        wantedRoom = r.value;
        roomMessage.textContent = '';
        update();
    }));
    onlyFree.addEventListener('change', renderRooms);

    // ---------- ③ 器材 ----------
    function applyItems(left) {
        itemRows.forEach((li) => {
            const input = li.querySelector('input');
            const stock = parseInt(li.dataset.stock, 10);
            const remain = left && left[li.dataset.item] !== undefined ? left[li.dataset.item] : stock;
            const max = Math.min(20, remain);
            input.max = String(max);
            if ((parseInt(input.value, 10) || 0) > max) input.value = String(max);
            const none = remain <= 0;
            input.disabled = none;
            li.querySelectorAll('button').forEach((b) => { b.disabled = none; });
            li.classList.toggle('is-out', none);
            li.querySelector('.stock').textContent = left
                ? (none ? `這個時段已借完（庫存 ${stock}）` : `這個時段剩 ${remain} 個（庫存 ${stock}）`)
                : `庫存 ${stock}`;
        });
    }

    form.querySelectorAll('.stepper').forEach((box) => {
        const input = box.querySelector('input');
        box.querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
            const max = parseInt(input.max, 10);
            const v = (parseInt(input.value, 10) || 0) + parseInt(b.dataset.step, 10);
            input.value = String(Math.max(0, Math.min(max, v)));
            updateSummary();
        }));
        input.addEventListener('input', updateSummary);
        // 直接打字：離開欄位時修正成 0 到剩餘數量之間的整數（負數、超過、小數、空白）
        input.addEventListener('change', () => {
            const max = parseInt(input.max, 10);
            const v = Math.floor(Number(input.value));
            input.value = String(Number.isFinite(v) ? Math.max(0, Math.min(max, v)) : 0);
            updateSummary();
        });
    });

    // ---------- 摘要與鎖定 ----------
    function update() {
        const ready = !!roomStates;
        lock(roomFields, roomLock, !ready);
        lock(detailFields, detailLock, !(ready && checkedRoom()));
        updateSummary();
    }

    function periodText(sel) {
        const a = periods[sel.s];
        const b = periods[sel.e];
        const codes = sel.s === sel.e ? `${a.code} 節` : `${a.code}–${b.code} 節`;
        return `${codes}（${a.start}–${b.end}，${sel.e - sel.s + 1} 節）`;
    }

    function updateSummary() {
        const sel = selection();
        fill('sumDate', date.value ? formatDate(date.value) : '', '還沒選');
        fill('sumTime', sel ? periodText(sel) : '', '還沒選');
        fill('sumRoom', checkedRoom() ? checkedRoom().dataset.label : '', '還沒選');
        const items = Array.from(form.querySelectorAll('.stepper input'))
            .filter((i) => !i.disabled && parseInt(i.value, 10) > 0)
            .map((i) => `${i.dataset.name} × ${parseInt(i.value, 10)}`);
        fill('sumItems', items.join('、'), '不借器材');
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
        return `${d.getMonth() + 1} 月 ${d.getDate()} 日（週${'日一二三四五六'[d.getDay()]}）`;
    }

    // ---------- 查詢這個時段的空位 ----------
    async function changed() {
        renderSlots();
        roomStates = null;
        renderRooms();
        applyItems(null);
        slotMessage.textContent = '';
        slotMessage.classList.remove('is-info');

        const sel = selection();
        if (!date.value || !sel) {
            update();
            return;
        }
        if (isPast(sel.s)) {
            slotMessage.textContent = '這一節已經開始或過去了，請換一節。';
            update();
            return;
        }

        const token = ++loadToken;
        slotMessage.classList.add('is-info');
        slotMessage.textContent = '正在查這個時段哪些教室可以借…';
        update();
        const url = `${form.dataset.availabilityUrl}?date=${encodeURIComponent(date.value)}&start_period=${periods[sel.s].code}&end_period=${periods[sel.e].code}`;
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (token !== loadToken) return;
            const data = await res.json().catch(() => ({}));
            slotMessage.classList.remove('is-info');
            if (!res.ok) {
                slotMessage.textContent = data.error || '這個時段不能預約，請換一段。';
                update();
                return;
            }
            slotMessage.textContent = '';
            roomStates = data.rooms || {};
            applyRoomStates();
            applyItems(data.items || null);
        } catch (err) {
            if (token !== loadToken) return;
            // 查不到就全部開放，送出時伺服器仍會擋衝突
            slotMessage.classList.remove('is-info');
            slotMessage.textContent = '讀不到教室的空位狀況，可以先選，送出時仍會檢查衝突。';
            roomStates = {};
            renderRooms();
        }
        update();
    }

    changed();
})();
