<?php

namespace App\Service;

/**
 * Поиск пропусков в данных станции (этап 2, базовая версия):
 * для каждого файла .gr2 проверяет, что фактический период соответствует
 * ожидаемому (кол-во записей × шаг 10 с), и находит дыры между файлами.
 *
 * @return array[] список пропусков: [from, to, missing_points]
 */
class GapDetector
{
    private int $cadence;

    public function __construct(int $cadenceSeconds = 10)
    {
        $this->cadence = $cadenceSeconds;
    }

    public function detectBetweenFiles(array $files): array
    {
        $gaps = [];
        $prevTo = null;
        foreach ($files as $f) {
            if ($f['ts_from'] === null) {
                continue;
            }
            if ($prevTo !== null) {
                $expectedNext = $prevTo + $this->cadence;
                if ($f['ts_from'] > $expectedNext + $this->cadence) {
                    $gaps[] = [
                        'from' => $expectedNext,
                        'to' => $f['ts_from'],
                        'missing_points' => intdiv($f['ts_from'] - $expectedNext, $this->cadence),
                    ];
                }
            }
            $prevTo = max($prevTo ?? 0, $f['ts_to']);
        }
        return $gaps;
    }
}
