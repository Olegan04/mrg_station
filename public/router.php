<?php

/**
 * Роутер для встроенного PHP-сервера (php -S ... public/router.php).
 * Без него сервер отдаёт 404 на несуществующие пути с расширением
 * (/station/X/data.json, analytics.json), не доходя до фронт-контроллера:
 * фолбэк на index.php работает только для путей без расширения.
 * Статику из /assets отдаём как есть (return false), остальное — в index.php.
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// только плоские имена внутри /assets: без '..' и вложенных путей
if (preg_match('#^/assets/[A-Za-z0-9._-]+$#', $path) && is_file(__DIR__ . $path)) {
    return false;
}
require __DIR__ . '/index.php';