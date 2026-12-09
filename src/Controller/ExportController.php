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
        $from = $this->parseDate($_GET['from'] ?? '');
        $to = $this->parseDate($_GET['to'] ?? '', true);
        if (($from !== null || $to !== null) && $from !== null && $to !== null && $from > $to) {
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
            $from !== null ? gmdate('Ymd', $from) : 'start',
            $to !== null ? gmdate('Ymd', $to) : 'now');
        (new CsvExporter())->download($files, $from, $to, $name);
    }

    private function parseDate(string $s, bool $endOfDay = false): ?int
    {
        if ($s === '' || !preg_match('#^\d{4}-\d{2}-\d{2}$#', $s)) {
            return null;
        }
        $t = strtotime($s . ' UTC');
        if ($endOfDay) {
            $t += 86399;
        }
        return $t === false ? null : (int)$t;
    }
}
