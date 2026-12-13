<?php

namespace App\Commands;

use App\Libraries\Reservations\AuditLog;
use App\Libraries\Reservations\TimeSlot;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * 操作紀錄的保存期限（模組二）。IP 算個人資料，超過保存天數就清掉；事件本身保留，統計和追查仍可用。
 *
 * 網站用的資料庫帳號對紀錄只有新增權限（docs/sql/db-privileges.sql），
 * 所以這支要用跑 migration 的帳號執行，例如排程每月一次：
 *   php spark reservations:audit-prune --days 180
 */
class ReservationsAuditPrune extends BaseCommand
{
    protected $group       = 'Reservations';
    protected $name        = 'reservations:audit-prune';
    protected $description = '清除超過保存天數的操作紀錄 IP（預設 180 天）；加 --delete 連紀錄一起刪。';
    protected $usage       = 'reservations:audit-prune [--days 180] [--delete]';
    protected $options     = [
        '--days'   => '保存天數，至少 30，預設 180',
        '--delete' => '整筆刪除，而不是只清 IP',
    ];

    public function run(array $params)
    {
        // 從命令列執行時選項在 CLI::getOption；用 command() 呼叫時在 $params
        $days   = (int) ($params['days'] ?? CLI::getOption('days') ?? 180);
        $delete = array_key_exists('delete', $params) || CLI::getOption('delete') !== null;
        if ($days < 30) {
            CLI::error('保存天數至少 30 天。');

            return EXIT_ERROR;
        }

        $db = db_connect();
        if (! $db->tableExists(AuditLog::TABLE)) {
            CLI::write('還沒有操作紀錄表，不用處理。');

            return EXIT_SUCCESS;
        }

        $before = TimeSlot::now()->subDays($days)->toDateTimeString();
        $table  = $db->table(AuditLog::TABLE)->where('created_at <', $before);

        if ($delete) {
            $table->delete();
            CLI::write(sprintf('已刪除 %s 以前的操作紀錄 %d 筆。', $before, $db->affectedRows()), 'green');
        } else {
            $table->where('ip_address IS NOT NULL')->update(['ip_address' => null]);
            CLI::write(sprintf('已清除 %s 以前的 IP %d 筆。', $before, $db->affectedRows()), 'green');
        }

        return EXIT_SUCCESS;
    }
}
