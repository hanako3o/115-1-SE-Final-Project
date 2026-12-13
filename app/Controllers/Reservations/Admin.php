<?php

namespace App\Controllers\Reservations;

use App\Controllers\BaseController;
use App\Libraries\Reservations\AuditLog;
use App\Libraries\Reservations\ReservationAlerts;
use App\Libraries\Reservations\ReservationException;
use App\Libraries\Reservations\ReservationPolicy;
use App\Libraries\Reservations\ReservationService;
use App\Libraries\Reservations\RoomDirectory;
use App\Libraries\Reservations\TimeSlot;
use App\Libraries\Reservations\UserDirectory;
use App\Models\ReservationItemModel;
use App\Models\ReservationLogModel;
use App\Models\ReservationModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/** 管理員：借用管理（審核、領用、歸還）。路由已限定 ReservationPolicy::STAFF_GROUPS。 */
class Admin extends BaseController
{
    /** 縱深防禦：路由已經用 group filter 擋過，這裡再檢查一次，避免路由設定出錯時直接開放。 */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);
        if (! ReservationPolicy::canManage(auth()->user())) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    public function index(): string
    {
        $status = is_string($v = $this->request->getGet('status')) ? $v : 'pending';   // 網址被改成陣列時用預設值
        if ($status !== 'all' && ! array_key_exists($status, ReservationModel::STATUS_LABELS)) {
            $status = 'pending';
        }
        $roomId = TimeSlot::positiveInt($this->request->getGet('room_id'));
        $date   = is_string($v = $this->request->getGet('date')) ? $v : '';
        if ($date !== '' && ! TimeSlot::isValidDate($date)) {
            $date = '';   // 格式不對就當作沒篩選
        }

        $model = new ReservationModel();
        if ($status !== 'all') {
            $model->where('status', $status);
        }
        if ($roomId > 0) {
            $model->where('room_id', $roomId);
        }
        if (TimeSlot::isValidDate($date)) {
            $model->where('date', $date);
        } else {
            $date = '';
        }
        $rows = $model->orderBy('date', $status === 'pending' ? 'ASC' : 'DESC')->orderBy('start_time')->findAll(200);

        $counts = array_fill_keys(array_keys(ReservationModel::STATUS_LABELS), 0);
        foreach ((new ReservationModel())->select('status, COUNT(*) AS n')->groupBy('status')->findAll() as $row) {
            $counts[$row['status']] = (int) $row['n'];
        }

        return view('reservations/admin/index', [
            'counts'       => $counts,
            'reservations' => $rows,
            'items'        => (new ReservationItemModel())->namesByReservation(array_map('intval', array_column($rows, 'id'))),
            'users'        => (new UserDirectory())->names(array_column($rows, 'user_id')),
            'rooms'        => new RoomDirectory(),
            'filters'      => ['status' => $status, 'room_id' => $roomId, 'date' => $date],
        ]);
    }

    public function show(int $id): string
    {
        $reservation = (new ReservationModel())->find($id);
        if ($reservation === null) {
            throw PageNotFoundException::forPageNotFound('找不到這筆預約。');
        }
        $logs = (new ReservationLogModel())->where('reservation_id', $id)->orderBy('id')->findAll();

        return view('reservations/admin/show', [
            'reservation' => $reservation,
            'items'       => (new ReservationItemModel())->namesByReservation([$id])[$id] ?? [],
            'logs'        => $logs,
            'users'       => (new UserDirectory())->names(array_merge([$reservation['user_id']], array_column($logs, 'actor_id'))),
            'rooms'       => new RoomDirectory(),
        ]);
    }

    /** 每頁幾筆操作紀錄 */
    private const LOGS_PER_PAGE = 50;

    /** 操作紀錄：上方「目前待處理」，下方可篩選的事件列表。 */
    public function logs(): string
    {
        $get     = fn (string $key) => is_string($v = $this->request->getGet($key)) ? trim($v) : '';
        $filters = [
            'level'    => array_key_exists($get('level'), AuditLog::LEVELS) ? $get('level') : '',
            'category' => array_key_exists($get('category'), AuditLog::CATEGORIES) ? $get('category') : '',
            'actor'    => mb_substr($get('actor'), 0, 50),
            'from'     => TimeSlot::isValidDate($get('from')) ? $get('from') : '',
            'to'       => TimeSlot::isValidDate($get('to')) ? $get('to') : '',
        ];
        $page = max(1, TimeSlot::positiveInt($this->request->getGet('page')));

        $db      = db_connect();
        $builder = $db->table(AuditLog::TABLE);
        if ($filters['level'] !== '') {
            $builder->where('level', $filters['level']);
        }
        if ($filters['category'] !== '') {
            $builder->where('category', $filters['category']);
        }
        if ($filters['from'] !== '') {
            $builder->where('created_at >=', $filters['from'] . ' 00:00:00');
        }
        if ($filters['to'] !== '') {
            $builder->where('created_at <=', $filters['to'] . ' 23:59:59');
        }
        if ($filters['actor'] !== '') {
            // 依帳號名稱找操作人（完全相同），找不到就是空結果
            $ids = array_map(static fn ($u) => (int) $u->id, auth()->getProvider()->where('username', $filters['actor'])->findAll());
            $builder->whereIn('actor_id', $ids === [] ? [0] : $ids);
        }

        $total = (clone $builder)->countAllResults(false);
        $pages = max(1, (int) ceil($total / self::LOGS_PER_PAGE));
        $page  = min($page, $pages);
        $rows  = $builder->orderBy('id', 'DESC')->limit(self::LOGS_PER_PAGE, ($page - 1) * self::LOGS_PER_PAGE)->get()->getResultArray();

        // 最近 7 天各等級筆數（不受篩選影響）
        $since  = TimeSlot::now()->subDays(7)->toDateTimeString();
        $recent = array_fill_keys(array_keys(AuditLog::LEVELS), 0);
        foreach ($db->table(AuditLog::TABLE)->select('level, COUNT(*) AS n')->where('created_at >=', $since)->groupBy('level')->get()->getResultArray() as $row) {
            $recent[$row['level']] = (int) $row['n'];
        }

        $alerts = (new ReservationAlerts())->current();
        $userIds = array_column($rows, 'actor_id');
        foreach ($alerts as $group) {
            $userIds = array_merge($userIds, array_column($group['rows'], 'user_id'));
        }

        return view('reservations/admin/logs', [
            'rows'    => $rows,
            'alerts'  => $alerts,
            'recent'  => $recent,
            'filters' => $filters,
            'page'    => $page,
            'pages'   => $pages,
            'total'   => $total,
            'users'   => (new UserDirectory())->names($userIds),
            'rooms'   => new RoomDirectory(),
        ]);
    }

    public function approve(int $id): RedirectResponse
    {
        return $this->act(fn (ReservationService $s, int $admin, ?string $ip) => $s->approve($admin, $id, $this->comment(), $ip), '已核准。');
    }

    public function reject(int $id): RedirectResponse
    {
        return $this->act(fn (ReservationService $s, int $admin, ?string $ip) => $s->reject($admin, $id, $this->comment(), $ip), '已退件。');
    }

    public function checkOut(int $id): RedirectResponse
    {
        return $this->act(fn (ReservationService $s, int $admin, ?string $ip) => $s->checkOut($admin, $id, $ip), '已註記領用。');
    }

    public function markReturned(int $id): RedirectResponse
    {
        return $this->act(fn (ReservationService $s, int $admin, ?string $ip) => $s->markReturned($admin, $id, $ip), '已註記歸還。');
    }

    private function comment(): ?string
    {
        $comment = $this->request->getPost('comment');

        return is_string($comment) ? $comment : null;
    }

    private function act(callable $action, string $message): RedirectResponse
    {
        try {
            $action(new ReservationService(), (int) auth()->id(), $this->request->getIPAddress());
        } catch (ReservationException $e) {
            return redirect()->back()->with('errors', $e->messages);
        }

        return redirect()->back()->with('message', $message);
    }
}
