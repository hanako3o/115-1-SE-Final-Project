<?php
$weekdayLabels = $weekdayLabels ?? [
    1 => '週一',
    2 => '週二',
    3 => '週三',
    4 => '週四',
    5 => '週五',
    6 => '週六',
    7 => '週日',
];
$preferenceLabels = $preferenceLabels ?? [
    1 => '第 1 志願',
    2 => '第 2 志願',
    3 => '第 3 志願',
];
$currentUserId = $currentUserId ?? (int) auth()->id();
$periodOptions = $periodOptions ?? \App\Libraries\Reservations\TimeSlot::PERIODS;
$activeReservations = $activeReservations ?? [];

/**
 * 依排課日期推算台灣大專學期代碼與顯示文字（例：2026-09-15 -> 115-1 / 115 學年第 1 學期）
 */
$toSemester = static function (?string $date): array {
    if ($date === null || ! preg_match('/^(\d{4})-(\d{2})-\d{2}$/', $date, $m)) {
        return ['key' => '', 'label' => '未分類'];
    }
    $year = (int) $m[1];
    $month = (int) $m[2];
    if ($month >= 8) {
        $rocYear = $year - 1911;
        $term = 1;
    } elseif ($month === 1) {
        $rocYear = $year - 1912;
        $term = 1;
    } else {
        $rocYear = $year - 1912;
        $term = 2;
    }

    return [
        'key'   => "{$rocYear}-{$term}",
        'label' => "{$rocYear} 學年第 {$term} 學期",
    ];
};

$resolveDay = static function (array $row): int {
    $dow = (int) ($row['day_of_week'] ?? 0);
    if ($dow >= 1 && $dow <= 7) {
        return $dow;
    }
    if (! empty($row['schedule_date'])) {
        return (int) date('N', strtotime((string) $row['schedule_date']));
    }

    return 1;
};

$statusMeta = [
    'approved' => ['label' => '已核准', 'class' => 'is-approved'],
    'pending'  => ['label' => '待審核', 'class' => 'is-pending'],
    'rejected' => ['label' => '已退件', 'class' => 'is-rejected'],
];

$conflictReasonsById = [];
foreach ($conflicts as $c) {
    $idA = (int) ($c['course_a']['id'] ?? 0);
    $idB = (int) ($c['course_b']['id'] ?? 0);
    $reason = (string) ($c['reason'] ?? '時段重疊');
    if ($idA > 0) {
        $conflictReasonsById[$idA][] = $reason;
    }
    if ($idB > 0) {
        $conflictReasonsById[$idB][] = $reason;
    }
}
foreach ($conflictReasonsById as $id => $list) {
    $conflictReasonsById[$id] = array_values(array_unique($list));
}

$semesters = [];
$todaySemester = $toSemester(date('Y-m-d'));
if ($todaySemester['key'] !== '') {
    $semesters[$todaySemester['key']] = $todaySemester['label'];
}

$statusCounts = ['approved' => 0, 'pending' => 0, 'rejected' => 0];
$calendarEvents = [];
foreach ($allSchedules as $item) {
    $st = isset($statusMeta[$item['status'] ?? '']) ? $item['status'] : 'pending';
    $statusCounts[$st]++;
    $isWeekly = empty($item['schedule_date']);
    $dayOfWeek = $resolveDay($item);
    $weekdayText = $weekdayLabels[$dayOfWeek] ?? '';
    $sem = $isWeekly ? ['key' => 'weekly', 'label' => '每週固定'] : $toSemester((string) $item['schedule_date']);
    if (! $isWeekly && $sem['key'] !== '') {
        $semesters[$sem['key']] = $sem['label'];
    }
    $itemId = (int) $item['id'];
    $reasons = $conflictReasonsById[$itemId] ?? [];
    $whenLabel = $isWeekly
        ? "每{$weekdayText}"
        : ($weekdayText !== '' ? "{$item['schedule_date']}（{$weekdayText}）" : (string) $item['schedule_date']);

    $itemRank = (int) ($item['preference_rank'] ?? 1);
    if (! isset($preferenceLabels[$itemRank])) {
        $itemRank = 1;
    }
    $itemNotes = trim((string) ($item['notes'] ?? ''));
    $itemRejectReason = trim((string) ($item['reject_reason'] ?? ''));

    $calendarEvents[] = [
        'id'              => $itemId,
        'courseName'      => (string) $item['course_name'],
        'teacherId'       => (int) ($item['teacher_id'] ?? 0),
        'teacherName'     => (string) ($item['teacher_name'] ?? '未指派'),
        'roomId'          => (int) ($item['room_id'] ?? 0),
        'roomLabel'       => (string) ($roomOptions[$item['room_id']] ?? '未指定教室'),
        'isWeekly'        => $isWeekly,
        'dayOfWeek'       => $dayOfWeek,
        'fcDayOfWeek'     => $dayOfWeek % 7,
        'date'            => $isWeekly ? null : (string) $item['schedule_date'],
        'whenLabel'       => $whenLabel,
        'startTime'       => (string) $item['start_time'],
        'endTime'         => (string) $item['end_time'],
        'startShort'      => substr((string) $item['start_time'], 0, 5),
        'endShort'        => substr((string) $item['end_time'], 0, 5),
        'rangeText'       => \App\Libraries\Reservations\TimeSlot::rangeText((string) $item['start_time'], (string) $item['end_time']),
        'status'          => $st,
        'statusLabel'     => $statusMeta[$st]['label'],
        'preferenceRank'  => $itemRank,
        'preferenceLabel' => $preferenceLabels[$itemRank],
        'notes'           => $itemNotes,
        'rejectReason'    => $itemRejectReason,
        'semester'        => $sem['key'],
        'hasConflict'     => $reasons !== [],
        'conflictText'    => implode('、', $reasons),
    ];
}
krsort($semesters);

