<?php

namespace App\Service;

/**
 * Операционная сводка по региону из метаданных БД, без парсинга файлов:
 * свежесть данных станции, полнота и пропуски последних 30 дней (от сегодня),
 * покрытие по календарным месяцам для timeline региона.
 *
 * Полнота здесь — оценка: ожидание считается из объединения интервалов файлов,
 * фактические точки внутри файла распределяются пропорционально перекрытию
 * окна (плотность внутри файла считается равномерной). Точная полнота по
 * сырым точкам — в аналитике станции (kind=quality).
 */
class RegionSummary
{
    /**
     * @return array{last:int|null, days_ago:int|null, pct30:float|null, gaps30:int, gap_points30:int}
     * pct30 = null, пока границы файлов не перечитаны синком (ts = NULL).
     */
    public static function forStation(array $files, int $cadence, int $now): array
    {
        $from30 = $now - 30 * 86400;
        $gaps = (new GapDetector($cadence))->detect($files);
        $g30 = array_values(array_filter($gaps, fn($g) => $g['to'] >= $from30 && $g['from'] <= $now));
        $last = null;
        foreach ($files as $f) {
            if ($f['ts_to'] !== null) {
                $last = max($last ?? 0, (int)$f['ts_to']);
            }
        }
        $pct30 = null;
        if ($last !== null) {
            [$exp, $act] = self::window($files, $from30, $now, $cadence);
            $pct30 = $exp > 0 ? round(min(100, $act * 100 / $exp), 1) : 0.0;
        }
        return ['last' => $last,
                'days_ago' => $last !== null ? (int)floor(($now - $last) / 86400) : null,
                'pct30' => $pct30,
                'gaps30' => count($g30),
                'gap_points30' => array_sum(array_column($g30, 'missing_points'))];
    }

    /**
     * Полнота станции по календарным месяцам, последние $months включая текущий
     * (текущий месяц считается до $now, а не до конца месяца).
     * @return array<int, float|null> хронологически; null — в месяце нет покрытия файлов
     */
    public static function coverage(array $files, int $cadence, int $now, int $months = 12): array
    {
        $out = [];
        $y = (int)gmdate('Y', $now);
        $m = (int)gmdate('n', $now);
        for ($k = 0; $k < $months; $k++) {
            $start = gmmktime(0, 0, 0, $m, 1, $y);
            $end = min(gmmktime(0, 0, 0, $m + 1, 1, $y) - 1, $now);
            [$exp, $act] = self::window($files, $start, $end, $cadence);
            $out[] = $exp > 0 ? round(min(100, $act * 100 / $exp), 1) : null;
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