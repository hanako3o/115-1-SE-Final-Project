<?php
/** 狀態標籤：顏色一律搭配文字。變數：$status */
$labels = App\Models\ReservationModel::STATUS_LABELS;
?>
<span class="rsv-status is-<?= esc($status, 'attr') ?>"><?= esc($labels[$status] ?? $status) ?></span>
