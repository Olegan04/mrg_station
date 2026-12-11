<?php

namespace App\Controller;

use App\Repository\StationRepository;
use App\Service\CsvExporter;

class ExportController
{
    private StationRepository $stations;

    public function __construct(StationRepository $stations)
    {
        $this->stations = $stations;
    }

    public function export(string $serial): void
    {
        $station = $this->stations->findBySerial($serial);
        if (!$station) {
            http_response_code(404);
            echo 'Станция не найдена';
            return;
        }
        $from = $this->parseDateTime($_GET['from'] ?? '', $_GET['from_time'] ?? '');
        $to = $this->parseDateTime($_GET['to'] ?? '', $_GET['to_time'] ?? '', true);
        if ($from !== null && $to !== null && $from > $to) {
            http_response_code(400);
            echo 'Некорректный период: начало больше конца';
            return;
        }
        $files = $this->stations->filesOf((int)$station['id'], $from, $to);
        if (!$files) {
            http_response_code(404);
            echo 'Нет данных за выбранный период';
            return;
        }
        $name = sprintf('%s_%s_%s.csv', $serial,
            $from !== null ? gmdate('Ymd_Hi', $from) : 'start',
            $to !== null ? gmdate('Ymd_Hi', $to) : 'now');
        (new CsvExporter())->download($files, $from, $to, $name);
    }

    /**
     * Разбор даты + необязательного времени (HH:MM) в unix UTC.
     * Без времени: from -> 00:00, to -> 23:59:59 (конец дня).
     */
    private function parseDateTime(string $date, string $time, bool $endOfDay = false): ?int
    {
        if ($date === '' || !preg_match('#^\d{4}-\d{2}-\d{2}$#', $date)) {
            return null;
        }
        $h = 0;
        $m = 0;
        $hasTime = $time !== '' && preg_match('#^(\d{1,2}):(\d{2})$#', $time, $tm);
        if ($hasTime) {
            $h = (int)$tm[1];
            $m = (int)$tm[2];
            if ($h > 23 || $m > 59) {
                $hasTime = false;
                $h = 0;
                $m = 0;
            }
        }
        $t = strtotime(sprintf('%s %02d:%02d UTC', $date, $h, $m));
        if ($t === false) {
            return null;
        }
        // время не указано у "по" — берём конец дня
        if ($endOfDay && !$hasTime) {
            $t += 86399;
        }
        return (int)$t;
    }
}
