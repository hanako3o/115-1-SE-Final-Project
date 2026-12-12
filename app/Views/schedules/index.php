<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
    <style>
        #calendar { background: #fff; padding: 15px; border-radius: 8px; }
    </style>

<?= $this->endSection() ?>
<?= $this->section('content') ?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>
            志願排課模組
            <?php if ($isAdmin): ?>
                <span class="badge bg-danger fs-6">管理員模式 (可指派老師與拖曳日曆)</span>
            <?php else: ?>
                <span class="badge bg-secondary fs-6">教師模式</span>
            <?php endif; ?>
        </h2>
        <div class="small"><span class="badge bg-success">已核准 approved</span> <span class="badge bg-primary">審核中 pending</span> <span class="badge bg-secondary">已退件 rejected</span></div>
    </div>

    <?php if (session()->getFlashdata('message')): ?>
        <div class="alert alert-success"><?= esc(session()->getFlashdata('message')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-danger"><?= esc(session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <!-- 管理員專屬：時間衝突課程清單 -->
    <?php if ($isAdmin): ?>
        <div class="card mb-4 border-danger shadow-sm">
            <div class="card-header bg-danger text-white fw-bold">
                ⚠️ 時間衝突課程清單（目前共 <?= count($conflicts) ?> 組衝突）
            </div>
            <div class="card-body">
                <?php if (empty($conflicts)): ?>
                    <p class="text-success mb-0">目前所有排課皆無時間或教室衝突。</p>
                <?php else: ?>
                    <ul class="list-group">
                        <?php foreach ($conflicts as $c): ?>
                            <li class="list-group-item list-group-item-warning">
                                <strong>[<?= esc($c['reason']) ?>]</strong>
                                日期：<?= esc($c['course_a']['schedule_date']) ?> ｜
                                課程 A：<u><?= esc($c['course_a']['course_name']) ?></u>（<?= esc($c['course_a']['teacher_name']) ?>，<?= substr($c['course_a']['start_time'], 0, 5) ?>-<?= substr($c['course_a']['end_time'], 0, 5) ?>）
                                <strong>與</strong>
                                課程 B：<u><?= esc($c['course_b']['course_name']) ?></u>（<?= esc($c['course_b']['teacher_name']) ?>，<?= substr($c['course_b']['start_time'], 0, 5) ?>-<?= substr($c['course_b']['end_time'], 0, 5) ?>）時間重疊！
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- 新增排課表單（管理員可指派給任意老師） -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-primary text-white">
            <?= $isAdmin ? '新增課程並指派老師' : '登記志願排課時段' ?>
        </div>
        <div class="card-body">
            <form action="<?= site_url('schedules/create') ?>" method="post" class="row g-3">
                <?= csrf_field() ?>
                <?php if ($isAdmin): ?>
                    <div class="col-md-2">
                        <label class="form-label">指派授課老師</label>
                        <select name="teacher_id" class="form-select" required>
                            <?php foreach ($users as $u): ?>
                                <option value="<?= esc($u['id']) ?>"><?= esc($u['username']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="col-md-2">
                    <label class="form-label">課程名稱</label>
                    <input type="text" name="course_name" class="form-control" placeholder="例如：軟體工程" required>
                </div>
                <div class="col-md-2">
                    <label for="new-room" class="form-label">教室</label>
                    <select id="new-room" name="room_id" class="form-select" required>
                        <option value="">請選擇教室</option>
                        <?php foreach ($roomOptions as $roomId => $label): ?>
                            <option value="<?= (int) $roomId ?>"><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">排課日期</label>
                    <input type="date" name="schedule_date" class="form-control" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">開始時間</label>
                    <input type="time" name="start_time" class="form-control" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">結束時間</label>
                    <input type="time" name="end_time" class="form-control" required>
                </div>
                <div class="col-12 text-end">
                    <button type="submit" class="btn btn-primary">送出排課</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 週日曆檢視（管理員可直接滑鼠 Drag & Drop 拖曳修改） -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-info text-dark fw-bold">
            📅 全校排課週日曆總覽 <?= $isAdmin ? '（管理員可直接用滑鼠拖曳課程方塊調整日期與時間）' : '（唯讀檢視）' ?>
        </div>
        <div class="card-body">
            <div id="calendar"></div>
        </div>
    </div>

    <!-- 課程清單表格 -->
    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white">
            <?= $isAdmin ? '全校所有課程清單（管理員可指派與調整）' : '我的課程清單（僅能調整自己的課程）' ?>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-secondary">
                    <tr>
                        <?php if ($isAdmin): ?><th>授課老師</th><?php endif; ?>
                        <th>課程名稱</th>
                        <th>教室</th>
                        <th>日期</th>
                        <th>開始時間</th>
                        <th>結束時間</th>
                        <th>狀態</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($schedules)): ?>
                        <tr><td colspan="<?= $isAdmin ? 8 : 7 ?>" class="text-center text-muted">目前尚無排課資料</td></tr>
                    <?php else: ?>
                        <?php foreach ($schedules as $row): ?>
                            <?php $editForm = 'schedule-edit-' . (int) $row['id']; ?>
                            <tr>
                                    <?php if ($isAdmin): ?>
                                        <td>
                                            <select name="teacher_id" form="<?= $editForm ?>" class="form-select form-select-sm" aria-label="授課老師">
                                                <?php foreach ($users as $u): ?>
                                                    <option value="<?= esc($u['id']) ?>" <?= $u['id'] == $row['teacher_id'] ? 'selected' : '' ?>>
                                                        <?= esc($u['username']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                    <?php endif; ?>
                                    <td><input name="course_name" form="<?= $editForm ?>" value="<?= esc($row['course_name'], 'attr') ?>" class="form-control form-control-sm" aria-label="課程名稱" required></td>
                                    <td>
                                        <select name="room_id" form="<?= $editForm ?>" class="form-select form-select-sm" aria-label="教室" required>
                                            <?php if (! isset($roomOptions[$row['room_id']])): ?>
                                                <option value="">請選擇教室</option>
                                            <?php endif ?>
                                            <?php foreach ($roomOptions as $roomId => $label): ?>
                                                <option value="<?= (int) $roomId ?>" <?= (int) $row['room_id'] === $roomId ? 'selected' : '' ?>><?= esc($label) ?></option>
                                            <?php endforeach ?>
                                        </select>
                                    </td>
                                    <td><input type="date" name="schedule_date" form="<?= $editForm ?>" value="<?= esc($row['schedule_date']) ?>" aria-label="日期" class="form-control form-control-sm" required></td>
                                    <td><input type="time" name="start_time" form="<?= $editForm ?>" value="<?= esc($row['start_time']) ?>" aria-label="開始時間" class="form-control form-control-sm" required></td>
                                    <td><input type="time" name="end_time" form="<?= $editForm ?>" value="<?= esc($row['end_time']) ?>" aria-label="結束時間" class="form-control form-control-sm" required></td>
                                    <td>
                                        <?php if ($isAdmin): ?>
                                            <select name="status" form="<?= $editForm ?>" class="form-select form-select-sm" aria-label="排課狀態">
                                                <option value="pending" <?= $row['status'] === 'pending' ? 'selected' : '' ?>>pending</option>
                                                <option value="approved" <?= $row['status'] === 'approved' ? 'selected' : '' ?>>approved</option>
                                                <option value="rejected" <?= $row['status'] === 'rejected' ? 'selected' : '' ?>>rejected</option>
                                            </select>
                                        <?php else: ?>
                                            <?php
                                            $badgeClass = $row['status'] === 'approved' ? 'bg-success' : ($row['status'] === 'rejected' ? 'bg-secondary' : 'bg-primary');
                                            $statusLabel = $row['status'] === 'approved' ? '已核准' : ($row['status'] === 'rejected' ? '已退件' : '審核中');
                                            ?>
                                            <span class="badge <?= $badgeClass ?>"><?= $statusLabel ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="d-flex gap-1">
                                        <form id="<?= $editForm ?>" action="<?= site_url('schedules/update/' . $row['id']) ?>" method="post">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-success btn-sm">儲存</button>
                                        </form>
                                        <form action="<?= site_url('schedules/delete/' . $row['id']) ?>" method="post" onsubmit="return confirm('確定要刪除此排課嗎？');">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-danger btn-sm">刪除</button>
                                        </form>
                                    </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let csrfName = '<?= csrf_token() ?>';
    let csrfHash = '<?= csrf_hash() ?>';
    const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;

    // 將資料庫所有排課轉換為 FullCalendar 事件格式
    const eventsData = [
        <?php foreach ($allSchedules as $item): ?>
            <?php if (! empty($item['schedule_date'])): ?>
            {
                id: '<?= $item['id'] ?>',
                title: '<?= esc($item['course_name'], 'js') ?> (<?= esc($item['teacher_name'] ?? '未指派', 'js') ?> / <?= esc($roomOptions[$item['room_id']] ?? '未指定教室', 'js') ?>)',
                start: '<?= esc($item['schedule_date']) ?>T<?= esc($item['start_time']) ?>',
                end: '<?= esc($item['schedule_date']) ?>T<?= esc($item['end_time']) ?>',
                backgroundColor: '<?= $item['status'] === 'approved' ? '#198754' : ($item['status'] === 'rejected' ? '#6c757d' : '#0d6efd') ?>'
            },
            <?php endif; ?>
        <?php endforeach; ?>
    ];

    const calendarEl = document.getElementById('calendar');
    const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'timeGridWeek',
        locale: 'zh-tw',
        slotMinTime: '08:00:00',
        slotMaxTime: '22:00:00',
        allDaySlot: false,
        editable: isAdmin, // 只有管理員可以拖曳修改
        events: eventsData,
        eventDrop: function(info) {
            updateEventTime(info);
        },
        eventResize: function(info) {
            updateEventTime(info);
        }
    });
    calendar.render();

    function updateEventTime(info) {
        const startObj = info.event.start;
        const endObj = info.event.end || new Date(startObj.getTime() + 60 * 60 * 1000);

        const pad = (n) => String(n).padStart(2, '0');
        const dateStr = `${startObj.getFullYear()}-${pad(startObj.getMonth() + 1)}-${pad(startObj.getDate())}`;
        const startStr = `${pad(startObj.getHours())}:${pad(startObj.getMinutes())}:00`;
        const endStr = `${pad(endObj.getHours())}:${pad(endObj.getMinutes())}:00`;

        fetch('<?= site_url('schedules/drag-update') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfHash
            },
            body: JSON.stringify({
                id: info.event.id,
                schedule_date: dateStr,
                start_time: startStr,
                end_time: endStr
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.csrf_hash) csrfHash = data.csrf_hash;
            if (data.status === 'success') {
                location.reload(); // 重新整理以同步更新清單表格與衝堂偵測狀態
            } else {
                alert('更新失敗：' + (data.message || '權限不足'));
                info.revert();
            }
        })
        .catch(() => {
            alert('連線錯誤，無法儲存拖曳結果');
            info.revert();
        });
    }
});
</script>

<?= $this->endSection() ?>