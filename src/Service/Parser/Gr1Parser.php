<?php

namespace App\Service\Parser;

/**
 * Разбор файлов .gr1 (формат GR01):
 *   заголовок 16 байт: магия "GR01" + 8-байтный серийник
 *   записи по 8 байт:  uint32 LE ts (unix + 0x80000000) + 2 канала по uint16 LE
 *   шаг определяется по данным: 1 с (Manval, Кавказ) или 60 с (Хабаровск).
 * Время нормализуется по имени файла (см. TimeNormalizer) — у станций
 * встречается сдвиг RTC (наблюдался ~ +2 года).
 */
class Gr1Parser implements ParserInterface
{
    private const HEADER = 16;
    private const REC = 8;

    public function parse(string $path, ?string $remoteMtime = null): array
    {
        $d = @file_get_contents($path);
        if ($d === false || strlen($d) < self::HEADER) {
            return ['serial' => '', 'records' => [], 'corrupt' => true, 'reason' => 'файл слишком мал'];
        }
        if (substr($d, 0, 4) !== 'GR01') {
            return ['serial' => '', 'records' => [], 'corrupt' => true,
                    'reason' => 'магия ' . substr($d, 0, 4)];
        }
        if (strlen($d) < self::HEADER + self::REC) {
            // файл-заглушка: только заголовок, без записей
            return ['serial' => strtoupper(bin2hex(substr($d, 4, 8))), 'records' => [],
                    'corrupt' => true, 'reason' => 'нет записей (только заголовок)'];
        }
        $serial = strtoupper(bin2hex(substr($d, 4, 8)));

        // Сдвиг времени: из имени файла (…_YYMMDD_HHMMSS.gr1) минус первая запись
        $rawFirst = unpack('V', substr($d, self::HEADER, 4))[1];
        $offset = TimeNormalizer::offsetForFile(basename($path), $rawFirst, $remoteMtime);

        $records = [];
        $n = intdiv(strlen($d) - self::HEADER, self::REC);
        for ($i = 0; $i < $n; $i++) {
            $off = self::HEADER + $i * self::REC;
            $u = unpack('Vts/vc1/vc2', substr($d, $off, self::REC));
            $records[] = [
                'ts'  => $u['ts'] + $offset,
                'ch1' => $u['c1'] & 0xFFFF,   // unpack 'v' уже беззнаковый — на всякий случай
                'ch2' => $u['c2'] & 0xFFFF,
            ];
        }
        return ['serial' => $serial, 'records' => $records, 'corrupt' => false, 'reason' => '',
                'cadence' => ParserFactory::cadenceFromRecords($records)];
    }
}
