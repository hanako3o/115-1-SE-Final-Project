<?php
/**
 * 首頁（/account）的「我借的教室」。由 account.php 引入；需要在 head 載入 assets/reservations/home.css。
 * 變數：無（自己讀登入的使用者）。
 */
use App\Libraries\Reservations\MyReservations;
use App\Libraries\Reservations\RoomDirectory;
use App\Libraries\Reservations\TimeSlot;

$summary = (new MyReservations())->summary((int) auth()->id());
$rooms   = new RoomDirectory();
$today   = TimeSlot::now()->toDateString();
$when    = static function (array $r) use ($today): string {
    $day = $r['date'] === $today ? '今天' : date('n/j', strtotime($r['date'])) . '（週' . ['日', '一', '二', '三', '四', '五', '六'][(int) date('w', strtotime($r['date']))] . '）';

    return $day . ' ' . TimeSlot::rangeText($r['start_time'], $r['end_time']);
};
$row = static function (array $r, bool $overdue) use ($summary, $rooms, $when): string {
    ob_start(); ?>
    <li class="my-rsv-item<?= $overdue ? ' is-overdue' : '' ?>">
        <div class="my-rsv-main">
            <strong class="my-rsv-room"><?= esc($rooms->label((int) $r['room_id'])) ?></strong>
            <span class="my-rsv-when"><?= esc($when($r)) ?></span>
            <?php if (! empty($summary['items'][(int) $r['id']])): ?>
                <span class="my-rsv-items">器材：<?= esc(implode('、', array_map(static fn ($i) => $i['name'] . ' × ' . $i['qty'], $summary['items'][(int) $r['id']]))) ?></span>
            <?php endif ?>
        </div>
        <?php if ($overdue): ?>
            <span class="rsv-status is-overdue">逾期未歸還</span>
        <?php else: ?>
            <?= view('reservations/_status', ['status' => $r['status']]) ?>
        <?php endif ?>
    </li>
    <?php return ob_get_clean();
};
?>
<section class="my-rsv" aria-labelledby="myRsvTitle">
    <div class="my-rsv-head">
        <h2 id="myRsvTitle">我借的教室</h2>
        <a href="<?= esc(site_url('reservations'), 'attr') ?>">全部借用紀錄 →</a>
    </div>
    <?php if ($summary['overdue'] === [] && $summary['current'] === []): ?>
        <div class="my-rsv-empty">
            <p>目前沒有借用中或待審核的教室。</p>
            <a class="action-button" href="<?= esc(site_url('reservations/new'), 'attr') ?>">預約空間</a>
        </div>
    <?php else: ?>
        <?php if ($summary['overdue'] !== []): ?>
            <p class="my-rsv-alert" role="alert">有 <?= count($summary['overdue']) ?> 筆已經過了借用時間還沒歸還，請盡快把鑰匙和器材還給管理員。</p>
        <?php endif ?>
        <ul class="my-rsv-list">
            <?php foreach ($summary['overdue'] as $r): ?><?= $row($r, true) ?><?php endforeach ?>
            <?php foreach ($summary['current'] as $r): ?><?= $row($r, false) ?><?php endforeach ?>
        </ul>
        <?php if ($summary['more'] > 0): ?>
            <p class="my-rsv-more">還有 <?= $summary['more'] ?> 筆，<a href="<?= esc(site_url('reservations'), 'attr') ?>">到借用紀錄查看</a>。</p>
        <?php endif ?>
    <?php endif ?>
</section>
