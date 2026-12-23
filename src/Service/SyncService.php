<?php

namespace App\Service;

use App\Service\Parser\ParserFactory;
use App\Service\Parser\TxtParser;
use App\Repository\DataFileRepository;
use App\Repository\StationRepository;
use App\Service\Remote\DirectoryScanner;

/**
 * Оркестрация синхронизации: scan -> download -> parse -> БД.
 * Вызывается из bin/sync.php (cron).
 */
class SyncService
{
    private DirectoryScanner $scanner;
    private StationRepository $stations;
    private DataFileRepository $files;
    private string $mirrorDir;
    /** @var string[] */
    private array $log = [];
    /** @var array{idFiles:int, newFiles:int, corrupt:int, txtFiles:int, downloaded:int} */
    private array $stats;
    /** @var array<int,true> станции, чьи файлы тронуты в этом проходе */
    private array $touched = [];
    /** @var array<int,int> остаток неперечитанных файлов станции на начало прохода */
    private array $unparsedLeft = [];

    public function __construct(DirectoryScanner $scanner, StationRepository $stations,
                                DataFileRepository $files, string $mirrorDir)
    {
        $this->scanner = $scanner;
        $this->stations = $stations;
        $this->files = $files;
        $this->mirrorDir = rtrim($mirrorDir, '/\\');
        $this->stats = ['idFiles' => 0, 'newFiles' => 0, 'corrupt' => 0, 'txtFiles' => 0, 'downloaded' => 0];
    }

    public function run(): void
    {
        $all = $this->scanner->scan();
        $this->log = array_merge($this->log, $this->scanner->getLog());
        $this->log[] = sprintf('найдено файлов: %d', count($all));
        $this->unparsedLeft = $this->files->unparsedCounts();

        foreach ($all as $entry) {
            $path = $entry['path'];
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if ($ext === 'txt' && preg_match('#^[0-9A-Fa-f]{16}\.txt$#i', basename($path))) {
                $this->handleTxt($path, $entry);
            } elseif ($ext === 'gr1' || $ext === 'gr2') {
                $this->handleData($path, $entry, $ext);
            }
        }
        // границы станций пересчитываем один раз за проход, а не после каждого
        // файла: иначе MIN/MAX-подзапросы дают квадратичную стоимость на станцию
        foreach (array_keys($this->touched) as $sid) {
            $this->stations->touchDataRange($sid);
        }
        foreach ($this->stats as $k => $v) {
            $this->log[] = "$k: $v";
        }
    }

    private function handleTxt(string $path, array $entry): void
    {
        $local = $this->localPath($path);
        // телеметрия обновляется станциями регулярно — перекачиваем при
        // изменении размера файла (напряжение/температура/баланс не должны
        // застывать на дне первого синка)
        $stale = !is_file($local) || filesize($local) !== (int)$entry['size'];
        if ($stale && !$this->download($path, $local)) {
            return;
        }
        $parsed = (new TxtParser())->parse($local);
        if ($parsed['serial'] === '') {
            return;
        }
        $stationId = $this->stations->upsert($parsed['serial'], $this->regionOf($path));
        $this->stations->updateParams($stationId, $parsed['sections']);
        $this->logTelemetry($stationId, $parsed['sections']);
        $this->stats['txtFiles']++;
    }

    /**
     * История телеметрии для отчёта о качестве: добавляем запись, когда
     * значения изменились или последняя запись старше суток (не спамим
     * одинаковыми строками каждые 10 минут).
     */
    private function logTelemetry(int $stationId, array $sections): void
    {
        $p = $sections['MGR Parameters'] ?? [];
        if (!$p) {
            return;
        }
        $voltage = null;
        foreach (['Main voltage (V)', 'Main Voltage (mV)'] as $k) {
            if (isset($p[$k]) && is_numeric($v = trim($p[$k]))) {
                $voltage = $k === 'Main Voltage (mV)' ? (float)$v / 1000 : (float)$v;
                break;
            }
        }
        $temp = null;
        if (isset($p['Device temperature (C)']) && is_numeric($v = trim($p['Device temperature (C)']))) {
            $temp = (float)$v;
        }
        $gsm = null;
        foreach (['GSM sygnal quality', 'GSM signal quality', 'Sygnal Quality'] as $k) {
            if (isset($p[$k])) {
                $gsm = trim(explode(',', (string)$p[$k])[0]);
                break;
            }
        }
        $last = $this->stations->lastTelemetry($stationId);
        $now = time();
        if ($last !== null) {
            $same = abs(($last['voltage'] ?? -1) - ($voltage ?? -1)) < 1e-9
                && abs(($last['temperature'] ?? -1) - ($temp ?? -1)) < 1e-9
                && (string)($last['gsm'] ?? '') === (string)$gsm;
            if ($same && $now - (int)$last['synced_at'] < 86400) {
                return;
            }
        }
        $this->stations->insertTelemetry($stationId, $now, $voltage, $temp, $gsm);
    }

