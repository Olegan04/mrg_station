<?php

namespace App\Service\Parser;

/**
 * Разбор ini-файла станции <SERIAL>.txt:
 * секции [MGR Parameters], [mgr.conf], [sch.conf], [freq.conf], [modem.conf].
 * @return array{serial:string, sections:array<string,array<string,string>>}
 */
class TxtParser
{
    public function parse(string $path): array
    {
        $serial = '';
        if (preg_match('#^([0-9A-F]{16})\.txt$#i', basename($path), $m)) {
            $serial = strtoupper($m[1]);
        }
        $sections = [];
        $cur = '';
        foreach (preg_split('/\r\n|\r|\n/', (string)@file_get_contents($path)) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === ';') {
                continue;
            }
            if (preg_match('#^\[(.+)\]$#', $line, $m)) {
                $cur = $m[1];
                $sections[$cur] = $sections[$cur] ?? [];
                continue;
            }
            $parts = explode('=', $line, 2);
            if (count($parts) === 2) {
                $sections[$cur][trim($parts[0])] = trim($parts[1]);
            }
        }
        return ['serial' => $serial, 'sections' => $sections];
    }
}
