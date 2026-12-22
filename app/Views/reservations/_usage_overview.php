<?php
/**
 * 首頁「借用情況」總覽：一天 × 全部教室 × 每一節。不用登入就能看，只顯示狀態與課程名稱。
 *
 * 需要：$grid（RoomUsageGrid::forDate()）、$gridDate、$gridToday、$gridEarliest、$gridLatest。
 * 使用的頁面要在 head 載入 reservations.css。
 */
use App\Libraries\Reservations\RoomUsageGrid;
use App\Libraries\Reservations\TimeSlot;

$weekdays = ['週日', '週一', '週二', '週三', '週四', '週五', '週六'];
$dateLabel = static fn (string $d): string => date('n/j', strtotime($d)) . '（' . $weekdays[(int) date('w', strtotime($d))] . '）';
$prev = date('Y-m-d', strtotime($gridDate . ' -1 day'));
$next = date('Y-m-d', strtotime($gridDate . ' +1 day'));
$dayUrl = static fn (string $d): string => base_url('?' . http_build_query(['date' => $d]));
$newUrl = site_url('reservations/new');
?>
<div class="rsv-filter usage-day-bar">
    <nav class="usage-day-nav" aria-label="選擇日期">
        <?php if ($prev >= $gridEarliest): ?><a class="rsv-btn is-secondary" href="<?= esc($dayUrl($prev), 'attr') ?>">‹ 前一天</a><?php endif ?>
        <form class="floor-picker" method="get" action="<?= esc(base_url(), 'attr') ?>">
            <label for="usageDate">日期</label>
            <input id="usageDate" class="rsv-input" type="date" name="date" value="<?= esc($gridDate, 'attr') ?>"
                min="<?= esc($gridEarliest, 'attr') ?>" max="<?= esc($gridLatest, 'attr') ?>">
            <button type="submit" class="rsv-btn is-secondary" id="usageDateGo">查看</button>
        </form>
        <?php if ($next <= $gridLatest): ?><a class="rsv-btn is-secondary" href="<?= esc($dayUrl($next), 'attr') ?>">後一天 ›</a><?php endif ?>
        <?php if ($gridDate !== $gridToday): ?><a class="rsv-btn is-secondary" href="<?= esc(base_url('?view=usage'), 'attr') ?>">今天</a><?php endif ?>
    </nav>
    <div class="rsv-legend" aria-label="圖例">
        <?php foreach (RoomUsageGrid::STATE_LABELS as $state => $label): ?>
            <span><i class="usage-swatch is-<?= esc($state, 'attr') ?>"></i><?= esc($label) ?></span>
        <?php endforeach ?>
    </div>
</div>

<p class="usage-grid-note"><?= esc($dateLabel($gridDate)) ?> 各教室每一節的使用狀況。點「可借」的格子可以直接預約<?= auth()->loggedIn() ? '' : '（需先登入）' ?>。</p>
<?php if ($grid === []): ?>
    <div class="rsv-empty"><p>目前還沒有教室資料。</p></div>
<?php else: ?>
<div class="usage-grid-wrap" tabindex="0" role="region" aria-label="<?= esc($dateLabel($gridDate) . ' 各教室借用情況', 'attr') ?>">
    <table class="usage-grid">
        <caption class="rsv-sr"><?= esc($gridDate . ' ' . $dateLabel($gridDate)) ?> 各教室每一節的使用狀況</caption>
        <thead>
            <tr>
                <th scope="col" class="usage-room-col">教室</th>
                <?php foreach (TimeSlot::PERIODS as $code => [$from, $to]): ?>
                    <th scope="col"><span class="usage-period"><?= esc($code) ?></span><span class="usage-time"><?= esc($from) ?></span></th>
                <?php endforeach ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($grid as $row): ?>
                <tr>
                    <th scope="row" class="usage-room-col">
                        <a href="<?= esc(base_url('?' . http_build_query(['room_id' => $row['id']])), 'attr') ?>" title="看這間教室整週"><?= esc($row['label']) ?></a>
                    </th>
                    <?php foreach ($row['cells'] as $code => $cell): ?>
                        <?php
                        [$from, $to] = TimeSlot::PERIODS[$code];
                        $title = sprintf('%s 第 %s 節 %s–%s：%s', $row['label'], $code, $from, $to, $cell['text']);
                        $class = 'usage-cell is-' . $cell['state'] . ($cell['past'] ? ' is-past' : '');
                        ?>
                        <td class="<?= esc($class, 'attr') ?>" title="<?= esc($title, 'attr') ?>">
                            <?php if ($cell['state'] === 'free' && ! $cell['past']): ?>
                                <a href="<?= esc($newUrl . '?' . http_build_query(['room_id' => $row['id'], 'date' => $gridDate, 'start_period' => $code]), 'attr') ?>"
                                    aria-label="<?= esc($title . '，預約這一節', 'attr') ?>"><?= esc(RoomUsageGrid::STATE_LABELS['free']) ?></a>
                            <?php else: ?>
                                <span aria-label="<?= esc($title, 'attr') ?>"><?= esc(RoomUsageGrid::STATE_LABELS[$cell['state']]) ?></span>
                            <?php endif ?>
                        </td>
                    <?php endforeach ?>
                </tr>
            <?php endforeach ?>
        </tbody>
    </table>
</div>
<?php endif ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('usageDate');
    if (!input) return;
    input.addEventListener('change', function () { if (input.value) input.form.submit(); });
    document.getElementById('usageDateGo').hidden = true;
});
</script>