    private function handleData(string $path, array $entry, string $format): void
    {
        $serial = '';
        if (preg_match('#^([0-9A-Fa-f]{16})_#', basename($path), $m)) {
            $serial = strtoupper($m[1]);
        }
        if ($serial === '') {
            return; // не файл данных станции
        }
        $stationId = $this->stations->upsert($serial, $this->regionOf($path));
        $this->stats['idFiles']++;

        // живость станции — по факту недавней загрузки файла на сервер
        $this->stations->touchLastSeen($stationId, (string)($entry['mtime'] ?? ''));

        $existing = $this->files->findByRemotePath($path);
        $local = $this->localPath($path);

        if (!is_file($local) || ($existing && (int)$existing['size_bytes'] !== (int)$entry['size'])) {
            if (!$this->download($path, $local)) {
                return;
            }
            $this->stats['downloaded']++;
        }

        if (!$existing) {
            $existing = [
                'id' => null,
                'station_id' => $stationId,
                'remote_path' => $path,
                'local_path' => $local,
                'format' => $format,
                'remote_mtime' => $entry['mtime'],
                'size_bytes' => $entry['size'],
                'ts_from' => null, 'ts_to' => null,
                'record_count' => 0, 'time_offset' => 0,
                'is_corrupt' => 0, 'corrupt_reason' => '', 'cadence' => 0,
            ];
            $existing['id'] = $this->files->insert($existing);
            $this->stats['newFiles']++;
            $needParse = true;
        } else {
            $needParse = $existing['ts_from'] === null && !(int)$existing['is_corrupt'];
            $existing['local_path'] = $local;
        }

        if ($needParse) {
            try {
                $r = ParserFactory::for($existing['format'])['parser']
                    ->parse($local, isset($entry['mtime']) ? (string)$entry['mtime'] : null);
            } catch (\Throwable $e) {
                // любой неожиданно кривой файл помечаем битым, синхронизацию не роняем
                $r = ['serial' => '', 'records' => [], 'corrupt' => true,
                      'reason' => 'ошибка разбора: ' . $e->getMessage()];
            }
            $n = count($r['records']);
            $existing['is_corrupt'] = $r['corrupt'];
            $existing['corrupt_reason'] = $r['reason'];
            if ($n > 0) {
                $existing['ts_from'] = $r['records'][0]['ts'];
                $existing['ts_to'] = $r['records'][$n - 1]['ts'];
            }
            $existing['record_count'] = $n;
            $existing['cadence'] = (int)($r['cadence'] ?? 0);
            $this->files->markParsed($existing);
            if ($r['corrupt']) {
                $this->stats['corrupt']++;
            }
            // границы станции обновляем сразу, как перечитан её последний файл:
            // иначе станция остаётся «без данных» до конца прохода по всем регионам
            $left = $this->unparsedLeft[$stationId] ?? 0;
            if ($left > 0) {
                $this->unparsedLeft[$stationId] = $left - 1;
                if ($left - 1 === 0) {
                    $this->stations->touchDataRange($stationId);
                }
            } elseif (!$r['corrupt'] && $n > 0) {
                $this->stations->touchDataRange($stationId);
            }
        }
        $this->touched[$stationId] = true;
    }

    private function download(string $path, string $local): bool
    {
        $dir = dirname($local);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        // клиент недоступен здесь напрямую; качаем через scanner's client
        return $this->scanner->download($path, $local);
    }

    private function localPath(string $remotePath): string
    {
        return $this->mirrorDir . '/' . str_replace('\\', '/', $remotePath);
    }

    private function regionOf(string $remotePath): string
    {
        return strtolower(explode('/', $remotePath)[0]);
    }

    public function getLog(): array
    {
        return $this->log;
    }

    public function getStats(): array
    {
        return $this->stats;
    }
}
