<?php

namespace App\Service;

/**
 * Разбор границ периода из HTTP-параметров: дата YYYY-MM-DD +
 * необязательное время HH:MM. Без времени: "с" -> 00:00, "по" -> 23:59:59.
 */
class TimeRange
{
    public static function parse(string $date, string $time = '', bool $endOfDay = false): ?int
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
        if ($endOfDay && !$hasTime) {
            $t += 86399;
        }
        return (int)$t;
    }
}
