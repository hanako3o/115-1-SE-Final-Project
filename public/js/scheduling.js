document.addEventListener('DOMContentLoaded', () => {
    const dataEl = document.getElementById('scheduling-data');
    if (!dataEl) {
        return;
    }

    let config;
    try {
        config = JSON.parse(dataEl.textContent || '{}');
    } catch {
        return;
    }

    let csrfHash = config.csrfHash || '';
    const isAdmin = Boolean(config.isAdmin);
    const currentUserId = Number(config.currentUserId || 0);
    const dragUpdateUrl = config.dragUpdateUrl || '';
    const weekdayLabels = config.weekdayLabels || {
        1: '週一',
        2: '週二',
        3: '週三',
        4: '週四',
        5: '週五',
        6: '週六',
        7: '週日',
    };
    const periods = config.periods || {};
    const periodKeys = Object.keys(periods);
    const allEvents = Array.isArray(config.events) ? config.events : [];
    const allReservations = Array.isArray(config.reservations) ? config.reservations : [];

    const keywordFilter = document.getElementById('filter-keyword');
    const semesterFilter = document.getElementById('filter-semester');
    const roomFilter = document.getElementById('filter-room');
    const statusFilter = document.getElementById('filter-status');
    const teacherFilter = document.getElementById('filter-teacher');
    const showReservationsToggle = document.getElementById('filter-show-reservations');
    const resetFilterBtn = document.getElementById('filter-reset');
    const exportCsvBtn = document.getElementById('export-csv-btn');
    const printScheduleBtn = document.getElementById('print-schedule-btn');

    const legendStatusBtns = Array.from(document.querySelectorAll('[data-legend-status]'));
    const legendConflictBtn = document.querySelector('[data-legend-conflict]');

    const calendarEl = document.getElementById('calendar');
    const calendarFeedback = document.getElementById('calendar-feedback');
    const eventDetailEl = document.getElementById('calendar-event-detail');
    const eventDetailTitle = document.getElementById('event-detail-title');
    const eventDetailPriority = document.getElementById('event-detail-priority');
    const eventDetailMeta = document.getElementById('event-detail-meta');
    const eventDetailBadge = document.getElementById('event-detail-badge');
    const eventDetailConflict = document.getElementById('event-detail-conflict');
    const eventDetailExtra = document.getElementById('event-detail-extra');
    const eventDetailJump = document.getElementById('event-detail-jump');
    const eventDetailClose = document.getElementById('event-detail-close');

    const createForm = document.getElementById('schedule-create-form');
    const createPrefillNotice = document.getElementById('create-prefill-notice');
    const createConflictPreview = document.getElementById('create-conflict-preview');
    const createTimeError = document.getElementById('create-time-error');
    const startPeriodSelect = document.getElementById('new-start-period');
    const endPeriodSelect = document.getElementById('new-end-period');
    const applyPeriodBtn = document.getElementById('apply-period-btn');

    const tableRows = Array.from(document.querySelectorAll('[data-schedule-row]'));
    const tableCountEl = document.getElementById('schedule-visible-count');
    const filterEmptyEl = document.getElementById('schedule-filter-empty');
    const summaryEl = document.getElementById('sched-filter-summary');

    let conflictOnly = false;
    let calendar = null;
    let lastFilteredEvents = [...allEvents];

    function syncScheduleTypeScope(container) {
        const typeSelect = container.querySelector('[data-schedule-type-select]');
        if (!typeSelect) {
            return;
        }
        const isLocked = container.dataset.locked === '1';
        const isWeekly = typeSelect.value === 'weekly';
        const weeklyField = container.querySelector('[data-weekly-field]');
        const singleField = container.querySelector('[data-single-field]');

        if (weeklyField) {
            weeklyField.hidden = !isWeekly;
            weeklyField.querySelectorAll('select, input').forEach((ctrl) => {
                ctrl.disabled = isLocked || !isWeekly;
                ctrl.required = !isLocked && isWeekly;
            });
        }
        if (singleField) {
            singleField.hidden = isWeekly;
            singleField.querySelectorAll('select, input').forEach((ctrl) => {
                ctrl.disabled = isLocked || isWeekly;
                ctrl.required = !isLocked && !isWeekly;
            });
        }
    }

    document.querySelectorAll('[data-schedule-type-scope]').forEach((scope) => {
        syncScheduleTypeScope(scope);
        const select = scope.querySelector('[data-schedule-type-select]');
        if (select) {
            select.addEventListener('change', () => syncScheduleTypeScope(scope));
        }
    });

    function showCalendarFeedback(message, type) {
        if (!calendarFeedback) {
            return;
        }
        calendarFeedback.textContent = message;
        calendarFeedback.className = `sched-alert ${type === 'success' ? 'is-success' : 'is-error'}`;
        calendarFeedback.setAttribute('role', type === 'success' ? 'status' : 'alert');
        calendarFeedback.hidden = false;
    }

    function hideCalendarFeedback() {
        if (calendarFeedback) {
            calendarFeedback.hidden = true;
            calendarFeedback.textContent = '';
        }
    }

    function showCreateNotice(message, type = 'success') {
        if (!createPrefillNotice) {
            return;
        }
        createPrefillNotice.textContent = message;
        createPrefillNotice.className = `sched-alert ${type === 'error' ? 'is-error' : 'is-success'}`;
        createPrefillNotice.setAttribute('role', type === 'error' ? 'alert' : 'status');
        createPrefillNotice.hidden = false;
    }

    function currentFilterValues() {
        return {
            keyword: keywordFilter ? keywordFilter.value.trim().toLowerCase() : '',
            semester: semesterFilter ? semesterFilter.value : '',
            room: roomFilter ? roomFilter.value : '',
            status: statusFilter ? statusFilter.value : '',
            teacher: teacherFilter ? teacherFilter.value : '',
            conflictOnly,
            showReservations: showReservationsToggle ? showReservationsToggle.checked : true,
        };
    }

    function syncLegendButtons(filters) {
        legendStatusBtns.forEach((btn) => {
            const active = filters.status === btn.dataset.legendStatus;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        if (legendConflictBtn) {
            legendConflictBtn.setAttribute('aria-pressed', filters.conflictOnly ? 'true' : 'false');
        }
    }

    function matchesFilters(item, filters) {
        if (filters.keyword) {
            const haystack = (item.searchText || `${item.courseName || ''} ${item.teacherName || ''} ${item.roomLabel || ''} ${item.notes || ''}`).toLowerCase();
            if (!haystack.includes(filters.keyword)) {
                return false;
            }
        }
        if (filters.semester === 'weekly') {
            if (!item.isWeekly) {
                return false;
            }
        } else if (filters.semester) {
            if (!item.isWeekly && item.semester !== filters.semester) {
                return false;
            }
        }
        if (filters.room && String(item.roomId) !== filters.room) {
            return false;
        }
        if (filters.status && item.status !== filters.status) {
            return false;
        }
        if (filters.teacher && String(item.teacherId) !== filters.teacher) {
            return false;
        }
        if (filters.conflictOnly && !item.hasConflict) {
            return false;
        }
        return true;
    }

    function buildCalendarEvent(item) {
        const classes = [`sched-ev-${item.status}`];
        if (item.hasConflict) {
            classes.push('sched-ev-conflict');
        }
        const prefix = item.hasConflict ? '【衝堂】' : '';
        const modeTag = item.isWeekly ? '[每週] ' : '';
        const canDrag = isAdmin && item.status !== 'approved';

        if (item.isWeekly) {
            return {
                id: String(item.id),
                title: `${prefix}${modeTag}${item.courseName}（${item.teacherName} / ${item.roomLabel}）`,
                daysOfWeek: [item.fcDayOfWeek],
                startTime: item.startTime,
                endTime: item.endTime,
                editable: canDrag,
                startEditable: canDrag,
                durationEditable: canDrag,
                classNames: classes,
                extendedProps: { ...item, kind: 'schedule' },
            };
        }

        return {
            id: String(item.id),
            title: `${prefix}${item.courseName}（${item.teacherName} / ${item.roomLabel}）`,
            start: `${item.date}T${item.startTime}`,
            end: `${item.date}T${item.endTime}`,
            editable: canDrag,
            startEditable: canDrag,
            durationEditable: canDrag,
            classNames: classes,
            extendedProps: { ...item, kind: 'schedule' },
        };
    }

    function buildReservationEvent(res) {
        return {
            id: `rsv-${res.id}`,
            title: `[已借用] ${res.roomLabel}（${res.statusLabel}）`,
            start: `${res.date}T${res.startTime}`,
            end: `${res.date}T${res.endTime}`,
            editable: false,
            startEditable: false,
            durationEditable: false,
            classNames: ['sched-ev-reservation'],
            extendedProps: { ...res, kind: 'reservation' },
        };
    }

    function showEventDetail(props) {
        if (!eventDetailEl || !props) {
            return;
        }
        if (props.kind === 'reservation') {
            if (eventDetailTitle) {
                eventDetailTitle.textContent = `教室已有借用紀錄：${props.roomLabel}`;
            }
            if (eventDetailPriority) {
                eventDetailPriority.textContent = '';
                eventDetailPriority.hidden = true;
            }
            if (eventDetailBadge) {
                eventDetailBadge.textContent = props.statusLabel || '已借用';
                eventDetailBadge.className = 'sched-badge is-single';
            }
            if (eventDetailMeta) {
                eventDetailMeta.textContent = `${props.date} ${props.rangeText || ''} · 此教室於該時段已被借用，排課無法重疊。`;
            }
            if (eventDetailConflict) {
                eventDetailConflict.textContent = '';
                eventDetailConflict.hidden = true;
            }
            if (eventDetailExtra) {
                eventDetailExtra.textContent = '';
                eventDetailExtra.hidden = true;
            }
            if (eventDetailJump) {
                eventDetailJump.hidden = true;
            }
            eventDetailEl.hidden = false;
            return;
        }

        if (eventDetailTitle) {
            eventDetailTitle.textContent = props.courseName;
        }
        if (eventDetailPriority) {
            if (props.preferenceLabel) {
                eventDetailPriority.textContent = props.preferenceLabel;
                eventDetailPriority.hidden = false;
            } else {
                eventDetailPriority.textContent = '';
                eventDetailPriority.hidden = true;
            }
        }
        if (eventDetailMeta) {
            eventDetailMeta.textContent = `${props.whenLabel} ${props.startShort}–${props.endShort} · ${props.roomLabel} · ${props.teacherName}`;
        }
        if (eventDetailBadge) {
            eventDetailBadge.textContent = props.statusLabel;
            eventDetailBadge.className = `sched-badge is-${props.status}`;
        }
        if (eventDetailConflict) {
            if (props.hasConflict && props.conflictText) {
                eventDetailConflict.textContent = `衝突：${props.conflictText}`;
                eventDetailConflict.hidden = false;
            } else {
                eventDetailConflict.textContent = '';
                eventDetailConflict.hidden = true;
            }
        }
        if (eventDetailExtra) {
            const extraParts = [];
            if (props.notes) {
                extraParts.push(`備註：${props.notes}`);
            }
            if (props.status === 'rejected' && props.rejectReason) {
                extraParts.push(`退件原因：${props.rejectReason}`);
            }
            if (extraParts.length > 0) {
                eventDetailExtra.textContent = extraParts.join(' ｜ ');
                eventDetailExtra.hidden = false;
            } else {
                eventDetailExtra.textContent = '';
                eventDetailExtra.hidden = true;
            }
        }
        if (eventDetailJump) {
            const targetRow = document.getElementById(`schedule-row-${props.id}`);
            if (targetRow) {
                eventDetailJump.dataset.jumpRow = String(props.id);
                eventDetailJump.textContent = targetRow.dataset.locked === '1' ? '前往檢視此筆' : '前往編輯此筆';
                eventDetailJump.hidden = false;
            } else {
                eventDetailJump.hidden = true;
            }
        }
        eventDetailEl.hidden = false;
    }

    function applyFilters({ jumpToSemesterDate = false } = {}) {
        const filters = currentFilterValues();
        syncLegendButtons(filters);

        const filteredEvents = allEvents.filter((ev) => matchesFilters(ev, filters));
        lastFilteredEvents = filteredEvents;
        const filteredReservations = filters.showReservations
            ? allReservations.filter((res) => !filters.room || String(res.roomId) === filters.room)
            : [];

        if (calendar) {
            calendar.removeAllEvents();
            filteredEvents.forEach((ev) => calendar.addEvent(buildCalendarEvent(ev)));
            filteredReservations.forEach((res) => calendar.addEvent(buildReservationEvent(res)));
            if (jumpToSemesterDate && filters.semester && filters.semester !== 'weekly') {
                const firstDated = filteredEvents.find((ev) => !ev.isWeekly && ev.date);
                if (firstDated) {
                    calendar.gotoDate(firstDated.date);
                }
            }
        }

        let visibleRows = 0;
        tableRows.forEach((row) => {
            const rowItem = {
                searchText: row.dataset.search || '',
                isWeekly: row.dataset.isWeekly === '1',
                hasConflict: row.dataset.hasConflict === '1',
                semester: row.dataset.semester || '',
                roomId: row.dataset.roomId || '',
                status: row.dataset.status || '',
                teacherId: row.dataset.teacherId || '',
            };
            const visible = matchesFilters(rowItem, filters);
            row.hidden = !visible;
            if (visible) {
                visibleRows += 1;
            }
        });

        if (tableCountEl) {
            tableCountEl.textContent = String(visibleRows);
        }
        if (filterEmptyEl) {
            filterEmptyEl.hidden = !(tableRows.length > 0 && visibleRows === 0);
        }

        const hasActiveFilter = Boolean(
            filters.keyword || filters.semester || filters.room || filters.status || filters.teacher || filters.conflictOnly
        );
        if (resetFilterBtn) {
            resetFilterBtn.disabled = !hasActiveFilter;
        }
        if (summaryEl) {
            const rsvNote = filteredReservations.length > 0 ? `，含 ${filteredReservations.length} 筆教室借用參考` : '';
            summaryEl.textContent = hasActiveFilter
                ? `已篩選顯示 ${filteredEvents.length} 筆全校排課（共 ${allEvents.length} 筆${rsvNote}）`
                : `目前顯示全校 ${allEvents.length} 筆排課${rsvNote}`;
        }
    }

    function jumpToScheduleRow(scheduleId) {
        const row = document.getElementById(`schedule-row-${scheduleId}`);
        if (!row) {
            return;
        }
        if (row.hidden) {
            if (keywordFilter) keywordFilter.value = '';
            if (semesterFilter) semesterFilter.value = '';
            if (roomFilter) roomFilter.value = '';
            if (statusFilter) statusFilter.value = '';
            if (teacherFilter) teacherFilter.value = '';
            conflictOnly = false;
            applyFilters();
        }
        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        row.classList.add('is-highlighted');
        const firstControl = row.querySelector('input:not([disabled]), select:not([disabled])');
        if (firstControl) {
            firstControl.focus({ preventScroll: true });
        }
        window.setTimeout(() => {
            row.classList.remove('is-highlighted');
        }, 2200);
    }

    function normalizeTime(timeStr) {
        if (!timeStr) {
            return '';
        }
        return timeStr.length === 5 ? `${timeStr}:00` : timeStr;
    }

    function isoDayFromDateStr(dateStr) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(dateStr || '')) {
            return 0;
        }
        const [y, m, d] = dateStr.split('-').map(Number);
        const dt = new Date(y, m - 1, d);
        return dt.getDay() === 0 ? 7 : dt.getDay();
    }

    function todayDateStr() {
        const now = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
    }

    function timesOverlap(startA, endA, startB, endB) {
        const sA = normalizeTime(startA);
        const eA = normalizeTime(endA);
        const sB = normalizeTime(startB);
        const eB = normalizeTime(endB);
        return sA === sB || (sA < eB && eA > sB);
    }

    function candidateSharesDayWithEvent(candidate, ev) {
        if (!candidate.isWeekly && !ev.isWeekly) {
            return candidate.date !== '' && candidate.date === ev.date;
        }
        return candidate.dayOfWeek > 0 && candidate.dayOfWeek === Number(ev.dayOfWeek || 0);
    }

    function candidateMatchesReservation(candidate, res) {
        if (!candidate.isWeekly) {
            return candidate.date !== '' && res.date === candidate.date;
        }
        return res.date >= todayDateStr() && isoDayFromDateStr(res.date) === candidate.dayOfWeek;
    }

    function readCreateCandidate() {
        if (!createForm) {
            return null;
        }
        const typeSelect = createForm.querySelector('#new-schedule-type');
        const dowSelect = createForm.querySelector('#new-day-of-week');
        const dateInput = createForm.querySelector('#new-date');
        const startInput = createForm.querySelector('#new-start-time');
        const endInput = createForm.querySelector('#new-end-time');
        const roomSelect = createForm.querySelector('#new-room');
        const teacherSelect = createForm.querySelector('#new-teacher');

        const isWeekly = !typeSelect || typeSelect.value === 'weekly';
        const date = dateInput ? dateInput.value.trim() : '';
        const dayOfWeek = isWeekly ? Number(dowSelect?.value || 0) : isoDayFromDateStr(date);
        const start = startInput ? startInput.value.trim() : '';
        const end = endInput ? endInput.value.trim() : '';
        const roomId = Number(roomSelect?.value || 0);
        const teacherId = isAdmin ? Number(teacherSelect?.value || currentUserId) : currentUserId;

        const hasValidWindow = Boolean(
            dayOfWeek >= 1 && dayOfWeek <= 7
            && (isWeekly || date !== '')
            && start >= '08:00' && end <= '22:20' && start < end
        );

        return {
            isWeekly,
            date,
            dayOfWeek,
            start,
            end,
            roomId,
            teacherId,
            hasValidWindow,
        };
    }

    function updateCreateAvailabilityAndConflicts() {
        if (!createForm) {
            return;
        }
        const candidate = readCreateCandidate();
        const roomSelect = createForm.querySelector('#new-room');

        if (roomSelect) {
            Array.from(roomSelect.options).forEach((opt) => {
                const base = opt.dataset.baseLabel;
                if (!base) {
                    return;
                }
                if (!candidate || !candidate.hasValidWindow) {
                    opt.textContent = base;
                    return;
                }
                const optRoomId = Number(opt.value || 0);
                const hitRes = allReservations.some(
                    (res) => Number(res.roomId) === optRoomId
                        && candidateMatchesReservation(candidate, res)
                        && timesOverlap(candidate.start, candidate.end, res.startTime, res.endTime)
                );
                if (hitRes) {
                    opt.textContent = `${base}（已有借用）`;
                    return;
                }
                const hitCourse = allEvents.some(
                    (ev) => ev.status !== 'rejected'
                        && Number(ev.roomId) === optRoomId
                        && candidateSharesDayWithEvent(candidate, ev)
                        && timesOverlap(candidate.start, candidate.end, ev.startTime, ev.endTime)
                );
                opt.textContent = hitCourse ? `${base}（已有排課）` : `${base}（可排）`;
            });
        }

        if (!createConflictPreview) {
            return;
        }
        if (!candidate || !candidate.hasValidWindow) {
            createConflictPreview.hidden = true;
            createConflictPreview.textContent = '';
            return;
        }

        const messages = [];
        let isHardBlock = false;

        if (candidate.roomId > 0) {
            const resHit = allReservations.find(
                (res) => Number(res.roomId) === candidate.roomId
                    && candidateMatchesReservation(candidate, res)
                    && timesOverlap(candidate.start, candidate.end, res.startTime, res.endTime)
            );
            if (resHit) {
                isHardBlock = true;
                messages.push(`空間借用衝突：${resHit.roomLabel} 於 ${resHit.date} ${resHit.rangeText || ''} 已有借用紀錄，送出將被系統擋下，請更換教室或時段。`);
            }
        }

        const overlappingEvents = allEvents.filter((ev) => {
            if (ev.status === 'rejected') {
                return false;
            }
            if (!candidateSharesDayWithEvent(candidate, ev)) {
                return false;
            }
            if (!timesOverlap(candidate.start, candidate.end, ev.startTime, ev.endTime)) {
                return false;
            }
            const sameRoom = candidate.roomId > 0 && Number(ev.roomId) === candidate.roomId;
            const sameTeacher = candidate.teacherId > 0 && Number(ev.teacherId) === candidate.teacherId;
            return sameRoom || sameTeacher;
        });

        overlappingEvents.forEach((ev) => {
            const reasons = [];
            if (candidate.roomId > 0 && Number(ev.roomId) === candidate.roomId) {
                reasons.push(`${ev.roomLabel} 衝堂`);
            }
            if (candidate.teacherId > 0 && Number(ev.teacherId) === candidate.teacherId) {
                reasons.push(`授課老師（${ev.teacherName}）衝堂`);
            }
            if (isAdmin && ev.status === 'approved') {
                isHardBlock = true;
            }
            messages.push(`與《${ev.courseName}》（${ev.whenLabel} ${ev.startShort}–${ev.endShort}，${ev.preferenceLabel || '第 1 志願'}／${ev.statusLabel}）發生 ${reasons.join('、')}`);
        });

        if (messages.length === 0) {
            createConflictPreview.hidden = true;
            createConflictPreview.textContent = '';
            return;
        }

        const headerText = isHardBlock
            ? '⚠️ 偵測到不可重疊衝突：'
            : '⚠️ 即時衝堂提醒（仍可送出由管理員協調，或改選標示「可排」的教室）：';
        createConflictPreview.className = `sched-alert ${isHardBlock ? 'is-error' : 'is-warning'} sched-conflict-preview`;
        createConflictPreview.textContent = `${headerText} ${messages.join('；')}`;
        createConflictPreview.hidden = false;
    }

    function snapSelectionToPeriods(rawStart, rawEnd) {
        if (periodKeys.length === 0) {
            return null;
        }
        const startIdx = periodKeys.findIndex((code) => periods[code][1] > rawStart);
        let endIdx = -1;
        for (let i = periodKeys.length - 1; i >= 0; i -= 1) {
            if (periods[periodKeys[i]][0] < rawEnd) {
                endIdx = i;
                break;
            }
        }
        if (startIdx === -1) {
            return null;
        }
        if (endIdx < startIdx) {
            endIdx = startIdx;
        }
        const fromCode = periodKeys[startIdx];
        const toCode = periodKeys[endIdx];
        return {
            fromCode,
            toCode,
            start: periods[fromCode][0],
            end: periods[toCode][1],
        };
    }

    function clampTimeToCampusWindow(timeStr, fallback) {
        if (!timeStr) {
            return fallback;
        }
        if (timeStr < '08:00') {
            return '08:00';
        }
        if (timeStr > '22:20') {
            return '22:20';
        }
        return timeStr;
    }

    function prefillCreateFormFromSelection(startObj, endObj) {
        if (!createForm) {
            return;
        }
        const pad = (n) => String(n).padStart(2, '0');
        const dateStr = `${startObj.getFullYear()}-${pad(startObj.getMonth() + 1)}-${pad(startObj.getDate())}`;
        const isoDay = startObj.getDay() === 0 ? 7 : startObj.getDay();
        const rawStart = clampTimeToCampusWindow(`${pad(startObj.getHours())}:${pad(startObj.getMinutes())}`, '08:10');
        let rawEnd = clampTimeToCampusWindow(`${pad(endObj.getHours())}:${pad(endObj.getMinutes())}`, '09:00');
        if (rawEnd <= rawStart) {
            rawEnd = '22:20';
        }

        const snapped = snapSelectionToPeriods(rawStart, rawEnd);
        const startStr = snapped ? snapped.start : rawStart;
        const endStr = snapped ? snapped.end : rawEnd;

        const typeSelect = createForm.querySelector('#new-schedule-type');
        const dowSelect = createForm.querySelector('#new-day-of-week');
        const dateInput = createForm.querySelector('#new-date');
        const startInput = createForm.querySelector('#new-start-time');
        const endInput = createForm.querySelector('#new-end-time');
        const roomSelect = createForm.querySelector('#new-room');
        const courseInput = createForm.querySelector('#new-course-name');

        if (dowSelect) {
            dowSelect.value = String(isoDay);
        }
        if (dateInput) {
            dateInput.value = dateStr;
        }
        if (startInput) {
            startInput.value = startStr;
        }
        if (endInput) {
            endInput.value = endStr;
        }
        if (roomSelect && roomFilter && roomFilter.value) {
            roomSelect.value = roomFilter.value;
        }
        if (startPeriodSelect) {
            startPeriodSelect.value = snapped ? snapped.fromCode : '';
        }
        if (endPeriodSelect) {
            endPeriodSelect.value = snapped ? snapped.toCode : '';
        }

        const isWeekly = !typeSelect || typeSelect.value === 'weekly';
        const wText = weekdayLabels[isoDay] || '';
        const whenDesc = isWeekly ? `每${wText}` : `${dateStr}（${wText}）`;
        const periodTag = snapped
            ? (snapped.fromCode === snapped.toCode ? `並自動對齊暨大 ${snapped.fromCode} 節` : `並自動對齊暨大 ${snapped.fromCode}–${snapped.toCode} 節`)
            : '';
        showCreateNotice(`已從週日曆帶入${periodTag}「${whenDesc} ${startStr}–${endStr}」，請確認教室並輸入課程名稱後送出。`);
        updateCreateAvailabilityAndConflicts();

        const section = document.getElementById('create-schedule-section');
        if (section) {
            section.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        if (courseInput) {
            window.setTimeout(() => courseInput.focus({ preventScroll: true }), 250);
        }
    }

    function updateEventTime(info) {
        if (info.event.extendedProps && info.event.extendedProps.kind === 'reservation') {
            info.revert();
            return;
        }
        hideCalendarFeedback();
        const startObj = info.event.start;
        const endObj = info.event.end || new Date(startObj.getTime() + 60 * 60 * 1000);
        const isWeekly = Boolean(info.event.extendedProps && info.event.extendedProps.isWeekly);

        const pad = (n) => String(n).padStart(2, '0');
        const dateStr = `${startObj.getFullYear()}-${pad(startObj.getMonth() + 1)}-${pad(startObj.getDate())}`;
        const isoDay = startObj.getDay() === 0 ? 7 : startObj.getDay();
        const startStr = `${pad(startObj.getHours())}:${pad(startObj.getMinutes())}:00`;
        const endStr = `${pad(endObj.getHours())}:${pad(endObj.getMinutes())}:00`;

        fetch(dragUpdateUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfHash,
            },
            body: JSON.stringify({
                id: info.event.id,
                schedule_date: isWeekly ? null : dateStr,
                day_of_week: isoDay,
                start_time: startStr,
                end_time: endStr,
            }),
        })
            .then((res) => res.json())
            .then((data) => {
                if (data.csrf_hash) {
                    csrfHash = data.csrf_hash;
                }
                if (data.status === 'success') {
                    showCalendarFeedback('已更新課程時段，正在同步課表與衝堂狀態…', 'success');
                    window.location.reload();
                } else {
                    showCalendarFeedback(`無法更新時段：${data.message || '權限不足或時段衝突'}`, 'error');
                    info.revert();
                }
            })
            .catch(() => {
                showCalendarFeedback('連線錯誤，無法儲存拖曳結果，已還原原時段。', 'error');
                info.revert();
            });
    }

    if (calendarEl && typeof window.FullCalendar !== 'undefined') {
        calendar = new window.FullCalendar.Calendar(calendarEl, {
            initialView: 'timeGridWeek',
            locale: 'zh-tw',
            buttonText: {
                today: '本週',
                week: '週課表',
                day: '日檢視',
                list: '清單',
            },
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'timeGridWeek,timeGridDay,listWeek',
            },
            slotMinTime: '08:00:00',
            slotMaxTime: '22:30:00',
            allDaySlot: false,
            slotEventOverlap: false,
            height: 'auto',
            selectable: true,
            selectMirror: true,
            editable: isAdmin,
            events: [],
            select: (info) => {
                prefillCreateFormFromSelection(info.start, info.end);
                calendar.unselect();
            },
            eventClick: (info) => {
                showEventDetail(info.event.extendedProps);
            },
            eventDrop: (info) => {
                updateEventTime(info);
            },
            eventResize: (info) => {
                updateEventTime(info);
            },
        });
        calendar.render();
    }

    // 暨大節次快選套用
    if (applyPeriodBtn && startPeriodSelect && endPeriodSelect && createForm) {
        startPeriodSelect.addEventListener('change', () => {
            if (startPeriodSelect.value && !endPeriodSelect.value) {
                endPeriodSelect.value = startPeriodSelect.value;
            }
        });
        applyPeriodBtn.addEventListener('click', () => {
            const fromCode = startPeriodSelect.value;
            const toCode = endPeriodSelect.value || fromCode;
            if (!fromCode || !periods[fromCode] || !periods[toCode]) {
                showCreateNotice('請先選擇要套用的開始節次（例如 b 節到 d 節）。', 'error');
                startPeriodSelect.focus();
                return;
            }
            if (periodKeys.indexOf(toCode) < periodKeys.indexOf(fromCode)) {
                showCreateNotice('結束節次不能早於開始節次。', 'error');
                endPeriodSelect.focus();
                return;
            }
            const startInput = createForm.querySelector('#new-start-time');
            const endInput = createForm.querySelector('#new-end-time');
            const startTime = periods[fromCode][0];
            const endTime = periods[toCode][1];
            if (startInput) startInput.value = startTime;
            if (endInput) endInput.value = endTime;
            if (createTimeError) {
                createTimeError.textContent = '';
                createTimeError.hidden = true;
            }
            endInput?.removeAttribute('aria-invalid');
            const rangeName = fromCode === toCode ? `${fromCode} 節` : `${fromCode}–${toCode} 節`;
            showCreateNotice(`已套用暨大 ${rangeName}（${startTime}–${endTime}）。`);
            updateCreateAvailabilityAndConflicts();
        });
    }

    // 課程清單內每一列的節次快選與時間防呆
    document.querySelectorAll('[data-row-period-scope]').forEach((scope) => {
        const row = scope.closest('[data-schedule-row]');
        const fromSel = scope.querySelector('[data-row-period-from]');
        const toSel = scope.querySelector('[data-row-period-to]');
        const applyBtn = scope.querySelector('[data-row-period-apply]');
        if (!row || !fromSel || !toSel || !applyBtn) {
            return;
        }
        fromSel.addEventListener('change', () => {
            if (fromSel.value && !toSel.value) {
                toSel.value = fromSel.value;
            }
        });
        applyBtn.addEventListener('click', () => {
            const fromCode = fromSel.value;
            const toCode = toSel.value || fromCode;
            if (!fromCode || !periods[fromCode] || !periods[toCode]) {
                fromSel.focus();
                return;
            }
            if (periodKeys.indexOf(toCode) < periodKeys.indexOf(fromCode)) {
                toSel.focus();
                return;
            }
            const startInput = row.querySelector('input[name="start_time"]');
            const endInput = row.querySelector('input[name="end_time"]');
            if (startInput) startInput.value = periods[fromCode][0];
            if (endInput) endInput.value = periods[toCode][1];
        });
    });

    document.querySelectorAll('form[id^="schedule-edit-"]').forEach((editForm) => {
        editForm.addEventListener('submit', (event) => {
            const row = editForm.closest('[data-schedule-row]');
            if (!row) {
                return;
            }
            const startInput = row.querySelector('input[name="start_time"]');
            const endInput = row.querySelector('input[name="end_time"]');
            const startVal = (startInput?.value || '').slice(0, 5);
            const endVal = (endInput?.value || '').slice(0, 5);
            if (!startVal || !endVal || startVal < '08:00' || endVal > '22:20' || startVal >= endVal) {
                event.preventDefault();
                showCalendarFeedback('請確認起訖時間介於 08:00–22:20，且結束時間晚於開始時間。', 'error');
                endInput?.focus();
            }
        });
    });

    // 匯出課表 CSV（含 UTF-8 BOM 供 Excel 正確開啟繁體中文）
    function csvCell(value) {
        const str = String(value ?? '');
        if (/[",\r\n]/.test(str)) {
            return `"${str.replace(/"/g, '""')}"`;
        }
        return str;
    }

    if (exportCsvBtn) {
        exportCsvBtn.addEventListener('click', () => {
            const headers = [
                '課程名稱',
                '授課老師',
                '教室',
                '志願順位',
                '排課方式',
                '上課星期/日期',
                '開始時間',
                '結束時間',
                '節次',
                '審核狀態',
                '衝堂狀態',
                '排課備註',
                '退件原因',
            ];
            const lines = [headers.map(csvCell).join(',')];
            lastFilteredEvents.forEach((ev) => {
                lines.push([
                    ev.courseName,
                    ev.teacherName,
                    ev.roomLabel,
                    ev.preferenceLabel || '第 1 志願',
                    ev.isWeekly ? '每週固定' : '單次日期',
                    ev.whenLabel,
                    ev.startShort,
                    ev.endShort,
                    ev.rangeText || `${ev.startShort}–${ev.endShort}`,
                    ev.statusLabel,
                    ev.hasConflict ? `衝堂（${ev.conflictText}）` : '正常',
                    ev.notes || '',
                    ev.status === 'rejected' ? (ev.rejectReason || '') : '',
                ].map(csvCell).join(','));
            });
            const blob = new Blob([`\uFEFF${lines.join('\r\n')}`], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `志願排課課表_${todayDateStr()}.csv`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 1000);
            showCalendarFeedback(`已匯出 ${lastFilteredEvents.length} 筆課表資料（CSV）。`, 'success');
        });
    }

    if (printScheduleBtn) {
        printScheduleBtn.addEventListener('click', () => {
            window.print();
        });
    }

    if (keywordFilter) {
        keywordFilter.addEventListener('input', () => applyFilters());
    }
    if (semesterFilter) {
        semesterFilter.addEventListener('change', () => applyFilters({ jumpToSemesterDate: true }));
    }
    if (roomFilter) {
        roomFilter.addEventListener('change', () => applyFilters());
    }
    if (statusFilter) {
        statusFilter.addEventListener('change', () => applyFilters());
    }
    if (teacherFilter) {
        teacherFilter.addEventListener('change', () => applyFilters());
    }
    if (showReservationsToggle) {
        showReservationsToggle.addEventListener('change', () => applyFilters());
    }

    legendStatusBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.legendStatus || '';
            if (statusFilter) {
                statusFilter.value = statusFilter.value === target ? '' : target;
            }
            applyFilters();
        });
    });

    if (legendConflictBtn) {
        legendConflictBtn.addEventListener('click', () => {
            conflictOnly = !conflictOnly;
            applyFilters();
        });
    }

    if (resetFilterBtn) {
        resetFilterBtn.addEventListener('click', () => {
            if (keywordFilter) keywordFilter.value = '';
            if (semesterFilter) semesterFilter.value = '';
            if (roomFilter) roomFilter.value = '';
            if (statusFilter) statusFilter.value = '';
            if (teacherFilter) teacherFilter.value = '';
            conflictOnly = false;
            applyFilters();
            if (calendar) {
                calendar.today();
            }
        });
    }

    if (eventDetailClose && eventDetailEl) {
        eventDetailClose.addEventListener('click', () => {
            eventDetailEl.hidden = true;
        });
    }

    document.addEventListener('click', (event) => {
        const jumpBtn = event.target.closest('[data-jump-row]');
        if (jumpBtn) {
            jumpToScheduleRow(jumpBtn.dataset.jumpRow);
        }
    });

    // 表單起訖時間就地驗證
    if (createForm && createTimeError) {
        const startInput = createForm.querySelector('input[name="start_time"]');
        const endInput = createForm.querySelector('input[name="end_time"]');

        const validateCreateTimes = () => {
            if (!startInput || !endInput) {
                return true;
            }
            const startVal = startInput.value;
            const endVal = endInput.value;
            let errorMessage = '';
            if ((startVal && (startVal < '08:00' || startVal > '22:20')) || (endVal && (endVal < '08:00' || endVal > '22:20'))) {
                errorMessage = '排課時段需介於 08:00 至 22:20 之間。';
            } else if (startVal && endVal && startVal >= endVal) {
                errorMessage = '結束時間必須晚於開始時間。';
            }

            if (errorMessage !== '') {
                createTimeError.textContent = errorMessage;
                createTimeError.hidden = false;
                endInput.setAttribute('aria-invalid', 'true');
                return false;
            }
            createTimeError.textContent = '';
            createTimeError.hidden = true;
            endInput.removeAttribute('aria-invalid');
            return true;
        };

        startInput?.addEventListener('change', validateCreateTimes);
        endInput?.addEventListener('change', validateCreateTimes);
        createForm.addEventListener('submit', (event) => {
            if (!validateCreateTimes()) {
                event.preventDefault();
                endInput?.focus();
            }
        });
    }

    if (createForm) {
        ['#new-teacher', '#new-room', '#new-schedule-type', '#new-day-of-week', '#new-date', '#new-start-time', '#new-end-time'].forEach((selector) => {
            const el = createForm.querySelector(selector);
            if (el) {
                el.addEventListener('change', updateCreateAvailabilityAndConflicts);
                el.addEventListener('input', updateCreateAvailabilityAndConflicts);
            }
        });
    }

    applyFilters();
    updateCreateAvailabilityAndConflicts();
});
