<?php

/**
 * Диагностика станции: границы, годы файлов, точки, читаемость зеркала.
 * Запуск на машине деплоя:
 *   docker compose exec sync php bin/diag.php <SERIAL> [from to]
 * Пример: docker compose exec sync php bin/diag.php 343142314F1CFF33 2022-01-01 2022-12-31
 */

require __DIR__ . '/../src/autoload.php';

use App\Repository\ConnectionFactory;

$config = require __DIR__ . '/../config/config.php';
$pdo = ConnectionFactory::create($config['db_path']);
$serial = strtoupper($argv[1] ?? '');
$st = $pdo->prepare('SELECT * FROM stations WHERE serial = ?');
$st->execute([$serial]);
$s = $st->fetch();
if (!$s) {
    echo "станция не найдена\n";
    exit(1);
}
printf("station id=%d bounds %s .. %s\n", (int)$s['id'],
    $s['first_data_at'] ? gmdate('Y-m-d H:i', (int)$s['first_data_at']) : 'NULL',
    $s['last_data_at'] ? gmdate('Y-m-d H:i', (int)$s['last_data_at']) : 'NULL');

$rows = $pdo->prepare('SELECT ts_from, ts_to, record_count, local_path, is_corrupt
                       FROM data_files WHERE station_id = ? ORDER BY ts_from');
$rows->execute([(int)$s['id']]);
$years = [];
$missing = 0;
$unparsed = 0;
$corrupt = 0;
$total = 0;
foreach ($rows as $f) {
    $total++;
    if ((int)$f['is_corrupt']) {
        $corrupt++;
        continue;
    }
    if ($f['ts_from'] === null) {
        $unparsed++;
        continue;
    }
    $ok = is_file($f['local_path']);
    if (!$ok) {
        $missing++;
    }
    $y = gmdate('Y', (int)$f['ts_from']);
    if (!isset($years[$y])) {
        $years[$y] = ['files' => 0, 'points' => 0, 'missing' => 0];
    }
    $years[$y]['files']++;
    $years[$y]['points'] += (int)$f['record_count'];
    if (!$ok) {
        $years[$y]['missing']++;
    }
}
echo "files total=$total corrupt=$corrupt unparsed=$unparsed missing_local=$missing\n";
foreach ($years as $y => $a) {
    echo "$y files={$a['files']} points={$a['points']} missing={$a['missing']}\n";
}
if (isset($argv[2], $argv[3])) {
    $from = strtotime($argv[2] . ' 00:00:00 UTC');
    $to = strtotime($argv[3] . ' 23:59:59 UTC');
    $q = $pdo->prepare('SELECT COUNT(*) FROM data_files
                        WHERE station_id = ? AND is_corrupt = 0 AND ts_to >= ? AND ts_from <= ?');
    $q->execute([(int)$s['id'], $from, $to]);
    echo 'period files: ', $q->fetchColumn(), "\n";
}
