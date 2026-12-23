<?php

namespace App\Controller;

use App\Repository\StationRepository;
use App\Service\Analytics\AnalyticsService;
use App\Service\CsvExporter;
use App\Service\Parser\ParserFactory;
use App\Service\TimeRange;

/**
 * JSON-API для графика-предпросмотра на странице станции.
 * /station/{serial}/data.json?last=48                     — последние N часов
 * /station/{serial}/data.json?from=..&from_time=..&to=..&to_time=..
 * Дополнительно: fill=1&max_gap=60 — восстановление пропусков (та же
 * логика, что в CSV-выгрузке: линейная интерполяция коротких дыр).
 * Данные прореживаются до 800 корзин (усреднение), пустые корзины — null.
 *
 * Аналитика (этап 3):
 * /station/{serial}/analytics.json?kind=stats|spectrum|anomalies|quality
 *   общий параметр периода: from/from_time/to/to_time (по умолчанию 30 дней
 *   от последних данных; quality считается по всей истории);
 *   stats: bucket=hour|day; spectrum: окно ≤ 14 дней;
 *   anomalies: win_min (окно скользящего среднего, мин), k (порог σ).
 * /station/{serial}/analytics.csv?kind=stats… — таблица статистики в CSV.
 */
class ApiController
{
    private const BUCKETS = 800;

    private StationRepository $stations;
    private string $cacheDir;

    public function __construct(StationRepository $stations,
                                string $cacheDir = __DIR__ . '/../../var/cache/analytics')
    {
        $this->stations = $stations;
        $this->cacheDir = $cacheDir;
    }

    public function data(string $serial): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $st = $this->stations->findBySerial($serial);
        if (!$st) {
            http_response_code(404);
            echo json_encode(['error' => 'станция не найдена']);
            return;
        }
        $from = TimeRange::parse($_GET['from'] ?? '', $_GET['from_time'] ?? '');
        $to = TimeRange::parse($_GET['to'] ?? '', $_GET['to_time'] ?? '', true);
        $last = max(1, (int)($_GET['last'] ?? 48));
        if ($from === null && $to === null) {
            $to = (int)($st['last_data_at'] ?: time());
            $from = $to - $last * 3600;
        } elseif ($from === null) {
            $from = $to - $last * 3600;
        } elseif ($to === null) {
            $to = $from + $last * 3600;
        }
        // период не выходит за покрытие станции
        if ($st['first_data_at'] !== null) {
            $from = max($from, (int)$st['first_data_at']);
        }
        if ($st['last_data_at'] !== null) {
            $to = min($to, (int)$st['last_data_at']);
        }

        $fill = filter_var($_GET['fill'] ?? '0', FILTER_VALIDATE_BOOLEAN);
        $maxGap = min(1000, max(1, (int)($_GET['max_gap'] ?? CsvExporter::DEFAULT_MAX_GAP)));

        $files = $this->stations->filesOf((int)$st['id'], $from, $to);
        $n = self::BUCKETS;
        $span = max(1, $to - $from);
        $bucketWidth = $span / $n;
        $sum1 = array_fill(0, $n, 0.0);
        $sum2 = array_fill(0, $n, 0.0);
        $cnt = array_fill(0, $n, 0);

        (new CsvExporter())->stream($files, $from, $to,
            function (array $row) use (&$sum1, &$sum2, &$cnt, $from, $bucketWidth, $n) {
                $idx = (int)floor(($row[0] - $from) / $bucketWidth);
                if ($idx < 0) {
                    return;
                }
                if ($idx >= $n) {
                    $idx = $n - 1;
                }
                $sum1[$idx] += $row[1];
                $sum2[$idx] += $row[2];
                $cnt[$idx]++;
            }, 0, $fill, $maxGap);

        $c1 = [];
        $c2 = [];
        $t = [];
        for ($i = 0; $i < $n; $i++) {
            $t[] = gmdate('Y-m-d H:i:s', (int)($from + ($i + 0.5) * $bucketWidth));
            $c1[] = $cnt[$i] ? round($sum1[$i] / $cnt[$i], 2) : null;
            $c2[] = $cnt[$i] ? round($sum2[$i] / $cnt[$i], 2) : null;
        }
        echo json_encode([
            'from' => gmdate('Y-m-d H:i:s', $from),
            'to' => gmdate('Y-m-d H:i:s', $to),
            'points' => array_sum($cnt),
            't' => $t,
            'c1' => $c1,
            'c2' => $c2,
        ], JSON_UNESCAPED_UNICODE);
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
        // шаг ряда — фактический из БД, иначе шаг формата (gr1 = 1 с, gr2 = 10 с)
        $fmt = $stationFiles ? strtolower((string)$stationFiles[0]['format']) : 'gr2';
        $cadence = ParserFactory::for($fmt)['cadence'];
        if ($stationFiles && (int)$stationFiles[0]['cadence'] > 0) {
            $cadence = (int)$stationFiles[0]['cadence'];
        }
        $svc->setCadence($cadence);
        $result = $svc->get($kind, $stationFiles, $params,
            fn() => $this->qualityExtras($sid));
        if (isset($result['error'])) {
            http_response_code(400);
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
