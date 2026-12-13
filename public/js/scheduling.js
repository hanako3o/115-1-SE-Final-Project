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

    const legendStatusBtns = Array.from(document.querySelectorAll('[data-legend-status]'));
    const legendConflictBtn = document.querySelector('[data-legend-conflict]');

    const calendarEl = document.getElementById('calendar');
    const calendarFeedback = document.getElementById('calendar-feedback');
    const eventDetailEl = document.getElementById('calendar-event-detail');
    const eventDetailTitle = document.getElementById('event-detail-title');
    const eventDetailMeta = document.getElementById('event-detail-meta');
    const eventDetailBadge = document.getElementById('event-detail-badge');
    const eventDetailConflict = document.getElementById('event-detail-conflict');
    const eventDetailJump = document.getElementById('event-detail-jump');
    const eventDetailClose = document.getElementById('event-detail-close');

    const createForm = document.getElementById('schedule-create-form');
    const createPrefillNotice = document.getElementById('create-prefill-notice');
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

    function syncScheduleTypeScope(container) {
        const typeSelect = container.querySelector('[data-schedule-type-select]');
        if (!typeSelect) {
            return;
        }
        const isWeekly = typeSelect.value === 'weekly';
        const weeklyField = container.querySelector('[data-weekly-field]');
        const singleField = container.querySelector('[data-single-field]');

        if (weeklyField) {
            weeklyField.hidden = !isWeekly;
            weeklyField.querySelectorAll('select, input').forEach((ctrl) => {
                ctrl.disabled = !isWeekly;
                ctrl.required = isWeekly;
            });
        }
        if (singleField) {
            singleField.hidden = isWeekly;
            singleField.querySelectorAll('select, input').forEach((ctrl) => {
                ctrl.disabled = isWeekly;
                ctrl.required = !isWeekly;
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
            const haystack = (item.searchText || `${item.courseName || ''} ${item.teacherName || ''} ${item.roomLabel || ''}`).toLowerCase();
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

        if (item.isWeekly) {
            return {
                id: String(item.id),
                title: `${prefix}${modeTag}${item.courseName}（${item.teacherName} / ${item.roomLabel}）`,
                daysOfWeek: [item.fcDayOfWeek],
                startTime: item.startTime,
                endTime: item.endTime,
                classNames: classes,
                extendedProps: { ...item, kind: 'schedule' },
            };
        }

        return {
            id: String(item.id),
            title: `${prefix}${item.courseName}（${item.teacherName} / ${item.roomLabel}）`,
            start: `${item.date}T${item.startTime}`,
            end: `${item.date}T${item.endTime}`,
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
            if (eventDetailJump) {
                eventDetailJump.hidden = true;
            }
            eventDetailEl.hidden = false;
            return;
        }

        if (eventDetailTitle) {
            eventDetailTitle.textContent = props.courseName;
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
        if (eventDetailJump) {
            const targetRow = document.getElementById(`schedule-row-${props.id}`);
            if (targetRow) {
                eventDetailJump.dataset.jumpRow = String(props.id);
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
        const startStr = clampTimeToCampusWindow(`${pad(startObj.getHours())}:${pad(startObj.getMinutes())}`, '08:10');
        let endStr = clampTimeToCampusWindow(`${pad(endObj.getHours())}:${pad(endObj.getMinutes())}`, '09:00');
        if (endStr <= startStr) {
            endStr = '22:20';
        }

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
            startPeriodSelect.value = '';
        }
        if (endPeriodSelect) {
            endPeriodSelect.value = '';
        }

        const isWeekly = !typeSelect || typeSelect.value === 'weekly';
        const wText = weekdayLabels[isoDay] || '';
        const whenDesc = isWeekly ? `每${wText}` : `${dateStr}（${wText}）`;
        showCreateNotice(`已從週日曆帶入「${whenDesc} ${startStr}–${endStr}」，請確認教室並輸入課程名稱後送出。`);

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

    applyFilters();
});
