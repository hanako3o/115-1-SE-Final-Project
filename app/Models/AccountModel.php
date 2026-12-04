<?php

namespace App\Models;

use App\Entities\Account;
use CodeIgniter\Shield\Models\UserModel;

class AccountModel extends UserModel
{
    protected $returnType = Account::class;

    public function review(Account $account, string $status, string $role): void
    {
        $this->db->transException(true)->transStart();
        $this->update($account->id, ['status' => $status, 'active' => $status === 'approved' ? 1 : 0]);
        $account->syncGroups($role);
        $this->db->transComplete();
    }
}
