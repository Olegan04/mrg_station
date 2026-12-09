<?php

/**
 * Синхронизация зеркала данных с mgr.imces.ru (запуск по cron).
 * Пример cron (каждые 10 минут):
 *   0,10,20,30,40,50 * * * * php /path/to/mgr-viewer/bin/sync.php
 */

declare(strict_types=1);

// страницы автоиндекса сервера очень большие — поднимаем лимит памяти
ini_set('memory_limit', '1024M');

require __DIR__ . '/../src/autoload.php';

use App\Repository\ConnectionFactory;
use App\Repository\DataFileRepository;
use App\Repository\StationRepository;
use App\Service\Remote\DirectoryScanner;
use App\Service\Remote\RemoteClient;
use App\Service\SyncService;

$config = require __DIR__ . '/../config/config.php';

$pdo = ConnectionFactory::create($config['db_path']);
ConnectionFactory::migrate($pdo);

$client = new RemoteClient($config['remote']);
$scanner = new DirectoryScanner($client, $config);
$sync = new SyncService(
    $scanner,
    new StationRepository($pdo),
    new DataFileRepository($pdo),
    $config['mirror_dir']
);

echo "Синхронизация начата ", gmdate('Y-m-d H:i:s'), " UTC\n";
$sync->run();

foreach ($sync->getLog() as $line) {
    echo $line, "\n";
}
file_put_contents($config['log_path'], implode(PHP_EOL, $sync->getLog()) . PHP_EOL, FILE_APPEND);
echo "Готово ", gmdate('Y-m-d H:i:s'), " UTC\n";
