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
    <p>先選日期和時段，再從那個時段可以借的教室裡挑一間，最後填用途和要借的器材。開放 <?= sprintf('%02d:00–%02d:00', TimeSlot::OPEN_HOUR, TimeSlot::CLOSE_HOUR) ?>，送出後由管理員審核。</p>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php if ($rooms === []): ?>
    <div class="rsv-empty"><p>目前還沒有教室資料，等管理員建立教室後就能預約。</p></div>
<?php else: ?>
<form method="post" action="<?= esc(site_url('reservations'), 'attr') ?>" class="rsv-booking" id="bookingForm"
      data-availability-url="<?= esc(site_url('reservations/availability'), 'attr') ?>"
      data-calendar-url="<?= esc(site_url('reservations/calendar'), 'attr') ?>"
      data-today="<?= esc($now->toDateString(), 'attr') ?>"
      data-now-hour="<?= (int) $now->getHour() ?>"
      data-open="<?= TimeSlot::OPEN_HOUR ?>" data-close="<?= TimeSlot::CLOSE_HOUR ?>">
    <?= csrf_field() ?>
    <div class="rsv-card rsv-steps">
        <section class="rsv-step" aria-labelledby="step1">
            <h2 class="rsv-step-title" id="step1"><span class="rsv-step-no" aria-hidden="true">1</span>選日期和時段</h2>
            <div class="rsv-field rsv-date">
                <label class="rsv-label" for="date">日期</label>
                <input class="rsv-input" type="date" id="date" name="date" required
                       min="<?= esc($now->toDateString(), 'attr') ?>"
                       max="<?= esc($now->addDays(TimeSlot::MAX_DAYS_AHEAD)->toDateString(), 'attr') ?>"
                       value="<?= esc(old('date', $prefill['date'], false), 'attr') ?>">
            </div>
            <p class="rsv-hint" id="slotHint">點一格選一小時；再點後面的格子可以延長。</p>
            <div class="slot-strip" id="slotStrip" role="group" aria-label="時段" aria-describedby="slotHint">
                <?php for ($h = TimeSlot::OPEN_HOUR; $h < TimeSlot::CLOSE_HOUR; $h++): ?>
                    <button type="button" class="slot" data-hour="<?= $h ?>" aria-pressed="false">
                        <span class="h"><?= sprintf('%02d', $h) ?></span><span class="s">可選</span>
                    </button>
                <?php endfor ?>
            </div>
            <div class="slot-legend" aria-hidden="true">
                <span><i class="free"></i>可選</span><span><i class="picked"></i>你選的</span><span><i class="past"></i>已過</span>
            </div>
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
            <div class="slot-message" id="slotMessage" role="status"></div>
        </section>

        <section class="rsv-step" aria-labelledby="step2" id="roomStep">
            <h2 class="rsv-step-title" id="step2"><span class="rsv-step-no" aria-hidden="true">2</span>選教室</h2>
            <p class="rsv-lock" id="roomLock" hidden>先選好日期和時段，才會顯示哪些教室可以借。</p>
            <fieldset class="rsv-fieldset" id="roomFields">
                <legend class="rsv-sr">教室</legend>
                <div class="rsv-room-tools" id="roomTools" hidden>
                    <span class="rsv-hint" id="roomCount" role="status"></span>
                    <label class="rsv-check"><input type="checkbox" id="onlyFree" checked> 只顯示可借的教室</label>
                </div>
                <div class="rsv-rooms">
                    <?php foreach ($rooms as $id => $room): ?>
                        <?= view('reservations/_room_card', ['room' => $room, 'checked' => $id === $roomId]) ?>
                    <?php endforeach ?>
                </div>
                <div class="slot-message" id="roomMessage" role="status"></div>
                <a class="rsv-link" href="<?= esc(site_url('reservations/calendar'), 'attr') ?>" id="viewWeek">看這間教室整週的狀況 →</a>
            </fieldset>
        </section>

        <section class="rsv-step" aria-labelledby="step3" id="detailStep">
            <h2 class="rsv-step-title" id="step3"><span class="rsv-step-no" aria-hidden="true">3</span>用途和借用器材</h2>
            <p class="rsv-lock" id="detailLock" hidden>選好教室後填寫用途、選要借的器材。</p>
            <fieldset class="rsv-fieldset" id="detailFields">
                <legend class="rsv-sr">用途和器材</legend>
                <div class="rsv-field">
                    <label class="rsv-label" for="purpose">用途</label>
                    <input class="rsv-input" id="purpose" name="purpose" maxlength="200" required aria-describedby="purposeHint"
                           placeholder="例如：專題小組討論" value="<?= esc(old('purpose', '', false), 'attr') ?>">
                    <span class="rsv-hint" id="purposeHint">管理員審核時會看到，最多 200 字。</span>
                </div>

                <h3 class="rsv-subhead">要借的器材</h3>
                <?php if ($items === []): ?>
                    <p class="rsv-hint">目前沒有可借用的器材。</p>
                <?php else: ?>
                <p class="rsv-hint">不需要就維持 0。數字是你選的時段還剩幾個，送出時會再檢查一次。</p>
                <ul class="rsv-item-list">
                    <?php foreach ($items as $item): $max = min(20, (int) $item['quantity']); $fieldId = 'item-' . (int) $item['id']; ?>
                        <li data-item="<?= (int) $item['id'] ?>" data-stock="<?= (int) $item['quantity'] ?>">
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
            </fieldset>
        </section>
    </div>

    <aside class="rsv-card rsv-summary" aria-labelledby="summaryTitle">
        <h2 class="rsv-section-title" id="summaryTitle">你的預約</h2>
        <dl>
            <dt>日期</dt><dd id="sumDate" class="is-empty">還沒選</dd>
            <dt>時段</dt><dd id="sumTime" class="is-empty">還沒選</dd>
            <dt>教室</dt><dd id="sumRoom" class="is-empty">還沒選</dd>
            <dt>器材</dt><dd id="sumItems" class="is-empty">不借器材</dd>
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
