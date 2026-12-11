<?php
/**
 * 教室卡片。$room 來自 RoomDirectory::details()。
 * $href 有值時是連結（週視圖），否則是預約表單的單選鈕。
 */
$big   = $room['code'] ?? $room['name'];
$small = $room['code'] !== null ? $room['name'] : null;
$meta  = array_filter([
    $room['floor'] !== null ? $room['floor'] . ' 樓' : null,
    $room['type'] !== $room['name'] ? $room['type'] : null,
    $room['capacity'] !== null ? $room['capacity'] . ' 人' : null,
]);
$body = '<span class="code">' . esc($big) . '</span>'
    . ($small !== null ? '<span class="name">' . esc($small) . '</span>' : '')
    . ($meta !== [] ? '<span class="meta">' . implode('', array_map(static fn ($m) => '<span>' . esc($m) . '</span>', $meta)) . '</span>' : '');
?>
<?php if (! empty($href)): ?>
    <a class="room-card" href="<?= esc($href, 'attr') ?>" <?= ! empty($current) ? 'aria-current="page"' : '' ?>><?= $body ?></a>
<?php else: ?>
    <label class="room-card">
        <input type="radio" name="room_id" value="<?= (int) $room['id'] ?>" data-label="<?= esc($room['label'], 'attr') ?>" required <?= ! empty($checked) ? 'checked' : '' ?>>
        <?= $body ?>
    </label>
<?php endif ?>
