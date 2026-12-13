<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? '管院空間服務系統') ?></title>
    <style>
        body {
            margin: 0;
            font-family: system-ui, -apple-system, sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
        }
        .global-navbar {
            background-color: #0f294a;
            color: #fff;
            padding: 0 24px;
            height: 56px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        .global-navbar .brand {
            display: flex;
            align-items: center;
            background-color: #ffffff;
            padding: 3px 10px;
            border-radius: 6px;
            text-decoration: none;
        }
        .global-navbar .brand img {
            height: 34px;
            width: auto;
            display: block;
        }
        .global-navbar .nav-links {
            display: flex;
            gap: 20px;
            align-items: center;
        }
        .global-navbar a {
            color: #e2e8f0;
            text-decoration: none;
            font-size: 0.95rem;
        }
        .global-navbar a:hover,
        .global-navbar a.active {
            color: #fff;
            font-weight: 600;
        }
        .global-container {
            max-width: 1200px;
            margin: 24px auto;
            padding: 0 20px;
        }
    </style>
    <?= $this->renderSection('styles') ?>
</head>
<body>
    <nav class="global-navbar">
        <a href="<?= site_url('/') ?>" class="brand">
            <img src="<?= base_url('images/logo.png') ?>" alt="NCNU 管院空間">
        </a>
        <div class="nav-links">
            <a href="<?= site_url('spaces') ?>" class="<?= url_is('spaces*') ? 'active' : '' ?>">查詢教室</a>
            <a href="<?= site_url('reservations') ?>" class="<?= url_is('reservations*') ? 'active' : '' ?>">預約借用</a>
            <a href="<?= site_url('scheduling') ?>" class="<?= url_is('scheduling*') ? 'active' : '' ?>">志願排課</a>
            <a href="<?= site_url('account') ?>" class="<?= url_is('account*') ? 'active' : '' ?>"><?= esc(App\Libraries\AccountHome::label()) ?></a>
            <a href="<?= site_url('logout') ?>">登出</a>
        </div>
    </nav>
    <main class="global-container">
        <?= $this->renderSection('content') ?>
    </main>
    <?= $this->renderSection('scripts') ?>
</body>
</html>