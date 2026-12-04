<!doctype html>
<html lang="zh-Hant-TW">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>教室清單｜管院空間服務</title>
    <link rel="stylesheet" href="<?= esc(base_url('css/spaces.css'), 'attr') ?>">
</head>
<body>
    <header class="site-header">
        <nav class="container site-nav" aria-label="主導覽">
            <a class="site-name" href="<?= esc(site_url(), 'attr') ?>">管院空間服務</a>
            <a class="nav-current" href="<?= esc(url_to('spaces'), 'attr') ?>" aria-current="page">空間查詢</a>
        </nav>
    </header>

    <main class="container">
        <div class="page-heading">
            <h1>教室清單</h1>
            <p>瀏覽管理學院的教室編號、樓層與空間資訊。</p>
        </div>

        <?php if ($rooms === []): ?>
            <p class="empty-state">目前沒有教室資料。</p>
        <?php else: ?>
            <table>
                <caption>管理學院教室（共 <?= count($rooms) ?> 間）</caption>
                <thead>
                    <tr>
                        <th scope="col">教室</th>
                        <th scope="col">樓層</th>
                        <th scope="col">說明</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rooms as $room): ?>
                        <tr>
                            <th scope="row">
                                <span class="room-code"><?= esc($room['code']) ?></span>
                                <span><?= esc($room['name']) ?></span>
                            </th>
                            <td><?= esc($room['floor']) ?></td>
                            <td><?= esc($room['description'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>

        <p class="source"><a href="https://cm.ncnu.edu.tw/p/403-1066-1366-1.php?Lang=zh-tw">管院官網教室空間資料</a></p>
    </main>
</body>
</html>
