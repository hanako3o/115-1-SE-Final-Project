<?php

namespace App\Controllers\Reservations;

use App\Controllers\BaseController;
use App\Libraries\Reservations\AuditLog;
use App\Libraries\Reservations\ReservationAvailability;
use App\Libraries\Reservations\ReservationPolicy;
use App\Libraries\Reservations\TimeSlot;
use App\Models\ItemModel;
use App\Models\ReservationModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/** 管理員：可借用物品與庫存。路由已限定 group:admin。 */
class Items extends BaseController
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
        return view('reservations/items', ['items' => (new ItemModel())->orderBy('name')->findAll()]);
    }

    public function create(): RedirectResponse
    {
        return $this->save(null);
    }

    public function update(int $id): RedirectResponse
    {
        if ((new ItemModel())->find($id) === null) {
            throw PageNotFoundException::forPageNotFound('找不到這項物品。');
        }

        return $this->save($id);
    }

    private function save(?int $id): RedirectResponse
    {
        $data  = $this->request->getPost(['name', 'quantity']);
        $rules = [
            'name'     => ['label' => '物品名稱', 'rules' => 'required|max_length[50]|is_unique[items.name,id,' . ($id ?? 0) . ']'],
            'quantity' => ['label' => '庫存數量', 'rules' => 'required|is_natural|less_than_equal_to[999]'],
        ];
        if (! $this->validateData($data, $rules)) {
            return redirect()->to('reservations/items')->withInput()->with('errors', array_values($this->validator->getErrors()));
        }

        $row    = ['name' => trim($data['name']), 'quantity' => (int) $data['quantity']];
        $model  = new ItemModel();
        $before = $id === null ? null : $model->find($id);
        if ($id === null) {
            $id = (int) $model->insert($row);
        } else {
            $model->update($id, $row);
        }
        $this->audit($id, $before, $row);

        return redirect()->to('reservations/items')->with('message', $before === null ? '已新增物品。' : '已更新物品。');
    }

    /** 寫操作紀錄。庫存調得比之後某個時段已借出的數量還少時，標成「注意」並寫出是哪個時段。 */
    private function audit(int $id, ?array $before, array $after): void
    {
        $changes = [];
        if ($before !== null && $before['name'] !== $after['name']) {
            $changes[] = sprintf('名稱「%s」→「%s」', $before['name'], $after['name']);
        }
        if ($before !== null && (int) $before['quantity'] !== $after['quantity']) {
            $changes[] = sprintf('庫存 %d → %d', (int) $before['quantity'], $after['quantity']);
        }
        if ($before !== null && $changes === []) {
            return;   // 按了儲存但沒有改東西
        }

        $entry = [
            'level'      => 'info',
            'category'   => 'item',
            'event'      => $before === null ? 'item_created' : 'item_updated',
            'actor_id'   => (int) auth()->id(),
            'item_id'    => $id,
            'message'    => $before === null
                ? sprintf('新增器材「%s」，庫存 %d', $after['name'], $after['quantity'])
                : sprintf('修改器材「%s」：%s', $after['name'], implode('，', $changes)),
            'ip_address' => $this->request->getIPAddress(),
        ];
        if ($before !== null && $after['quantity'] < (int) $before['quantity'] && ($peak = $this->busiestUpcomingSlot($id)) !== null && $peak['booked'] > $after['quantity']) {
            $entry['level']   = 'warning';
            $entry['reasons'] = ['stock_below_booked'];
            $entry['message'] .= sprintf('。但 %s %s–%s 已借出 %d 個', $peak['date'], TimeSlot::short($peak['start_time']), TimeSlot::short($peak['end_time']), $peak['booked']);
        }
        (new AuditLog())->record($entry);
    }

    /** 今天以後、借了這項器材的預約裡，同時段借出最多的那一段。 */
    private function busiestUpcomingSlot(int $itemId): ?array
    {
        $rows = db_connect()->table('reservations r')
            ->select('r.date, r.start_time, r.end_time')
            ->join('reservation_items ri', 'ri.reservation_id = r.id')
            ->where('ri.item_id', $itemId)
            ->where('r.date >=', TimeSlot::now()->toDateString())
            ->whereIn('r.status', ReservationModel::ACTIVE_STATUSES)
            ->get()->getResultArray();

        $availability = new ReservationAvailability();
        $peak         = null;
        foreach ($rows as $row) {
            $booked = $availability->bookedItemQuantities($row['date'], $row['start_time'], $row['end_time'])[$itemId] ?? 0;
            if ($peak === null || $booked > $peak['booked']) {
                $peak = $row + ['booked' => $booked];
            }
        }

        return $peak;
    }
}
