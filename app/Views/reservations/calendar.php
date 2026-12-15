<?= $this->extend('reservations/layout') ?>
<?= $this->section('title') ?>教室週視圖<?= $this->endSection() ?>
<?= $this->section('head') ?>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
<?= $this->endSection() ?>
<?= $this->section('heading') ?>
    <h1><?= $rooms === [] ? '教室週視圖' : esc($rooms[$roomId]['label']) . ' 的一週' ?></h1>
    <p>看一間教室整週的使用狀況。點空白的時段，就會帶到預約表單<?= auth()->loggedIn() ? '' : '（需先登入）' ?>。</p>
<?= $this->endSection() ?>
<?= $this->section('actions') ?>
    <?php if ($rooms !== []): ?><a class="rsv-btn" href="<?= esc(site_url('reservations/new?room_id=' . $roomId), 'attr') ?>">預約這間</a><?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= $this->include('reservations/_usage_calendar') ?>
<?= $this->endSection() ?>
