<?php

/**
 * Ремонт границ файлов со сбитыми часами станции (одноразово после обновления
 * парсеров): перечитывает файлы с будущее-временными границами или неправдо-
 *подобно длинным интервалом, обновляет границы/счётчик записей/битость и
 * пересчитывает границы станций. Запуск: php bin/fix-future.php
 */

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use App\Repository\ConnectionFactory;
use App\Repository\DataFileRepository;
use App\Repository\StationRepository;
use App\Service\Parser\ParserFactory;

$config = require __DIR__ . '/../config/config.php';

$pdo = ConnectionFactory::create($config['db_path']);
$files = new DataFileRepository($pdo);
$stations = new StationRepository($pdo);

$now = time();
// файл покрывает часы-сутки; интервал длиннее 40 дней или ts_to < ts_from —
// скачок часов внутри файла; будущее-временные границы — сбитые часы станции
$rows = $pdo->query(
    'SELECT * FROM data_files WHERE ts_from > ' . $now . ' OR ts_to > ' . $now .
    ' OR ts_to < ts_from OR (ts_to - ts_from) > ' . (40 * 86400)
)->fetchAll();
echo 'Файлов с подозрительными границами: ', count($rows), "\n";

$fixed = 0;
$corrupt = 0;
$touched = [];
foreach ($rows as $f) {
    if (!is_file($f['local_path'])) {
        echo '  нет локальной копии: ', $f['remote_path'], "\n";
        continue;
    }
    $r = ParserFactory::for($f['format'])['parser']->parse(
        $f['local_path'],
        $f['remote_mtime'] !== null ? (string)$f['remote_mtime'] : null
    );
    $n = count($r['records']);
    $f['is_corrupt'] = $r['corrupt'];
    $f['corrupt_reason'] = $r['reason'];
    $f['record_count'] = $n;
    $f['cadence'] = (int)($r['cadence'] ?? 0);
    if ($n > 0) {
        $f['ts_from'] = $r['records'][0]['ts'];
        $f['ts_to'] = $r['records'][$n - 1]['ts'];
    } else {
        $f['ts_from'] = null;
        $f['ts_to'] = null;
    }
    $files->markParsed($f);
    $touched[(int)$f['station_id']] = true;
    if ($r['corrupt']) {
        $corrupt++;
    } else {
        $fixed++;
    }
    echo '  ', basename($f['remote_path']), ': записей ', $n,
        $n > 0 ? ', ' . gmdate('Y-m-d', (int)$f['ts_from']) . '..' . gmdate('Y-m-d', (int)$f['ts_to']) : ' (битый)',
        "\n";
}
foreach (array_keys($touched) as $sid) {
    $stations->touchDataRange($sid);
}
echo 'Перечитано: ', $fixed, ', помечено битыми: ', $corrupt,
    ', станций обновлено: ', count($touched), "\n";
