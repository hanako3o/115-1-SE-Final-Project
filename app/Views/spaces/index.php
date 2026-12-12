<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?><?= $mapView ? '樓層平面圖' : '教室清單' ?><?= $this->endSection() ?>
<?= $this->section('head') ?>
    <script defer src="<?= esc(base_url('js/space-floor-picker.js'), 'attr') ?>"></script>
    <?php if ($mapView): ?>
        <script defer src="<?= esc(base_url('js/space-floor-map.js'), 'attr') ?>"></script>
    <?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
        <div class="page-heading room-list-heading">
            <h1><?= $mapView ? '樓層平面圖' : '教室清單' ?></h1>
        </div>
        <?php
        $floorQuery = $floor === null ? [] : ['floor' => $floor];
        $homeUrl = base_url();
        $listUrl = $homeUrl . ($floorQuery === [] ? '' : '?' . http_build_query($floorQuery));
        $mapUrl = $homeUrl . '?' . http_build_query(['view' => 'map'] + $floorQuery);
        $floorLabels = ['B1' => '地下 1 樓', '1F' => '1 樓', '2F' => '2 樓', '3F' => '3 樓', '4F' => '4 樓', '5F' => '5 樓'];
        ?>
        <div class="spaces-toolbar">
            <nav class="spaces-view-switch" aria-label="選擇空間檢視">
                <a href="<?= esc($listUrl, 'attr') ?>" <?= $mapView ? '' : 'aria-current="page"' ?>>教室清單</a>
                <a href="<?= esc($mapUrl, 'attr') ?>" <?= $mapView ? 'aria-current="page"' : '' ?>>樓層平面圖</a>
            </nav>
            <form class="floor-picker" action="<?= esc(base_url(), 'attr') ?>" method="get">
                <?php if ($mapView): ?><input type="hidden" name="view" value="map"><?php endif ?>
                <label for="space-floor">樓層</label>
                <span class="floor-select-wrap">
                    <select id="space-floor" name="floor">
                        <?php if (! $mapView): ?>
                            <option value="" <?= $floor === null ? 'selected' : '' ?>>全部樓層</option>
                        <?php endif ?>
                        <?php foreach ($floors as $option): ?>
                            <option value="<?= esc($option, 'attr') ?>" <?= $option === $floor ? 'selected' : '' ?>>
                                <?= esc(isset($floorLabels[$option]) ? "$option · " . $floorLabels[$option] : $option) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </span>
                <button type="submit" class="action-button">查看</button>
            </form>
        </div>

        <?php if (session('error')): ?>
            <p class="form-error" role="alert"><?= esc(session('error')) ?></p>
        <?php endif ?>

        <?php if ($mapView): ?>
            <?= $this->include('spaces/floor_map') ?>
        <?php elseif ($cards === []): ?>
            <p class="empty-state">這個樓層目前沒有場地資料。</p>
        <?php else: ?>
            <ul class="room-cards" role="list">
                <?php foreach ($cards as $index => $card): ?>
                    <li>
                        <a class="room-card" href="<?= esc($card['url'], 'attr') ?>">
                            <?php if ($card['cover'] !== null): ?>
                                <img class="room-card-cover" src="<?= esc($card['cover']['url'], 'attr') ?>"
                                    width="<?= (int) $card['cover']['width'] ?>" height="<?= (int) $card['cover']['height'] ?>"
                                    alt="" <?= $index < 3 ? '' : 'loading="lazy"' ?> decoding="async">
                            <?php endif ?>
                            <span class="room-card-label">
                                <span class="room-card-info">
                                    <span class="room-card-name"><?= esc($card['name']) ?></span>
                                    <span class="room-card-meta">
                                        <?php if (! str_contains($card['name'], $card['code'])): ?>
                                            <span><?= esc($card['code']) ?></span>
                                        <?php endif ?>
                                        <?php if ($card['capacity'] !== null): ?>
                                            <span><?= (int) $card['capacity'] ?> 人</span>
                                        <?php endif ?>
                                        <?php if ($card['floor'] !== null): ?>
                                            <span><?= esc($card['floor']) ?></span>
                                        <?php endif ?>
                                    </span>
                                </span>
                                <span class="room-card-arrow" aria-hidden="true">↗</span>
                            </span>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>

<?= $this->endSection() ?>
