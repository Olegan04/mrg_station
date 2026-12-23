<?php

namespace App\Service;

use App\Service\Parser\ParserFactory;

/**
 * Потоковая генерация ряда данных за период + восстановление пропусков.
 * Последовательно читает файлы станции (.gr1 и/или .gr2), попадающие
 * в период, и пишет строки в output.
 *
 * Дедупликация: если файлы перекрываются по времени (перезалив, сдвиг
 * часов станции), точки с уже выданным ts пропускаются — каждая метка
 * времени попадает в выдачу ровно один раз.
 *
 * Восстановление (этап 2): между соседними реальными точками A и B, если
 * дыра (число отсутствующих шагов) не превышает maxGapPoints, вставляются
 * линейно интерполированные точки с шагом дискретизации формата файла
 * (gr1 = 1 с, gr2 = 10 с); каждая помечается gap_flag=1. Длинные дыры
 * не заполняются — реальные данные не искажаются. Подход единым проходом
 * покрывает и пропуски внутри файлов, и между ними.
 *
 * $tzOffset — смещение для отображаемого времени в секундах
 * (0 = UTC, 3*3600 = МСК); сырые значения каналов не меняются.
 *
 * writeRow получает [ts(int,UTC), ch1, ch2, gap_flag(0|1)] — форматирование
 * даты делает обёртка download(); этим же стримером пользуются график
 * и аналитика.
 */
class CsvExporter
{
    /** Порог восстановления по умолчанию, точек (gr2: 10 мин, gr1: 1 мин). */
    public const DEFAULT_MAX_GAP = 60;

    /**
     * @param array[] $files записи data_files (format, ts_from, ts_to, local_path), отсортированные
     * @param int|null $from $to unix UTC или null
     * @return int число записанных строк (включая восстановленные)
     */
    public function stream(array $files, ?int $from, ?int $to, callable $writeRow,
                            int $tzOffset = 0, bool $fill = false, ?int $maxGapPoints = null): int
    {
        $maxGap = $maxGapPoints === null ? self::DEFAULT_MAX_GAP : max(0, (int)$maxGapPoints);
        $count = 0;
        $lastTs = null;
        $lastC1 = 0;
        $lastC2 = 0;
        foreach ($files as $f) {
            if (!is_file($f['local_path'])) {
                continue;
            }
            $fmt = ParserFactory::for((string)$f['format']);
            $r = $fmt['parser']->parse($f['local_path'], isset($f['remote_mtime']) ? (string)$f['remote_mtime'] : null);
            if ($r['corrupt']) {
                continue;
            }
            // фактический шаг файла из БД; для строк без него — шаг формата
            $cadence = (int)($f['cadence'] ?? 0) ?: $fmt['cadence'];
            foreach ($r['records'] as $rec) {
                if ($from !== null && $rec['ts'] < $from) {
                    continue;
                }
                if ($to !== null && $rec['ts'] > $to) {
                    continue;
                }
                if ($lastTs !== null && $rec['ts'] <= $lastTs) {
                    continue; // дубль из перекрывающегося файла
                }
                if ($fill && $lastTs !== null && $maxGap > 0) {
                    $missing = intdiv($rec['ts'] - $lastTs, $cadence) - 1;
                    if ($missing > 0 && $missing <= $maxGap) {
                        $den = $missing + 1;
                        for ($k = 1; $k <= $missing; $k++) {
                            $ts = $lastTs + $k * $cadence;
                            $c1 = (int)round($lastC1 + ($rec['ch1'] - $lastC1) * $k / $den);
                            $c2 = (int)round($lastC2 + ($rec['ch2'] - $lastC2) * $k / $den);
                            $writeRow([$ts, $c1, $c2, 1]);
                            $count++;
                        }
                    }
                }
                $lastTs = $rec['ts'];
                $lastC1 = $rec['ch1'];
                $lastC2 = $rec['ch2'];
                $writeRow([$rec['ts'], $rec['ch1'], $rec['ch2'], 0]);
                $count++;
            }
        }
        return $count;
    }

    /** HTTP-ответ с CSV-вложением. */
    public function download(array $files, ?int $from, ?int $to, string $filename,
                             int $tzOffset = 0, bool $fill = false, ?int $maxGapPoints = null): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $off = $tzOffset;
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM для Excel
        fputcsv($out, ['Дата', 'Время', 'ch1', 'ch2', 'gap_flag'], ';');
        $this->stream($files, $from, $to, function (array $row) use ($out, $off) {
            fputcsv($out, [
                gmdate('Y-m-d', $row[0] + $off),
                gmdate('H:i:s', $row[0] + $off),
                $row[1],
                $row[2],
                $row[3],
            ], ';');
        }, 0, $fill, $maxGapPoints);
        fclose($out);
    }
}