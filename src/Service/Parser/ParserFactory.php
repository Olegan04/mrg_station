<?php

namespace App\Service\Parser;

/**
 * Выбор парсера по формату файла и общие параметры форматов.
 */
class ParserFactory
{
    /** @return array{parser:ParserInterface, cadence:int} */
    public static function for(string $format): array
    {
        switch (strtolower($format)) {
            case 'gr1':
                return ['parser' => new Gr1Parser(), 'cadence' => 1];
            case 'gr2':
            default:
                return ['parser' => new Gr2Parser(), 'cadence' => 10];
        }
    }
}
