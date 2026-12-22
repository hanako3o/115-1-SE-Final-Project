<?php
$editing = isset($room['id']);
$heading = $editing ? '編輯教室與平面圖快捷點' : '新增教室（建檔至平面圖快捷點）';
$action = $editing ? url_to('admin.spaces.update', $room['id']) : url_to('admin.spaces.store');
$floorPlans = $floorPlans ?? ['B1', '1F', '2F', '3F', '4F', '5F'];
$currentFloor = (string) ($room['floor'] ?? '1F');
if ($currentFloor !== '' && ! in_array($currentFloor, $floorPlans, true)) {
    $floorPlans[] = $currentFloor;
}
$mapX = isset($room['map_x']) && $room['map_x'] !== null && $room['map_x'] !== '' ? (string) $room['map_x'] : '';
$mapY = isset($room['map_y']) && $room['map_y'] !== null && $room['map_y'] !== '' ? (string) $room['map_y'] : '';
$floorImageBase = rtrim(base_url('images/floors'), '/');
$fields = [
    'code' => ['label' => '教室編號', 'max' => 20],
    'name' => ['label' => '教室名稱', 'max' => 100],
    'floor' => ['label' => '樓層', 'max' => 12],
    'description' => ['label' => '空間說明（選填）', 'max' => 5000],
];
?>
<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?><?= $heading ?><?= $this->endSection() ?>
<?= $this->section('head') ?>
    <script defer src="<?= esc(base_url('js/room-map-picker.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
    <div class="page-heading">
        <a class="back-link" href="<?= esc(url_to('admin.spaces'), 'attr') ?>">返回教室管理</a>
        <h1><?= $heading ?></h1>
        <p>填寫教室基本資料，並可直接在下方樓層平面圖點選位置，建立平面圖快捷點供使用者點選預覽。</p>
    </div>

    <?php if (isset($errors['form']) || session('error')): ?>
        <p class="form-error" role="alert"><?= esc($errors['form'] ?? session('error')) ?></p>
    <?php endif ?>

    <form class="room-form room-form-wide" method="post" action="<?= esc($action, 'attr') ?>">
        <?= csrf_field() ?>
        <?php foreach ($fields as $name => $field): ?>
            <div class="form-field">
                <label for="<?= $name ?>"><?= $field['label'] ?></label>
                <?php if ($name === 'description'): ?>
                    <textarea id="<?= $name ?>" name="<?= $name ?>" maxlength="<?= $field['max'] ?>" rows="4"
                        <?= isset($errors[$name]) ? 'aria-invalid="true" aria-describedby="' . $name . '-error"' : '' ?>><?= esc($room[$name] ?? '') ?></textarea>
                <?php elseif ($name === 'floor'): ?>
                    <select id="floor" name="floor" required data-room-floor-select
                        <?= isset($errors[$name]) ? 'aria-invalid="true" aria-describedby="' . $name . '-error"' : '' ?>>
                        <?php foreach ($floorPlans as $fl): ?>
                            <option value="<?= esc($fl, 'attr') ?>" <?= $fl === $currentFloor ? 'selected' : '' ?>><?= esc($fl) ?></option>
                        <?php endforeach ?>
                    </select>
                <?php else: ?>
                    <input id="<?= $name ?>" name="<?= $name ?>" value="<?= esc($room[$name] ?? '', 'attr') ?>"
                        maxlength="<?= $field['max'] ?>" required
                        <?= isset($errors[$name]) ? 'aria-invalid="true" aria-describedby="' . $name . '-error"' : '' ?>>
                <?php endif ?>
                <?php if (isset($errors[$name])): ?>
                    <p class="form-error" id="<?= $name ?>-error"><?= esc($errors[$name]) ?></p>
                <?php endif ?>
            </div>
        <?php endforeach ?>

        <section class="map-picker-section" aria-labelledby="map-picker-title" data-map-picker
            data-floor-base="<?= esc($floorImageBase, 'attr') ?>">
            <div class="map-picker-head">
                <div>
                    <h2 id="map-picker-title">平面圖快捷點定位</h2>
                    <p class="map-picker-hint">在下方平面圖點一下即可設定（或移動）這間教室的快捷點位置。</p>
                </div>
                <div class="map-picker-actions">
                    <span class="map-picker-coords" data-map-coords>
                        <?= ($mapX !== '' && $mapY !== '') ? sprintf('目前座標：X %.2f%% · Y %.2f%%', (float) $mapX, (float) $mapY) : '尚未設定快捷點座標' ?>
                    </span>
                    <button type="button" class="action-button secondary-button" data-map-clear>清除定位</button>
                </div>
            </div>
            <input type="hidden" id="map_x" name="map_x" value="<?= esc($mapX, 'attr') ?>" data-map-x>
            <input type="hidden" id="map_y" name="map_y" value="<?= esc($mapY, 'attr') ?>" data-map-y>
            <?php if (isset($errors['map_x'])): ?>
                <p class="form-error" role="alert"><?= esc($errors['map_x']) ?></p>
            <?php endif ?>
            <div class="map-picker-stage" data-map-stage tabindex="0" role="button" aria-label="在樓層平面圖上點選設定教室快捷點">
                <img src="<?= esc($floorImageBase . '/' . $currentFloor . '.png', 'attr') ?>"
                    alt="<?= esc($currentFloor, 'attr') ?> 平面圖定位預覽" draggable="false" data-map-img>
                <span class="floor-map-pin is-selected map-picker-pin" data-map-pin
                    <?= ($mapX !== '' && $mapY !== '') ? sprintf('style="left: %.2f%%; top: %.2f%%"', (float) $mapX, (float) $mapY) : 'hidden' ?>></span>
            </div>
        </section>

        <button class="action-button" type="submit"><?= $editing ? '儲存教室與快捷點' : '新增教室並建立快捷點' ?></button>
    </form>

    <?php if ($editing): ?>
        <?= view('spaces/photo_manager', ['room' => $room, 'media' => $media], ['saveData' => false]) ?>
        <details class="delete-room">
            <summary>刪除教室</summary>
            <p>刪除後，訪客將無法從清單找到這間教室。</p>
            <form method="post" action="<?= esc(url_to('admin.spaces.delete', $room['id']), 'attr') ?>">
                <?= csrf_field() ?>
                <button class="action-button danger-button" type="submit">確認刪除</button>
            </form>
        </details>
    <?php endif ?>
<?= $this->endSection() ?>
