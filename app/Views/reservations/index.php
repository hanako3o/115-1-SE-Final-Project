<?php
use App\Libraries\Reservations\TimeSlot;
use App\Models\ReservationModel;

$today    = TimeSlot::now()->toDateString();
$upcoming = array_reverse(array_values(array_filter($reservations, static fn ($r) => $r['date'] >= $today && in_array($r['status'], ReservationModel::ACTIVE_STATUSES, true))));
$history  = array_values(array_filter($reservations, static fn ($r) => ! ($r['date'] >= $today && in_array($r['status'], ReservationModel::ACTIVE_STATUSES, true))));
$weekday  = static fn (string $date) => '週' . ['日', '一', '二', '三', '四', '五', '六'][(int) date('w', strtotime($date))];

$table = static function (array $rows, string $caption) use ($items, $rooms, $weekday): string {
    ob_start(); ?>
    <table class="rsv-table is-stack">
        <caption class="rsv-sr"><?= esc($caption) ?></caption>
        <thead><tr><th scope="col">時間</th><th scope="col">空間</th><th scope="col">用途與物品</th><th scope="col">狀態</th><th scope="col"><span class="rsv-sr">操作</span></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td class="rsv-when"><span class="day"><b><?= esc(date('j', strtotime($r['date']))) ?></b><small><?= esc(date('n', strtotime($r['date']))) ?> 月</small></span><span class="time"><strong><?= esc($weekday($r['date'])) ?></strong><span><?= esc(App\Libraries\Reservations\TimeSlot::rangeText($r['start_time'], $r['end_time'])) ?></span></span></td>
                <td data-label="空間"><?= esc($rooms->label((int) $r['room_id'])) ?></td>
                <td><?= esc($r['purpose']) ?>
                    <?php if (! empty($items[(int) $r['id']])): ?>
                        <ul class="rsv-items"><?php foreach ($items[(int) $r['id']] as $item): ?><li><?= esc($item['name']) ?> × <?= (int) $item['qty'] ?></li><?php endforeach ?></ul>
                    <?php endif ?>
                </td>
                <td><?= view('reservations/_status', ['status' => $r['status']]) ?>
                    <?php if ($r['review_comment']): ?><div class="rsv-note">審核意見：<?= esc($r['review_comment']) ?></div><?php endif ?>
                </td>
                <td class="rsv-cell-action">
                    <?php if ($r['status'] === 'pending'): ?>
                        <form method="post" action="<?= site_url('reservations/' . $r['id'] . '/cancel') ?>" onsubmit="return confirm('確定要取消這筆預約嗎？');">
                            <?= csrf_field() ?>
                            <button class="rsv-btn is-danger is-small">取消預約</button>
                        </form>
                    <?php endif ?>
                </td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php return ob_get_clean();
};
?>
<?= $this->extend('reservations/layout') ?>
<?= $this->section('title') ?>我的借用紀錄<?= $this->endSection() ?>
<?= $this->section('heading') ?>
    <h1>我的借用紀錄</h1>
    <p>接下來 <?= count($upcoming) ?> 筆預約，其中 <?= count(array_filter($reservations, static fn ($r) => $r['status'] === 'pending')) ?> 筆等待審核。待審核的可以在這裡取消，審核結果和管理員意見也會顯示在這裡。</p>
<?= $this->endSection() ?>
<?= $this->section('actions') ?>
    <a class="rsv-btn" href="<?= esc(site_url('reservations/new'), 'attr') ?>">預約空間</a>
<?= $this->endSection() ?>
<?= $this->section('content') ?>

<?php if ($reservations === []): ?>
    <div class="rsv-empty">
        <p>你還沒有借用紀錄。</p>
        <a class="rsv-btn" href="<?= esc(site_url('reservations/new'), 'attr') ?>">預約第一個空間</a>
    </div>
<?php else: ?>
    <h2 class="rsv-section-title is-block">接下來的預約</h2>
    <?php if ($upcoming === []): ?>
        <div class="rsv-empty"><p>目前沒有接下來的預約。</p></div>
    <?php else: ?>
        <div class="rsv-card rsv-table-card"><?= $table($upcoming, '接下來的預約') ?></div>
    <?php endif ?>

    <?php if ($history !== []): ?>
        <h2 class="rsv-section-title is-block">過去和已結束的</h2>
        <div class="rsv-card rsv-table-card"><?= $table($history, '過去和已結束的預約') ?></div>
    <?php endif ?>
<?php endif ?>
<?= $this->endSection() ?>