$schedulingConfig = [
    'csrfName'         => csrf_token(),
    'csrfHash'         => csrf_hash(),
    'isAdmin'          => (bool) $isAdmin,
    'currentUserId'    => (int) $currentUserId,
    'dragUpdateUrl'    => site_url('schedules/drag-update'),
    'weekdayLabels'    => $weekdayLabels,
    'preferenceLabels' => $preferenceLabels,
    'periods'          => $periodOptions,
    'events'           => $calendarEvents,
    'reservations'     => $activeReservations,
];

$oldScheduleType = (string) old('schedule_type', 'weekly');
if (! in_array($oldScheduleType, ['weekly', 'single'], true)) {
    $oldScheduleType = 'weekly';
}
$oldDayOfWeek      = (string) old('day_of_week', '1');
$oldTeacherId      = (string) old('teacher_id', '');
$oldRoomId         = (string) old('room_id', '');
$oldPreferenceRank = (string) old('preference_rank', '1');
if (! in_array($oldPreferenceRank, ['1', '2', '3'], true)) {
    $oldPreferenceRank = '1';
}
$oldNotes = (string) old('notes', '');
?>
<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?>志願排課<?= $this->endSection() ?>
<?= $this->section('head') ?>
    <link rel="stylesheet" href="<?= esc(base_url('css/scheduling.css'), 'attr') ?>">
    <script defer src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
    <script defer src="<?= esc(base_url('js/scheduling.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="sched-page">
    <div class="page-heading sched-heading">
        <div class="sched-heading-main">
            <div class="sched-heading-title">
                <h1>志願排課</h1>
                <?php if ($isAdmin): ?>
                    <span class="sched-role-pill is-admin">管理員模式</span>
                <?php else: ?>
                    <span class="sched-role-pill">教師模式</span>
                <?php endif ?>
            </div>
            <p>
                <?= $isAdmin
                    ? '檢視全校週課表、指派授課老師與一鍵審核狀態，支援每週固定上課與單次日期，並可於週日曆框選時段或拖曳調整。'
                    : '登記每週固定志願排課（或單次指定日期），可直接於週日曆框選空白時段快速填表，並即時檢視教室已借用時段。' ?>
            </p>
        </div>
        <div class="sched-heading-actions">
            <a class="sched-btn sched-btn-primary" href="#create-schedule-section">
                <?= $isAdmin ? '新增課程排課' : '登記志願排課' ?>
            </a>
            <a class="sched-btn sched-btn-secondary" href="#schedule-list-section">課程清單</a>
            <button type="button" id="export-csv-btn" class="sched-btn sched-btn-secondary">匯出課表 CSV</button>
            <button type="button" id="print-schedule-btn" class="sched-btn sched-btn-secondary">列印課表</button>
        </div>
    </div>

    <!-- 學期、條件篩選與搜尋工具列 -->
    <section class="sched-toolbar" aria-label="排課篩選工具列">
        <div class="sched-filters">
            <div class="sched-filter-field">
                <label for="filter-keyword">搜尋課程</label>
                <input id="filter-keyword" type="search" class="sched-input" placeholder="輸入課程名稱或老師…">
            </div>
            <div class="sched-filter-field">
                <label for="filter-semester">學期／類型</label>
                <select id="filter-semester" class="sched-select">
                    <option value="">全部（含每週固定）</option>
                    <option value="weekly">僅顯示每週固定課程</option>
                    <?php foreach ($semesters as $semKey => $semLabel): ?>
                        <option value="<?= esc($semKey, 'attr') ?>"><?= esc($semLabel) ?></option>
                    <?php endforeach ?>
                </select>
            </div>
            <div class="sched-filter-field">
                <label for="filter-room">教室</label>
                <select id="filter-room" class="sched-select">
                    <option value="">全部教室</option>
                    <?php foreach ($roomOptions as $roomId => $label): ?>
                        <option value="<?= (int) $roomId ?>"><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </div>
            <div class="sched-filter-field">
                <label for="filter-status">審核狀態</label>
                <select id="filter-status" class="sched-select">
                    <option value="">全部狀態</option>
                    <option value="pending">待審核</option>
                    <option value="approved">已核准</option>
                    <option value="rejected">已退件</option>
                </select>
            </div>
            <?php if ($isAdmin): ?>
                <div class="sched-filter-field">
                    <label for="filter-teacher">授課老師</label>
                    <select id="filter-teacher" class="sched-select">
                        <option value="">全部老師</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u['id'] ?>"><?= esc($u['username']) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
            <?php endif ?>
        </div>
        <div class="sched-toolbar-actions">
            <label class="sched-toggle-check" for="filter-show-reservations">
                <input id="filter-show-reservations" type="checkbox" checked>
                <span>日曆顯示教室已借用（<?= count($activeReservations) ?>）</span>
            </label>
            <button type="button" id="filter-reset" class="sched-btn sched-btn-secondary" disabled>重設篩選</button>
        </div>
    </section>

    <!-- 可點擊的狀態圖例與快速篩選列 -->
    <div class="sched-legend-bar" aria-label="排課狀態圖例與快速篩選">
        <div class="sched-legend" role="group" aria-label="依狀態快速篩選">
            <button type="button" class="sched-legend-btn" data-legend-status="approved" aria-pressed="false">
                <span class="sched-swatch is-approved" aria-hidden="true"></span>
                <span>已核准</span>
                <span class="sched-legend-count">（<?= $statusCounts['approved'] ?>）</span>
            </button>
            <button type="button" class="sched-legend-btn" data-legend-status="pending" aria-pressed="false">
                <span class="sched-swatch is-pending" aria-hidden="true"></span>
                <span>待審核</span>
                <span class="sched-legend-count">（<?= $statusCounts['pending'] ?>）</span>
            </button>
            <button type="button" class="sched-legend-btn" data-legend-status="rejected" aria-pressed="false">
                <span class="sched-swatch is-rejected" aria-hidden="true"></span>
                <span>已退件</span>
                <span class="sched-legend-count">（<?= $statusCounts['rejected'] ?>）</span>
            </button>
            <?php if ($isAdmin): ?>
                <button type="button" class="sched-legend-btn" data-legend-conflict="1" aria-pressed="false">
                    <span class="sched-swatch is-conflict" aria-hidden="true"></span>
                    <span>僅看衝堂</span>
                    <span class="sched-legend-count">（<?= count($conflicts) ?>）</span>
                </button>
            <?php endif ?>
            <span class="sched-legend-item">
                <span class="sched-swatch is-reservation" aria-hidden="true"></span>
                <span>教室已借用（不可重疊）</span>
            </span>
        </div>
        <p id="sched-filter-summary" class="sched-summary-text">目前顯示全校 <?= count($calendarEvents) ?> 筆排課</p>
    </div>

    <!-- 系統操作提示 -->
    <?php if (session()->getFlashdata('message')): ?>
        <div class="sched-alert is-success" role="status">
            <span><?= esc(session()->getFlashdata('message')) ?></span>
        </div>
    <?php endif ?>
    <?php if (session()->getFlashdata('warning')): ?>
        <div class="sched-alert is-warning" role="alert">
            <span><?= esc(session()->getFlashdata('warning')) ?></span>
        </div>
    <?php endif ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="sched-alert is-error" role="alert">
            <span><?= esc(session()->getFlashdata('error')) ?></span>
        </div>
    <?php endif ?>

    <!-- 管理員專屬：時間衝突課程清單 -->
    <?php if ($isAdmin): ?>
        <section id="conflict-section" class="sched-section" aria-labelledby="conflict-heading">
            <div class="sched-card <?= empty($conflicts) ? '' : 'is-conflict-card' ?>">
                <div class="sched-card-header">
                    <h2 id="conflict-heading">時間衝突課程清單（目前共 <?= count($conflicts) ?> 組衝突）</h2>
                    <p class="sched-card-subtitle">已自動排除「已退件」課程，會交叉比對每週固定課程與單次指定日期之教室與教師衝堂。</p>
                </div>
                <div class="sched-card-body">
                    <?php if (empty($conflicts)): ?>
                        <p class="sched-conflict-ok" role="status">目前所有排課皆無時間或教室衝突。</p>
                    <?php else: ?>
                        <ul class="sched-conflict-list">
                            <?php foreach ($conflicts as $c): ?>
                                <li class="sched-conflict-item">
                                    <div class="sched-conflict-detail">
                                        <div class="sched-conflict-meta">
                                            <span class="sched-badge is-conflict"><?= esc($c['reason']) ?></span>
                                            <span class="sched-conflict-date">時段：<?= esc($c['when'] ?? ($c['course_a']['schedule_date'] ?? '')) ?></span>
                                        </div>
                                        <?php
                                        $rankA = $preferenceLabels[(int) ($c['course_a']['preference_rank'] ?? 1)] ?? '第 1 志願';
                                        $rankB = $preferenceLabels[(int) ($c['course_b']['preference_rank'] ?? 1)] ?? '第 1 志願';
                                        $stA = $statusMeta[$c['course_a']['status'] ?? 'pending']['label'] ?? '待審核';
                                        $stB = $statusMeta[$c['course_b']['status'] ?? 'pending']['label'] ?? '待審核';
                                        ?>
                                        <p class="sched-conflict-courses">
                                            課程 A：<strong><?= esc($c['course_a']['course_name']) ?></strong>（<?= esc($c['course_a']['teacher_name'] ?? '未指派') ?>，<?= esc($rankA) ?>，<?= esc($stA) ?>，<?= esc(substr((string) $c['course_a']['start_time'], 0, 5)) ?>–<?= esc(substr((string) $c['course_a']['end_time'], 0, 5)) ?>）
                                            與
                                            課程 B：<strong><?= esc($c['course_b']['course_name']) ?></strong>（<?= esc($c['course_b']['teacher_name'] ?? '未指派') ?>，<?= esc($rankB) ?>，<?= esc($stB) ?>，<?= esc(substr((string) $c['course_b']['start_time'], 0, 5)) ?>–<?= esc(substr((string) $c['course_b']['end_time'], 0, 5)) ?>）時間重疊。
                                        </p>
                                    </div>
                                    <div class="sched-conflict-actions">
                                        <button type="button" class="sched-btn sched-btn-secondary" data-jump-row="<?= (int) $c['course_a']['id'] ?>">定位課程 A</button>
                                        <button type="button" class="sched-btn sched-btn-secondary" data-jump-row="<?= (int) $c['course_b']['id'] ?>">定位課程 B</button>
                                    </div>
                                </li>
                            <?php endforeach ?>
                        </ul>
                    <?php endif ?>
                </div>
            </div>
        </section>
    <?php endif ?>

    <!-- 週日曆檢視（支援框選空白時段快速填表；管理員可直接拖曳修改） -->
    <section id="calendar-section" class="sched-section" aria-labelledby="calendar-heading">
        <div class="sched-card">
            <div class="sched-card-header">
                <h2 id="calendar-heading">全校排課週日曆總覽</h2>
                <p class="sched-card-subtitle">
                    <?= $isAdmin
                        ? '在空白格點選或拖曳框選可快速帶入新增表單；現有課程可直接拖曳調整星期／時間，灰色虛線為教室既有借用時段。'
                        : '在空白格點選或拖曳框選即可自動帶入下方排課表單；灰色虛線為教室既有借用時段（不可重疊）。' ?>
                </p>
            </div>
            <div class="sched-card-body">
                <div id="calendar-feedback" class="sched-alert" hidden></div>

                <div id="calendar-event-detail" class="sched-event-detail" hidden>
                    <div class="sched-event-detail-info">
                        <strong id="event-detail-title"></strong>
                        <span id="event-detail-priority" class="sched-badge is-priority" hidden></span>
                        <span id="event-detail-badge" class="sched-badge"></span>
                        <span id="event-detail-meta"></span>
                        <span id="event-detail-conflict" class="sched-badge is-conflict" hidden></span>
                        <span id="event-detail-extra" class="sched-event-detail-extra" hidden></span>
                    </div>
                    <div class="sched-event-detail-actions">
                        <button type="button" id="event-detail-jump" class="sched-btn sched-btn-secondary" hidden>前往編輯此筆</button>
                        <button type="button" id="event-detail-close" class="sched-btn sched-btn-link">關閉</button>
                    </div>
                </div>

                <div class="sched-calendar-scroll" tabindex="0" aria-label="全校排課週日曆捲動區">
                    <div id="calendar"></div>
                </div>
                <p class="sched-calendar-scroll-hint">提示：在窄螢幕上可於日曆區塊內左右滑動檢視完整週課表。</p>
            </div>
        </div>
    </section>

    <!-- 新增排課表單（含暨大節次快選與日曆框選自動帶入） -->
    <section id="create-schedule-section" class="sched-section" aria-labelledby="create-schedule-heading">
        <div class="sched-card">
            <div class="sched-card-header">
                <h2 id="create-schedule-heading"><?= $isAdmin ? '新增課程並指派老師' : '登記志願排課時段' ?></h2>
                <p class="sched-card-subtitle">
                    <?= $isAdmin
                        ? '預設為每週固定上課（選星期幾即每週重複），可用「暨大節次快選」或於上方日曆框選空白時段自動帶入。'
                        : '預設為每週固定上課，可用「暨大節次快選」或於上方週日曆直接框選空白時段，送出後將進入「待審核」狀態。' ?>
                </p>
            </div>
            <div class="sched-card-body">
                <div id="create-prefill-notice" class="sched-alert is-success" role="status" hidden></div>

                <div class="sched-period-helper" aria-label="暨大節次快速套用">
                    <span class="sched-period-title">暨大節次快選（選填）：</span>
                    <div class="sched-period-controls">
                        <span class="sched-period-pair">
                            <label for="new-start-period">從</label>
                            <select id="new-start-period" class="sched-select">
                                <option value="">選擇開始節次</option>
                                <?php foreach ($periodOptions as $pCode => [$pStart, $pEnd]): ?>
                                    <option value="<?= esc($pCode, 'attr') ?>"><?= esc($pCode) ?> 節（<?= esc($pStart) ?>–<?= esc($pEnd) ?>）</option>
                                <?php endforeach ?>
                            </select>
                        </span>
                        <span class="sched-period-pair">
                            <label for="new-end-period">到</label>
                            <select id="new-end-period" class="sched-select">
                                <option value="">選擇結束節次</option>
                                <?php foreach ($periodOptions as $pCode => [$pStart, $pEnd]): ?>
                                    <option value="<?= esc($pCode, 'attr') ?>"><?= esc($pCode) ?> 節（<?= esc($pStart) ?>–<?= esc($pEnd) ?>）</option>
                                <?php endforeach ?>
                            </select>
                        </span>
                        <button type="button" id="apply-period-btn" class="sched-btn sched-btn-secondary">套用節次時間</button>
                    </div>
                </div>

                <form id="schedule-create-form" action="<?= esc(site_url('schedules/create'), 'attr') ?>" method="post" data-schedule-type-scope>
                    <?= csrf_field() ?>
                    <div class="sched-form-grid">
                        <?php if ($isAdmin): ?>
                            <div class="sched-field">
                                <label for="new-teacher">指派授課老師</label>
                                <select id="new-teacher" name="teacher_id" class="sched-select" required>
                                    <?php foreach ($users as $u): ?>
                                        <option value="<?= esc($u['id'], 'attr') ?>" <?= $oldTeacherId === (string) $u['id'] ? 'selected' : '' ?>><?= esc($u['username']) ?></option>
                                    <?php endforeach ?>
                                </select>
                            </div>
                        <?php endif ?>
                        <div class="sched-field">
                            <label for="new-course-name">課程名稱</label>
                            <input id="new-course-name" type="text" name="course_name" class="sched-input" value="<?= esc((string) old('course_name', ''), 'attr') ?>" placeholder="例如：軟體工程" maxlength="100" required>
                        </div>
                        <div class="sched-field">
                            <label for="new-room">教室</label>
                            <select id="new-room" name="room_id" class="sched-select" required>
                                <option value="">請選擇教室</option>
                                <?php foreach ($roomOptions as $roomId => $label): ?>
                                    <option value="<?= (int) $roomId ?>" data-base-label="<?= esc($label, 'attr') ?>" <?= $oldRoomId === (string) $roomId ? 'selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach ?>
                            </select>
                        </div>
                        <div class="sched-field">
                            <label for="new-preference-rank">志願順位</label>
                            <select id="new-preference-rank" name="preference_rank" class="sched-select" required>
                                <?php foreach ($preferenceLabels as $rankVal => $rankLabel): ?>
                                    <option value="<?= (int) $rankVal ?>" <?= $oldPreferenceRank === (string) $rankVal ? 'selected' : '' ?>><?= esc($rankLabel) ?></option>
                                <?php endforeach ?>
                            </select>
                        </div>
                        <div class="sched-field">
                            <label for="new-schedule-type">排課方式</label>
                            <select id="new-schedule-type" name="schedule_type" class="sched-select" data-schedule-type-select>
                                <option value="weekly" <?= $oldScheduleType === 'weekly' ? 'selected' : '' ?>>每週固定上課</option>
                                <option value="single" <?= $oldScheduleType === 'single' ? 'selected' : '' ?>>單次指定日期</option>
                            </select>
                        </div>
                        <div class="sched-field" data-weekly-field <?= $oldScheduleType === 'single' ? 'hidden' : '' ?>>
                            <label for="new-day-of-week">上課星期</label>
                            <select id="new-day-of-week" name="day_of_week" class="sched-select" <?= $oldScheduleType === 'single' ? 'disabled' : 'required' ?>>
                                <?php foreach ($weekdayLabels as $dow => $wLabel): ?>
                                    <option value="<?= (int) $dow ?>" <?= $oldDayOfWeek === (string) $dow ? 'selected' : '' ?>>每<?= esc($wLabel) ?></option>
                                <?php endforeach ?>
                            </select>
                        </div>
                        <div class="sched-field" data-single-field <?= $oldScheduleType === 'weekly' ? 'hidden' : '' ?>>
                            <label for="new-date">排課日期</label>
                            <input id="new-date" type="date" name="schedule_date" class="sched-input" value="<?= esc((string) old('schedule_date', ''), 'attr') ?>" <?= $oldScheduleType === 'weekly' ? 'disabled' : 'required' ?>>
                        </div>
                        <div class="sched-field">
                            <label for="new-start-time">開始時間</label>
                            <input id="new-start-time" type="time" name="start_time" class="sched-input" value="<?= esc((string) old('start_time', ''), 'attr') ?>" min="08:00" max="22:20" required>
                        </div>
                        <div class="sched-field">
                            <label for="new-end-time">結束時間</label>
                            <input id="new-end-time" type="time" name="end_time" class="sched-input" value="<?= esc((string) old('end_time', ''), 'attr') ?>" min="08:00" max="22:20" aria-describedby="create-time-error" required>
                            <p id="create-time-error" class="sched-field-error" role="alert" hidden></p>
                        </div>
                        <div class="sched-field sched-field-wide">
                            <label for="new-notes">排課備註（選填）</label>
                            <input id="new-notes" type="text" name="notes" class="sched-input" value="<?= esc($oldNotes, 'attr') ?>" placeholder="例如：預計修課 60 人、需電腦教室或麥克風" maxlength="255">
                        </div>
                    </div>
                    <div id="create-conflict-preview" class="sched-alert is-warning sched-conflict-preview" role="alert" hidden></div>
                    <div class="sched-form-footer">
                        <p class="sched-form-hint">
                            <?= $isAdmin
                                ? '開放排課時段為 08:00–22:20（對應學校節次 a–m）。每週固定課程核准後，預約系統也會自動保留該每週時段。'
                                : '開放排課時段為 08:00–22:20（對應學校節次 a–m）。若教室於所選時段已有空間借用紀錄，請先調整時間或更換教室。' ?>
                        </p>
                        <button type="submit" class="sched-btn sched-btn-primary">送出排課</button>
                    </div>
                </form>
            </div>
        </div>
    </section>

    <!-- 課程清單 -->
    <section id="schedule-list-section" class="sched-section" aria-labelledby="schedule-list-heading">
        <div class="sched-card">
            <div class="sched-card-header">
                <h2 id="schedule-list-heading">
                    <?= $isAdmin ? '全校所有課程清單' : '我的課程清單' ?>
                </h2>
                <p class="sched-card-subtitle">
                    <?= $isAdmin
                        ? '待審核課程可直接點「核准」或「退件」快速處理；亦可調整欄位後點選「儲存」。'
                        : '僅顯示您本人的排課申請；待審核或已退件課程可自行修改，已核准課程將鎖定並僅能由管理員調整。' ?>
                </p>
            </div>
            <div class="sched-card-body">
                <?php if (empty($schedules)): ?>
                    <p class="sched-empty">目前尚無排課資料，請從上方表單或於週日曆框選空白時段登記第一筆排課。</p>
                <?php else: ?>
                    <p class="sched-list-caption">
                        <?= $isAdmin ? '全校排課紀錄' : '我的排課紀錄' ?>（目前顯示 <span id="schedule-visible-count"><?= count($schedules) ?></span> / <?= count($schedules) ?> 筆）
                    </p>
                    <ul class="sched-list">
                        <?php foreach ($schedules as $row): ?>
                            <?php
                            $rowId = (int) $row['id'];
                            $editForm = 'schedule-edit-' . $rowId;
                            $rowStatus = isset($statusMeta[$row['status'] ?? '']) ? $row['status'] : 'pending';
                            $rowIsWeekly = empty($row['schedule_date']);
                            $rowDay = $resolveDay($row);
                            $rowWeekday = $weekdayLabels[$rowDay] ?? '';
                            $rowSem = $rowIsWeekly ? ['key' => 'weekly', 'label' => '每週固定'] : $toSemester((string) $row['schedule_date']);
                            $rowRank = (int) ($row['preference_rank'] ?? 1);
                            if (! isset($preferenceLabels[$rowRank])) {
                                $rowRank = 1;
                            }
                            $rowNotes = trim((string) ($row['notes'] ?? ''));
                            $rowRejectReason = trim((string) ($row['reject_reason'] ?? ''));
                            $rowConflicts = $conflictReasonsById[$rowId] ?? [];
                            $hasConflict = $rowConflicts !== [];
                            $isLockedForTeacher = (! $isAdmin && $rowStatus === 'approved');
                            $rowClass = trim(
                                ($hasConflict ? 'is-conflict' : ($rowStatus === 'pending' ? 'is-pending' : ''))
                                . ($isLockedForTeacher ? ' is-locked' : '')
                            );
                            $rowSearchText = mb_strtolower(
                                trim((string) $row['course_name'] . ' ' . ($row['teacher_name'] ?? '') . ' ' . ($roomOptions[$row['room_id']] ?? '') . ' ' . $rowNotes)
                            );
                            ?>
                            <li id="schedule-row-<?= $rowId ?>"
                                class="sched-list-item <?= $rowClass ?>"
                                data-schedule-row
                                data-schedule-type-scope
                                data-locked="<?= $isLockedForTeacher ? '1' : '0' ?>"
                                data-is-weekly="<?= $rowIsWeekly ? '1' : '0' ?>"
                                data-has-conflict="<?= $hasConflict ? '1' : '0' ?>"
                                data-search="<?= esc($rowSearchText, 'attr') ?>"
                                data-semester="<?= esc($rowSem['key'], 'attr') ?>"
                                data-room-id="<?= (int) ($row['room_id'] ?? 0) ?>"
                                data-status="<?= esc($rowStatus, 'attr') ?>"
                                data-teacher-id="<?= (int) ($row['teacher_id'] ?? 0) ?>">
                                <div class="sched-item-top">
                                    <div class="sched-item-status">
                                        <span class="sched-item-title"><?= esc($row['course_name']) ?></span>
                                        <span class="sched-badge is-priority"><?= esc($preferenceLabels[$rowRank]) ?></span>
                                        <?php if ($rowIsWeekly): ?>
                                            <span class="sched-badge is-weekly">每<?= esc($rowWeekday) ?></span>
                                        <?php else: ?>
                                            <span class="sched-badge is-single">單次 · <?= esc($row['schedule_date']) ?>（<?= esc($rowWeekday) ?>）</span>
                                        <?php endif ?>
                                        <span class="sched-badge <?= $statusMeta[$rowStatus]['class'] ?>">
                                            <?= esc($statusMeta[$rowStatus]['label']) ?>
                                        </span>
                                        <?php if ($isLockedForTeacher): ?>
                                            <span class="sched-badge is-locked">已核准鎖定</span>
                                        <?php endif ?>
                                        <?php if ($hasConflict): ?>
                                            <span class="sched-badge is-conflict">時間衝堂</span>
                                            <p class="sched-row-note"><?= esc(implode('、', $rowConflicts)) ?></p>
                                        <?php endif ?>
                                    </div>
                                    <div class="sched-row-actions">
                                        <?php if ($isLockedForTeacher): ?>
                                            <span class="sched-locked-hint">已通過審核，如需異動請聯繫管理員</span>
                                        <?php else: ?>
                                            <form id="<?= $editForm ?>" action="<?= esc(site_url('schedules/update/' . $rowId), 'attr') ?>" method="post">
                                                <?= csrf_field() ?>
                                                <?php if ($isAdmin && $rowStatus === 'pending'): ?>
                                                    <button type="submit" name="quick_status" value="approved" class="sched-btn sched-btn-primary">核准</button>
                                                    <button type="submit" name="quick_status" value="rejected" class="sched-btn sched-btn-danger">退件</button>
                                                    <button type="submit" class="sched-btn sched-btn-secondary">儲存</button>
                                                <?php else: ?>
                                                    <button type="submit" class="sched-btn sched-btn-primary">儲存</button>
                                                <?php endif ?>
                                            </form>
                                            <form action="<?= esc(site_url('schedules/delete/' . $rowId), 'attr') ?>" method="post" onsubmit="return confirm('確定要刪除此排課嗎？');">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="sched-btn sched-btn-danger">刪除</button>
                                            </form>
                                        <?php endif ?>
                                    </div>
                                </div>
                                <?php if ($rowStatus === 'rejected' && $rowRejectReason !== ''): ?>
                                    <div class="sched-reject-banner" role="note">
                                        <strong>退件原因：</strong><?= esc($rowRejectReason) ?>
                                    </div>
                                <?php endif ?>
                                <?php if (! $isLockedForTeacher): ?>
                                    <div class="sched-row-period-helper" data-row-period-scope>
                                        <span class="sched-row-period-label">節次快選：</span>
                                        <select class="sched-select sched-select-compact" data-row-period-from aria-label="快速套用開始節次">
                                            <option value="">開始節次</option>
                                            <?php foreach ($periodOptions as $pCode => [$pStart, $pEnd]): ?>
                                                <option value="<?= esc($pCode, 'attr') ?>"><?= esc($pCode) ?>（<?= esc($pStart) ?>）</option>
                                            <?php endforeach ?>
                                        </select>
                                        <span class="sched-row-period-sep">至</span>
                                        <select class="sched-select sched-select-compact" data-row-period-to aria-label="快速套用結束節次">
                                            <option value="">結束節次</option>
                                            <?php foreach ($periodOptions as $pCode => [$pStart, $pEnd]): ?>
                                                <option value="<?= esc($pCode, 'attr') ?>"><?= esc($pCode) ?>（<?= esc($pEnd) ?>）</option>
                                            <?php endforeach ?>
                                        </select>
                                        <button type="button" class="sched-btn sched-btn-secondary sched-btn-compact" data-row-period-apply>套用</button>
                                    </div>
                                <?php endif ?>
                                <div class="sched-item-fields">
                                    <?php $lockAttr = $isLockedForTeacher ? 'disabled' : ''; ?>
                                    <?php if ($isAdmin): ?>
                                        <div class="sched-item-field">
                                            <label for="row-teacher-<?= $rowId ?>">授課老師</label>
                                            <select id="row-teacher-<?= $rowId ?>" name="teacher_id" form="<?= $editForm ?>" class="sched-select">
                                                <?php foreach ($users as $u): ?>
                                                    <option value="<?= esc($u['id'], 'attr') ?>" <?= (int) $u['id'] === (int) $row['teacher_id'] ? 'selected' : '' ?>>
                                                        <?= esc($u['username']) ?>
                                                    </option>
                                                <?php endforeach ?>
                                            </select>
                                        </div>
                                    <?php endif ?>
                                    <div class="sched-item-field">
                                        <label for="row-course-<?= $rowId ?>">課程名稱</label>
                                        <input id="row-course-<?= $rowId ?>" type="text" name="course_name" form="<?= $editForm ?>" value="<?= esc($row['course_name'], 'attr') ?>" class="sched-input" maxlength="100" required <?= $lockAttr ?>>
                                    </div>
                                    <div class="sched-item-field">
                                        <label for="row-room-<?= $rowId ?>">教室</label>
                                        <select id="row-room-<?= $rowId ?>" name="room_id" form="<?= $editForm ?>" class="sched-select" required <?= $lockAttr ?>>
                                            <?php if (! isset($roomOptions[$row['room_id']])): ?>
                                                <option value="">請選擇教室</option>
                                            <?php endif ?>
                                            <?php foreach ($roomOptions as $roomId => $label): ?>
                                                <option value="<?= (int) $roomId ?>" <?= (int) $row['room_id'] === $roomId ? 'selected' : '' ?>><?= esc($label) ?></option>
                                            <?php endforeach ?>
                                        </select>
                                    </div>
                                    <div class="sched-item-field">
                                        <label for="row-rank-<?= $rowId ?>">志願順位</label>
                                        <select id="row-rank-<?= $rowId ?>" name="preference_rank" form="<?= $editForm ?>" class="sched-select" <?= $lockAttr ?>>
                                            <?php foreach ($preferenceLabels as $rankVal => $rankLabel): ?>
                                                <option value="<?= (int) $rankVal ?>" <?= $rowRank === (int) $rankVal ? 'selected' : '' ?>><?= esc($rankLabel) ?></option>
                                            <?php endforeach ?>
                                        </select>
                                    </div>
                                    <div class="sched-item-field">
                                        <label for="row-type-<?= $rowId ?>">排課方式</label>
                                        <select id="row-type-<?= $rowId ?>" name="schedule_type" form="<?= $editForm ?>" class="sched-select" data-schedule-type-select <?= $lockAttr ?>>
                                            <option value="weekly" <?= $rowIsWeekly ? 'selected' : '' ?>>每週固定</option>
                                            <option value="single" <?= ! $rowIsWeekly ? 'selected' : '' ?>>單次日期</option>
                                        </select>
                                    </div>
                                    <div class="sched-item-field" data-weekly-field <?= ! $rowIsWeekly ? 'hidden' : '' ?>>
                                        <label for="row-dow-<?= $rowId ?>">上課星期</label>
                                        <select id="row-dow-<?= $rowId ?>" name="day_of_week" form="<?= $editForm ?>" class="sched-select" <?= ($isLockedForTeacher || ! $rowIsWeekly) ? 'disabled' : 'required' ?>>
                                            <?php foreach ($weekdayLabels as $dow => $wLabel): ?>
                                                <option value="<?= (int) $dow ?>" <?= $rowDay === (int) $dow ? 'selected' : '' ?>>每<?= esc($wLabel) ?></option>
                                            <?php endforeach ?>
                                        </select>
                                    </div>
                                    <div class="sched-item-field" data-single-field <?= $rowIsWeekly ? 'hidden' : '' ?>>
                                        <label for="row-date-<?= $rowId ?>">日期</label>
                                        <input id="row-date-<?= $rowId ?>" type="date" name="schedule_date" form="<?= $editForm ?>" value="<?= esc((string) ($row['schedule_date'] ?? ''), 'attr') ?>" class="sched-input" <?= ($isLockedForTeacher || $rowIsWeekly) ? 'disabled' : 'required' ?>>
                                    </div>
                                    <div class="sched-item-field">
                                        <label for="row-start-<?= $rowId ?>">開始時間</label>
                                        <input id="row-start-<?= $rowId ?>" type="time" name="start_time" form="<?= $editForm ?>" value="<?= esc($row['start_time'], 'attr') ?>" min="08:00" max="22:20" class="sched-input" required <?= $lockAttr ?>>
                                    </div>
                                    <div class="sched-item-field">
                                        <label for="row-end-<?= $rowId ?>">結束時間</label>
                                        <input id="row-end-<?= $rowId ?>" type="time" name="end_time" form="<?= $editForm ?>" value="<?= esc($row['end_time'], 'attr') ?>" min="08:00" max="22:20" class="sched-input" required <?= $lockAttr ?>>
                                    </div>
                                    <?php if ($isAdmin): ?>
                                        <div class="sched-item-field">
                                            <label for="row-status-<?= $rowId ?>">審核狀態</label>
                                            <select id="row-status-<?= $rowId ?>" name="status" form="<?= $editForm ?>" class="sched-select">
                                                <option value="pending" <?= $rowStatus === 'pending' ? 'selected' : '' ?>>待審核</option>
                                                <option value="approved" <?= $rowStatus === 'approved' ? 'selected' : '' ?>>已核准</option>
                                                <option value="rejected" <?= $rowStatus === 'rejected' ? 'selected' : '' ?>>已退件</option>
                                            </select>
                                        </div>
                                    <?php endif ?>
                                    <div class="sched-item-field sched-field-wide">
                                        <label for="row-notes-<?= $rowId ?>">排課備註</label>
                                        <input id="row-notes-<?= $rowId ?>" type="text" name="notes" form="<?= $editForm ?>" value="<?= esc($rowNotes, 'attr') ?>" class="sched-input" placeholder="修課人數、設備需求等" maxlength="255" <?= $lockAttr ?>>
                                    </div>
                                    <?php if ($isAdmin): ?>
                                        <div class="sched-item-field sched-field-wide">
                                            <label for="row-reject-reason-<?= $rowId ?>">退件原因（退件時可填）</label>
                                            <input id="row-reject-reason-<?= $rowId ?>" type="text" name="reject_reason" form="<?= $editForm ?>" value="<?= esc($rowRejectReason, 'attr') ?>" class="sched-input" placeholder="若退件可說明原因，例如：與既有課程衝堂或教室人數不足" maxlength="255">
                                        </div>
                                    <?php endif ?>
                                </div>
                            </li>
                        <?php endforeach ?>
                    </ul>
                    <p id="schedule-filter-empty" class="sched-empty" hidden>沒有符合目前篩選條件的排課資料，可點選上方「重設篩選」檢視全部。</p>
                <?php endif ?>
            </div>
        </div>
    </section>
</div>

<script type="application/json" id="scheduling-data"><?= json_encode($schedulingConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?= $this->endSection() ?>
