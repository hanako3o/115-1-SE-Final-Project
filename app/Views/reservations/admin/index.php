<?php
use App\Models\ReservationModel;

$weekday = static fn (string $date) => '週' . ['日', '一', '二', '三', '四', '五', '六'][(int) date('w', strtotime($date))];
$tabUrl  = static function (string $status) use ($filters): string {
    $query = array_filter(['status' => $status, 'room_id' => $filters['room_id'] ?: null, 'date' => $filters['date'] ?: null]);

    return site_url('reservations/admin') . '?' . http_build_query($query);
};
$tabs = ['pending' => '待審核', 'approved' => '已核准', 'checked_out' => '已領用', 'returned' => '已歸還', 'rejected' => '已退件', 'cancelled' => '已取消', 'all' => '全部'];
?>
<?= $this->extend('reservations/layout') ?>
<?= $this->section('title') ?>借用管理<?= $this->endSection() ?>
<?= $this->section('heading') ?>
    <h1>借用管理</h1>
    <p>審核申請，並在借用當天註記領用和歸還。</p>
<?= $this->endSection() ?>
<?= $this->section('content') ?>

<form method="get" action="<?= esc(site_url('reservations/admin'), 'attr') ?>" class="rsv-filter is-form">
    <input type="hidden" name="status" value="<?= esc($filters['status'], 'attr') ?>">
    <div class="rsv-field">
        <label class="rsv-label" for="room_id">空間</label>
        <select class="rsv-input" id="room_id" name="room_id">
            <option value="0">全部空間</option>
            <?php foreach ($rooms->options() as $id => $label): ?>
                <option value="<?= esc($id, 'attr') ?>" <?= $filters['room_id'] === $id ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach ?>
        </select>
    </div>
    <div class="rsv-field">
        <label class="rsv-label" for="date">日期</label>
        <input class="rsv-input" type="date" id="date" name="date" value="<?= esc($filters['date'], 'attr') ?>">
    </div>
    <div class="rsv-filter-buttons">
        <button class="rsv-btn is-secondary">套用篩選</button>
        <?php if ($filters['room_id'] || $filters['date']): ?>
            <a class="rsv-btn is-text" href="<?= esc(site_url('reservations/admin?status=' . rawurlencode($filters['status'])), 'attr') ?>">清除篩選</a>
        <?php endif ?>
    </div>
</form>

<nav class="rsv-tabs" aria-label="依狀態篩選">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="<?= esc($tabUrl($key), 'attr') ?>" <?= $filters['status'] === $key ? 'aria-current="page"' : '' ?>>
            <?= esc($label) ?><span class="count"><?= $key === 'all' ? array_sum($counts) : ($counts[$key] ?? 0) ?></span>
        </a>
    <?php endforeach ?>
</nav>

<?php if ($reservations === []): ?>
    <div class="rsv-empty">
        <p><?= $filters['status'] === 'pending' ? '沒有待審核的申請，都處理完了。' : '沒有符合條件的借用。' ?></p>
    </div>
<?php else: ?>
<div class="rsv-card rsv-table-card">
<table class="rsv-table is-stack rsv-admin-table">
    <caption class="rsv-sr">借用清單</caption>
    <thead><tr><th scope="col">時間</th><th scope="col">空間</th><th scope="col">申請人</th><th scope="col">用途與物品</th><th scope="col">狀態</th><th scope="col" class="rsv-col-action">處理</th></tr></thead>
    <tbody>
    <?php foreach ($reservations as $r): $id = (int) $r['id']; ?>
        <tr>
            <td class="rsv-when"><span class="day"><b><?= esc(date('j', strtotime($r['date']))) ?></b><small><?= esc(date('n', strtotime($r['date']))) ?> 月</small></span><span class="time"><strong><?= esc($weekday($r['date'])) ?></strong><span><?= esc(App\Libraries\Reservations\TimeSlot::rangeText($r['start_time'], $r['end_time'])) ?></span></span></td>
            <td data-label="空間"><?= esc($rooms->label((int) $r['room_id'])) ?></td>
            <td data-label="申請人"><?= esc($users[(int) $r['user_id']] ?? '使用者 #' . $r['user_id']) ?></td>
            <td>
                <a href="<?= site_url('reservations/admin/' . $id) ?>"><?= esc($r['purpose']) ?></a>
                <?php if (! empty($items[$id])): ?>
                    <ul class="rsv-items"><?php foreach ($items[$id] as $item): ?><li><?= esc($item['name']) ?> × <?= (int) $item['qty'] ?></li><?php endforeach ?></ul>
                <?php endif ?>
            </td>
            <td><?= view('reservations/_status', ['status' => $r['status']]) ?>
                <?php if ($r['review_comment']): ?><div class="rsv-note"><?= esc($r['review_comment']) ?></div><?php endif ?>
            </td>
            <td class="rsv-cell-review"><?= view('reservations/admin/_actions', ['reservation' => $r]) ?></td>
        </tr>
    <?php endforeach ?>
    </tbody>
</table>
</div>
<?php if (count($reservations) >= 200): ?><p class="rsv-hint">只顯示前 200 筆，請用篩選縮小範圍。</p><?php endif ?>
<?php endif ?>
<?= $this->endSection() ?>
