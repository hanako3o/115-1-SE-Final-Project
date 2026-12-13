<?php
use App\Libraries\Reservations\TimeSlot;

$roomId    = (int) old('room_id', $prefill['room_id'], false);
$startHour = old('start_hour', $prefill['start_hour'], false);
$endHour   = old('end_hour', $startHour === null ? null : (int) $startHour + 1, false);
$oldItems  = (array) old('items', [], false);
$now       = TimeSlot::now();
?>
<?= $this->extend('reservations/layout') ?>
<?= $this->section('title') ?>預約空間<?= $this->endSection() ?>
<?= $this->section('heading') ?>
    <h1>預約空間</h1>
    <p>選教室和日期，時段條會標出已有人預約或正在上課的時間。開放 <?= sprintf('%02d:00–%02d:00', TimeSlot::OPEN_HOUR, TimeSlot::CLOSE_HOUR) ?>，送出後由管理員審核。</p>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php if ($rooms === []): ?>
    <div class="rsv-empty"><p>目前還沒有教室資料，等管理員建立教室後就能預約。</p></div>
<?php else: ?>
<form method="post" action="<?= esc(site_url('reservations'), 'attr') ?>" class="rsv-booking" id="bookingForm"
      data-events-url="<?= esc(site_url('reservations/events'), 'attr') ?>"
      data-calendar-url="<?= esc(site_url('reservations/calendar'), 'attr') ?>"
      data-today="<?= esc($now->toDateString(), 'attr') ?>"
      data-now-hour="<?= (int) $now->getHour() ?>"
      data-open="<?= TimeSlot::OPEN_HOUR ?>" data-close="<?= TimeSlot::CLOSE_HOUR ?>">
    <?= csrf_field() ?>
    <div class="rsv-card rsv-steps">
        <section class="rsv-step" aria-labelledby="step1">
            <h2 class="rsv-step-title" id="step1"><span class="rsv-step-no" aria-hidden="true">1</span>選空間和日期</h2>
            <fieldset class="rsv-fieldset">
                <legend class="rsv-label">空間</legend>
                <div class="rsv-rooms">
                    <?php foreach ($rooms as $id => $room): ?>
                        <?= view('reservations/_room_card', ['room' => $room, 'checked' => $id === $roomId]) ?>
                    <?php endforeach ?>
                </div>
                <a class="rsv-link" href="<?= esc(site_url('reservations/calendar'), 'attr') ?>" id="viewWeek">看這間教室整週的狀況 →</a>
            </fieldset>
            <div class="rsv-field rsv-date">
                <label class="rsv-label" for="date">日期</label>
                <input class="rsv-input" type="date" id="date" name="date" required
                       min="<?= esc($now->toDateString(), 'attr') ?>"
                       max="<?= esc($now->addDays(TimeSlot::MAX_DAYS_AHEAD)->toDateString(), 'attr') ?>"
                       value="<?= esc(old('date', $prefill['date'], false), 'attr') ?>">
            </div>
        </section>

        <section class="rsv-step" aria-labelledby="step2">
            <h2 class="rsv-step-title" id="step2"><span class="rsv-step-no" aria-hidden="true">2</span>選時段</h2>
            <p class="rsv-hint" id="slotHint">點一格選一小時；再點後面的格子可以延長。</p>
            <div class="slot-strip" id="slotStrip" role="group" aria-describedby="slotHint">
                <?php for ($h = TimeSlot::OPEN_HOUR; $h < TimeSlot::CLOSE_HOUR; $h++): ?>
                    <button type="button" class="slot" data-hour="<?= $h ?>" aria-pressed="false">
                        <span class="h"><?= sprintf('%02d', $h) ?></span><span class="s">可預約</span>
                    </button>
                <?php endfor ?>
            </div>
            <div class="slot-legend" aria-hidden="true">
                <span><i class="free"></i>可預約</span><span><i class="picked"></i>你選的</span><span><i class="busy"></i>已有人預約</span><span><i class="course"></i>上課中</span>
            </div>
            <div class="slot-message" id="slotMessage" role="status"></div>
            <div class="rsv-row">
                <div class="rsv-field">
                    <label class="rsv-label" for="start_hour">開始時間</label>
                    <select class="rsv-input" id="start_hour" name="start_hour" required>
                        <option value="" <?= $startHour === null || $startHour === '' ? 'selected' : '' ?>>請選擇</option>
                        <?php for ($h = TimeSlot::OPEN_HOUR; $h < TimeSlot::CLOSE_HOUR; $h++): ?>
                            <option value="<?= $h ?>" <?= (string) $h === (string) $startHour ? 'selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option>
                        <?php endfor ?>
                    </select>
                </div>
                <div class="rsv-field">
                    <label class="rsv-label" for="end_hour">結束時間</label>
                    <select class="rsv-input" id="end_hour" name="end_hour" required>
                        <option value="" <?= $endHour === null || $endHour === '' ? 'selected' : '' ?>>請選擇</option>
                        <?php for ($h = TimeSlot::OPEN_HOUR + 1; $h <= TimeSlot::CLOSE_HOUR; $h++): ?>
                            <option value="<?= $h ?>" <?= (string) $h === (string) $endHour ? 'selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option>
                        <?php endfor ?>
                    </select>
                </div>
            </div>
        </section>

        <section class="rsv-step" aria-labelledby="step3">
            <h2 class="rsv-step-title" id="step3"><span class="rsv-step-no" aria-hidden="true">3</span>用途和借用物品</h2>
            <div class="rsv-field">
                <label class="rsv-label" for="purpose">用途</label>
                <input class="rsv-input" id="purpose" name="purpose" maxlength="200" required aria-describedby="purposeHint"
                       placeholder="例如：專題小組討論" value="<?= esc(old('purpose', '', false), 'attr') ?>">
                <span class="rsv-hint" id="purposeHint">管理員審核時會看到，最多 200 字。</span>
            </div>

            <h3 class="rsv-subhead">要借的物品</h3>
            <?php if ($items === []): ?>
                <p class="rsv-hint">目前沒有可借用的物品。</p>
            <?php else: ?>
            <p class="rsv-hint">不需要就維持 0。庫存是總數，同一時段被借走的會在送出時檢查。</p>
            <ul class="rsv-item-list">
                <?php foreach ($items as $item): $max = min(20, (int) $item['quantity']); $fieldId = 'item-' . (int) $item['id']; ?>
                    <li>
                        <label for="<?= $fieldId ?>"><span class="name"><?= esc($item['name']) ?></span><span class="stock">庫存 <?= (int) $item['quantity'] ?></span></label>
                        <span class="stepper">
                            <button type="button" data-step="-1" aria-label="<?= esc($item['name'], 'attr') ?> 減一">−</button>
                            <input type="number" inputmode="numeric" min="0" max="<?= $max ?>" id="<?= $fieldId ?>"
                                   name="items[<?= (int) $item['id'] ?>]" data-name="<?= esc($item['name'], 'attr') ?>"
                                   value="<?= esc((string) ($oldItems[$item['id']] ?? 0), 'attr') ?>">
                            <button type="button" data-step="1" aria-label="<?= esc($item['name'], 'attr') ?> 加一">+</button>
                        </span>
                    </li>
                <?php endforeach ?>
            </ul>
            <?php endif ?>
        </section>
    </div>

    <aside class="rsv-card rsv-summary" aria-labelledby="summaryTitle">
        <h2 class="rsv-section-title" id="summaryTitle">你的預約</h2>
        <dl>
            <dt>空間</dt><dd id="sumRoom" class="is-empty">還沒選</dd>
            <dt>日期</dt><dd id="sumDate" class="is-empty">還沒選</dd>
            <dt>時段</dt><dd id="sumTime" class="is-empty">還沒選</dd>
            <dt>物品</dt><dd id="sumItems" class="is-empty">不借物品</dd>
        </dl>
        <button class="rsv-btn is-block">送出預約</button>
        <p class="rsv-hint">送出後狀態是「待審核」，審核前可以在「我的借用紀錄」取消。</p>
    </aside>
</form>
<?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= esc(base_url('assets/reservations/booking.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>
