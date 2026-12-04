<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?><?= esc($room['name']) ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
        <div class="page-heading">
            <a class="back-link" href="<?= esc(url_to('spaces'), 'attr') ?>">返回教室清單</a>
            <h1><?= esc($room['name']) ?></h1>
        </div>

        <dl class="room-details">
            <div>
                <dt>教室編號</dt>
                <dd><?= esc($room['code']) ?></dd>
            </div>
            <div>
                <dt>樓層</dt>
                <dd><a href="<?= esc(url_to('spaces.map') . '?' . http_build_query(['floor' => $room['floor']]), 'attr') ?>">
                    <?= esc($room['floor']) ?>
                </a></dd>
            </div>
            <div>
                <dt>空間說明</dt>
                <dd><?= esc(trim($room['description'] ?? '') !== '' ? $room['description'] : '目前沒有空間說明。') ?></dd>
            </div>
        </dl>
<?= $this->endSection() ?>
