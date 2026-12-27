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
     * Полнота станции по корзинам времени покрытия региона (годы или месяцы):
     * окно строится от данных, а не от сегодня — иначе у замороженных парков
     * timeline пустой.
     * @param array[] $buckets список ['start' => int, 'end' => int]
     * @return array<int, float|null> по корзинам; null — в корзине нет покрытия файлов
     */
    public static function coverage(array $files, int $cadence, array $buckets): array
    {
        $out = [];
        foreach ($buckets as $b) {
            [$exp, $act] = self::window($files, $b['start'], $b['end'], $cadence);
            $out[] = $exp > 0 ? round(min(100, $act * 100 / $exp), 1) : null;
        }
        return $out;
    }

    /**
     * Корзины timeline по покрытию региона: годы, если данные старше двух лет,
     * иначе последние 12 месяцев покрытия. Последняя корзина обрезается по $anchor.
     * @return array[] список ['label' => string, 'start' => int, 'end' => int]
     */
    public static function buckets(int $floor, int $anchor): array
    {
        if ($anchor <= 0 || $floor <= 0 || $anchor < $floor) {
            return [];
        }
        $out = [];
        if ($anchor - $floor > 2 * 365 * 86400) {
            for ($y = (int)gmdate('Y', $floor); $y <= (int)gmdate('Y', $anchor); $y++) {
                $out[] = ['label' => (string)$y,
                          'start' => gmmktime(0, 0, 0, 1, 1, $y),
                          'end' => min(gmmktime(0, 0, 0, 1, 1, $y + 1) - 1, $anchor)];
            }
            return $out;
        }
        $y = (int)gmdate('Y', $anchor);
        $m = (int)gmdate('n', $anchor);
        for ($k = 0; $k < 12; $k++) {
            $start = gmmktime(0, 0, 0, $m, 1, $y);
            if ($start < $floor) {
                break;
            }
            $out[] = ['label' => gmdate('y-m', $start),
                      'start' => $start,
                      'end' => min(gmmktime(0, 0, 0, $m + 1, 1, $y) - 1, $anchor)];
            $m--;
            if ($m === 0) {
                $m = 12;
                $y--;
            }
        }
        return array_reverse($out);
    }

    /**
     * Ожидаемое число точек в окне из объединения интервалов файлов.
     * Используется сравнительной аналитикой для точной полноты по сырым точкам.
     */
    public static function expectedPoints(array $files, int $from, int $to, int $cadence): int
    {
        return self::window($files, $from, $to, $cadence)[0];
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