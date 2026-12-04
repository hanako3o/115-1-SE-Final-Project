<?php

namespace App\Entities;

use CodeIgniter\Shield\Entities\User;

class Account extends User
{
    public function isBanned(): bool
    {
        return $this->status !== 'approved';
    }

    public function getBanMessage(): ?string
    {
        return match ($this->status) {
            'rejected' => '帳號申請已退件，請聯絡管理員。',
            'banned' => parent::getBanMessage(),
            default => '帳號待審核，請於管理員核准後登入。',
        };
    }
}
