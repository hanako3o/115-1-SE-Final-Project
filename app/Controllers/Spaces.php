<?php

namespace App\Controllers;

use App\Models\RoomModel;
use CodeIgniter\Exceptions\PageNotFoundException;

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
        $room = model(RoomModel::class)->find($id);
        if ($room === null) {
            throw PageNotFoundException::forPageNotFound('找不到這間教室。');
        }

        return view('spaces/show', ['room' => $room]);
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
}
