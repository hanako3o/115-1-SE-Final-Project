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
<?= $this->section('hero') ?>
<div>
    <p class="crumb">預約借用 ／ 預約空間</p>
    <h1>預約空間</h1>
    <p class="lead-text">選教室和日期，時段條會即時標出已經有人用、正在上課的時間。送出後由管理員審核。</p>
</div>
<div class="stats">
    <div class="stat"><b><?= count($rooms) ?></b><span>間可借教室</span></div>
    <div class="stat"><b><?= count($items) ?></b><span>種可借物品</span></div>
    <div class="stat"><b><?= TimeSlot::OPEN_HOUR ?>–<?= TimeSlot::CLOSE_HOUR ?></b><span>每天開放（點）</span></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php if ($rooms === []): ?>
    <div class="rsv-panel rsv-empty"><p>目前還沒有教室資料，等管理員建立教室後就能預約。</p></div>
<?php else: ?>
<form method="post" action="<?= site_url('reservations') ?>" class="rsv-form-grid" id="bookingForm"
      data-events-url="<?= esc(site_url('reservations/events'), 'attr') ?>"
      data-calendar-url="<?= esc(site_url('reservations/calendar'), 'attr') ?>"
      data-today="<?= esc($now->toDateString(), 'attr') ?>"
      data-now-hour="<?= (int) $now->getHour() ?>"
      data-open="<?= TimeSlot::OPEN_HOUR ?>" data-close="<?= TimeSlot::CLOSE_HOUR ?>">
    <?= csrf_field() ?>
    <div class="rsv-panel">
        <section class="rsv-step" aria-labelledby="step1">
            <div class="rsv-step-head"><span class="rsv-step-no" aria-hidden="true">1</span><h2 class="rsv-section-title" id="step1">選空間和日期</h2></div>
            <fieldset>
                <legend class="form-label fs-6">空間</legend>
                <div class="room-grid">
                    <?php foreach ($rooms as $id => $room): ?>
                        <?= view('reservations/_room_card', ['room' => $room, 'checked' => $id === $roomId]) ?>
                    <?php endforeach ?>
                </div>
                <a class="form-text d-inline-block mt-2" href="<?= site_url('reservations/calendar') ?>" id="viewWeek">看這間教室整週的狀況 →</a>
            </fieldset>
            <div class="row g-3 mt-1">
                <div class="col-md-5">
                    <label class="form-label" for="date">日期</label>
                    <input class="form-control" type="date" id="date" name="date" required
                           min="<?= esc($now->toDateString(), 'attr') ?>"
                           max="<?= esc($now->addDays(TimeSlot::MAX_DAYS_AHEAD)->toDateString(), 'attr') ?>"
                           value="<?= esc(old('date', $prefill['date'], false), 'attr') ?>">
                </div>
            </div>
        </section>

        <section class="rsv-step" aria-labelledby="step2">
            <div class="rsv-step-head"><span class="rsv-step-no" aria-hidden="true">2</span><h2 class="rsv-section-title" id="step2">選時段</h2></div>
            <p class="form-text mt-0 mb-2" id="slotHint">點一格選一小時；再點後面的格子可以延長。</p>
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
            <div class="row g-3 mt-1">
                <div class="col-6 col-md-3">
                    <label class="form-label" for="start_hour">開始時間</label>
                    <select class="form-select" id="start_hour" name="start_hour" required>
                        <option value="" <?= $startHour === null || $startHour === '' ? 'selected' : '' ?>>請選擇</option>
                        <?php for ($h = TimeSlot::OPEN_HOUR; $h < TimeSlot::CLOSE_HOUR; $h++): ?>
                            <option value="<?= $h ?>" <?= (string) $h === (string) $startHour ? 'selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option>
                        <?php endfor ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="end_hour">結束時間</label>
                    <select class="form-select" id="end_hour" name="end_hour" required>
                        <option value="" <?= $endHour === null || $endHour === '' ? 'selected' : '' ?>>請選擇</option>
                        <?php for ($h = TimeSlot::OPEN_HOUR + 1; $h <= TimeSlot::CLOSE_HOUR; $h++): ?>
                            <option value="<?= $h ?>" <?= (string) $h === (string) $endHour ? 'selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option>
                        <?php endfor ?>
                    </select>
                </div>
            </div>
        </section>

        <section class="rsv-step" aria-labelledby="step3">
            <div class="rsv-step-head"><span class="rsv-step-no" aria-hidden="true">3</span><h2 class="rsv-section-title" id="step3">用途和借用物品</h2></div>
            <label class="form-label" for="purpose">用途</label>
            <input class="form-control" id="purpose" name="purpose" maxlength="200" required
                   placeholder="例如：專題小組討論" value="<?= esc(old('purpose', '', false), 'attr') ?>">
            <div class="form-text mb-4">管理員審核時會看到，最多 200 字。</div>

            <h3 class="rsv-subhead">要借的物品</h3>
            <?php if ($items === []): ?>
                <p class="form-text">目前沒有可借用的物品。</p>
            <?php else: ?>
            <p class="form-text mt-0">不需要就維持 0。庫存是總數，同一時段被借走的會在送出時檢查。</p>
            <ul class="rsv-item-list">
                <?php foreach ($items as $item): $max = min(20, (int) $item['quantity']); $fieldId = 'item-' . (int) $item['id']; ?>
                    <li>
                        <label for="<?= $fieldId ?>"><span class="name"><?= esc($item['name']) ?></span><br><span class="stock">庫存 <?= (int) $item['quantity'] ?></span></label>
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

    <aside class="rsv-panel rsv-summary" aria-labelledby="summaryTitle">
        <h2 class="head" id="summaryTitle">你的預約</h2>
        <div class="body">
        <dl>
            <dt>空間</dt><dd id="sumRoom" class="is-empty">還沒選</dd>
            <dt>日期</dt><dd id="sumDate" class="is-empty">還沒選</dd>
            <dt>時段</dt><dd id="sumTime" class="is-empty">還沒選</dd>
            <dt>物品</dt><dd id="sumItems" class="is-empty">不借物品</dd>
        </dl>
        <button class="btn btn-primary">送出預約</button>
        <p class="fine">送出後狀態是「待審核」，審核前可以在「我的借用紀錄」取消。</p>
        </div>
    </aside>
</form>
<?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/reservations/booking.js') ?>"></script>
<?= $this->endSection() ?>
