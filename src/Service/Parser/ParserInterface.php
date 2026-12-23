<?php

namespace App\Service\Parser;

/**
 * Результат разбора файла данных.
 * ts нормализованы (с учётом сдвига часов станции), unix UTC.
 */
interface ParserInterface
{
    /**
     * cadence — фактический шаг ряда в секундах (0, если не определён).
     * @return array{serial:string, records:array<int,array{ts:int,ch1:int,ch2:int}>, corrupt:bool, reason:string, cadence?:int}
     */
    public function parse(string $path): array;
}
