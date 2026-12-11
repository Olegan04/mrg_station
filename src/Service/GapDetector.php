<?php

namespace App\Service;

/**
 * Поиск пропусков в данных станции (базовая версия этапа 2):
 *  - "between" — дыры между файлами (следующий файл начинается позже,
 *    чем ожидалось по шагу дискретизации);
 *  - "inside" — прореженность внутри файла: фактический период больше,
 *    чем (record_count - 1) * шаг.
 *
 * @return array[] список: [type, from, to, missing_points]
 */
class GapDetector
{
    private int $cadence;

    public function __construct(int $cadenceSeconds = 10)
    {
        $this->cadence = $cadenceSeconds;
    }

    public function detect(array $files): array
    {
        $gaps = [];
        $prevTo = null;
        foreach ($files as $f) {
            if ($f['ts_from'] === null || $f['ts_to'] === null) {
                continue;
            }
            if ($prevTo !== null) {
                $expectedNext = $prevTo + $this->cadence;
                if ($f['ts_from'] > $expectedNext + $this->cadence) {
                    $gaps[] = [
                        'type' => 'between',
                        'from' => $expectedNext,
                        'to' => $f['ts_from'],
                        'missing_points' => intdiv($f['ts_from'] - $expectedNext, $this->cadence),
                    ];
                }
            }
            $rc = (int)($f['record_count'] ?? 0);
            if ($rc > 1) {
                $expected = ($rc - 1) * $this->cadence;
                $actual = $f['ts_to'] - $f['ts_from'];
                if ($actual > $expected + $this->cadence) {
                    $missing = intdiv($actual, $this->cadence) + 1 - $rc;
                    if ($missing > 0) {
                        $gaps[] = [
                            'type' => 'inside',
                            'from' => $f['ts_from'],
                            'to' => $f['ts_to'],
                            'missing_points' => $missing,
                        ];
                    }
                }
            }
            $prevTo = max($prevTo ?? 0, $f['ts_to']);
        }
        usort($gaps, fn($a, $b) => $a['from'] <=> $b['from']);
        return $gaps;
    }
}
