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
    const allEvents = Array.isArray(config.events) ? config.events : [];

    const semesterFilter = document.getElementById('filter-semester');
    const roomFilter = document.getElementById('filter-room');
    const statusFilter = document.getElementById('filter-status');
    const teacherFilter = document.getElementById('filter-teacher');
    const resetFilterBtn = document.getElementById('filter-reset');

    const calendarEl = document.getElementById('calendar');
    const calendarFeedback = document.getElementById('calendar-feedback');
    const eventDetailEl = document.getElementById('calendar-event-detail');
    const eventDetailTitle = document.getElementById('event-detail-title');
    const eventDetailMeta = document.getElementById('event-detail-meta');
    const eventDetailBadge = document.getElementById('event-detail-badge');
    const eventDetailConflict = document.getElementById('event-detail-conflict');
    const eventDetailJump = document.getElementById('event-detail-jump');
    const eventDetailClose = document.getElementById('event-detail-close');

    const tableRows = Array.from(document.querySelectorAll('[data-schedule-row]'));
    const tableCountEl = document.getElementById('schedule-visible-count');
    const filterEmptyEl = document.getElementById('schedule-filter-empty');
    const summaryEl = document.getElementById('sched-filter-summary');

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

    function currentFilterValues() {
        return {
            semester: semesterFilter ? semesterFilter.value : '',
            room: roomFilter ? roomFilter.value : '',
            status: statusFilter ? statusFilter.value : '',
            teacher: teacherFilter ? teacherFilter.value : '',
        };
    }

    function matchesFilters(item, filters) {
        if (filters.semester === 'weekly') {
            if (!item.isWeekly) {
                return false;
            }
        } else if (filters.semester) {
            // 每週固定課程於學期檢視中持續顯示；單次課程則依所屬學期篩選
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
                extendedProps: item,
            };
        }

        return {
            id: String(item.id),
            title: `${prefix}${item.courseName}（${item.teacherName} / ${item.roomLabel}）`,
            start: `${item.date}T${item.startTime}`,
            end: `${item.date}T${item.endTime}`,
            classNames: classes,
            extendedProps: item,
        };
    }

    function showEventDetail(item) {
        if (!eventDetailEl || !item) {
            return;
        }
        if (eventDetailTitle) {
            eventDetailTitle.textContent = item.courseName;
        }
        if (eventDetailMeta) {
            eventDetailMeta.textContent = `${item.whenLabel} ${item.startShort}–${item.endShort} · ${item.roomLabel} · ${item.teacherName}`;
        }
        if (eventDetailBadge) {
            eventDetailBadge.textContent = item.statusLabel;
            eventDetailBadge.className = `sched-badge is-${item.status}`;
        }
        if (eventDetailConflict) {
            if (item.hasConflict && item.conflictText) {
                eventDetailConflict.textContent = `衝突：${item.conflictText}`;
                eventDetailConflict.hidden = false;
            } else {
                eventDetailConflict.textContent = '';
                eventDetailConflict.hidden = true;
            }
        }
        if (eventDetailJump) {
            const targetRow = document.getElementById(`schedule-row-${item.id}`);
            if (targetRow) {
                eventDetailJump.dataset.jumpRow = String(item.id);
                eventDetailJump.hidden = false;
            } else {
                eventDetailJump.hidden = true;
            }
        }
        eventDetailEl.hidden = false;
    }

    function applyFilters({ jumpToSemesterDate = false } = {}) {
        const filters = currentFilterValues();
        const filteredEvents = allEvents.filter((ev) => matchesFilters(ev, filters));

        if (calendar) {
            calendar.removeAllEvents();
            filteredEvents.forEach((ev) => calendar.addEvent(buildCalendarEvent(ev)));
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
                isWeekly: row.dataset.isWeekly === '1',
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

        const hasActiveFilter = Boolean(filters.semester || filters.room || filters.status || filters.teacher);
        if (resetFilterBtn) {
            resetFilterBtn.disabled = !hasActiveFilter;
        }
        if (summaryEl) {
            summaryEl.textContent = hasActiveFilter
                ? `已篩選顯示 ${filteredEvents.length} 筆全校排課（共 ${allEvents.length} 筆）`
                : `目前顯示全校 ${allEvents.length} 筆排課`;
        }
    }

    function jumpToScheduleRow(scheduleId) {
        const row = document.getElementById(`schedule-row-${scheduleId}`);
        if (!row) {
            return;
        }
        if (row.hidden) {
            if (semesterFilter) semesterFilter.value = '';
            if (roomFilter) roomFilter.value = '';
            if (statusFilter) statusFilter.value = '';
            if (teacherFilter) teacherFilter.value = '';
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

    function updateEventTime(info) {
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
            editable: isAdmin,
            events: allEvents.map(buildCalendarEvent),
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
    if (resetFilterBtn) {
        resetFilterBtn.addEventListener('click', () => {
            if (semesterFilter) semesterFilter.value = '';
            if (roomFilter) roomFilter.value = '';
            if (statusFilter) statusFilter.value = '';
            if (teacherFilter) teacherFilter.value = '';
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
    const createForm = document.getElementById('schedule-create-form');
    const createTimeError = document.getElementById('create-time-error');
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
