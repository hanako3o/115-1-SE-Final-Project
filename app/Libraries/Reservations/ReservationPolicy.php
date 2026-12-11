<?php

namespace App\Libraries\Reservations;

use CodeIgniter\Shield\Entities\User;

/**
 * 預約模組的權限表：誰可以做什麼，全部寫在這裡。
 *
 * 角色沿用共用的 Shield 群組（Config\AuthGroups）：member、teacher、admin。
 * 帳號審核由共用登入處理：users.status 不是 approved 的帳號，session filter 會直接登出。
 *
 * | 動作                         | member | teacher | admin |
 * |------------------------------|--------|---------|-------|
 * | 預約、看自己的紀錄、取消待審 |   ✓    |    ✓    |   ✓   |
 * | 週視圖看到別人的用途         |        |         |   ✓   |
 * | 審核（核准、退件）           |        |         |   ✓ （不能審自己的申請）|
 * | 註記領用、歸還               |        |         |   ✓   |
 * | 物品與庫存管理               |        |         |   ✓   |
 *
 * 路由層用 group filter 先擋（app/Config/Routes/reservations.php），
 * 控制器與 ReservationService 再檢查一次，避免路由設定出錯時直接開放。
 */
final class ReservationPolicy
{
    /** 可以預約的角色 */
    public const BOOKING_GROUPS = ['member', 'teacher', 'admin'];

    /** 可以管理借用（審核、領用歸還、物品）的角色 */
    public const STAFF_GROUPS = ['admin'];

    public static function canBook(?User $user): bool
    {
        return $user !== null && $user->inGroup(...self::BOOKING_GROUPS);
    }

    public static function canManage(?User $user): bool
    {
        return $user !== null && $user->inGroup(...self::STAFF_GROUPS);
    }

    /** 週視圖、明細：本人或管理者才看得到用途 */
    public static function canSeeDetails(?User $user, array $reservation): bool
    {
        return $user !== null && ((int) $reservation['user_id'] === (int) $user->id || self::canManage($user));
    }

    /** 職責分離：申請人不能審核自己的申請 */
    public static function canReview(?User $user, array $reservation): bool
    {
        return self::canManage($user) && (int) $reservation['user_id'] !== (int) $user->id;
    }

    /** 路由 filter 參數，例如 group:member,teacher,admin */
    public static function filter(array $groups): string
    {
        return 'group:' . implode(',', $groups);
    }
}
