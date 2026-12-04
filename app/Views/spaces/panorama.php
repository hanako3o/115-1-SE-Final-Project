<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?><?= esc($room['name']) ?> 360° 全景<?= $this->endSection() ?>
<?= $this->section('head') ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/pannellum@2.5.7/build/pannellum.css">
    <script defer src="https://cdn.jsdelivr.net/npm/pannellum@2.5.7/build/pannellum.js"></script>
    <script defer src="<?= esc(base_url('js/room-panorama.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
    <div class="page-heading">
        <a class="back-link" href="<?= esc(url_to('spaces.show', $room['id']), 'attr') ?>">返回教室詳細頁</a>
        <h1><?= esc($room['name']) ?> 360° 全景</h1>
    </div>
    <p id="panorama-instructions">拖曳或使用方向鍵轉動視角，使用畫面上的按鈕縮放。</p>
    <div id="panorama-viewer" class="panorama-viewer" role="region" aria-label="教室全景"
        aria-describedby="panorama-instructions" data-image="<?= esc($panoramaUrl, 'attr') ?>"></div>
    <p id="panorama-status" role="status"></p>
    <p><a href="<?= esc($panoramaUrl, 'attr') ?>">開啟原始全景照片</a></p>
<?= $this->endSection() ?>
