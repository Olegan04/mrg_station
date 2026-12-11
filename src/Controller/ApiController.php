<?php

namespace App\Controller;

use App\Repository\StationRepository;
use App\Service\Parser\Gr2Parser;
use App\Service\TimeRange;

/**
 * JSON-API для графика-предпросмотра на странице станции.
 * /station/{serial}/data.json?last=48            — последние N часов
 * /station/{serial}/data.json?from=..&from_time=..&to=..&to_time=..
 * Данные прореживаются до 800 корзин (усреднение), пустые корзины — null.
 */
class ApiController
{
    private const BUCKETS = 800;

    private StationRepository $stations;

    public function __construct(StationRepository $stations)
    {
        $this->stations = $stations;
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

        $files = $this->stations->filesOf((int)$st['id'], $from, $to);
        $n = self::BUCKETS;
        $span = max(1, $to - $from);
        $bucketWidth = $span / $n;
        $sum1 = array_fill(0, $n, 0.0);
        $sum2 = array_fill(0, $n, 0.0);
        $cnt = array_fill(0, $n, 0);

        $parser = new Gr2Parser();
        foreach ($files as $f) {
            if (!is_file($f['local_path'])) {
                continue;
            }
            $r = $parser->parse($f['local_path']);
            if ($r['corrupt']) {
                continue;
            }
            foreach ($r['records'] as $rec) {
                if ($rec['ts'] < $from || $rec['ts'] > $to) {
                    continue;
                }
                $idx = (int)floor(($rec['ts'] - $from) / $bucketWidth);
                if ($idx >= $n) {
                    $idx = $n - 1;
                }
                $sum1[$idx] += $rec['ch1'];
                $sum2[$idx] += $rec['ch2'];
                $cnt[$idx]++;
            }
        }
        $c1 = [];
        $c2 = [];
        $t = [];
        for ($i = 0; $i < $n; $i++) {
            $t[] = gmdate('Y-m-d H:i:s', (int)($from + ($i + 0.5) * $bucketWidth));
            $c1[] = $cnt[$i] ? $sum1[$i] / $cnt[$i] : null;
            $c2[] = $cnt[$i] ? $sum2[$i] / $cnt[$i] : null;
        }
        echo json_encode([
            'from' => gmdate('Y-m-d H:i:s', $from),
            'to' => gmdate('Y-m-d H:i:s', $to),
            'points' => array_sum($cnt),
            't' => $t,
            'c1' => array_map(fn($v) => $v === null ? null : round($v, 2), $c1),
            'c2' => array_map(fn($v) => $v === null ? null : round($v, 2), $c2),
        ], JSON_UNESCAPED_UNICODE);
    }
}
