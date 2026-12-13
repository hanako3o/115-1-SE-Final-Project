<?php
use App\Libraries\Reservations\AuditLog;
use App\Libraries\Reservations\ReservationAlerts;
use App\Libraries\Reservations\TimeSlot;

$query = static function (array $changes) use ($filters, $page): string {
    $params = array_filter(array_merge($filters, ['page' => $page], $changes), static fn ($v) => $v !== '' && $v !== null && $v !== 1);

    return site_url('reservations/admin/logs') . ($params === [] ? '' : '?' . http_build_query($params));
};
$when = static fn (?string $date, ?string $start, ?string $end): string => $date === null ? ''
    : date('n/j', strtotime($date)) . ($start !== null ? ' ' . TimeSlot::short($start) . ($end !== null ? '–' . TimeSlot::short($end) : '') : '');
$alertTotal = array_sum(array_column($alerts, 'total'));
?>
<?= $this->extend('reservations/layout') ?>
<?= $this->section('title') ?>操作紀錄<?= $this->endSection() ?>
<?= $this->section('heading') ?>
    <h1>操作紀錄</h1>
    <p>預約流程、被擋下的申請、越權嘗試與器材異動都記在這裡。最近 7 天：
        <span class="rsv-level is-danger">異常 <?= $recent['danger'] ?></span>
        <span class="rsv-level is-warning">注意 <?= $recent['warning'] ?></span>
        <span class="rsv-level is-info">一般 <?= $recent['info'] ?></span>
    </p>
<?= $this->endSection() ?>
<?= $this->section('content') ?>

<section class="rsv-alerts" aria-labelledby="alertsTitle">
    <h2 class="rsv-section-title" id="alertsTitle">目前待處理<?php if ($alertTotal > 0): ?> <span class="rsv-alerts-total"><?= $alertTotal ?> 筆</span><?php endif ?></h2>
    <?php if ($alertTotal === 0): ?>
        <p class="rsv-alerts-clear">目前沒有卡住的預約：沒有逾期未還、逾期未領、時段開始仍未審核，也沒有核准後被課程撞到的。</p>
    <?php else: ?>
    <div class="rsv-alert-grid">
        <?php foreach (ReservationAlerts::TYPES as $type => $meta): $group = $alerts[$type]; if ($group['total'] === 0) continue; ?>
            <article class="rsv-alert-card is-<?= esc($meta['level'], 'attr') ?>">
                <h3><span class="rsv-level is-<?= esc($meta['level'], 'attr') ?>"><?= esc(AuditLog::LEVELS[$meta['level']]) ?></span><?= esc($meta['label']) ?><b><?= $group['total'] ?></b></h3>
                <p><?= esc($meta['hint']) ?></p>
                <ul>
                    <?php foreach (array_slice($group['rows'], 0, 5) as $row): ?>
                        <li><a href="<?= esc(site_url('reservations/admin/' . (int) $row['id']), 'attr') ?>">#<?= (int) $row['id'] ?>
                            <?= esc($when($row['date'], $row['start_time'], $row['end_time'])) ?>
                            <?= esc($rooms->label((int) $row['room_id'])) ?>・<?= esc($users[(int) $row['user_id']] ?? '使用者 #' . $row['user_id']) ?></a>
                            <?php if (isset($row['course_name'])): ?><span class="rsv-hint">撞到「<?= esc($row['course_name']) ?>」</span><?php endif ?>
                        </li>
                    <?php endforeach ?>
                </ul>
                <?php if ($group['total'] > 5): ?><p class="rsv-hint">還有 <?= $group['total'] - 5 ?> 筆。</p><?php endif ?>
            </article>
        <?php endforeach ?>
    </div>
    <?php endif ?>
</section>

