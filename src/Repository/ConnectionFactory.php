<?php

namespace App\Repository;

use PDO;

class ConnectionFactory
{
    public static function create(string $dbPath): PDO
    {
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA journal_mode = WAL');
        // два процесса (app и sync) работают с базой одновременно —
        // ждём блокировку до 5 с вместо мгновенной ошибки "database is locked"
        $pdo->exec('PRAGMA busy_timeout = 5000');
        return $pdo;
    }

    /** Есть ли уже таблицы (создаёт их только bin/sync.php). */
    public static function tablesExist(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT 1 FROM stations LIMIT 1');
            return true;
        } catch (\PDOException $e) {
            return false;
        }
    }

    public static function migrate(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS stations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            serial CHAR(16) UNIQUE NOT NULL,
            region_code TEXT NOT NULL DEFAULT "",
            title TEXT NOT NULL DEFAULT "",
            params_json TEXT NOT NULL DEFAULT "{}",
            first_data_at INTEGER, last_data_at INTEGER,
            last_synced_at INTEGER
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS data_files (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            station_id INTEGER NOT NULL REFERENCES stations(id),
            remote_path TEXT UNIQUE NOT NULL,
            local_path TEXT NOT NULL DEFAULT "",
            format TEXT NOT NULL,
            remote_mtime TEXT, size_bytes INTEGER,
            ts_from INTEGER, ts_to INTEGER,
            record_count INTEGER DEFAULT 0,
            time_offset INTEGER DEFAULT 0,
            is_corrupt INTEGER DEFAULT 0, corrupt_reason TEXT DEFAULT "",
            UNIQUE(remote_path)
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_files_station_time ON data_files(station_id, ts_from)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_files_station_to ON data_files(station_id, ts_to)');
        // история телеметрии для отчёта о качестве данных
        $pdo->exec('CREATE TABLE IF NOT EXISTS telemetry_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            station_id INTEGER NOT NULL,
            synced_at INTEGER NOT NULL,
            voltage REAL, temperature REAL, gsm TEXT
        )');
        // last_seen_at: время последней загрузки файлов станцией на сервер
        // (из remote_mtime листинга nginx) — индикатор живости, не зависящий
        // от сбитых часов самой станции
        $cols = $pdo->query("PRAGMA table_info(stations)")->fetchAll();
        $names = array_column($cols, 'name');
        if (!in_array('last_seen_at', $names, true)) {
            $pdo->exec('ALTER TABLE stations ADD COLUMN last_seen_at INTEGER');
        }
        $cols = $pdo->query("PRAGMA table_info(data_files)")->fetchAll();
        $names = array_column($cols, 'name');
        if (!in_array('cadence', $names, true)) {
            $pdo->exec('ALTER TABLE data_files ADD COLUMN cadence INTEGER NOT NULL DEFAULT 0');
        }
        // v2: формат имени (YYMMDD/DDMMYY) и шаг из данных;
        // v3: опора выбора формата — remote_mtime (устойчиво к сброшенным RTC).
        // Ранее разобранные файлы нужно перечитать с новой нормализацией.
        $ver = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
        if ($ver < 3) {
            $pdo->exec('UPDATE data_files SET ts_from = NULL, ts_to = NULL, record_count = 0, cadence = 0
                        WHERE is_corrupt = 0');
            $pdo->exec('PRAGMA user_version = 3');
        }
    }
}
