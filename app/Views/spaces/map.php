<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?>樓層導覽<?= $this->endSection() ?>
<?= $this->section('content') ?>
    <div class="page-heading">
        <a class="back-link" href="<?= esc(url_to('spaces'), 'attr') ?>">返回教室清單</a>
        <h1>樓層導覽</h1>
    </div>

    <?php if ($floors === []): ?>
        <p class="empty-state">目前沒有教室資料。</p>
    <?php else: ?>
        <nav class="floor-links" aria-label="選擇樓層">
            <?php foreach ($floors as $option): ?>
                <a href="<?= esc(url_to('spaces.map') . '?' . http_build_query(['floor' => $option]), 'attr') ?>"
                    <?= $option === $floor ? 'aria-current="page"' : '' ?>><?= esc($option) ?></a>
            <?php endforeach ?>
        </nav>

        <h2><?= esc($floor) ?> 教室</h2>
        <?php if ($plan === null): ?>
            <p class="empty-state">此樓層的平面圖尚未提供。</p>
        <?php else: ?>
            <div class="floor-plan">
                <img src="<?= esc(base_url($plan['image']), 'attr') ?>" alt="<?= esc($floor, 'attr') ?> 樓層平面圖">
                <?php foreach ($rooms as $room): ?>
                    <?php $marker = $plan['markers'][$room['code']] ?? null; ?>
                    <?php if ($marker !== null): ?>
                        <a class="floor-marker" href="<?= esc(url_to('spaces.show', $room['id']), 'attr') ?>"
                            style="left: <?= (float) $marker['x'] ?>%; top: <?= (float) $marker['y'] ?>%"
                            aria-label="<?= esc($room['name'], 'attr') ?>"><?= esc($room['code']) ?></a>
                    <?php endif ?>
                <?php endforeach ?>
            </div>
        <?php endif ?>

        <ul class="floor-rooms">
            <?php foreach ($rooms as $room): ?>
                <li><a href="<?= esc(url_to('spaces.show', $room['id']), 'attr') ?>"><?= esc($room['name']) ?></a></li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
<?= $this->endSection() ?>
