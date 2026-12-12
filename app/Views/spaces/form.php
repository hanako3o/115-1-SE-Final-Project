<?php
$editing = isset($room['id']);
$heading = $editing ? '編輯教室' : '新增教室';
$action = $editing ? url_to('admin.spaces.update', $room['id']) : url_to('admin.spaces.store');
$fields = [
    'code' => ['label' => '教室編號', 'max' => 20],
    'name' => ['label' => '教室名稱', 'max' => 100],
    'floor' => ['label' => '樓層', 'max' => 12],
    'description' => ['label' => '空間說明（選填）', 'max' => 5000],
];
?>
<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?><?= $heading ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
    <div class="page-heading">
        <a class="back-link" href="<?= esc(url_to('admin.spaces'), 'attr') ?>">返回教室管理</a>
        <h1><?= $heading ?></h1>
    </div>

    <?php if (isset($errors['form']) || session('error')): ?>
        <p class="form-error" role="alert"><?= esc($errors['form'] ?? session('error')) ?></p>
    <?php endif ?>

    <form class="room-form" method="post" action="<?= esc($action, 'attr') ?>">
        <?= csrf_field() ?>
        <?php foreach ($fields as $name => $field): ?>
            <div class="form-field">
                <label for="<?= $name ?>"><?= $field['label'] ?></label>
                <?php if ($name === 'description'): ?>
                    <textarea id="<?= $name ?>" name="<?= $name ?>" maxlength="<?= $field['max'] ?>" rows="4"
                        <?= isset($errors[$name]) ? 'aria-invalid="true" aria-describedby="' . $name . '-error"' : '' ?>><?= esc($room[$name] ?? '') ?></textarea>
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
        <button class="action-button" type="submit">儲存教室</button>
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
