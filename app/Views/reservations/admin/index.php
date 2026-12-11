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
<?= $this->section('hero') ?>
<div>
    <p class="crumb">預約借用 ／ 管理</p>
    <h1>借用管理</h1>
    <p class="lead-text">審核申請，並在借用當天註記領用和歸還。</p>
</div>
<div class="stats">
    <div class="stat"><b><?= $counts['pending'] ?? 0 ?></b><span>筆待審核</span></div>
    <div class="stat"><b><?= $counts['approved'] ?? 0 ?></b><span>筆等待領用</span></div>
    <div class="stat"><b><?= $counts['checked_out'] ?? 0 ?></b><span>筆借出未還</span></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="rsv-panel p-3 mb-3">
    <form method="get" action="<?= site_url('reservations/admin') ?>" class="d-flex flex-wrap align-items-end gap-2">
        <input type="hidden" name="status" value="<?= esc($filters['status'], 'attr') ?>">
        <div>
            <label class="form-label small mb-1" for="room_id">空間</label>
            <select class="form-select" id="room_id" name="room_id">
                <option value="0">全部空間</option>
                <?php foreach ($rooms->options() as $id => $label): ?>
                    <option value="<?= esc($id, 'attr') ?>" <?= $filters['room_id'] === $id ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </div>
        <div>
            <label class="form-label small mb-1" for="date">日期</label>
            <input class="form-control" type="date" id="date" name="date" value="<?= esc($filters['date'], 'attr') ?>">
        </div>
        <button class="btn btn-outline-primary">套用篩選</button>
        <?php if ($filters['room_id'] || $filters['date']): ?>
            <a class="btn btn-link" href="<?= site_url('reservations/admin?status=' . rawurlencode($filters['status'])) ?>">清除</a>
        <?php endif ?>
    </form>
</div>

<nav class="rsv-tabs" aria-label="依狀態篩選">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="<?= esc($tabUrl($key), 'attr') ?>" <?= $filters['status'] === $key ? 'aria-current="page"' : '' ?>>
            <?= esc($label) ?><span class="count"><?= $key === 'all' ? array_sum($counts) : ($counts[$key] ?? 0) ?></span>
        </a>
    <?php endforeach ?>
</nav>

<?php if ($reservations === []): ?>
    <div class="rsv-panel rsv-empty">
        <p class="mb-0"><?= $filters['status'] === 'pending' ? '沒有待審核的申請，都處理完了。' : '沒有符合條件的借用。' ?></p>
    </div>
<?php else: ?>
<div class="rsv-panel">
<div class="table-responsive">
<table class="table rsv-table is-stack align-middle">
    <caption class="visually-hidden">借用清單</caption>
    <thead><tr><th scope="col">時間</th><th scope="col">空間</th><th scope="col">申請人</th><th scope="col">用途與物品</th><th scope="col">狀態</th><th scope="col" style="min-width: 17rem">處理</th></tr></thead>
    <tbody>
    <?php foreach ($reservations as $r): $id = (int) $r['id']; ?>
        <tr>
            <td class="rsv-when"><span class="day"><b><?= esc(date('j', strtotime($r['date']))) ?></b><small><?= esc(date('n', strtotime($r['date']))) ?> 月</small></span><span class="time"><strong><?= esc($weekday($r['date'])) ?></strong><span><?= esc(substr($r['start_time'], 0, 5)) ?>–<?= esc(substr($r['end_time'], 0, 5)) ?></span></span></td>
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
            <td><?= view('reservations/admin/_actions', ['reservation' => $r]) ?></td>
        </tr>
    <?php endforeach ?>
    </tbody>
</table>
</div>
</div>
<?php if (count($reservations) >= 200): ?><p class="rsv-sub mt-2">只顯示前 200 筆，請用篩選縮小範圍。</p><?php endif ?>
<?php endif ?>
<?= $this->endSection() ?>
