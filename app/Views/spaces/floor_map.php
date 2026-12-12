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
                            style="left: <?= (float) $left ?>%; top: <?= (float) $top ?>%"
                            aria-label="<?= esc($room['name'], 'attr') ?>" title="<?= esc($room['name'], 'attr') ?>"></a>
                    <?php endif ?>
                <?php endforeach ?>
            </div>
        </div>
        <figcaption>
            <span id="floor-map-help">滾輪或雙指縮放，按住地圖拖曳。</span>
            平面圖來源：暨大管理學院。圖中配置以現場為準。
        </figcaption>
    </figure>
    </div>
    <section class="floor-room-panel" aria-labelledby="floor-room-title">
        <h2 id="floor-room-title">本層教室</h2>
        <?php if ($cards === []): ?>
            <p class="empty-state">本層目前沒有已建檔的教室。</p>
        <?php else: ?>
            <ul class="floor-room-list">
                <?php foreach ($cards as $room): ?>
                    <li><a href="<?= esc($room['url'], 'attr') ?>">
                        <span class="floor-room-code"><?= esc($room['code']) ?></span>
                        <span><?= esc($room['name']) ?></span>
                        <span aria-hidden="true">↗</span>
                    </a></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
</section>
<dialog class="floor-map-dialog" data-floor-dialog aria-labelledby="floor-map-title"></dialog>
