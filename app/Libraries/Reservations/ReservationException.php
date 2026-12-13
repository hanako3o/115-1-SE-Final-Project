<?php

namespace App\Libraries\Reservations;

use RuntimeException;

/**
 * 預約無法完成。messages 是可以直接顯示給使用者的原因；
 * reasons 是給操作紀錄分類用的原因代碼（AuditLog::REASONS）。
 */
class ReservationException extends RuntimeException
{
    /**
     * @param list<string> $messages
     * @param list<string> $reasons
     */
    public function __construct(public readonly array $messages, public readonly array $reasons = ['invalid_input'])
    {
        parent::__construct(implode(' ', $messages));
    }
}
