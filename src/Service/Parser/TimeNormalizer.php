<?php

namespace App\Service\Parser;

/**
 * Нормализация времени станций.
 * RTC станций бывает не синхронизирован (наблюдался сдвиг ~ +2 года),
 * поэтому сдвиг вычисляется по дате в имени файла SERIAL_<6 цифр>_HHMMSS.grN.
 * Формат даты в имени различается по парку: YYMMDD (.gr2, .gr1 Manval)
 * и DDMMYY (.gr1 старого парка, напр. Хабаровск). Верная интерпретация —
 * ближайшая к сырому времени первой записи: ошибка RTC — годы,
 * а перепутанный формат уводит дату на десятилетия.
 * Сдвиг считается константой внутри одного файла.
 */
class TimeNormalizer
{
    /** Смещение, которое firmware кладёт в ts (unix + 0x80000000). */
    public const FIRMWARE_OFFSET = 0x80000000;

    /**
     * Секундный сдвиг для файла: nominal(имя файла) - raw первая запись.
     * Если имя не разбирается — только firmware-смещение.
     */
    public static function offsetForFile(string $basename, int $rawFirstTs): int
    {
        $nominal = self::tsFromFilename($basename, $rawFirstTs);
        if ($nominal === null) {
            return -self::FIRMWARE_OFFSET;
        }
        return $nominal - $rawFirstTs;
    }

    /**
     * Дата из имени файла -> unix ts или null.
     * С $rawFirstTs выбирает между YYMMDD и DDMMYY по близости к сырому
     * времени (невозможные даты отбрасываются); без него — YYMMDD.
     */
    public static function tsFromFilename(string $basename, ?int $rawFirstTs = null): ?int
    {
        if (!preg_match('#_(\d{6})_(\d{6})\.gr\d$#i', $basename, $m)) {
            return null;
        }
        $h = (int)substr($m[2], 0, 2);
        $mi = (int)substr($m[2], 2, 2);
        $s = (int)substr($m[2], 4, 2);
        $a = (int)substr($m[1], 0, 2);
        $b = (int)substr($m[1], 2, 2);
        $c = (int)substr($m[1], 4, 2);
        $variants = [[2000 + $a, $b, $c], [2000 + $c, $b, $a]]; // YYMMDD, DDMMYY
        $rawUnix = $rawFirstTs === null ? null : $rawFirstTs - self::FIRMWARE_OFFSET;
        $best = null;
        $bestDiff = PHP_INT_MAX;
        foreach ($variants as $i => [$y, $mo, $d]) {
            if (!checkdate($mo, $d, $y)) {
                continue;
            }
            $ts = gmmktime($h, $mi, $s, $mo, $d, $y);
            if ($ts === false) {
                continue;
            }
            $diff = $rawUnix === null ? $i : abs($ts - $rawUnix);
            if ($diff < $bestDiff) {
                $bestDiff = $diff;
                $best = $ts;
            }
        }
        return $best;
    }
}