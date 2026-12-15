<?php
/**
 * 教室借用情況週曆（不用登入就能看）。首頁「借用情況」和 /reservations/calendar 共用。
 *
 * 需要：$rooms（RoomDirectory::details()）、$roomId；可選 $calendarAction（選教室表單送去哪）、$calendarHidden（表單隱藏欄位）。
 * 使用的頁面要在 head 載入 FullCalendar 與 reservations.css。
 */
use App\Libraries\Reservations\TimeSlot;

$calendarAction ??= site_url('reservations/calendar');
$calendarHidden ??= [];
?>
<?php if ($rooms === []): ?>
    <div class="rsv-empty"><p>目前還沒有教室資料。</p></div>
<?php else: ?>
<div class="rsv-filter">
    <form class="floor-picker" method="get" action="<?= esc($calendarAction, 'attr') ?>">
        <?php foreach ($calendarHidden as $name => $value): ?>
            <input type="hidden" name="<?= esc($name, 'attr') ?>" value="<?= esc($value, 'attr') ?>">
        <?php endforeach ?>
        <label for="calendarRoom">教室</label>
        <span class="floor-select-wrap">
            <select id="calendarRoom" name="room_id">
                <?php foreach ($rooms as $id => $room): ?>
                    <option value="<?= (int) $id ?>" <?= $id === $roomId ? 'selected' : '' ?>><?= esc($room['label']) ?></option>
                <?php endforeach ?>
            </select>
        </span>
        <button type="submit" class="rsv-btn is-secondary" id="calendarRoomGo">查看</button>
    </form>
    <div class="rsv-legend" aria-label="圖例">
        <span><i class="rsv-swatch ev-pending"></i>待審核</span>
        <span><i class="rsv-swatch ev-approved"></i>已核准</span>
        <span><i class="rsv-swatch ev-checked_out"></i>已領用</span>
        <span><i class="rsv-swatch ev-returned"></i>已歸還</span>
        <span><i class="rsv-swatch ev-course"></i>課程</span>
    </div>
</div>
<div class="rsv-card rsv-calendar"><div id="calendar"></div></div>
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
        // 節次從 08:10 到 22:20，時間軸取整點：08:00–22:30
        slotMinTime: '<?= substr(TimeSlot::openTime(), 0, 2) ?>:00:00',
        slotMaxTime: '<?= substr(TimeSlot::closeTime(), 0, 2) ?>:30:00',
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
            // 伺服器會換成那個時間對應的節次（下課時間就是下一節）；訪客會先被帶去登入
            window.location = newUrl + '?room_id=' + roomId + '&date=' + date + '&start_hour=' + hour;
        },
    });
    calendar.render();
    const picker = document.getElementById('calendarRoom');
    picker.addEventListener('change', function () { picker.form.submit(); });
    document.getElementById('calendarRoomGo').hidden = true;
});
</script>
<?php endif ?>
