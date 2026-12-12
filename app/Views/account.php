<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?>會員頁<?= $this->endSection() ?>
<?= $this->section('content') ?>
    <?php
    $user = auth()->user();
    $groups = config('AuthGroups')->groups;
    $roles = array_map(static fn ($key) => $groups[$key]['title'] ?? $key, $user->getGroups());
    $services = [
        [site_url('reservations'), '預約借用', '申請借用教室、查詢借用紀錄'],
    ];
    if ($user->inGroup('teacher', 'admin')) {
        $services[] = [url_to('schedules'), '志願排課', '填寫排課志願、查看課程安排'];
    }
    if ($user->inGroup('admin')) {
        $services[] = [site_url('admin/accounts'), '帳號管理', '審核會員申請、指派帳號角色'];
        $services[] = [url_to('admin.spaces'), '教室管理', '查看與編輯已建檔的教室'];
    }
    ?>
    <div class="page-heading">
        <h1>會員頁</h1>
        <p><strong><?= esc($user->username) ?></strong> · <?= esc(implode('、', $roles)) ?></p>
        <p>您已通過審核。</p>
    </div>
    <nav class="member-services" aria-label="會員功能">
        <?php foreach ($services as [$url, $title, $description]): ?>
            <a href="<?= esc($url, 'attr') ?>">
                <strong><?= esc($title) ?></strong>
                <span><?= esc($description) ?></span>
            </a>
        <?php endforeach ?>
    </nav>
<?= $this->endSection() ?>
