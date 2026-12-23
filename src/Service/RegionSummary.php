<?php

namespace App\Service;

/**
 * Сводка по региону из метаданных БД, без парсинга файлов: пропуски станции,
 * оценка полноты последних 30 дней покрытия и полнота по календарным месяцам
 * для графика региона.
 *
 * Полнота здесь — оценка: ожидание считается из объединения интервалов файлов,
 * фактические точки внутри файла распределяются пропорционально перекрытию
 * окна (плотность внутри файла считается равномерной). Точная полнота по
 * сырым точкам — в аналитике станции (kind=quality).
 */
class RegionSummary
{
    /** @return array{gaps:int, gap_points:int, completeness:float|null} */
    public static function forStation(array $files, int $cadence): array
    {
        $gaps = (new GapDetector($cadence))->detect($files);
        $last = null;
        foreach ($files as $f) {
            if ($f['ts_to'] !== null) {
                $last = max($last ?? 0, (int)$f['ts_to']);
            }
        }
        $pct = null;
        if ($last !== null) {
            [$exp, $act] = self::window($files, $last - 30 * 86400, $last, $cadence);
            $pct = $exp > 0 ? round(min(100, $act * 100 / $exp), 1) : null;
        }
        return ['gaps' => count($gaps),
                'gap_points' => array_sum(array_column($gaps, 'missing_points')),
                'completeness' => $pct];
    }

    /**
     * Полнота региона по календарным месяцам, последние $months от месяца
     * самых свежих данных региона.
     * @param array[] $stations список ['files' => array[], 'cadence' => int]
     * @return array[] список ['month' => 'Y-m', 'pct' => float|null] хронологически
     */
    public static function monthly(array $stations, int $months = 12): array
    {
        $anchor = 0;
        foreach ($stations as $s) {
            foreach ($s['files'] as $f) {
                if ($f['ts_to'] !== null) {
                    $anchor = max($anchor, (int)$f['ts_to']);
                }
            }
        }
        if ($anchor === 0) {
            return [];
        }
        $out = [];
        $y = (int)gmdate('Y', $anchor);
        $m = (int)gmdate('n', $anchor);
        for ($k = 0; $k < $months; $k++) {
            $start = gmmktime(0, 0, 0, $m, 1, $y);
            $end = gmmktime(0, 0, 0, $m + 1, 1, $y) - 1;
            $exp = 0;
            $act = 0.0;
            foreach ($stations as $s) {
                [$e, $a] = self::window($s['files'], $start, $end, $s['cadence']);
                $exp += $e;
                $act += $a;
            }
            $out[] = ['month' => gmdate('Y-m', $start),
                      'pct' => $exp > 0 ? round(min(100, $act * 100 / $exp), 1) : null];
            $m--;
            if ($m === 0) {
                $m = 12;
                $y--;
            }
        }
        return array_reverse($out);
    }

    /**
     * Ожидание и оценка точек в окне [from, to]: ожидание — из объединения
     * интервалов файлов, оценка — пропорционально перекрытию каждого файла.
     * @return array{0:int, 1:float}
     */
    private static function window(array $files, int $from, int $to, int $cadence): array
    {
        $iv = [];
        foreach ($files as $f) {
            if ($f['ts_from'] !== null && $f['ts_to'] !== null) {
                $iv[] = [(int)$f['ts_from'], (int)$f['ts_to']];
            }
        }
        usort($iv, fn($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($iv as $x) {
            if ($merged && $x[0] <= end($merged)[1] + $cadence * 2) {
                $last = &$merged[count($merged) - 1];
                $last[1] = max($last[1], $x[1]);
                unset($last);
            } else {
                $merged[] = $x;
            }
        }
        $exp = 0;
        foreach ($merged as $x) {
            $s = max($x[0], $from);
            $e = min($x[1], $to);
            if ($e >= $s) {
                $exp += intdiv($e - $s, $cadence) + 1;
            }
        }
        $act = 0.0;
        foreach ($files as $f) {
            if ($f['ts_from'] === null || $f['ts_to'] === null) {
                continue;
            }
            $s = max((int)$f['ts_from'], $from);
            $e = min((int)$f['ts_to'], $to);
            if ($e < $s) {
                continue;
            }
            $span = (int)$f['ts_to'] - (int)$f['ts_from'];
            $rc = (int)$f['record_count'];
            $act += $span > 0 ? $rc * ($e - $s) / $span : $rc;
        }
        return [$exp, $act];
    }
}