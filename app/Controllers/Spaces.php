<?php

namespace App\Controllers;

use App\Models\RoomModel;

class Spaces extends BaseController
{
    public function index(): string
    {
        return view('spaces/index', [
            'rooms' => model(RoomModel::class)->orderBy('code')->findAll(),
        ]);
    }
}
