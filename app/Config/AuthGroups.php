<?php

namespace Config;

use CodeIgniter\Shield\Config\AuthGroups as ShieldAuthGroups;

class AuthGroups extends ShieldAuthGroups
{
    public string $defaultGroup = 'member';

    public array $groups = [
        'member'  => ['title' => '一般會員', 'description' => '經審核的一般使用者'],
        'teacher' => ['title' => '教師', 'description' => '經管理員指派的教師'],
        'admin'   => ['title' => '管理員', 'description' => '審核帳號及指派角色'],
    ];

    public array $permissions = [];
    public array $matrix = [];
}
