<?php use App\Libraries\Reservations\TimeSlot; ?>
<?= $this->extend('reservations/layout') ?>
<?= $this->section('title') ?>教室週視圖<?= $this->endSection() ?>
<?= $this->section('head') ?>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
<?= $this->endSection() ?>
<?= $this->section('hero') ?>
<div>
    <p class="crumb">預約借用 ／ 教室週視圖</p>
    <h1><?= $rooms === [] ? '教室週視圖' : esc($rooms[$roomId]['label']) . ' 的一週' ?></h1>
    <p class="lead-text">看一間教室整週的使用狀況。點空白的時段，就會帶到預約表單。</p>
</div>
<?php if ($rooms !== []): ?><a class="btn btn-hero" href="<?= site_url('reservations/new?room_id=' . $roomId) ?>">＋ 預約這間</a><?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php if ($rooms === []): ?>
    <div class="rsv-panel rsv-empty"><p>目前還沒有教室資料。</p></div>
<?php else: ?>
<nav class="room-grid mb-4" aria-label="選擇教室">
    <?php foreach ($rooms as $id => $room): ?>
        <?= view('reservations/_room_card', ['room' => $room, 'href' => site_url('reservations/calendar?room_id=' . (int) $id), 'current' => $id === $roomId]) ?>
    <?php endforeach ?>
</nav>
<div class="rsv-legend mb-2">
    <span><i class="rsv-swatch ev-pending"></i>待審核</span>
    <span><i class="rsv-swatch ev-approved"></i>已核准</span>
    <span><i class="rsv-swatch ev-checked_out"></i>已領用</span>
    <span><i class="rsv-swatch ev-returned"></i>已歸還</span>
    <span><i class="rsv-swatch ev-course"></i>課程</span>
</div>
<div class="rsv-panel rsv-calendar"><div id="calendar"></div></div>
<?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<?php if ($rooms !== []): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const roomId = <?= json_encode($roomId) ?>;
    const newUrl = <?= json_encode(site_url('reservations/new')) ?>;
    // 手機寬度：標題縮短；日期欄標題一律分兩行（週幾／月日），避免窄欄被擠成三行
    const narrow = window.matchMedia('(max-width: 575.98px)').matches;
    const weekdays = ['週日', '週一', '週二', '週三', '週四', '週五', '週六'];
    const calendar = new FullCalendar.Calendar(document.getElementById('calendar'), {
        initialView: 'timeGridWeek',
        locale: 'zh-tw',
        firstDay: 1,
        allDaySlot: false,
        nowIndicator: true,
        slotMinTime: '<?= sprintf('%02d:00:00', TimeSlot::OPEN_HOUR) ?>',
        slotMaxTime: '<?= sprintf('%02d:00:00', TimeSlot::CLOSE_HOUR) ?>',
        slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        dayHeaderContent: function (arg) {
            const d = arg.date;
            return { html: '<span class="dow">' + weekdays[d.getDay()] + '</span><span class="md">' + (d.getMonth() + 1) + '/' + d.getDate() + '</span>' };
        },
        titleFormat: narrow ? { month: 'numeric', day: 'numeric' } : { year: 'numeric', month: 'long', day: 'numeric' },
        height: 'auto',
        headerToolbar: { left: 'title', center: '', right: 'today prev,next' },
        buttonText: { today: '本週' },
        events: { url: <?= json_encode(site_url('reservations/events')) ?>, extraParams: { room_id: roomId } },
        dateClick: function (info) {
            if (info.date < new Date()) return;
            const date = info.dateStr.slice(0, 10);
            const hour = parseInt(info.dateStr.slice(11, 13), 10);
            window.location = newUrl + '?room_id=' + roomId + '&date=' + date + '&start_hour=' + hour;
        },
    });
    calendar.render();
});
</script>
<?php endif ?>
<?= $this->endSection() ?>
