<?php

namespace App\Controllers\Reservations;

use App\Controllers\BaseController;
use App\Libraries\Reservations\ReservationPolicy;
use App\Models\ItemModel;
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

        $row   = ['name' => trim($data['name']), 'quantity' => (int) $data['quantity']];
        $model = new ItemModel();
        $id === null ? $model->insert($row) : $model->update($id, $row);

        return redirect()->to('reservations/items')->with('message', $id === null ? '已新增物品。' : '已更新物品。');
    }
}
