<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?><?= esc($room['name']) ?><?= $this->endSection() ?>
<?= $this->section('head') ?>
    <?php if ($panoramaUrl !== null): ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/pannellum@2.5.7/build/pannellum.css">
        <script defer src="https://cdn.jsdelivr.net/npm/pannellum@2.5.7/build/pannellum.js"></script>
        <script defer src="<?= esc(base_url('js/room-panorama.js'), 'attr') ?>"></script>
    <?php endif ?>
    <?php if ($cover !== null || $photos !== []): ?>
        <script defer src="<?= esc(base_url('js/room-lightbox.js'), 'attr') ?>"></script>
    <?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
        <div class="page-heading">
            <a class="back-link" href="<?= esc(site_url('spaces'), 'attr') ?>">返回教室清單</a>
            <h1><?= esc($room['name']) ?></h1>
        </div>

        <?php if ($panoramaUrl !== null): ?>
            <section class="room-panorama" aria-labelledby="room-panorama">
                <h2 id="room-panorama"><?= $panoramaExample ? '360° 示意圖' : '360° 全景' ?></h2>
                <div id="panorama-viewer" role="region" aria-labelledby="room-panorama"
                    data-image="<?= esc($panoramaUrl, 'attr') ?>"></div>
                <p id="panorama-status" role="status" hidden></p>
            </section>
        <?php endif ?>

        <dl class="room-details">
            <div>
                <dt>教室編號</dt>
                <dd><?= esc($room['code']) ?></dd>
            </div>
            <?php if (isset($room['floor'])): ?>
                <div>
                    <dt>樓層</dt>
                    <dd><?= esc($room['floor']) ?></dd>
                </div>
            <?php endif ?>
            <?php if ($capacity !== null): ?>
                <div>
                    <dt>官網標示容量</dt>
                    <dd><?= (int) $capacity ?> 人</dd>
                </div>
            <?php endif ?>
            <?php if (trim($room['description'] ?? '') !== ''): ?>
                <div>
                    <dt>空間說明</dt>
                    <dd><?= esc($room['description']) ?></dd>
                </div>
            <?php endif ?>
        </dl>

        <?php if (isset($room['id'])): ?>
            <p class="detail-actions">
                <a class="action-button" href="<?= esc(url_to('spaces.reserve', $room['id']), 'attr') ?>">預約這間教室</a>
                <a class="action-button is-secondary" href="<?= esc(base_url('?' . http_build_query(['room_id' => (int) $room['id']])), 'attr') ?>">查看借用情況</a>
            </p>
        <?php endif ?>

        <?php if ($cover !== null): ?>
            <a class="detail-cover-link" href="<?= esc($cover['url'], 'attr') ?>" data-room-photo>
                <img class="detail-cover" src="<?= esc($cover['url'], 'attr') ?>" width="<?= (int) $cover['width'] ?>"
                    height="<?= (int) $cover['height'] ?>" alt="<?= esc($room['name'] . '封面', 'attr') ?>">
            </a>
        <?php endif ?>

        <?php if ($photos !== []): ?>
            <section aria-labelledby="room-photos">
                <h2 id="room-photos">教室照片</h2>
                <ul class="room-gallery">
                    <?php foreach ($photos as $index => $photo): ?>
                        <?php $url = $photo['url']; ?>
                        <li><a href="<?= esc($url, 'attr') ?>" data-room-photo>
                            <img src="<?= esc($url, 'attr') ?>"
                                width="<?= (int) $photo['width'] ?>" height="<?= (int) $photo['height'] ?>"
                                alt="<?= esc($room['name'] . '照片 ' . ($index + 1), 'attr') ?>" loading="lazy">
                        </a></li>
                    <?php endforeach ?>
                </ul>
                <?php if (array_filter($photos, static fn ($photo) => isset($photo['file']))): ?>
                    <p class="source">官網照片來源：暨大管理學院</p>
                <?php endif ?>
            </section>
        <?php endif ?>

        <?php if ($cover !== null || $photos !== []): ?>
            <dialog class="room-lightbox" aria-labelledby="room-lightbox-title" data-room-lightbox>
                <header class="room-lightbox-bar">
                    <h2 id="room-lightbox-title">教室照片</h2>
                    <button type="button" data-photo-close aria-label="關閉照片" autofocus>×</button>
                </header>
                <div class="room-lightbox-stage">
                    <button type="button" data-photo-step="-1" aria-label="上一張">‹</button>
                    <img data-lightbox-image alt="">
                    <button type="button" data-photo-step="1" aria-label="下一張">›</button>
                </div>
                <p class="room-lightbox-caption" data-photo-caption aria-live="polite"></p>
            </dialog>
        <?php endif ?>

        <?php if ($panoramaUrl !== null && $panoramaExample): ?>
            <p class="source"><a href="<?= esc(url_to('spaces.panorama-credits') . '#room-' . $room['code'], 'attr') ?>">全景素材授權</a></p>
        <?php endif ?>
<?= $this->endSection() ?>
