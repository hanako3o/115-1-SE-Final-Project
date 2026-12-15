<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?>全景素材授權<?= $this->endSection() ?>
<?= $this->section('content') ?>
    <div class="page-heading">
        <a class="back-link" href="<?= esc(site_url('spaces'), 'attr') ?>">返回教室清單</a>
        <h1>全景素材授權</h1>
    </div>
    <p>網站使用縮小尺寸的全景示意圖。</p>
    <dl class="room-details">
        <?php foreach ($examples as $code => $example): ?>
            <?php $cc0 = $example['cc0'] ?? false ?>
            <div id="room-<?= esc((string) $code, 'attr') ?>">
                <dt><?= esc((string) $code) ?></dt>
                <dd>
                    <a href="<?= esc($example['source'], 'attr') ?>"><?= esc($example['title']) ?></a>
                    · <?= esc($example['author']) ?>
                    · <a href="<?= $cc0 ? 'https://creativecommons.org/publicdomain/zero/1.0/' : 'https://creativecommons.org/licenses/by/4.0/' ?>">
                        <?= $cc0 ? 'CC0 1.0' : 'CC BY 4.0' ?>
                    </a>
                </dd>
            </div>
        <?php endforeach ?>
    </dl>
<?= $this->endSection() ?>
