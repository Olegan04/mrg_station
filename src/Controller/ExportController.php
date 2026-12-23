<?php

namespace App\Controller;

use App\Repository\StationRepository;
use App\Service\CsvExporter;
use App\Service\TimeRange;

class ExportController
{
    private const TZ = ['utc' => 0, 'msk' => 3 * 3600];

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
        $from = TimeRange::parse($_GET['from'] ?? '', $_GET['from_time'] ?? '');
        $to = TimeRange::parse($_GET['to'] ?? '', $_GET['to_time'] ?? '', true);
        // период не выходит за покрытие станции (в UI даты ограничены min/max)
        if ($from !== null && $station['first_data_at'] !== null) {
            $from = max($from, (int)$station['first_data_at']);
        }
        if ($to !== null && $station['last_data_at'] !== null) {
            $to = min($to, (int)$station['last_data_at']);
        }
        if ($from !== null && $to !== null && $from > $to) {
            http_response_code(400);
            echo 'Некорректный период: начало больше конца';
            return;
        }
        $tzKey = strtolower((string)($_GET['tz'] ?? 'utc'));
        if (!isset(self::TZ[$tzKey])) {
            $tzKey = 'utc';
        }
        $fill = filter_var($_GET['fill'] ?? '0', FILTER_VALIDATE_BOOLEAN);
        $maxGap = min(1000, max(1, (int)($_GET['max_gap'] ?? CsvExporter::DEFAULT_MAX_GAP)));

        $files = $this->stations->filesOf((int)$station['id'], $from, $to);
        if (!$files) {
            // после миграции нормализации времени ts файлов сброшены до перечитывания
            // синком: строки есть, но в период не попадают — это не «нет данных»
            if ($this->stations->countUnparsed((int)$station['id']) > 0) {
                http_response_code(503);
                echo 'Данные станции ещё перечитываются синхронизатором. Повторите после завершения синка (docker compose logs -f sync).';
                return;
            }
            http_response_code(404);
            echo 'Нет данных за выбранный период';
            return;
        }
        $name = sprintf('%s_%s_%s%s%s.csv', $serial,
            $from !== null ? gmdate('Ymd_Hi', $from) : 'start',
            $to !== null ? gmdate('Ymd_Hi', $to) : 'now',
            $tzKey !== 'utc' ? '_' . $tzKey : '',
            $fill ? '_filled' : '');
        (new CsvExporter())->download($files, $from, $to, $name, self::TZ[$tzKey], $fill, $maxGap);
    }
}
