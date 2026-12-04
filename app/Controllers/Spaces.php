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
}
