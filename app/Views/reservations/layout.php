<?php
helper('url');
$user    = auth()->user();
$isAdmin = $user !== null && $user->inGroup('admin');
$path    = trim(uri_string(), '/');
$links   = [
    ['reservations/new', '預約空間', static fn ($p) => $p === 'reservations/new'],
    ['reservations/calendar', '教室週視圖', static fn ($p) => $p === 'reservations/calendar'],
    ['reservations', '我的借用紀錄', static fn ($p) => $p === 'reservations'],
];
$pending = 0;
if ($isAdmin) {
    $links[] = ['reservations/admin', '借用管理', static fn ($p) => str_starts_with($p, 'reservations/admin')];
    $links[] = ['reservations/items', '物品管理', static fn ($p) => $p === 'reservations/items'];
    $pending = (new App\Models\ReservationModel())->where('status', 'pending')->countAllResults();
}
$hero = $this->renderSection('hero');
// 其他模組的入口：對方的路由合併進來才顯示，避免 demo 時點到 404
$getRoutes = service('routes')->getRoutes('GET');
$others    = array_filter(['spaces' => '空間查詢', 'scheduling' => '志願排課'], static fn ($uri) => isset($getRoutes[$uri]), ARRAY_FILTER_USE_KEY);
?>
<!doctype html>
<html lang="zh-Hant">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->renderSection('title') ?>｜管院空間借用</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+TC:wght@400;500;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= base_url('assets/reservations/reservations.css') ?>" rel="stylesheet">
    <?= $this->renderSection('head') ?>
</head>
<body class="rsv">
<a class="visually-hidden-focusable position-absolute top-0 start-0 p-2 bg-white" href="#main">跳到主要內容</a>

<div class="rsv-topbar">
    <div class="container">
        <nav class="links" aria-label="其他功能">
            <a href="<?= site_url('/') ?>">系統首頁</a>
            <?php foreach ($others as $uri => $label): ?><a href="<?= site_url($uri) ?>"><?= esc($label) ?></a><?php endforeach ?>
        </nav>
        <div class="who">
            <span><?= esc($user->username ?? '') ?><?php if ($isAdmin): ?> <span class="role">管理員</span><?php endif ?></span>
            <a href="<?= url_to('logout') ?>">登出</a>
        </div>
    </div>
</div>

<header class="rsv-header">
    <div class="container">
        <div class="d-flex align-items-center justify-content-between">
            <a class="rsv-brand" href="<?= site_url('reservations/new') ?>">
                <svg width="46" height="46" viewBox="0 0 46 46" aria-hidden="true">
                    <rect x="1" y="1" width="44" height="44" rx="10" fill="#1d3776"/>
                    <rect x="9" y="12" width="28" height="24" rx="3" fill="none" stroke="#fff" stroke-width="2.4"/>
                    <path d="M9 19h28M16 9v6M30 9v6" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/>
                    <rect x="14" y="23" width="6" height="5" rx="1" fill="#f3af3d"/>
                    <rect x="23" y="23" width="6" height="5" rx="1" fill="#fff" opacity=".55"/>
                </svg>
                <span class="divider" aria-hidden="true"></span>
                <span>
                    <span class="zh">管理學院 空間借用</span>
                    <span class="en">College of Management · Space &amp; Equipment Reservation</span>
                </span>
            </a>
            <button class="rsv-toggler d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#rsvNav" aria-controls="rsvNav" aria-expanded="false" aria-label="展開選單">
                <svg width="22" height="22" viewBox="0 0 22 22" aria-hidden="true"><path d="M3 6h16M3 11h16M3 16h16" stroke="#1d3776" stroke-width="2" stroke-linecap="round"/></svg>
            </button>
        </div>
    </div>
    <nav class="rsv-menu navbar-expand-lg" aria-label="預約借用">
        <div class="container">
            <div class="collapse navbar-collapse" id="rsvNav">
                <ul class="nav flex-column flex-lg-row">
                    <?php foreach ($links as [$href, $label, $isActive]): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="<?= site_url($href) ?>" <?= $isActive($path) ? 'aria-current="page"' : '' ?>>
                                <?= esc($label) ?><?php if ($href === 'reservations/admin' && $pending > 0): ?><span class="nav-count" title="待審核"><?= $pending ?></span><span class="visually-hidden">筆待審核</span><?php endif ?>
                            </a>
                        </li>
                    <?php endforeach ?>
                </ul>
            </div>
        </div>
    </nav>
</header>

<main id="main">
    <?php if (trim($hero) !== ''): ?>
        <section class="rsv-hero">
            <div class="container"><div class="hero-row"><?= $hero ?></div></div>
        </section>
    <?php endif ?>
    <div class="container rsv-page">
        <?php if (session('message')): ?>
            <div class="rsv-alert is-ok" role="status"><?= esc(session('message')) ?></div>
        <?php endif ?>
        <?php if (session('errors')): ?>
            <div class="rsv-alert is-error" role="alert">
                <ul><?php foreach ((array) session('errors') as $error): ?><li><?= esc($error) ?></li><?php endforeach ?></ul>
            </div>
        <?php endif ?>
        <?= $this->renderSection('content') ?>
    </div>
</main>

<footer class="rsv-footer">
    <div class="container">
        <div><strong>國立暨南國際大學 管理學院</strong><br>空間與物品借用・<span class="gold">開放時段 08:00–22:00</span></div>
        <div class="text-lg-end">軟體工程期末專題・模組二 預約借用<br>借用問題請洽系辦</div>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
