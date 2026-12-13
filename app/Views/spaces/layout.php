<!doctype html>
<html lang="zh-Hant-TW">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->renderSection('title') ?>｜管院空間服務</title>
    <link rel="stylesheet" href="<?= esc(base_url('css/spaces.css'), 'attr') ?>">
    <?= $this->renderSection('head') ?>
</head>
<body>
    <header class="site-header">
        <nav class="container site-nav" aria-label="主導覽">
            <a class="site-name" href="<?= esc(base_url(), 'attr') ?>">
                <img src="<?= esc(base_url('images/ncnu-spaces-logo.png'), 'attr') ?>"
                    width="2172" height="724" alt="NCNU 管院空間首頁">
            </a>
            <div class="site-links">
                <a href="<?= esc(site_url('reservations'), 'attr') ?>">預約借用</a>
                <a href="<?= esc(url_to('schedules'), 'attr') ?>">志願排課</a>
                <?php if (auth()->loggedIn()): ?>
                    <a href="<?= esc(site_url('account'), 'attr') ?>"><?= esc(App\Libraries\AccountHome::label()) ?></a>
                    <a class="site-session" href="<?= esc(url_to('logout'), 'attr') ?>">登出</a>
                <?php else: ?>
                    <a href="<?= esc(url_to('register'), 'attr') ?>">申請一般帳號</a>
                    <a class="site-session" href="<?= esc(url_to('login'), 'attr') ?>">會員登入</a>
                <?php endif ?>
            </div>
        </nav>
    </header>
    <main class="container">
        <?= $this->renderSection('content') ?>
    </main>
</body>
</html>
