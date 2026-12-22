<?php

namespace App\Controllers\Reservations;

use App\Controllers\BaseController;
use App\Libraries\Reservations\ReservationPolicy;
use App\Libraries\Reservations\RoomDirectory;
use App\Libraries\Reservations\ScheduleDirectory;
use App\Libraries\Reservations\TimeSlot;
use App\Models\ReservationModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * 教室週視圖：不用登入就能看每間教室哪些時段被借用、上課。
 * 訪客和一般會員只看到「已預約（狀態）」與課程名稱；借用人、用途只有本人和管理員看得到。
 */
class Calendar extends BaseController
{
    /** 週視圖一次最多查幾天，避免一次撈太多資料。 */
    private const MAX_EVENT_RANGE_DAYS = 42;

    /** 週視圖顯示的預約狀態（退件、取消的不顯示）。 */
    private const CALENDAR_STATUSES = ['pending', 'approved', 'checked_out', 'returned'];

    /** 訪客查詢週視圖資料的次數上限（每分鐘，依 IP） */
    public const GUEST_EVENTS_PER_MINUTE = 120;

    public function calendar(): string
    {
        $rooms  = (new RoomDirectory())->details();
        $roomId = TimeSlot::positiveInt($this->request->getGet('room_id'));
        if (! array_key_exists($roomId, $rooms)) {
            $roomId = (int) (array_key_first($rooms) ?? 0);
        }

        return view('reservations/calendar', ['rooms' => $rooms, 'roomId' => $roomId]);
    }

    /** FullCalendar 讀取的 JSON。別人的預約（訪客看到的全部預約）只顯示狀態，不顯示是誰、用途。 */
    public function events(): ResponseInterface
    {
        // 訪客沒有帳號可計次，改用 IP：1 分鐘 120 次（翻週、換教室都夠用），超過回 429
        if (auth()->user() === null) {
            $throttler = Services::throttler();
            if (! $throttler->check('rsv-public-events-' . md5($this->request->getIPAddress()), self::GUEST_EVENTS_PER_MINUTE, MINUTE)) {
                $wait = max(1, $throttler->getTokenTime());

                return $this->response->setStatusCode(429)->setHeader('Retry-After', (string) $wait)
                    ->setJSON(['error' => sprintf('查詢太頻繁，請 %d 秒後再試。', $wait)]);
            }
        }

        $roomId = TimeSlot::positiveInt($this->request->getGet('room_id'));
        $from   = self::calendarDate($this->request->getGet('start'));
        $to     = self::calendarDate($this->request->getGet('end'));
        if (! (new RoomDirectory())->exists($roomId) || ! TimeSlot::isValidDate($from) || ! TimeSlot::isValidDate($to)
            || $to <= $from || (strtotime($to) - strtotime($from)) > self::MAX_EVENT_RANGE_DAYS * 86400) {
            return $this->response->setStatusCode(400)->setJSON(['error' => '查詢條件不正確。']);
        }

        $viewer  = auth()->user();
        $rows    = (new ReservationModel())
            ->where('room_id', $roomId)
            ->where('date >=', $from)->where('date <', $to)
            ->whereIn('status', self::CALENDAR_STATUSES)
            ->findAll();

        $events = [];
        foreach ($rows as $row) {
            $status = ReservationModel::STATUS_LABELS[$row['status']];
            $events[] = [
                'title'      => ReservationPolicy::canSeeDetails($viewer, $row) ? $row['purpose'] . '（' . $status . '）' : '已預約（' . $status . '）',
                'start'      => $row['date'] . 'T' . $row['start_time'],
                'end'        => $row['date'] . 'T' . $row['end_time'],
                'kind'       => 'reservation',
                'classNames' => ['ev-' . $row['status']],
            ];
        }
        foreach ((new ScheduleDirectory())->forRange($roomId, $from, $to) as $course) {
            $events[] = [
                'title'      => '課程：' . $course['course_name'],
                'start'      => $course['date'] . 'T' . TimeSlot::normalize($course['start_time']),
                'end'        => $course['date'] . 'T' . TimeSlot::normalize($course['end_time']),
                'kind'       => 'course',
                'classNames' => ['ev-course'],
            ];
        }

        return $this->response->setJSON($events);
    }

    /**
     * FullCalendar 送來的是 2026-12-07 或 2026-12-07T00:00:00+08:00。
     * 整串格式都要對才取日期部分，不接受「前面像日期、後面接別的東西」。
     */
    private static function calendarDate(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^(\d{4}-\d{2}-\d{2})(T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:\d{2})?)?$/', $value, $m) !== 1) {
            return '';
        }

        return $m[1];
    }
}
