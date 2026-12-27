<?php

namespace App\Service\Analytics;

use App\Service\Analytics\Fft;
use App\Service\GapDetector;
use App\Service\Parser\ParserFactory;
use App\Service\RegionSummary;

/**
 * Аналитика по данным станции (этап 3). Считается на лету по сырым .gr2,
 * результаты кэшируются в файлы (TTL), сырые данные не изменяются.
 *
 * Виды:
 *  - stats:     min/max/mean/σ по окнам (час/сутки) + суточный профиль
 *  - spectrum:  периодограмма (FFT, окно Ханна), топ-периоды
 *  - anomalies: отклонения от скользящего среднего (z-порог σ)
 *  - quality:   полнота по месяцам, гистограмма пропусков, сдвиги часов,
 *               история телеметрии
 */
class AnalyticsService
{
    private const CACHE_TTL = 3600;

    private string $cacheDir;
    /** Шаг дискретизации ряда, с (по формату первого файла: gr1=1, gr2=10). */
    private int $cadence = 10;

    public function __construct(string $cacheDir)
    {
        $this->cacheDir = rtrim($cacheDir, '/\\');
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
    }

    public function setCadence(int $seconds): void
    {
        $this->cadence = max(1, $seconds);
    }

    /**
     * Точка входа с кэшем. $params уже провалидированы контроллером.
     * @return array{error:string}|array
     */
    public function get(string $kind, array $files, array $params, callable $qualityExtras): array
    {
        $key = md5($kind . '|' . json_encode($params) . '|' . count($files) . '|' .
            ($files ? end($files)['remote_path'] : ''));
        $cacheFile = $this->cacheDir . '/' . $key . '.json';
        if (is_file($cacheFile) && time() - filemtime($cacheFile) < self::CACHE_TTL) {
            $hit = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($hit)) {
                return $hit;
            }
        }
        $from = $params['from'];
        $to = $params['to'];
        switch ($kind) {
            case 'stats':
                $data = $this->stats($files, $from, $to, (string)$params['bucket']);
                break;
            case 'spectrum':
                $data = $this->spectrum($files, $from, $to);
                break;
            case 'anomalies':
                $data = $this->anomalies($files, $from, $to, (int)$params['win_min'], (float)$params['k']);
                break;
            case 'quality':
                $data = $this->quality($files, $qualityExtras());
                break;
            default:
                return ['error' => 'неизвестный вид аналитики'];
        }
        @file_put_contents($cacheFile, json_encode($data, JSON_UNESCAPED_UNICODE));
        return $data;
    }

    /** Единый проход по ряду (дедупликация как в CsvExporter). */
    private function iterate(array $files, ?int $from, ?int $to, callable $cb): void
    {
        $lastTs = null;
        foreach ($files as $f) {
            if (!is_file($f['local_path'])) {
                continue;
            }
            $r = ParserFactory::for((string)$f['format'])['parser']
                ->parse($f['local_path'], isset($f['remote_mtime']) ? (string)$f['remote_mtime'] : null);
            if ($r['corrupt']) {
                continue;
            }
            foreach ($r['records'] as $rec) {
                if ($from !== null && $rec['ts'] < $from) {
                    continue;
                }
                if ($to !== null && $rec['ts'] > $to) {
                    continue;
                }
                if ($lastTs !== null && $rec['ts'] <= $lastTs) {
                    continue;
                }
                $lastTs = $rec['ts'];
                $cb($rec['ts'], $rec['ch1'], $rec['ch2']);
            }
        }
    }

    // ---------- сравнительная строка станции ----------

    /**
     * Метрики станции за окно для сравнения между станциями региона:
     * полнота (сырые точки / ожидание из покрытия файлов), пропуски,
     * уровень/разброс каналов, выбросы |z| ≥ 4σ окна.
     * Два прохода без накопления точек в памяти (окно до 92 дней, gr1 = 1 с).
     */
    public function compareStation(array $files, int $from, int $to): array
    {
        $key = md5('cmp|' . $from . '|' . $to . '|' . count($files) . '|' .
            ($files ? end($files)['remote_path'] : ''));
        $cacheFile = $this->cacheDir . '/' . $key . '.json';
        if (is_file($cacheFile) && time() - filemtime($cacheFile) < self::CACHE_TTL) {
            $hit = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($hit)) {
                return $hit;
            }
        }
        $n = 0;
        $s1 = 0.0; $s2 = 0.0; $q1 = 0.0; $q2 = 0.0;
        $min1 = PHP_FLOAT_MAX; $max1 = -PHP_FLOAT_MAX;
        $min2 = PHP_FLOAT_MAX; $max2 = -PHP_FLOAT_MAX;
        $gaps = 0; $gapPoints = 0; $maxGap = 0;
        $prev = null; $first = null; $last = null;
        $this->iterate($files, $from, $to,
            function (int $ts, $c1, $c2) use (&$n, &$s1, &$s2, &$q1, &$q2,
                &$min1, &$max1, &$min2, &$max2, &$gaps, &$gapPoints, &$maxGap,
                &$prev, &$first, &$last) {
                if ($prev !== null && $ts - $prev > $this->cadence * 2) {
                    $gaps++;
                    $gapPoints += intdiv($ts - $prev, $this->cadence) - 1;
                    $maxGap = max($maxGap, $ts - $prev);
                }
                $prev = $ts;
                $first = $first ?? $ts;
                $last = $ts;
                $n++;
                $s1 += $c1; $s2 += $c2;
                $q1 += $c1 * $c1; $q2 += $c2 * $c2;
                $min1 = min($min1, $c1); $max1 = max($max1, $c1);
                $min2 = min($min2, $c2); $max2 = max($max2, $c2);
            });
        $out = ['n' => $n, 'completeness' => null,
                'gaps' => $gaps, 'gap_points' => $gapPoints, 'max_gap_sec' => $maxGap,
                'first' => $first, 'last' => $last,
                'mean1' => null, 'std1' => null, 'min1' => null, 'max1' => null,
                'mean2' => null, 'std2' => null, 'min2' => null, 'max2' => null,
                'out1' => 0, 'out2' => 0];
        if ($n > 0) {
            $m1 = $s1 / $n; $m2 = $s2 / $n;
            $sd1 = sqrt(max(0.0, $q1 / $n - $m1 * $m1));
            $sd2 = sqrt(max(0.0, $q2 / $n - $m2 * $m2));
            $exp = RegionSummary::expectedPoints($files, $from, $to, $this->cadence);
            $out['completeness'] = $exp > 0 ? round(min(100, $n * 100 / $exp), 1) : null;
            $out['mean1'] = round($m1, 2); $out['std1'] = round($sd1, 2);
            $out['min1'] = $min1; $out['max1'] = $max1;
            $out['mean2'] = round($m2, 2); $out['std2'] = round($sd2, 2);
            $out['min2'] = $min2; $out['max2'] = $max2;
            if ($sd1 > 0 || $sd2 > 0) {
                $this->iterate($files, $from, $to,
                    function (int $ts, $c1, $c2) use (&$out, $m1, $m2, $sd1, $sd2) {
                        if ($sd1 > 0 && abs($c1 - $m1) >= 4 * $sd1) {
                            $out['out1']++;
                        }
                        if ($sd2 > 0 && abs($c2 - $m2) >= 4 * $sd2) {
                            $out['out2']++;
                        }
                    });
            }
        }
        @file_put_contents($cacheFile, json_encode($out, JSON_UNESCAPED_UNICODE));
        return $out;
    }

    // ---------- статистика по окнам ----------

    public function stats(array $files, ?int $from, ?int $to, string $bucket): array
    {
        $sec = $bucket === 'day' ? 86400 : 3600;
        $b = [];
        $prof = [];
        for ($h = 0; $h < 24; $h++) {
            $prof[$h] = ['n' => 0, 's1' => 0.0, 's2' => 0.0];
        }
        $tot = ['n' => 0, 'min1' => PHP_FLOAT_MAX, 'max1' => -PHP_FLOAT_MAX, 's1' => 0.0, 's1sq' => 0.0,
                     'min2' => PHP_FLOAT_MAX, 'max2' => -PHP_FLOAT_MAX, 's2' => 0.0, 's2sq' => 0.0];
        $this->iterate($files, $from, $to, function (int $ts, $c1, $c2) use (&$b, &$prof, &$tot, $sec) {
            $k = intdiv($ts, $sec);
            if (!isset($b[$k])) {
                $b[$k] = ['n' => 0, 'min1' => PHP_FLOAT_MAX, 'max1' => -PHP_FLOAT_MAX, 's1' => 0.0, 's1sq' => 0.0,
                          'min2' => PHP_FLOAT_MAX, 'max2' => -PHP_FLOAT_MAX, 's2' => 0.0, 's2sq' => 0.0];
            }
            self::acc($b[$k], $c1, $c2);
            self::acc($tot, $c1, $c2);
            $h = intdiv($ts % 86400, 3600); // час UTC без gmdate на каждую точку
            $prof[$h]['n']++;
            $prof[$h]['s1'] += $c1;
            $prof[$h]['s2'] += $c2;
        });
        ksort($b);
        $rows = [];
        foreach ($b as $k => $a) {
            $rows[] = self::row($a, $k * $sec, ($k + 1) * $sec - 1);
        }
        $profile = [];
        for ($h = 0; $h < 24; $h++) {
            $profile[] = ['hour' => $h,
                'mean1' => $prof[$h]['n'] ? round($prof[$h]['s1'] / $prof[$h]['n'], 2) : null,
                'mean2' => $prof[$h]['n'] ? round($prof[$h]['s2'] / $prof[$h]['n'], 2) : null];
        }
        return ['bucket_sec' => $sec, 'rows' => $rows, 'profile' => $profile,
                'summary' => self::row($tot, null, null)];
    }

    private static function acc(array &$a, $c1, $c2): void
    {
        $a['n']++;
        $a['min1'] = min($a['min1'], (float)$c1);
        $a['max1'] = max($a['max1'], (float)$c1);
        $a['s1'] += $c1;
        $a['s1sq'] += $c1 * $c1;
        $a['min2'] = min($a['min2'], (float)$c2);
        $a['max2'] = max($a['max2'], (float)$c2);
        $a['s2'] += $c2;
        $a['s2sq'] += $c2 * $c2;
    }

    private static function row(array $a, ?int $tsFrom, ?int $tsTo): array
    {
        $r = ['n' => $a['n']];
        if ($tsFrom !== null) {
            $r['from'] = gmdate('Y-m-d H:i:s', $tsFrom);
            $r['to'] = gmdate('Y-m-d H:i:s', $tsTo);
        }
        foreach ([1, 2] as $ch) {
            $n = max(1, $a['n']);
            $mean = $a["s$ch"] / $n;
            $var = max(0, $a["s{$ch}sq"] / $n - $mean * $mean);
            if ($a['n'] === 0) {
                $r["min$ch"] = $r["mean$ch"] = $r["max$ch"] = $r["std$ch"] = null;
            } else {
                $r["min$ch"] = (int)$a["min$ch"];
                $r["mean$ch"] = round($mean, 2);
                $r["max$ch"] = (int)$a["max$ch"];
                $r["std$ch"] = round(sqrt($var), 2);
            }
        }
        return $r;
    }

    // ---------- спектр ----------

    public function spectrum(array $files, ?int $from, ?int $to): array
    {
        if ($from !== null && $to !== null && $to - $from > 14 * 86400) {
            return ['error' => 'окно спектра — не больше 14 дней'];
        }
        $t1 = [];
        $t2 = [];
        $this->iterate($files, $from, $to, function (int $ts, $c1, $c2) use (&$t1, &$t2) {
            $t1[] = (float)$c1;
            $t2[] = (float)$c2;
        });
        $nRaw = count($t1);
        if ($nRaw < 128) {
            return ['error' => 'слишком мало точек для спектра (нужно ≥128)'];
        }
        return $this->periodogram([$t1, $t2], $nRaw);
    }

    /** @param float[][] $channels */
    private function periodogram(array $channels, int $nRaw): array
    {
        $n = 1;
        while ($n < $nRaw) {
            $n <<= 1;
        }
        $out = ['n_points' => $nRaw, 'n_fft' => $n, 'series' => [], 'peaks' => []];
        $binned = null;
        foreach ($channels as $ci => $t) {
            $mean = array_sum($t) / count($t);
            $re = [];
            $im = [];
            $wsum = 0.0;
            for ($i = 0; $i < $n; $i++) {
                $v = $i < $nRaw ? $t[$i] - $mean : 0.0;
                $w = 0.5 * (1 - cos(2 * M_PI * $i / ($nRaw - 1))); // Ханн по фактической длине
                $wsum += $w;
                $re[] = $v * $w;
                $im[] = 0.0;
            }
            Fft::transform($re, $im);
            $amp = [];
            $half = intdiv($n, 2);
            for ($k = 1; $k <= $half; $k++) {
                $amp[$k] = 2 * hypot($re[$k], $im[$k]) / max(1e-9, $wsum);
            }
            // лог-биннинг: периоды 20 с .. длина окна
            $tmin = 2 * $this->cadence;
            $tmax = $nRaw * $this->cadence;
            $B = 500;
            if ($binned === null) {
                $binned = array_fill(0, $B, null);
            }
            $gmax = max($amp) ?: 1e-9;
            for ($k = 1; $k <= $half; $k++) {
                $period = $nRaw * $this->cadence / $k;
                if ($period < $tmin || $period > $tmax) {
                    continue;
                }
                $bi = (int)floor(log($period / $tmin) / log($tmax / $tmin) * ($B - 1));
                $a = $amp[$k] / $gmax;
                if ($binned[$bi] === null) {
                    $binned[$bi] = ['p' => $period, 'a' => array_fill(0, count($channels), 0.0)];
                }
                $binned[$bi]['a'][$ci] = max($binned[$bi]['a'][$ci], $a);
            }
            // локальные максимумы для топ-периодов
            $prev = 0.0;
            $pprev = 0.0;
            for ($k = 2; $k < $half; $k++) {
                $cur = $amp[$k];
                if ($cur > $pprev && $cur >= $amp[$k + 1]) {
                    $out['peaks'][] = ['k' => $k, 'ch' => $ci,
                        'period_min' => round($nRaw * $this->cadence / $k / 60, 2),
                        'amp' => round($amp[$k] / $gmax, 4)];
                }
                $pprev = $cur;
            }
        }
        // топ-10 пиков: сильнейшие по обоим каналам
        usort($out['peaks'], fn($x, $y) => $y['amp'] <=> $x['amp']);
        $topK = array_slice($out['peaks'], 0, 10);
        $byPeriod = [];
        foreach ($topK as $p) {
            // строковый ключ: дробный float как ключ массива в PHP 8.1+
            // даёт Deprecated (implicit float→int), который ломает JSON ответа
            $key = (string)$p['period_min'];
            $byPeriod[$key] = $byPeriod[$key] ?? ['period_min' => $p['period_min'], 'amp1' => 0, 'amp2' => 0];
            $byPeriod[$key]['amp' . ($p['ch'] + 1)] = $p['amp'];
        }
        usort($byPeriod, fn($x, $y) => $y['amp1'] + $y['amp2'] <=> $x['amp1'] + $x['amp2']);
        $out['peaks'] = array_values($byPeriod);

        $series = [];
        foreach ($binned as $bin) {
            if ($bin !== null) {
                $series[] = ['period_min' => round($bin['p'] / 60, 3),
                             'a1' => round($bin['a'][0], 5), 'a2' => round($bin['a'][1] ?? 0, 5)];
            }
        }
        $out['series'] = $series;
        return $out;
    }

    // ---------- аномалии ----------

    public function anomalies(array $files, ?int $from, ?int $to, int $winMin, float $k): array
    {
        $W = max(6, intdiv($winMin * 60, $this->cadence)); // точек в окне
        // кольцевой буфер: array_shift на каждой точке даёт O(W) и часы
        // расчёта на секундном ряде; здесь обновление окна O(1)
        $buf1 = array_fill(0, $W, 0);
        $buf2 = array_fill(0, $W, 0);
        $pos = 0;
        $cnt = 0;
        $s1 = 0.0;
        $s1sq = 0.0;
        $s2 = 0.0;
        $s2sq = 0.0;
        $events = [];
        $this->iterate($files, $from, $to,
            function (int $ts, $c1, $c2) use (&$buf1, &$buf2, &$pos, &$cnt, &$s1, &$s1sq, &$s2, &$s2sq, &$events, $W, $k) {
                for ($ch = 1; $ch <= 2; $ch++) {
                    if ($cnt >= 30) {
                        $mean = ($ch === 1 ? $s1 : $s2) / $cnt;
                        $var = max(0, ($ch === 1 ? $s1sq : $s2sq) / $cnt - $mean * $mean);
                        if ($var > 1e-9) {
                            $std = sqrt($var);
                            $v = $ch === 1 ? $c1 : $c2;
                            $z = ($v - $mean) / $std;
                            if (abs($z) >= $k) {
                                $last = $events ? $events[count($events) - 1] : null;
                                if ($last !== null && $last['ch'] === $ch &&
                                    $ts - $last['ts_to'] <= 3 * $this->cadence) {
                                    $lastE = &$events[count($events) - 1];
                                    $lastE['ts_to'] = $ts;
                                    if (abs($z) > $lastE['max_z']) {
                                        $lastE['max_z'] = round($z, 2);
                                        $lastE['value'] = $v;
                                        $lastE['baseline'] = round($mean, 1);
                                    }
                                    $lastE['points']++;
                                    unset($lastE);
                                } else {
                                    $events[] = ['ts_from' => $ts, 'ts_to' => $ts, 'ch' => $ch,
                                                 'max_z' => round($z, 2), 'value' => $v,
                                                 'baseline' => round($mean, 1), 'points' => 1];
                                }
                            }
                        }
                    }
                }
                // обновляем окно
                if ($cnt === $W) {
                    $old1 = $buf1[$pos];
                    $s1 -= $old1;
                    $s1sq -= $old1 * $old1;
                    $old2 = $buf2[$pos];
                    $s2 -= $old2;
                    $s2sq -= $old2 * $old2;
                } else {
                    $cnt++;
                }
                $buf1[$pos] = $c1;
                $s1 += $c1;
                $s1sq += $c1 * $c1;
                $buf2[$pos] = $c2;
                $s2 += $c2;
                $s2sq += $c2 * $c2;
                $pos = ($pos + 1) % $W;
            });
        usort($events, fn($a, $b) => abs($b['max_z']) <=> abs($a['max_z']));
        $top = array_slice($events, 0, 300);
        usort($top, fn($a, $b) => $a['ts_from'] <=> $b['ts_from']);
        foreach ($top as &$e) {
            $e['from'] = gmdate('Y-m-d H:i:s', $e['ts_from']);
            $e['to'] = gmdate('Y-m-d H:i:s', $e['ts_to']);
            unset($e['ts_from'], $e['ts_to']);
        }
        return ['window_points' => $W, 'k' => $k,
                'total' => count($events), 'events' => $top,
                'by_ch' => [1 => count(array_filter($events, fn($e) => $e['ch'] === 1)),
                            2 => count(array_filter($events, fn($e) => $e['ch'] === 2))]];
    }

    // ---------- качество данных ----------

    public function quality(array $files, array $extras): array
    {
        $months = [];
        $m = '';
        $nextMonth = 0;
        $this->iterate($files, null, null, function (int $ts) use (&$months, &$m, &$nextMonth) {
            // gmdate только на границе месяца: per-point вызов на рядах
            // в миллионы точек превращает расчёт качества в минуты
            if ($ts >= $nextMonth) {
                $m = gmdate('Y-m', $ts);
                $nextMonth = gmmktime(0, 0, 0, (int)substr($m, 5, 2) + 1, 1, (int)substr($m, 0, 4));
            }
            if (!isset($months[$m])) {
                $months[$m] = ['n' => 0];
            }
            $months[$m]['n']++;
        });
        // ожидаемое число точек в месяце — из объединения интервалов файлов
        $intervals = [];
        foreach ($files as $f) {
            if ($f['ts_from'] !== null && $f['ts_to'] !== null) {
                $intervals[] = [(int)$f['ts_from'], (int)$f['ts_to']];
            }
        }
        usort($intervals, fn($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($intervals as $iv) {
            if ($merged && $iv[0] <= end($merged)[1] + $this->cadence * 2) {
                $last = &$merged[count($merged) - 1];
                $last[1] = max($last[1], $iv[1]);
                unset($last);
            } else {
                $merged[] = $iv;
            }
        }
        $expect = [];
        foreach ($merged as $iv) {
            $cur = $iv[0];
            while ($cur <= $iv[1]) {
                $m = gmdate('Y-m', $cur);
                $monthEnd = gmmktime(0, 0, 0, (int)substr($m, 5, 2) + 1, 1, (int)substr($m, 0, 4)) - 1;
                $segEnd = min($iv[1], $monthEnd);
                $expect[$m] = ($expect[$m] ?? 0) + intdiv($segEnd - $cur, $this->cadence) + 1;
                $cur = $segEnd + 1;
            }
        }
        ksort($months);
        $completeness = [];
        foreach ($months as $m => $a) {
            $e = $expect[$m] ?? $a['n'];
            $completeness[] = ['month' => $m, 'points' => $a['n'], 'expected' => $e,
                               'pct' => $e > 0 ? round(min(100, $a['n'] * 100 / $e), 1) : 0];
        }
        $gaps = (new GapDetector($this->cadence))->detect($files);
        $hist = ['1' => 0, '2-6' => 0, '7-60' => 0, '61+' => 0];
        foreach ($gaps as $g) {
            if ($g['missing_points'] <= 1) {
                $hist['1']++;
            } elseif ($g['missing_points'] <= 6) {
                $hist['2-6']++;
            } elseif ($g['missing_points'] <= 60) {
                $hist['7-60']++;
            } else {
                $hist['61+']++;
            }
        }
        return ['completeness' => $completeness,
                'gaps_total' => count($gaps),
                'gaps_missing_points' => array_sum(array_column($gaps, 'missing_points')),
                'gap_histogram' => $hist] + $extras;
    }
}
