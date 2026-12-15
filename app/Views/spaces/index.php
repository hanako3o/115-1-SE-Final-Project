<?php
$usageView ??= false;
$weekMode ??= false;
$pageTitle = $usageView ? '借用情況' : ($mapView ? '樓層平面圖' : '教室清單');
?>
<?= $this->extend('spaces/layout') ?>
<?= $this->section('title') ?><?= $pageTitle ?><?= $this->endSection() ?>
<?= $this->section('head') ?>
    <?php if ($usageView): ?>
        <link rel="stylesheet" href="<?= esc(base_url('assets/reservations/reservations.css'), 'attr') ?>">
        <?php if ($weekMode): ?>
            <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
        <?php endif ?>
    <?php endif ?>
    <script defer src="<?= esc(base_url('js/space-floor-picker.js'), 'attr') ?>"></script>
    <?php if ($mapView): ?>
        <script defer src="<?= esc(base_url('js/space-floor-map.js'), 'attr') ?>"></script>
    <?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
        <div class="page-heading room-list-heading">
            <h1><?= $pageTitle ?></h1>
            <?php if ($usageView): ?>
                <p><?= $weekMode ? '看一間教室整週哪些時段已被借用或上課。' : '不用登入就能看所有教室某一天每一節是不是空的。' ?>點空的時段可以預約<?= auth()->loggedIn() ? '' : '（需先登入）' ?>。</p>
            <?php endif ?>
        </div>
        <?php
        $floorQuery = $floor === null ? [] : ['floor' => $floor];
        $spacesUrl = site_url('spaces');
        $listUrl = $spacesUrl . ($floorQuery === [] ? '' : '?' . http_build_query($floorQuery));
        $mapUrl = $spacesUrl . '?' . http_build_query(['view' => 'map'] + $floorQuery);
        $usageUrl = base_url('?view=usage');
        $floorLabels = ['B1' => '地下 1 樓', '1F' => '1 樓', '2F' => '2 樓', '3F' => '3 樓', '4F' => '4 樓', '5F' => '5 樓'];
        ?>
        <div class="spaces-toolbar">
            <nav class="spaces-view-switch" aria-label="選擇空間檢視">
                <a href="<?= esc($listUrl, 'attr') ?>" <?= $mapView || $usageView ? '' : 'aria-current="page"' ?>>教室清單</a>
                <a href="<?= esc($usageUrl, 'attr') ?>" <?= $usageView ? 'aria-current="page"' : '' ?>>借用情況</a>
                <a href="<?= esc($mapUrl, 'attr') ?>" <?= $mapView ? 'aria-current="page"' : '' ?>>樓層平面圖</a>
            </nav>
            <?php if (! $usageView): ?>
            <form class="floor-picker" action="<?= esc(site_url('spaces'), 'attr') ?>" method="get">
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
            <?php endif ?>
        </div>

        <?php if (session('error')): ?>
            <p class="form-error" role="alert"><?= esc(session('error')) ?></p>
        <?php endif ?>

        <?php if ($usageView): ?>
            <nav class="spaces-view-switch usage-mode-switch" aria-label="借用情況檢視">
                <a href="<?= esc($usageUrl, 'attr') ?>" <?= $weekMode ? '' : 'aria-current="page"' ?>>全部教室（一天）</a>
                <a href="<?= esc(base_url('?' . http_build_query(['room_id' => $roomId])), 'attr') ?>" <?= $weekMode ? 'aria-current="page"' : '' ?>>單間教室（整週）</a>
            </nav>
            <?= $this->include($weekMode ? 'reservations/_usage_calendar' : 'reservations/_usage_overview') ?>
        <?php elseif ($mapView): ?>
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
