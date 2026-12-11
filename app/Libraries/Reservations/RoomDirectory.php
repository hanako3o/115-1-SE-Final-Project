<?php

namespace App\Libraries\Reservations;

use CodeIgniter\Database\BaseConnection;

/**
 * 介接模組一（空間查詢）的 rooms 表。預約模組讀教室資料只經過這裡。
 *
 * 只依賴 rooms.id 與 rooms.name；有 code 欄位時一起顯示。
 * rooms 表尚未建立時回傳空清單，頁面會提示「尚無教室資料」。
 */
class RoomDirectory
{
    private BaseConnection $db;

    /** @var array<int, string>|null */
    private ?array $options = null;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * @return array<int, string> 教室 ID => 顯示名稱
     */
    public function options(): array
    {
        if ($this->options !== null) {
            return $this->options;
        }
        if (! $this->db->tableExists('rooms')) {
            return $this->options = [];
        }

        $hasCode = $this->db->fieldExists('code', 'rooms');
        $rows = $this->db->table('rooms')
            ->select($hasCode ? 'id, name, code' : 'id, name')
            ->orderBy($hasCode ? 'code' : 'name')
            ->orderBy('id')
            ->get()->getResultArray();

        $this->options = [];
        foreach ($rows as $room) {
            $code = $hasCode ? trim((string) $room['code']) : '';
            $this->options[(int) $room['id']] = $code !== '' ? $code . ' ' . $room['name'] : (string) $room['name'];
        }

        return $this->options;
    }

    /**
     * 教室卡片用的資料。code、floor、type、capacity 欄位存在才讀，沒有就是 null。
     *
     * @return array<int, array{id: int, label: string, code: ?string, name: string, floor: ?string, type: ?string, capacity: ?int}>
     */
    public function details(): array
    {
        if ($this->options() === []) {
            return [];
        }

        $optional = array_values(array_filter(['code', 'floor', 'type', 'capacity'], fn ($f) => $this->db->fieldExists($f, 'rooms')));
        $rows     = $this->db->table('rooms')->select(implode(', ', array_merge(['id', 'name'], $optional)))->get()->getResultArray();
        $byId     = array_column($rows, null, 'id');

        $details = [];
        foreach ($this->options() as $id => $label) {
            $row          = $byId[$id] ?? [];
            $details[$id] = [
                'id'       => $id,
                'label'    => $label,
                'code'     => isset($row['code']) && trim((string) $row['code']) !== '' ? (string) $row['code'] : null,
                'name'     => (string) ($row['name'] ?? $label),
                'floor'    => isset($row['floor']) && $row['floor'] !== '' ? (string) $row['floor'] : null,
                'type'     => isset($row['type']) && $row['type'] !== '' ? (string) $row['type'] : null,
                'capacity' => isset($row['capacity']) && $row['capacity'] !== '' ? (int) $row['capacity'] : null,
            ];
        }

        return $details;
    }

    public function exists(int $id): bool
    {
        return array_key_exists($id, $this->options());
    }

    public function label(int $id): string
    {
        return $this->options()[$id] ?? '教室 #' . $id;
    }
}
