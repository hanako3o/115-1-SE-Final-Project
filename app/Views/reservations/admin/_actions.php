<?php
/** 依狀態顯示管理員能做的下一步。變數：$reservation */
$base = site_url('reservations/admin/' . (int) $reservation['id']);
$cid  = 'comment-' . (int) $reservation['id'];
?>
<?php if ($reservation['status'] === 'pending' && ! App\Libraries\Reservations\ReservationPolicy::canReview(auth()->user(), $reservation)): ?>
    <span class="rsv-sub">你自己的申請，需由其他管理員審核</span>
<?php elseif ($reservation['status'] === 'pending'): ?>
    <form method="post" class="d-grid gap-2">
        <?= csrf_field() ?>
        <label class="visually-hidden" for="<?= $cid ?>">審核意見</label>
        <input class="form-control form-control-sm" id="<?= $cid ?>" name="comment" maxlength="200" placeholder="審核意見（退件時必填）">
        <div class="d-flex gap-2">
            <button class="btn btn-primary btn-sm flex-fill" formaction="<?= $base ?>/approve">核准</button>
            <button class="btn btn-outline-danger btn-sm flex-fill" formaction="<?= $base ?>/reject">退件</button>
        </div>
    </form>
<?php elseif ($reservation['status'] === 'approved'): ?>
    <form method="post" action="<?= $base ?>/checkout"><?= csrf_field() ?><button class="btn btn-outline-primary btn-sm">註記已領用</button></form>
<?php elseif ($reservation['status'] === 'checked_out'): ?>
    <form method="post" action="<?= $base ?>/return"><?= csrf_field() ?><button class="btn btn-outline-primary btn-sm">註記已歸還</button></form>
<?php else: ?>
    <span class="rsv-sub">不需處理</span>
<?php endif ?>
