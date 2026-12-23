<?php

namespace App\Service\Parser;

/**
 * Выбор парсера по формату файла и общие параметры форматов.
 */
class ParserFactory
{
    /** @return array{parser:ParserInterface, cadence:int} */
    public static function for(string $format): array
    {
        switch (strtolower($format)) {
            case 'gr1':
                return ['parser' => new Gr1Parser(), 'cadence' => 1];
            case 'gr2':
            default:
                return ['parser' => new Gr2Parser(), 'cadence' => 10];
        }
    }

    /**
     * Фактический шаг ряда — медиана положительных интервалов между
     * первыми записями (у .gr1 встречается и 1 с, и 60 с). 0 — не определён.
     */
    public static function cadenceFromRecords(array $records): int
    {
        $deltas = [];
        $lim = min(count($records), 33);
        for ($i = 1; $i < $lim; $i++) {
            $d = $records[$i]['ts'] - $records[$i - 1]['ts'];
            if ($d > 0) {
                $deltas[] = $d;
            }
        }
        if (!$deltas) {
            return 0;
        }
        sort($deltas);
        return $deltas[intdiv(count($deltas), 2)];
    }
}
