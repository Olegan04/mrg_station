<?php

namespace App\Controller;

use App\Repository\StationRepository;
use App\Service\Analytics\AnalyticsService;
use App\Service\Parser\ParserFactory;
use App\Service\TimeRange;

/**
 * JSON-API аналитики (этап 3):
 * /station/{serial}/analytics.json?kind=stats|spectrum|anomalies|quality
 *   общий параметр периода: from/from_time/to/to_time (по умолчанию 30 дней
 *   от последних данных; quality считается по всей истории);
 *   stats: bucket=hour|day; spectrum: окно ≤ 14 дней;
 *   anomalies: win_min (окно скользящего среднего, мин), k (порог σ).
 * /station/{serial}/analytics.csv?kind=stats… — таблица статистики в CSV.
 */
class ApiController
{
    private StationRepository $stations;
    private string $cacheDir;
    private array $cfg;

    public function __construct(StationRepository $stations,
                                string $cacheDir = __DIR__ . '/../../var/cache/analytics',
                                array $cfg = [])
    {
        $this->stations = $stations;
        $this->cacheDir = $cacheDir;
        $this->cfg = $cfg;
    }

    public function analytics(string $serial): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $st = $this->stations->findBySerial($serial);
        if (!$st) {
            http_response_code(404);
            echo json_encode(['error' => 'станция не найдена']);
            return;
        }
        $kind = (string)($_GET['kind'] ?? 'stats');
        $from = TimeRange::parse($_GET['from'] ?? '', $_GET['from_time'] ?? '');
        $to = TimeRange::parse($_GET['to'] ?? '', $_GET['to_time'] ?? '', true);
        if ($to === null) {
            $to = (int)($st['last_data_at'] ?: time());
        }
        if ($from === null) {
            $from = $kind === 'quality' ? null : $to - 30 * 86400;
        }
        // период не выходит за покрытие станции (quality считается по всей истории)
        if ($kind !== 'quality') {
            if ($from !== null && $st['first_data_at'] !== null) {
                $from = max($from, (int)$st['first_data_at']);
            }
            if ($to !== null && $st['last_data_at'] !== null) {
                $to = min($to, (int)$st['last_data_at']);
            }
        }
        $params = [
            'from' => $from,
            'to' => $to,
            'bucket' => ($_GET['bucket'] ?? 'hour') === 'day' ? 'day' : 'hour',
            'win_min' => min(1440, max(1, (int)($_GET['win_min'] ?? 60))),
            'k' => min(10.0, max(1.0, (float)($_GET['k'] ?? 4.0))),
        ];
        $svc = new AnalyticsService($this->cacheDir);
        $sid = (int)$st['id'];
        $stationFiles = $this->stations->filesOf($sid, $kind === 'quality' ? null : $from,
            $kind === 'quality' ? null : $to);
        if (!$stationFiles && $this->stations->countUnparsed($sid) > 0) {
            // окно перечитывания: пустой отчёт из null выглядел бы как
            // «аналитика не работает» — сообщаем состояние явно
            http_response_code(503);
            echo json_encode(['error' => 'Данные станции ещё перечитываются синхронизатором — повторите после завершения синка.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        // шаг ряда — фактический из БД, иначе шаг формата (gr1 = 1 с, gr2 = 10 с)
        $fmt = $stationFiles ? strtolower((string)$stationFiles[0]['format']) : 'gr2';
        $cadence = ParserFactory::for($fmt)['cadence'];
        if ($stationFiles && (int)$stationFiles[0]['cadence'] > 0) {
            $cadence = (int)$stationFiles[0]['cadence'];
        }
        $svc->setCadence($cadence);
        $result = $svc->get($kind, $stationFiles, $params,
            fn() => $this->qualityExtras($sid));
        // файлы за период выбраны, но точек нет: почти всегда не читается
        // зеркало на этой машине — сообщаем причину, а не «нет данных»
        if ($kind === 'stats' && isset($result['summary']) && (int)$result['summary']['n'] === 0 && $stationFiles) {
            $missing = 0;
            foreach ($stationFiles as $f) {
                if (!is_file($f['local_path'])) {
                    $missing++;
                }
            }
            $result = ['error' => 'За период файлов: ' . count($stationFiles) . ', не читается с диска: ' . $missing .
                ($missing > 0
                    ? ' — зеркало данных неполное на этой машине, проверьте синк (bin/diag.php).'
                    : ' — точки файлов вне периода после нормализации времени (bin/diag.php).')];
        }
        if (isset($result['error'])) {
            http_response_code(400);
        } else {
            // шапка отчёта для UI: форматы файлов (или смесь), шаг ряда, окно
            $fmts = [];
            foreach ($stationFiles as $f) {
                $fmts[strtolower((string)$f['format'])] = true;
            }
            $result['meta'] = [
                'formats' => array_keys($fmts),
                'cadence' => $cadence,
                'from' => $from !== null ? gmdate('Y-m-d H:i:s', $from) : null,
                'to' => $to !== null ? gmdate('Y-m-d H:i:s', $to) : null,
            ];
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    }

    public function analyticsCsv(string $serial): void
    {
        $st = $this->stations->findBySerial($serial);
        if (!$st) {
            http_response_code(404);
            echo 'станция не найдена';
            return;
        }
        $kind = (string)($_GET['kind'] ?? 'stats');
        if (!in_array($kind, ['stats', 'anomalies', 'quality'], true)) {
            http_response_code(400);
            echo 'CSV доступен для kind=stats|anomalies|quality';
            return;
        }
        // переиспользуем analytics(): результат уже в JSON-структуре
        ob_start();
        $this->analytics($serial);
        $json = ob_get_clean();
        $data = json_decode((string)$json, true) ?: [];
        if (isset($data['error'])) {
            http_response_code(400);
            echo $data['error'];
            return;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $serial . '_analytics_' . $kind . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        if ($kind === 'stats') {
            fputcsv($out, ['from', 'to', 'n', 'min1', 'mean1', 'max1', 'std1', 'min2', 'mean2', 'max2', 'std2'], ';');
            foreach ($data['rows'] as $r) {
                fputcsv($out, [$r['from'] ?? '', $r['to'] ?? '', $r['n'],
                    $r['min1'], $r['mean1'], $r['max1'], $r['std1'],
                    $r['min2'], $r['mean2'], $r['max2'], $r['std2']], ';');
            }
        } elseif ($kind === 'anomalies') {
            fputcsv($out, ['from', 'to', 'ch', 'max_z', 'value', 'baseline', 'points'], ';');
            foreach ($data['events'] as $e) {
                fputcsv($out, [$e['from'], $e['to'], $e['ch'], $e['max_z'], $e['value'], $e['baseline'], $e['points']], ';');
            }
        } else {
            fputcsv($out, ['month', 'points', 'expected', 'pct'], ';');
            foreach ($data['completeness'] as $c) {
                fputcsv($out, [$c['month'], $c['points'], $c['expected'], $c['pct']], ';');
            }
        }
        fclose($out);
    }

    /** Сравнительная аналитика станций региона за общее окно (JSON). */
    public function regionCompare(string $code): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $data = $this->regionCompareData($code);
        if (isset($data['error'])) {
            http_response_code($data['code'] ?? 400);
            unset($data['code']);
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    /** Таблица сравнения станций региона в CSV. */
    public function regionCompareCsv(string $code): void
    {
        $data = $this->regionCompareData($code);
        if (isset($data['error'])) {
            http_response_code($data['code'] ?? 400);
            header('Content-Type: text/plain; charset=utf-8');
            echo $data['error'];
            return;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="compare_' . strtolower($code) . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['serial', 'title', 'cadence_sec', 'formats', 'n', 'completeness_pct',
            'gaps', 'gap_points', 'max_gap_sec', 'mean1', 'std1', 'min1', 'max1',
            'mean2', 'std2', 'min2', 'max2', 'out1', 'out2', 'last_data_utc'], ';');
        foreach ($data['rows'] as $r) {
            fputcsv($out, [$r['serial'], $r['title'], $r['cadence'], implode('+', $r['formats']),
                $r['n'], $r['completeness'], $r['gaps'], $r['gap_points'], $r['max_gap_sec'],
                $r['mean1'], $r['std1'], $r['min1'], $r['max1'],
                $r['mean2'], $r['std2'], $r['min2'], $r['max2'],
                $r['out1'], $r['out2'],
                $r['last'] !== null ? gmdate('Y-m-d H:i:s', $r['last']) : ''], ';');
        }
        fclose($out);
    }

    /**
     * Окно сравнения: по умолчанию последние 30 дней покрытия региона
     * (от последних данных региона, а не от сегодня — видны замороженные парки).
     * Строка на станцию — один проход по сырым точкам (кэш на час).
     */
    private function regionCompareData(string $code): array
    {
        $code = strtolower($code);
        $rows = array_filter($this->stations->findAll(),
            fn($r) => ($r['region_code'] ?: 'unknown') === $code);
        if (!$rows) {
            return ['error' => 'регион не найден', 'code' => 404];
        }
        $floor = 0;
        $anchor = 0;
        $now = time();
        foreach ($rows as $r) {
            foreach ($this->stations->filesOf((int)$r['id']) as $f) {
                if ($f['ts_from'] !== null) {
                    $floor = $floor === 0 ? (int)$f['ts_from'] : min($floor, (int)$f['ts_from']);
                }
                // файлы с будущее-временными границами (сбитые часы станции)
                // не должны уводить окно сравнения в пустоту
                if ($f['ts_to'] !== null && (int)$f['ts_to'] <= $now) {
                    $anchor = max($anchor, (int)$f['ts_to']);
                }
            }
        }
        if ($anchor <= 0) {
            return ['error' => 'в регионе ещё нет перечитанных файлов данных — дождитесь синхронизации'];
        }
        $from = $anchor - 30 * 86400;
        $to = $anchor;
        $fs = (string)($_GET['from'] ?? '');
        $ts = (string)($_GET['to'] ?? '');
        if ($fs !== '') {
            $from = strtotime($fs . ' 00:00:00 UTC');
        }
        if ($ts !== '') {
            $to = strtotime($ts . ' 23:59:59 UTC');
        }
        if ($from === false || $to === false || $to < $from) {
            return ['error' => 'некорректное окно сравнения (from/to)'];
        }
        if ($to - $from > 92 * 86400) {
            return ['error' => 'окно сравнения — не больше 92 дней'];
        }
        $svc = new AnalyticsService($this->cacheDir);
        $out = [];
        foreach ($rows as $r) {
            $sid = (int)$r['id'];
            $files = $this->stations->filesOf($sid, $from, $to);
            $fmts = [];
            foreach ($files as $f) {
                $fmts[strtolower((string)$f['format'])] = true;
            }
            $cadence = $files
                ? ((int)$files[0]['cadence'] ?: ParserFactory::for(strtolower((string)$files[0]['format']))['cadence'])
                : 10;
            $svc->setCadence($cadence);
            $m = $svc->compareStation($files, $from, $to);
            $m['serial'] = $r['serial'];
            $m['title'] = $this->cfg['serial_titles'][$r['serial']] ?? ('Станция ' . $r['serial']);
            $m['cadence'] = $cadence;
            $m['formats'] = array_keys($fmts);
            $out[] = $m;
        }
        usort($out, fn($a, $b) => strcasecmp($a['title'], $b['title']));
        return [
            'window' => ['from' => gmdate('Y-m-d H:i:s', $from), 'to' => gmdate('Y-m-d H:i:s', $to)],
            'anchor' => gmdate('Y-m-d H:i:s', $anchor),
            'rows' => $out,
        ];
    }

    /** Данные для блока качества: история телеметрии + число файлов. */
    private function qualityExtras(int $stationId): array
    {
        $tele = array_map(fn($t) => [
            'at' => gmdate('Y-m-d H:i', (int)$t['synced_at']),
            'voltage' => $t['voltage'],
            'temperature' => $t['temperature'],
            'gsm' => $t['gsm'],
        ], $this->stations->telemetryLog($stationId));
        return ['telemetry' => array_reverse($tele)];
    }
}
