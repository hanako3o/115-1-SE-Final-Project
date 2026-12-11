<?php

namespace App\Controllers;

use App\Models\RoomModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class Spaces extends BaseController
{
    public function index(): string
    {
        return view('spaces/index', [
            'rooms' => model(RoomModel::class)->orderBy('code')->findAll(),
        ]);
    }

    public function show(string $id): string
    {
        $room = $this->findRoom($id);

        return view('spaces/show', [
            'room' => $room,
            'hasPanorama' => $this->panoramaPath($room['code']) !== null,
        ]);
    }

    public function panorama(string $id): string
    {
        $room = $this->findRoom($id);
        $path = $this->panoramaPath($room['code']);
        if ($path === null) {
            throw PageNotFoundException::forPageNotFound('此教室尚未提供全景照片。');
        }

        return view('spaces/panorama', ['room' => $room, 'panoramaUrl' => base_url($path)]);
    }

    public function reserve(string $id): RedirectResponse
    {
        $room = $this->findRoom($id);

        return redirect()->to(site_url('reservations/new') . '?' . http_build_query(['room_id' => $room['id']]));
    }

    public function map(): string
    {
        $roomsByFloor = [];
        foreach (model(RoomModel::class)->orderBy('code')->findAll() as $room) {
            $roomsByFloor[$room['floor']][] = $room;
        }
        uksort($roomsByFloor, 'strnatcasecmp');
        $floors = array_map('strval', array_keys($roomsByFloor));

        $requestedFloor = $this->request->getGet('floor');
        $floor = is_string($requestedFloor) && isset($roomsByFloor[$requestedFloor])
            ? $requestedFloor
            : ($floors[0] ?? null);
        $plan = config('FloorPlans')->floors[$floor] ?? null;
        if ($plan !== null && ! is_file(FCPATH . $plan['image'])) {
            $plan = null;
        }

        return view('spaces/map', [
            'floors' => $floors,
            'floor' => $floor,
            'rooms' => $roomsByFloor[$floor] ?? [],
            'plan' => $plan,
        ]);
    }

    private function findRoom(string $id): array
    {
        $room = model(RoomModel::class)->find($id);
        if ($room === null) {
            throw PageNotFoundException::forPageNotFound('找不到這間教室。');
        }

        return $room;
    }

    private function panoramaPath(string $code): ?string
    {
        if (! preg_match('/\A[A-Za-z0-9_-]+\z/', $code)) {
            return null;
        }

        $path = 'images/panoramas/' . $code . '.jpg';

        return is_file(FCPATH . $path) ? $path : null;
    }
}
