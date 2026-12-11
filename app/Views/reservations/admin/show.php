<?php
use App\Models\ReservationLogModel;
use App\Models\ReservationModel;

$r        = $reservation;
$userOf   = static fn ($id) => $id === null ? '' : ($users[(int) $id] ?? '使用者 #' . $id);
$statusOf = static fn ($s) => $s === null ? '' : (ReservationModel::STATUS_LABELS[$s] ?? $s);
?>
<?= $this->extend('reservations/layout') ?>
<?= $this->section('title') ?>預約明細<?= $this->endSection() ?>
<?= $this->section('hero') ?>
<div>
    <p class="crumb"><a href="<?= site_url('reservations/admin') ?>">借用管理</a> ／ 預約編號 <?= (int) $r['id'] ?></p>
    <h1><?= esc($r['purpose']) ?></h1>
    <p class="lead-text"><?= esc($rooms->label((int) $r['room_id'])) ?>・<?= esc($r['date']) ?> <?= esc(substr($r['start_time'], 0, 5)) ?>–<?= esc(substr($r['end_time'], 0, 5)) ?></p>
</div>
<div class="bg-white rounded-pill p-1"><?= view('reservations/_status', ['status' => $r['status']]) ?></div>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="row g-4">
    <div class="col-lg-6">
        <div class="rsv-panel p-4 mb-3">
            <h2 class="rsv-section-title">申請內容</h2>
            <dl class="rsv-facts">
                <dt>空間</dt><dd><?= esc($rooms->label((int) $r['room_id'])) ?></dd>
                <dt>日期</dt><dd><?= esc($r['date']) ?></dd>
                <dt>時段</dt><dd><?= esc(substr($r['start_time'], 0, 5)) ?>–<?= esc(substr($r['end_time'], 0, 5)) ?></dd>
                <dt>申請人</dt><dd><?= esc($userOf($r['user_id'])) ?></dd>
                <dt>物品</dt>
                <dd><?php if ($items === []): ?>不借物品<?php else: ?><?php foreach ($items as $item): ?><div><?= esc($item['name']) ?> × <?= (int) $item['qty'] ?></div><?php endforeach ?><?php endif ?></dd>
                <?php if ($r['review_comment']): ?><dt>審核意見</dt><dd><?= esc($r['review_comment']) ?></dd><?php endif ?>
            </dl>
        </div>
        <div class="rsv-panel p-4">
            <h2 class="rsv-section-title">下一步</h2>
            <?= view('reservations/admin/_actions', ['reservation' => $r]) ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="rsv-panel p-4">
            <h2 class="rsv-section-title">處理歷程</h2>
            <ol class="rsv-timeline">
                <?php foreach ($logs as $log): ?>
                    <li>
                        <div class="what"><?= esc(ReservationLogModel::ACTION_LABELS[$log['action']] ?? $log['action']) ?></div>
                        <div class="meta">
                            <?= esc($log['created_at']) ?>｜<?= esc($userOf($log['actor_id'])) ?>
                            <?php if ($log['from_status'] !== null): ?>｜<?= esc($statusOf($log['from_status'])) ?> 變成 <?= esc($statusOf($log['to_status'])) ?><?php endif ?>
                            <?php if ($log['ip_address']): ?>｜IP <?= esc($log['ip_address']) ?><?php endif ?>
                        </div>
                        <?php if ($log['comment']): ?><div class="comment"><?= esc($log['comment']) ?></div><?php endif ?>
                    </li>
                <?php endforeach ?>
            </ol>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
