<?php

namespace App\Controller;

use App\Repository\StationRepository;
use App\Service\CsvExporter;
use App\Service\TimeRange;

class ExportController
{
    private const TZ = ['utc' => 0, 'msk' => 3 * 3600];

    private const MESSAGES = [
        'invalid' => 'Некорректный период: начало больше конца',
        'pending' => 'Данных ещё нет — дождитесь загрузки и повторите попытку позже.',
        'empty' => 'Нет данных за выбранный период',
    ];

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
        $invalid = $from !== null && $to !== null && $from > $to;
        $files = $invalid ? [] : $this->stations->filesOf((int)$station['id'], $from, $to);
        $state = 'ready';
        if ($invalid) {
            $state = 'invalid';
        } elseif (!$files) {
            // ts файлов сброшены до перечитывания синком, либо файлы ещё не
            // скачаны: данные появятся позже — это не «нет данных за период»
            $state = ($this->stations->countUnparsed((int)$station['id']) > 0
                || !$this->stations->filesOf((int)$station['id'])) ? 'pending' : 'empty';
        }
        // лёгкая проверка для UI: всплывающее окно вместо перехода на страницу ошибки
        if (isset($_GET['check'])) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['state' => $state, 'message' => self::MESSAGES[$state] ?? ''], JSON_UNESCAPED_UNICODE);
            return;
        }
        if ($state !== 'ready') {
            http_response_code(['invalid' => 400, 'pending' => 503, 'empty' => 404][$state]);
            echo self::MESSAGES[$state];
            return;
        }
        $tzKey = strtolower((string)($_GET['tz'] ?? 'utc'));
        if (!isset(self::TZ[$tzKey])) {
            $tzKey = 'utc';
        }
        $fill = filter_var($_GET['fill'] ?? '0', FILTER_VALIDATE_BOOLEAN);
        $maxGap = min(1000, max(1, (int)($_GET['max_gap'] ?? CsvExporter::DEFAULT_MAX_GAP)));
        $name = sprintf('%s_%s_%s%s%s.csv', $serial,
            $from !== null ? gmdate('Ymd_Hi', $from) : 'start',
            $to !== null ? gmdate('Ymd_Hi', $to) : 'now',
            $tzKey !== 'utc' ? '_' . $tzKey : '',
            $fill ? '_filled' : '');
        (new CsvExporter())->download($files, $from, $to, $name, self::TZ[$tzKey], $fill, $maxGap);
    }
}
