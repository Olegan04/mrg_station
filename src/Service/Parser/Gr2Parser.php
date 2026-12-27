<?php

namespace App\Service\Parser;

/**
 * Разбор файлов .gr2 (формат GR02):
 *   заголовок 24 байта: магия "GR02" + 8-байтный серийник + 12 служебных байт
 *   записи по 12 байт:  uint32 LE ts (unix + 0x80000000) + 8 байт данных
 *   шаг обычно 10 секунд (уточняется по данным), файл ~ 4 часа.
 * Время нормализуется по имени файла (см. TimeNormalizer) — у станций
 * встречается сдвиг RTC (~ +2 года).
 *
 * Примечание: разбивка 8 байт данных на каналы неоднозначна; в качестве
 * ch1/ch2 берутся uint32 из первой и второй половины, сырые байты — в data_hex.
 */
class Gr2Parser implements ParserInterface
{
    private const HEADER = 24;
    private const REC = 12;

    public function parse(string $path, ?string $remoteMtime = null): array
    {
        $d = @file_get_contents($path);
        if ($d === false || strlen($d) < self::HEADER) {
            return ['serial' => '', 'records' => [], 'corrupt' => true, 'reason' => 'файл слишком мал'];
        }
        if (substr($d, 0, 4) !== 'GR02') {
            return ['serial' => '', 'records' => [], 'corrupt' => true,
                    'reason' => 'магия ' . substr($d, 0, 4)];
        }
        if (strlen($d) < self::HEADER + self::REC) {
            // файл-заглушка: только заголовок, без записей
            return ['serial' => strtoupper(bin2hex(substr($d, 4, 8))), 'records' => [],
                    'corrupt' => true, 'reason' => 'нет записей (только заголовок)'];
        }
        $serial = strtoupper(bin2hex(substr($d, 4, 8)));

        // Сдвиг времени: из имени файла (…_YYMMDD_HHMMSS.gr2) минус первая запись
        $rawFirst = unpack('V', substr($d, self::HEADER, 4))[1];
        $offset = TimeNormalizer::offsetForFile(basename($path), $rawFirst, $remoteMtime);

        $records = [];
        // правдоподобный коридор вокруг первой записи: скачки RTC внутри файла
        // (сброс часов в 1900/1968/… или прыжок в будущее) — мусор; верхняя
        // граница дополнительно ограничена временем загрузки на сервер
        $first = $rawFirst + $offset;
        $lo = $first - 86400;
        $hi = min($first + 40 * 86400, TimeNormalizer::cutoff($remoteMtime));
        $n = intdiv(strlen($d) - self::HEADER, self::REC);
        for ($i = 0; $i < $n; $i++) {
            $off = self::HEADER + $i * self::REC;
            $u = unpack('Vts/Vc1/Vc2', substr($d, $off, self::REC));
            $ts = $u['ts'] + $offset;
            if ($ts < $lo || $ts > $hi) {
                continue; // сбитые часы станции: запись вне коридора файла
            }
            $records[] = [
                'ts'  => $ts,
                'ch1' => $u['c1'],
                'ch2' => $u['c2'],
            ];
        }
        if (!$records && $n > 0) {
            return ['serial' => $serial, 'records' => [], 'corrupt' => true,
                    'reason' => 'все записи с недостоверными метками времени', 'cadence' => 0];
        }
        return ['serial' => $serial, 'records' => $records, 'corrupt' => false, 'reason' => '',
                'cadence' => ParserFactory::cadenceFromRecords($records)];
    }
}
