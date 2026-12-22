<?php
/**
 * 模組二版面：套在全站共用頁首 spaces/layout 裡面（docs/ui-style-guide.md）。
 * 子頁面提供 title、heading（標題區）、actions（標題右側按鈕，可省略）、head、content、scripts。
 */
helper('url');
$user    = auth()->user();
$isAdmin = $user !== null && $user->inGroup('admin');
$path    = trim(uri_string(), '/');
$links   = [
    ['reservations/new', '預約空間', static fn ($p) => $p === 'reservations/new'],
    ['reservations/calendar', '教室週視圖', static fn ($p) => $p === 'reservations/calendar'],
];
if ($user !== null) {
    $links[] = ['reservations', '我的借用紀錄', static fn ($p) => $p === 'reservations'];
}
$pending = 0;
if ($isAdmin) {
    $links[] = ['reservations/admin', '借用管理', static fn ($p) => str_starts_with($p, 'reservations/admin') && $p !== 'reservations/admin/logs'];
    $links[] = ['reservations/items', '物品管理', static fn ($p) => $p === 'reservations/items'];
    $links[] = ['reservations/admin/logs', '操作紀錄', static fn ($p) => $p === 'reservations/admin/logs'];
    $pending = (new App\Models\ReservationModel())->where('status', 'pending')->countAllResults();
}
$actions = $this->renderSection('actions');
?>
<?= $this->extend('spaces/layout') ?>

<?= $this->section('title') ?><?= $this->renderSection('title') ?><?= $this->endSection() ?>

<?= $this->section('head') ?>
    <link rel="stylesheet" href="<?= esc(base_url('assets/reservations/reservations.css'), 'attr') ?>">
    <?= $this->renderSection('head') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="rsv-page">
    <div class="page-heading rsv-heading">
        <div class="rsv-heading-main"><?= $this->renderSection('heading') ?></div>
        <?php if (trim($actions) !== ''): ?><div class="rsv-heading-actions"><?= $actions ?></div><?php endif ?>
    </div>

    <div class="rsv-toolbar">
        <nav class="spaces-view-switch rsv-subnav" aria-label="預約借用功能">
            <?php foreach ($links as [$href, $label, $isActive]): ?>
                <a href="<?= esc(site_url($href), 'attr') ?>" <?= $isActive($path) ? 'aria-current="page"' : '' ?>>
                    <?= esc($label) ?><?php if ($href === 'reservations/admin' && $pending > 0): ?><span class="rsv-count"><?= $pending ?><span class="rsv-sr"> 筆待審核</span></span><?php endif ?>
                </a>
            <?php endforeach ?>
        </nav>
    </div>

    <?php if (session('message')): ?>
        <div class="rsv-alert is-ok" role="status"><?= esc(session('message')) ?></div>
    <?php endif ?>
    <?php if (session('error')): ?>
        <div class="rsv-alert is-error" role="alert"><?= esc(session('error')) ?></div>
    <?php endif ?>
    <?php if (session('errors')): ?>
        <div class="rsv-alert is-error" role="alert">
            <ul><?php foreach ((array) session('errors') as $error): ?><li><?= esc($error) ?></li><?php endforeach ?></ul>
        </div>
    <?php endif ?>

    <?= $this->renderSection('content') ?>
</div>
<script src="<?= esc(base_url('assets/reservations/forms.js'), 'attr') ?>"></script>
<?= $this->renderSection('scripts') ?>
<?= $this->endSection() ?>
