<?php

namespace App\Controllers;

use App\Libraries\RoomPhotos;
use App\Models\RoomModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use Throwable;

class ManageSpaces extends BaseController
{
    public function index(): string
    {
        $rooms = model(RoomModel::class)->orderBy('code')->findAll();
        $media = new RoomPhotos();
        foreach ($rooms as &$room) {
            $room['cover'] = $media->forRoom($room)['cover'];
        }
        unset($room);

        return view('spaces/manage', [
            'rooms' => $rooms,
        ]);
    }

    public function create(): string
    {
        return view('spaces/form', ['room' => []]);
    }

    public function store(): ResponseInterface
    {
        return $this->saveRoom();
    }

    public function edit(string $id): string
    {
        $room = $this->findRoom($id);

        return view('spaces/form', ['room' => $room, 'media' => (new RoomPhotos())->forRoom($room)]);
    }

    public function update(string $id): ResponseInterface
    {
        return $this->saveRoom((int) $this->findRoom($id)['id']);
    }

    public function photos(string $id): ResponseInterface
    {
        $room = $this->findRoom($id);
        $operation = $this->request->getPost('operation');
        $key = $this->request->getPost('photo_key');
        $redirect = redirect()->to(url_to('admin.spaces.edit', $id) . '#room-photos');
        try {
            (new RoomPhotos())->change(
                $room,
                is_string($operation) ? $operation : '',
                is_string($key) ? $key : '',
                $this->request->getFile('photo'),
            );
        } catch (InvalidArgumentException $exception) {
            return $redirect->with('photoError', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Room photo update failed: {message}', ['message' => $exception->getMessage()]);

            return $redirect->with('photoError', '無法儲存照片，請重新整理後再試。');
        }

        return $redirect->with('photoMessage', '已更新教室照片。');
    }

    public function delete(string $id): ResponseInterface
    {
        $room = $this->findRoom($id);
        $db = db_connect();
        foreach (['reservations', 'schedules'] as $table) {
            if ($db->tableExists($table) && $db->table($table)->where('room_id', $room['id'])->countAllResults() > 0) {
                return redirect()->route('admin.spaces.edit', [$room['id']])
                    ->with('error', '這間教室仍有相關紀錄，無法刪除。');
            }
        }

        $rooms = model(RoomModel::class);
        try {
            $deleted = $rooms->delete($room['id']);
        } catch (DatabaseException $exception) {
            if ((int) $exception->getCode() !== 1451 && ! str_contains($exception->getMessage(), 'FOREIGN KEY constraint failed')) {
                throw $exception;
            }

            return redirect()->route('admin.spaces.edit', [$room['id']])
                ->with('error', '這間教室仍有相關紀錄，無法刪除。');
        }

        if (! $deleted) {
            return redirect()->route('admin.spaces.edit', [$room['id']])
                ->with('error', '教室刪除失敗，請稍後再試。');
        }

        return redirect()->route('admin.spaces')->with('message', '已刪除教室。');
    }

    private function findRoom(string $id): array
    {
        $room = model(RoomModel::class)->find($id);
        if ($room === null) {
            throw PageNotFoundException::forPageNotFound('找不到這間教室。');
        }

        return $room;
    }

    private function saveRoom(?int $id = null): ResponseInterface
    {
        $room = [];
        foreach (['code', 'name', 'floor', 'description'] as $field) {
            $value = $this->request->getPost($field);
            $room[$field] = is_string($value) ? trim($value) : '';
        }

        $uniqueCode = $id === null ? 'is_unique[rooms.code]' : "is_unique[rooms.code,id,$id]";
        $rules = [
            'code' => [
                'rules' => "required|max_length[20]|$uniqueCode",
                'errors' => [
                    'required' => '請輸入教室編號。',
                    'max_length' => '教室編號最多 20 個字元。',
                    'is_unique' => '教室編號已存在。',
                ],
            ],
            'name' => [
                'rules' => 'required|max_length[100]',
                'errors' => ['required' => '請輸入教室名稱。', 'max_length' => '教室名稱最多 100 個字元。'],
            ],
            'floor' => [
                'rules' => 'required|max_length[12]',
                'errors' => ['required' => '請輸入樓層。', 'max_length' => '樓層最多 12 個字元。'],
            ],
            'description' => [
                'rules' => 'permit_empty|max_length[5000]',
                'errors' => ['max_length' => '空間說明最多 5,000 個字元。'],
            ],
        ];
        $errors = [];
        if (! $this->validateData($room, $rules)) {
            $errors = $this->validator->getErrors();
        } else {
            $rooms = model(RoomModel::class);
            try {
                $saved = $id === null ? $rooms->insert($room, false) : $rooms->update($id, $room);
            } catch (DatabaseException $exception) {
                $duplicateCode = (int) $exception->getCode() === 1062
                    || (str_contains($exception->getMessage(), 'UNIQUE constraint failed:')
                        && str_ends_with($exception->getMessage(), 'rooms.code'));
                if (! $duplicateCode) {
                    throw $exception;
                }

                $saved = false;
                $errors['code'] = '教室編號已存在。';
            }

            if ($saved) {
                return redirect()->route('admin.spaces')
                    ->with('message', $id === null ? '已新增教室。' : '已更新教室。');
            }
            if ($errors === []) {
                $errors['form'] = '儲存失敗，請稍後再試。';
            }
        }

        return $this->response->setStatusCode(422)->setBody(view('spaces/form', [
            'room' => $room + ['id' => $id],
            'errors' => $errors,
            'media' => $id === null ? null : (new RoomPhotos())->forRoom($this->findRoom((string) $id)),
        ]));
    }
}
