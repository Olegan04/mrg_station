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
        return $pdo;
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
    }
}
