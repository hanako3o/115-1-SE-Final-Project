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
            <a class="site-name" href="<?= esc(site_url(), 'attr') ?>">管院空間服務</a>
            <a class="nav-current" href="<?= esc(url_to('spaces'), 'attr') ?>">空間查詢</a>
        </nav>
    </header>
    <main class="container">
        <?= $this->renderSection('content') ?>
    </main>
</body>
</html>
