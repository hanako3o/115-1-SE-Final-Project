<?php

namespace App\Libraries;

use CodeIgniter\Shield\Entities\User;

/**
 * 登入後的首頁（/account）依身分顯示：管理員頁、教師頁、會員頁。
 * 導覽列、返回連結都用這裡的名稱，避免管理員登入後看到「會員頁」。
 */
final class AccountHome
{
    public static function label(?User $user = null): string
    {
        $user ??= auth()->user();
        if ($user === null) {
            return '會員頁';
        }
        if ($user->inGroup('admin')) {
            return '管理員頁';
        }

        return $user->inGroup('teacher') ? '教師頁' : '會員頁';
    }

    /**
     * 這個身分的功能入口，最常用的排前面。
     *
     * @return list<array{0: string, 1: string, 2: string}> [網址, 名稱, 說明]
     */
    public static function services(User $user): array
    {
        $book     = [site_url('reservations'), '預約借用', '申請借用教室、查詢自己的借用紀錄'];
        $schedule = [url_to('schedules'), '志願排課', '填寫排課志願、查看課程安排'];

        if ($user->inGroup('admin')) {
            return [
                [site_url('admin/accounts'), '帳號管理', '審核會員申請、指派帳號角色'],
                [site_url('reservations/admin'), '借用管理', '審核借用申請、註記領用與歸還'],
                [site_url('reservations/admin/logs'), '操作紀錄', '預約流程、被擋下的操作與異常'],
                [url_to('admin.spaces'), '教室管理', '查看與編輯已建檔的教室'],
                [site_url('reservations/items'), '物品管理', '可借用物品與庫存'],
                [url_to('schedules'), '志願排課', '查看與調整所有課程、衝堂清單'],
                $book,
            ];
        }
        if ($user->inGroup('teacher')) {
            return [$schedule, $book];
        }

        return [$book];
    }
}
