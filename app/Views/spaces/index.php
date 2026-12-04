<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?>教室清單<?= $this->endSection() ?>
<?= $this->section('content') ?>
        <div class="page-heading">
            <h1>教室清單</h1>
            <p>瀏覽管理學院的教室編號、樓層與空間資訊。</p>
            <a class="back-link" href="<?= esc(url_to('spaces.map'), 'attr') ?>">按樓層瀏覽</a>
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
                                <a class="room-link" href="<?= esc(url_to('spaces.show', $room['id']), 'attr') ?>">
                                    <span class="room-code"><?= esc($room['code']) ?></span>
                                    <span><?= esc($room['name']) ?></span>
                                </a>
                            </th>
                            <td><?= esc($room['floor']) ?></td>
                            <td><?= esc($room['description'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>

        <p class="source"><a href="https://cm.ncnu.edu.tw/p/403-1066-1366-1.php?Lang=zh-tw">管院官網教室空間資料</a></p>
<?= $this->endSection() ?>
