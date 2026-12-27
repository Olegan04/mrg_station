<?php

namespace App\Service\Parser;

/**
 * Нормализация времени станций.
 * RTC станций бывает не синхронизирован (наблюдался сдвиг ~ +2 года,
 * у части станций часы сброшены), поэтому сдвиг вычисляется по дате
 * в имени файла SERIAL_<6 цифр>_HHMMSS.grN.
 * Формат даты в имени различается по парку: YYMMDD (.gr2, .gr1 Manval)
 * и DDMMYY (.gr1 старого парка, напр. Хабаровск). Верная интерпретация —
 * ближайшая к опорному времени: времени загрузки файла на сервер
 * (remote_mtime, не зависит от часов станции), иначе — к сырому времени
 * первой записи. Ошибка RTC — годы, перепутанный формат — десятилетия.
 * Сдвиг считается константой внутри одного файла.
 */
class TimeNormalizer
{
    /** Смещение, которое firmware кладёт в ts (unix + 0x80000000). */
    public const FIRMWARE_OFFSET = 0x80000000;

    /** Допуск на расхождение часов сервера и станции при проверке «будущего». */
    public const FUTURE_TOLERANCE = 86400;

    /**
     * Секундный сдвиг для файла: nominal(имя файла) - raw первая запись.
     * Если имя не разбирается — только firmware-смещение.
     * Имя файла берётся из часов станции: если оно (или сырое время) позже
     * времени загрузки на сервер, часы врут — якорим по времени загрузки.
     */
    public static function offsetForFile(string $basename, int $rawFirstTs, ?string $remoteMtime = null): int
    {
        $nominal = self::tsFromFilename($basename, $rawFirstTs, $remoteMtime);
        $offset = $nominal === null ? -self::FIRMWARE_OFFSET : $nominal - $rawFirstTs;
        $mt = self::mtimeUnix($remoteMtime);
        if ($mt !== null && $rawFirstTs + $offset > $mt + self::FUTURE_TOLERANCE) {
            return $mt - $rawFirstTs;
        }
        return $offset;
    }

    /**
     * Граница «будущего»: записи позже неё — сбитые часы станции.
     * Опора — время загрузки файла на сервер (не зависит от часов станции),
     * иначе текущее время.
     */
    public static function cutoff(?string $remoteMtime = null): int
    {
        $mt = self::mtimeUnix($remoteMtime);
        return ($mt ?? time()) + self::FUTURE_TOLERANCE;
    }

    /**
     * Дата из имени файла -> unix ts или null.
     * Выбирает между YYMMDD и DDMMYY по близости к опорному времени
     * (remote_mtime 'YYYY-MM-DD HH:MM', иначе сырое время первой записи);
     * невозможные даты отбрасываются. Без опоры — YYMMDD.
     */
    public static function tsFromFilename(string $basename, ?int $rawFirstTs = null, ?string $remoteMtime = null): ?int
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
        $ref = self::mtimeUnix($remoteMtime);
        if ($ref === null && $rawFirstTs !== null) {
            $ref = $rawFirstTs - self::FIRMWARE_OFFSET;
        }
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
            $diff = $ref === null ? $i : abs($ts - $ref);
            if ($diff < $bestDiff) {
                $bestDiff = $diff;
                $best = $ts;
            }
        }
        return $best;
    }

    /** 'YYYY-MM-DD HH:MM' (UTC, из листинга сервера) -> unix ts или null. */
    private static function mtimeUnix(?string $mtime): ?int
    {
        if ($mtime === null || !preg_match('#^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$#', $mtime, $m)) {
            return null;
        }
        $ts = gmmktime((int)$m[4], (int)$m[5], 0, (int)$m[2], (int)$m[3], (int)$m[1]);
        return $ts === false ? null : $ts;
    }
}