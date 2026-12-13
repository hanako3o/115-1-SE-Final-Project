<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?><?= esc(App\Libraries\AccountHome::label()) ?><?= $this->endSection() ?>
<?= $this->section('head') ?>
    <link rel="stylesheet" href="<?= esc(base_url('assets/reservations/home.css'), 'attr') ?>">
<?= $this->endSection() ?>
<?= $this->section('content') ?>
    <?php
    $user = auth()->user();
    $groups = config('AuthGroups')->groups;
    $roles = array_map(static fn ($key) => $groups[$key]['title'] ?? $key, $user->getGroups());
    $services = App\Libraries\AccountHome::services($user);
    ?>
    <div class="page-heading">
        <h1><?= esc(App\Libraries\AccountHome::label($user)) ?></h1>
        <p><strong><?= esc($user->username) ?></strong> · <?= esc(implode('、', $roles)) ?></p>
        <p>您已通過審核。</p>
    </div>
    <?php $isAdmin = $user->inGroup('admin') ?>
    <?php if (! $isAdmin): ?><?= view('reservations/_my_summary') ?><?php endif ?>
    <nav class="member-services" aria-label="<?= esc(App\Libraries\AccountHome::label($user), 'attr') ?>功能">
        <?php foreach ($services as [$url, $title, $description]): ?>
            <a href="<?= esc($url, 'attr') ?>">
                <strong><?= esc($title) ?></strong>
                <span><?= esc($description) ?></span>
            </a>
        <?php endforeach ?>
    </nav>
    <?php if ($isAdmin): ?><?= view('reservations/_my_summary') ?><?php endif ?>
<?= $this->endSection() ?>
