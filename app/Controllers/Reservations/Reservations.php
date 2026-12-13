<?php

namespace App\Controllers\Reservations;

use App\Controllers\BaseController;
use App\Libraries\Reservations\ReservationException;
use App\Libraries\Reservations\ReservationAvailability;
use App\Libraries\Reservations\ReservationPolicy;
use App\Libraries\Reservations\ReservationService;
use App\Libraries\Reservations\RoomDirectory;
use App\Libraries\Reservations\ScheduleDirectory;
use App\Libraries\Reservations\TimeSlot;
use App\Models\ItemModel;
use App\Models\ReservationItemModel;
use App\Models\ReservationModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/** 登入使用者：預約、我的借用紀錄、教室週視圖。 */
class Reservations extends BaseController
{
    /** 週視圖一次最多查幾天，避免一次撈太多資料。 */
    private const MAX_EVENT_RANGE_DAYS = 42;

    /** 週視圖顯示的預約狀態（退件、取消的不顯示）。 */
    private const CALENDAR_STATUSES = ['pending', 'approved', 'checked_out', 'returned'];

    /** 縱深防禦：路由已經用 group filter 擋過，這裡再檢查一次，避免路由設定出錯時直接開放。 */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);
        if (! ReservationPolicy::canBook(auth()->user())) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    public function index(): string
    {
        $rows = (new ReservationModel())
            ->where('user_id', auth()->id())
            ->orderBy('date', 'DESC')->orderBy('start_time', 'DESC')
            ->findAll();

        return view('reservations/index', [
            'reservations' => $rows,
            'items'        => (new ReservationItemModel())->namesByReservation(array_map('intval', array_column($rows, 'id'))),
            'rooms'        => new RoomDirectory(),
        ]);
    }

    public function new(): string
    {
        $roomId = TimeSlot::positiveInt($this->request->getGet('room_id'));
        $date   = $this->request->getGet('date');
        // 帶節次（start_period=b）；舊網址帶整點（start_hour=9）時換成那個時間對應的節次
        $period = $this->request->getGet('start_period');
        if (! TimeSlot::isPeriod($period)) {
            $hour   = filter_var($this->request->getGet('start_hour'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 23]]);
            $period = $hour === false ? null : TimeSlot::periodAt(sprintf('%02d:00', $hour));
        }

        return view('reservations/form', [
            'rooms'   => (new RoomDirectory())->details(),
            'items'   => (new ItemModel())->orderBy('name')->findAll(),
            'prefill' => [
                'room_id'    => $roomId,
                'date'       => TimeSlot::isValidDate($date) ? $date : '',
                'start_period' => $period,
            ],
        ]);
    }

    public function create(): RedirectResponse
    {
        try {
            (new ReservationService())->create(
                (int) auth()->id(),
                (array) $this->request->getPost(['room_id', 'date', 'start_period', 'end_period', 'purpose', 'items']),
                $this->request->getIPAddress(),
            );
        } catch (ReservationException $e) {
            return redirect()->to('reservations/new')->withInput()->with('errors', $e->messages);
        }

        return redirect()->to('reservations')->with('message', '已送出預約，請等待管理員審核。');
    }

    public function cancel(int $id): RedirectResponse
    {
        try {
            (new ReservationService())->cancel((int) auth()->id(), $id, $this->request->getIPAddress());
        } catch (ReservationException $e) {
            return redirect()->to('reservations')->with('errors', $e->messages);
        }

        return redirect()->to('reservations')->with('message', '已取消預約。');
    }

    public function calendar(): string
    {
        $rooms  = (new RoomDirectory())->details();
        $roomId = TimeSlot::positiveInt($this->request->getGet('room_id'));
        if (! array_key_exists($roomId, $rooms)) {
            $roomId = (int) (array_key_first($rooms) ?? 0);
        }

        return view('reservations/calendar', ['rooms' => $rooms, 'roomId' => $roomId]);
    }

    /**
     * 預約表單「先選時段、再選教室」：指定日期與時段，回傳每間教室能不能借、每項器材剩幾個。
     * 規則和送出時一樣（TimeSlot::checkWindow），送出時伺服器仍會再檢查一次。
     */
    public function availability(): ResponseInterface
    {
        [$window, $problems] = TimeSlot::checkWindow(
            $this->request->getGet('date'),
            $this->request->getGet('start_period'),
            $this->request->getGet('end_period'),
        );
        if ($window === null) {
            return $this->response->setStatusCode(400)->setJSON(['error' => implode(' ', $problems), 'reasons' => array_keys($problems)]);
        }

        $start = $window['start'];
        $end   = $window['end'];
        $check = new ReservationAvailability();

        return $this->response->setJSON([
            'rooms' => (object) $check->roomStates(array_keys((new RoomDirectory())->options()), $window['date'], $start, $end),
            'items' => (object) $check->itemsLeft($window['date'], $start, $end),
        ]);
    }

    /** FullCalendar 讀取的 JSON。別人的預約只顯示狀態，不顯示是誰、用途。 */
    public function events(): ResponseInterface
    {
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