<h2 class="rsv-section-title is-block">事件紀錄</h2>
<form method="get" action="<?= esc(site_url('reservations/admin/logs'), 'attr') ?>" class="rsv-filter is-form">
    <div class="rsv-field">
        <label class="rsv-label" for="level">等級</label>
        <select class="rsv-input" id="level" name="level">
            <option value="">全部等級</option>
            <?php foreach (AuditLog::LEVELS as $key => $label): ?>
                <option value="<?= esc($key, 'attr') ?>" <?= $filters['level'] === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach ?>
        </select>
    </div>
    <div class="rsv-field">
        <label class="rsv-label" for="category">類別</label>
        <select class="rsv-input" id="category" name="category">
            <option value="">全部類別</option>
            <?php foreach (AuditLog::CATEGORIES as $key => $label): ?>
                <option value="<?= esc($key, 'attr') ?>" <?= $filters['category'] === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach ?>
        </select>
    </div>
    <div class="rsv-field">
        <label class="rsv-label" for="actor">操作人帳號</label>
        <input class="rsv-input" id="actor" name="actor" maxlength="50" value="<?= esc($filters['actor'], 'attr') ?>" placeholder="例如：member1">
    </div>
    <div class="rsv-field">
        <label class="rsv-label" for="from">從</label>
        <input class="rsv-input" type="date" id="from" name="from" value="<?= esc($filters['from'], 'attr') ?>">
    </div>
    <div class="rsv-field">
        <label class="rsv-label" for="to">到</label>
        <input class="rsv-input" type="date" id="to" name="to" value="<?= esc($filters['to'], 'attr') ?>">
    </div>
    <div class="rsv-filter-buttons">
        <button class="rsv-btn is-secondary">套用篩選</button>
        <?php if (array_filter($filters) !== []): ?>
            <a class="rsv-btn is-text" href="<?= esc(site_url('reservations/admin/logs'), 'attr') ?>">清除篩選</a>
        <?php endif ?>
    </div>
</form>

<?php if ($rows === []): ?>
    <div class="rsv-empty"><p><?= array_filter($filters) !== [] ? '沒有符合條件的紀錄。' : '還沒有任何紀錄。' ?></p></div>
<?php else: ?>
<div class="rsv-card rsv-table-card">
<table class="rsv-table is-stack rsv-log-table">
    <caption class="rsv-sr">操作紀錄，新的在上面</caption>
    <thead><tr><th scope="col">時間</th><th scope="col">等級</th><th scope="col">事件</th><th scope="col">操作人</th><th scope="col">對象</th><th scope="col">說明</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr class="is-<?= esc($row['level'], 'attr') ?>">
            <td class="rsv-log-time"><?= esc(substr($row['created_at'], 0, 16)) ?></td>
            <td><span class="rsv-level is-<?= esc($row['level'], 'attr') ?>"><?= esc(AuditLog::LEVELS[$row['level']] ?? $row['level']) ?></span></td>
            <td>
                <strong><?= esc(AuditLog::EVENTS[$row['event']] ?? $row['event']) ?></strong>
                <span class="rsv-log-cat"><?= esc(AuditLog::CATEGORIES[$row['category']] ?? $row['category']) ?></span>
                <?php foreach (AuditLog::reasonLabels($row['reasons']) as $reason): ?><span class="rsv-reason"><?= esc($reason) ?></span><?php endforeach ?>
            </td>
            <td data-label="操作人"><?= $row['actor_id'] === null ? '—' : esc($users[(int) $row['actor_id']] ?? '使用者 #' . $row['actor_id']) ?></td>
            <td data-label="對象">
                <?php if ($row['reservation_id'] !== null): ?><a href="<?= esc(site_url('reservations/admin/' . (int) $row['reservation_id']), 'attr') ?>">預約 #<?= (int) $row['reservation_id'] ?></a><br><?php endif ?>
                <?php if ($row['room_id'] !== null): ?><?= esc($rooms->label((int) $row['room_id'])) ?> <?php endif ?>
                <?= esc($when($row['date'], $row['start_time'], $row['end_time'])) ?>
                <?php if ($row['item_id'] !== null): ?><a href="<?= esc(site_url('reservations/items'), 'attr') ?>">器材 #<?= (int) $row['item_id'] ?></a><?php endif ?>
            </td>
            <td class="rsv-log-msg">
                <?= esc($row['message']) ?>
                <?php if ($row['ip_address'] !== null || $row['path'] !== null): ?>
                    <span class="rsv-log-meta"><?= $row['method'] !== null ? esc($row['method'] . ' ' . $row['path']) . '・' : '' ?><?= $row['ip_address'] !== null ? 'IP ' . esc($row['ip_address']) : '' ?></span>
                <?php endif ?>
            </td>
        </tr>
    <?php endforeach ?>
    </tbody>
</table>
</div>
<nav class="rsv-pager" aria-label="分頁">
    <?php if ($page > 1): ?><a class="rsv-btn is-secondary is-small" href="<?= esc($query(['page' => $page - 1]), 'attr') ?>">上一頁</a><?php endif ?>
    <span>第 <?= $page ?> / <?= $pages ?> 頁，共 <?= $total ?> 筆</span>
    <?php if ($page < $pages): ?><a class="rsv-btn is-secondary is-small" href="<?= esc($query(['page' => $page + 1]), 'attr') ?>">下一頁</a><?php endif ?>
</nav>
<?php endif ?>
<?= $this->endSection() ?>
