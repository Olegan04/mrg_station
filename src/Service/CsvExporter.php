<?php

namespace App\Service;

use App\Service\Parser\Gr2Parser;

/**
 * Потоковая генерация CSV за период: последовательно читает файлы .gr2
 * станции, попадающие в период, и пишет строки в output.
 *
 * Дедупликация: если файлы перекрываются по времени (перезалив, сдвиг
 * часов станции), точки с уже выданным ts пропускаются — каждая метка
 * времени попадает в CSV ровно один раз.
 *
 * $tzOffset — смещение для отображаемого времени в секундах
 * (0 = UTC, 3*3600 = МСК); сырые значения каналов не меняются.
 */
class CsvExporter
{
    /**
     * @param array[] $files записи из data_files (ts_from, ts_to, local_path), отсортированные
     * @param int|null $from $to unix UTC или null
     * @return int число записанных строк
     */
    public function stream(array $files, ?int $from, ?int $to, callable $writeRow, int $tzOffset = 0): int
    {
        $parser = new Gr2Parser();
        $count = 0;
        $lastTs = null;
        foreach ($files as $f) {
            if (!is_file($f['local_path'])) {
                continue;
            }
            $r = $parser->parse($f['local_path']);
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
                    continue; // дубль из перекрывающегося файла
                }
                $lastTs = $rec['ts'];
                $writeRow([
                    gmdate('Y-m-d H:i:s', $rec['ts'] + $tzOffset),
                    $rec['ch1'],
                    $rec['ch2'],
                ]);
                $count++;
            }
        }
        return $count;
    }

    /** HTTP-ответ с вложением. */
    public function download(array $files, ?int $from, ?int $to, string $filename, int $tzOffset = 0): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM для Excel
        fputcsv($out, ['datetime', 'ch1', 'ch2'], ';');
        $this->stream($files, $from, $to, function (array $row) use ($out) {
            fputcsv($out, $row, ';');
        }, $tzOffset);
        fclose($out);
    }
}
