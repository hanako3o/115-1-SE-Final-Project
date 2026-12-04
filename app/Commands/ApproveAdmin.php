<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ApproveAdmin extends BaseCommand
{
    protected $group = 'Accounts';
    protected $name = 'accounts:approve-admin';
    protected $description = '核准指定的本機帳號並指派管理員角色。';
    protected $usage = 'accounts:approve-admin <username>';

    public function run(array $params)
    {
        $users = auth()->getProvider();
        $account = isset($params[0]) ? $users->findByCredentials(['username' => $params[0]]) : null;
        if ($account === null) {
            CLI::error('找不到帳號，請先建立帳號並確認使用者名稱。');
            return EXIT_ERROR;
        }

        $users->review($account, 'approved', 'admin');
        CLI::write('已核准管理員 ' . $account->username);
        return EXIT_SUCCESS;
    }
}
