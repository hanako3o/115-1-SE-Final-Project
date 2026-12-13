<?php
/** 依狀態顯示管理員能做的下一步。變數：$reservation */
$base = site_url('reservations/admin/' . (int) $reservation['id']);
$cid  = 'comment-' . (int) $reservation['id'];
?>
<?php if ($reservation['status'] === 'pending' && ! App\Libraries\Reservations\ReservationPolicy::canReview(auth()->user(), $reservation)): ?>
    <span class="rsv-sub">你自己的申請，需由其他管理員審核</span>
<?php elseif ($reservation['status'] === 'pending'): ?>
    <form method="post" class="rsv-review">
        <?= csrf_field() ?>
        <label class="rsv-sr" for="<?= $cid ?>">審核意見</label>
        <input class="rsv-input" id="<?= $cid ?>" name="comment" maxlength="200" placeholder="審核意見（退件時必填）">
        <div class="rsv-review-buttons">
            <button class="rsv-btn is-small" formaction="<?= $base ?>/approve">核准</button>
            <button class="rsv-btn is-danger is-small" formaction="<?= $base ?>/reject">退件</button>
        </div>
    </form>
<?php elseif ($reservation['status'] === 'approved'): ?>
    <form method="post" action="<?= $base ?>/checkout"><?= csrf_field() ?><button class="rsv-btn is-secondary is-small">註記已領用</button></form>
<?php elseif ($reservation['status'] === 'checked_out'): ?>
    <form method="post" action="<?= $base ?>/return"><?= csrf_field() ?><button class="rsv-btn is-secondary is-small">註記已歸還</button></form>
<?php else: ?>
    <span class="rsv-sub">不需處理</span>
<?php endif ?>
