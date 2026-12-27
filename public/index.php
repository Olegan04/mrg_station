<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use App\Controller\ApiController;
use App\Controller\ExportController;
use App\Controller\StationController;
use App\Repository\ConnectionFactory;
use App\Repository\StationRepository;

$config = require __DIR__ . '/../config/config.php';
$stationsCfg = require __DIR__ . '/../config/stations.php';

$pdo = ConnectionFactory::create($config['db_path']);
// миграции выполняет только bin/sync.php: на веб-запросах CREATE TABLE
// брал бы блокировку записи и конфликтовал с синхронизатором
if (!ConnectionFactory::tablesExist($pdo)) {
    http_response_code(503);
    echo 'База ещё не создана. Дождитесь первой синхронизации или запустите: docker compose exec sync php bin/sync.php';
    return;
}

$stations = new StationRepository($pdo);

// --- простой роутинг ---
$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// cli-server для путей с расширением (analytics.json) ставит SCRIPT_NAME
// равным всему запросу, и dirname() «съедал» префикс маршрута → 404.
// Встроенный сервер всегда отдаёт приложение от корня docroot (public).
$base = PHP_SAPI === 'cli-server' ? '' : rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$route = substr($path, strlen($base)) ?: '/';

try {
    if ($route === '/' || $route === '') {
        (new StationController($stations, $stationsCfg))->home();
    } elseif (preg_match('#^/region/([a-z0-9\-]+)$#i', $route, $m)) {
        (new StationController($stations, $stationsCfg))->region(strtolower($m[1]));
    } elseif (preg_match('#^/region/([a-z0-9\-]+)/compare\.json$#i', $route, $m)) {
        (new ApiController($stations, __DIR__ . '/../var/cache/analytics', $stationsCfg))->regionCompare(strtolower($m[1]));
    } elseif (preg_match('#^/region/([a-z0-9\-]+)/compare\.csv$#i', $route, $m)) {
        (new ApiController($stations, __DIR__ . '/../var/cache/analytics', $stationsCfg))->regionCompareCsv(strtolower($m[1]));
    } elseif (preg_match('#^/station/([0-9A-Fa-f]{16})$#i', $route, $m)) {
        (new StationController($stations, $stationsCfg))->station(strtoupper($m[1]));
    } elseif (preg_match('#^/station/([0-9A-Fa-f]{16})/analytics\.json$#i', $route, $m)) {
        (new ApiController($stations, __DIR__ . '/../var/cache/analytics', $stationsCfg))->analytics(strtoupper($m[1]));
    } elseif (preg_match('#^/station/([0-9A-Fa-f]{16})/analytics\.csv$#i', $route, $m)) {
        (new ApiController($stations, __DIR__ . '/../var/cache/analytics', $stationsCfg))->analyticsCsv(strtoupper($m[1]));
    } elseif (preg_match('#^/station/([0-9A-Fa-f]{16})/export$#i', $route, $m)) {
        (new ExportController($stations))->export(strtoupper($m[1]));
    } else {
        http_response_code(404);
        echo '404';
    }
} catch (\Throwable $e) {
    http_response_code(500);
    error_log($e->getMessage());
    echo 'Внутренняя ошибка: ' . htmlspecialchars($e->getMessage());
}
