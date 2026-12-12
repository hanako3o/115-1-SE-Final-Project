<?php

namespace App\Controllers;

class Home extends BaseController
{
    public function account(): string
    {
        return view('account');
    }
}
