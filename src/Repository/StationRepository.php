<?php

namespace App\Repository;

use PDO;

class StationRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function upsert(string $serial, string $regionCode): int
    {
        $st = $this->db->prepare('SELECT id FROM stations WHERE serial = ?');
        $st->execute([$serial]);
        $row = $st->fetch();
        if ($row) {
            if ($regionCode !== '') {
                $this->db->prepare('UPDATE stations SET region_code = ? WHERE id = ?')
                    ->execute([$regionCode, $row['id']]);
            }
            return (int)$row['id'];
        }
        $this->db->prepare('INSERT INTO stations (serial, region_code) VALUES (?, ?)')
            ->execute([$serial, $regionCode]);
        return (int)$this->db->lastInsertId();
    }

    public function updateParams(int $id, array $sections): void
    {
        $this->db->prepare('UPDATE stations SET params_json = ? WHERE id = ?')
            ->execute([json_encode($sections, JSON_UNESCAPED_UNICODE), $id]);
    }

    public function touchDataRange(int $id): void
    {
        $this->db->exec(
            "UPDATE stations SET
                first_data_at = (SELECT MIN(ts_from) FROM data_files WHERE station_id = $id AND ts_from IS NOT NULL),
                last_data_at  = (SELECT MAX(ts_to)   FROM data_files WHERE station_id = $id AND ts_to   IS NOT NULL),
                last_synced_at = strftime('%s','now')
             WHERE id = $id"
        );
    }

    /**
     * Обновить last_seen_at по времени загрузки файла на сервер
     * (remote_mtime листинга, UTC). Индикатор живости станции.
     */
    public function touchLastSeen(int $id, string $remoteMtime): void
    {
        if (!preg_match('#^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$#', $remoteMtime, $m)) {
            return;
        }
        $ts = gmmktime((int)$m[4], (int)$m[5], 0, (int)$m[2], (int)$m[3], (int)$m[1]);
        if ($ts === false) {
            return;
        }
        $this->db->prepare(
            'UPDATE stations SET last_seen_at = MAX(COALESCE(last_seen_at, 0), ?) WHERE id = ?'
        )->execute([$ts, $id]);
    }

    /** @return array[] все станции с агрегатами по файлам */
    public function findAll(): array
    {
        return $this->db->query(
            'SELECT s.*, COUNT(f.id) AS file_count,
                    SUM(f.is_corrupt) AS corrupt_count
             FROM stations s
             LEFT JOIN data_files f ON f.station_id = s.id
             GROUP BY s.id
             ORDER BY s.region_code, s.serial'
        )->fetchAll();
    }

    public function findBySerial(string $serial): ?array
    {
        $st = $this->db->prepare('SELECT * FROM stations WHERE serial = ?');
        $st->execute([$serial]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public function filesOf(int $stationId, ?int $from = null, ?int $to = null, bool $dataOnly = true): array
    {
        $sql = 'SELECT * FROM data_files WHERE station_id = ?';
        $args = [$stationId];
        if ($dataOnly) {
            $sql .= ' AND is_corrupt = 0 AND format = "gr2"';
        }
        if ($from !== null) {
            $sql .= ' AND ts_to >= ?';
            $args[] = $from;
        }
        if ($to !== null) {
            $sql .= ' AND ts_from <= ?';
            $args[] = $to;
        }
        $sql .= ' ORDER BY ts_from';
        $st = $this->db->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }
}
