<?php

namespace App\Service\Parser;

/**
 * Нормализация времени станций.
 * RTC станций бывает не синхронизирован (наблюдался сдвиг ~ +2 года),
 * поэтому сдвиг вычисляется по дате в имени файла: SERIAL_YYMMDD_HHMMSS.grN.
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
        $nominal = self::tsFromFilename($basename);
        if ($nominal === null) {
            return -self::FIRMWARE_OFFSET;
        }
        return $nominal - $rawFirstTs;
    }

    /** Имя SERIAL_YYMMDD_HHMMSS.grN -> unix ts или null. */
    public static function tsFromFilename(string $basename): ?int
    {
        if (!preg_match('#_(\d{6})_(\d{6})\.gr\d$#i', $basename, $m)) {
            return null;
        }
        $y = 2000 + (int)substr($m[1], 0, 2);
        $ts = gmmktime(
            (int)substr($m[2], 0, 2), (int)substr($m[2], 2, 2), (int)substr($m[2], 4, 2),
            (int)substr($m[1], 2, 2), (int)substr($m[1], 4, 2), $y
        );
        return $ts === false ? null : $ts;
    }
}
