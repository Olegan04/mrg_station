<?php

namespace App\Service\Parser;

/**
 * Результат разбора файла данных.
 * ts нормализованы (с учётом сдвига часов станции), unix UTC.
 */
interface ParserInterface
{
    /**
     * @return array{serial:string, records:array<int,array{ts:int,ch1:int,ch2:int}>, corrupt:bool, reason:string}
     */
    public function parse(string $path): array;
}
