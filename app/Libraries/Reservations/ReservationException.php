<?php

namespace App\Libraries\Reservations;

use RuntimeException;

/** 預約無法完成。messages 是可以直接顯示給使用者的原因。 */
class ReservationException extends RuntimeException
{
    /** @param list<string> $messages */
    public function __construct(public readonly array $messages)
    {
        parent::__construct(implode(' ', $messages));
    }
}
