<?php
/**
 * 預約表單的教室選項。$room 來自 RoomDirectory::details()，有教室實拍就顯示縮圖。
 * 變數：$room、$checked
 */
$big   = $room['code'] ?? $room['name'];
$small = $room['code'] !== null && $room['name'] !== $room['code'] ? $room['name'] : null;
$meta  = array_filter([
    $room['floor'] !== null ? $room['floor'] : null,
    $room['capacity'] !== null ? $room['capacity'] . ' 人' : null,
]);
?>
<label class="rsv-room">
    <input type="radio" name="room_id" value="<?= (int) $room['id'] ?>" data-label="<?= esc($room['label'], 'attr') ?>" required <?= ! empty($checked) ? 'checked' : '' ?>>
    <?php if (! empty($room['cover'])): ?>
        <img class="rsv-room-photo" src="<?= esc($room['cover'], 'attr') ?>" alt="" loading="lazy" decoding="async" width="96" height="64">
    <?php else: ?>
        <span class="rsv-room-photo is-blank" aria-hidden="true"></span>
    <?php endif ?>
    <span class="rsv-room-text">
        <span class="rsv-room-code"><?= esc($big) ?></span>
        <?php if ($small !== null): ?><span class="rsv-room-name"><?= esc($small) ?></span><?php endif ?>
        <?php if ($meta !== []): ?><span class="rsv-room-meta"><?= esc(implode(' · ', $meta)) ?></span><?php endif ?>
        <span class="rsv-room-state" hidden></span>
    </span>
</label>
