<?php

namespace App\Repository;

use PDO;

class DataFileRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findByRemotePath(string $path): ?array
    {
        $st = $this->db->prepare('SELECT * FROM data_files WHERE remote_path = ?');
        $st->execute([$path]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public function insert(array $f): int
    {
        $this->db->prepare(
            'INSERT INTO data_files
             (station_id, remote_path, local_path, format, remote_mtime, size_bytes,
              ts_from, ts_to, record_count, time_offset, is_corrupt, corrupt_reason, cadence)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $f['station_id'], $f['remote_path'], $f['local_path'], $f['format'],
            $f['remote_mtime'], $f['size_bytes'], $f['ts_from'], $f['ts_to'],
            $f['record_count'], $f['time_offset'], (int)$f['is_corrupt'], $f['corrupt_reason'],
            (int)($f['cadence'] ?? 0),
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function markParsed(array $f): void
    {
        $this->db->prepare(
            'UPDATE data_files SET ts_from=?, ts_to=?, record_count=?, time_offset=?,
                                   is_corrupt=?, corrupt_reason=?, cadence=? WHERE id=?'
        )->execute([
            $f['ts_from'], $f['ts_to'], $f['record_count'], $f['time_offset'],
            (int)$f['is_corrupt'], $f['corrupt_reason'], (int)($f['cadence'] ?? 0), $f['id'],
        ]);
    }
}
