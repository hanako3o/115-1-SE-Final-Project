<?php
$mapRoomsData = [];
foreach ($cards as $room) {
    $mapRoomsData[$room['code']] = [
        'id' => $room['id'] ?? null,
        'code' => (string) $room['code'],
        'name' => (string) $room['name'],
        'floor' => (string) ($room['floor'] ?? $floor),
        'capacity' => $room['capacity'] ?? null,
        'description' => (string) ($room['description'] ?? ''),
        'cover' => isset($room['cover']['url']) ? (string) $room['cover']['url'] : null,
        'photos' => array_values($room['photos'] ?? []),
        'hasPanorama' => ! empty($room['hasPanorama']),
        'url' => (string) $room['url'],
        'reserveUrl' => $room['reserveUrl'] ?? null,
        'hasPin' => isset($markers[$room['code']]),
    ];
}
?>
<section class="floor-map-layout" aria-labelledby="floor-map-title">
    <div class="floor-map-dock" data-floor-map-dock>
    <figure class="floor-map-panel">
        <div class="floor-map-header">
            <h2 id="floor-map-title"><?= esc($floor) ?> 平面圖</h2>
            <div class="floor-map-tools" data-floor-zoom hidden>
                <button type="button" data-floor-expand aria-label="開啟平面圖大圖檢視" title="大圖檢視" hidden>⛶</button>
                <button type="button" data-zoom-step="-1" aria-label="縮小平面圖">−</button>
                <output data-zoom-level>100%</output>
                <button type="button" data-zoom-step="1" aria-label="放大平面圖">＋</button>
                <button type="button" data-floor-close aria-label="關閉平面圖大圖檢視" title="關閉大圖" hidden>×</button>
            </div>
        </div>
        <div class="floor-map-viewport" data-floor-viewport tabindex="0" role="region"
            aria-label="<?= esc($floor, 'attr') ?> 可縮放平面圖" aria-describedby="floor-map-help">
            <div class="floor-map-canvas" data-floor-canvas>
                <img src="<?= esc(base_url('images/floors/' . $floor . '.png'), 'attr') ?>"
                    width="7680" height="4320" draggable="false" alt="暨大管理學院 <?= esc($floor, 'attr') ?> 平面圖">
                <?php foreach ($cards as $room): ?>
                    <?php if (isset($markers[$room['code']])): ?>
                        <?php [$left, $top] = $markers[$room['code']]; ?>
                        <a class="floor-map-pin" href="<?= esc($room['url'], 'attr') ?>" draggable="false"
                            data-room-select="<?= esc($room['code'], 'attr') ?>"
                            style="left: <?= (float) $left ?>%; top: <?= (float) $top ?>%"
                            aria-label="<?= esc($room['name'], 'attr') ?>" title="<?= esc($room['code'] . ' ' . $room['name'], 'attr') ?>"></a>
                    <?php endif ?>
                <?php endforeach ?>
            </div>
        </div>
        <figcaption>
            <span id="floor-map-help">點選教室標記即可於右側檢視詳細資訊；滾輪或雙指縮放，按住地圖拖曳。</span>
            平面圖來源：暨大管理學院。圖中配置以現場為準。
        </figcaption>
    </figure>
    </div>

    <aside class="floor-room-panel floor-split-panel" aria-labelledby="floor-room-title">
        <div class="floor-room-head">
            <h2 id="floor-room-title">本層教室</h2>
            <span class="floor-room-count">共 <?= count($cards) ?> 間</span>
        </div>
        <?php if ($cards === []): ?>
            <p class="empty-state">本層目前沒有已建檔的教室。</p>
        <?php else: ?>
            <ul class="floor-room-chips" role="list">
                <?php foreach ($cards as $room): ?>
                    <li>
                        <a href="<?= esc($room['url'], 'attr') ?>" class="floor-room-chip"
                            data-room-select="<?= esc($room['code'], 'attr') ?>">
                            <span class="floor-room-code"><?= esc($room['code']) ?></span>
                            <span class="floor-room-chip-name"><?= esc($room['name']) ?></span>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>

            <section class="floor-detail-drawer" data-floor-detail aria-live="polite">
                <div class="floor-detail-empty" data-floor-detail-empty>
                    <p>請點選左側平面圖的教室快捷點，或上方任一教室，即可在此對照位置並預覽詳細資訊。</p>
                </div>
                <div class="floor-detail-body" data-floor-detail-body hidden>
                    <div class="floor-detail-top">
                        <div>
                            <span class="floor-detail-badge" data-detail-code></span>
                            <h3 class="floor-detail-title" data-detail-name></h3>
                        </div>
                        <a class="action-button floor-detail-expand-btn" href="#" data-detail-expand>放大詳細頁 ↗</a>
                    </div>
                    <div class="floor-detail-cover-wrap" data-detail-cover-wrap hidden>
                        <img class="floor-detail-cover" src="" alt="" data-detail-cover>
                    </div>
                    <dl class="floor-detail-meta">
                        <div>
                            <dt>樓層</dt>
                            <dd data-detail-floor></dd>
                        </div>
                        <div data-detail-cap-row hidden>
                            <dt>容量</dt>
                            <dd data-detail-capacity></dd>
                        </div>
                        <div data-detail-pano-row hidden>
                            <dt>全景檢視</dt>
                            <dd>支援 360° 全景（點放大詳細頁檢視）</dd>
                        </div>
                    </dl>
                    <p class="floor-detail-desc" data-detail-desc hidden></p>
                    <div class="floor-detail-thumbs" data-detail-thumbs hidden></div>
                    <div class="floor-detail-actions">
                        <a class="action-button" href="#" data-detail-reserve hidden>預約這間教室</a>
                        <a class="action-button secondary-button" href="#" data-detail-full>開啟完整詳細頁</a>
                    </div>
                </div>
            </section>
        <?php endif ?>
    </aside>
</section>
<script type="application/json" id="floor-map-rooms"><?= json_encode($mapRoomsData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<dialog class="floor-map-dialog" data-floor-dialog aria-labelledby="floor-map-title"></dialog>
