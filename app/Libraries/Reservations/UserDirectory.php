<?php

namespace App\Libraries\Reservations;

/**
 * 介接共用帳號（Shield）。預約模組讀使用者名稱只經過這裡，不直接 join users 表。
 */
class UserDirectory
{
    /**
     * @param list<int|string> $ids
     *
     * @return array<int, string> 使用者 ID => 使用者名稱
     */
    public function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }

        $names = [];
        foreach (auth()->getProvider()->whereIn('id', $ids)->findAll() as $user) {
            $names[(int) $user->id] = (string) ($user->username ?? ('使用者 #' . $user->id));
        }

        return $names;
    }
}
