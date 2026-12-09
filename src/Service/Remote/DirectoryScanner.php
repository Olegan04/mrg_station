<?php

namespace App\Service\Remote;

/**
 * Рекурсивный обход автоиндекс-каталогов сервера.
 * Возвращает список файлов: [['path' => 'mgr-k/xxx.gr2', 'size' => int, 'mtime' => 'YYYY-MM-DD HH:MM'], ...]
 */
class DirectoryScanner
{
    private RemoteClient $client;
    private array $cfg;
    /** @var string[] */
    private array $log = [];

    public function __construct(RemoteClient $client, array $cfg)
    {
        $this->client = $client;
        $this->cfg = $cfg;
    }

    /** @return array[] */
    public function scan(): array
    {
        $files = [];
        $this->walk('', 0, $files);
        return $files;
    }

    /** @return string[] */
    public function getLog(): array
    {
        return $this->log;
    }

    /** Скачивание файла через клиент (делегирование для SyncService). */
    public function download(string $path, string $localFile): bool
    {
        return $this->client->downloadTo($path, $localFile);
    }

    private function walk(string $dir, int $depth, array &$files): void
    {
        if ($depth > (int)($this->cfg['scan_max_depth'] ?? 4)) {
            return;
        }
        $entries = $this->listDirectory($dir);
        if ($entries === null) {
            $this->log[] = "недоступен/пропущен: /{$dir}";
            return;
        }
        foreach ($entries as $e) {
            $path = $dir === '' ? $e['name'] : $dir . '/' . $e['name'];
            if ($e['is_dir']) {
                if (in_array($e['name'], $this->cfg['scan_exclude'] ?? [], true)) {
                    continue;
                }
                $this->walk($path, $depth + 1, $files);
            } else {
                $files[] = ['path' => $path, 'size' => $e['size'], 'mtime' => $e['mtime']];
            }
        }
    }

    /**
     * Разбор страницы автоиндекса nginx.
     * @return array[]|null null — каталог недоступен (404 и т.п.)
     */
    private function listDirectory(string $dir): ?array
    {
        $r = $this->client->get($dir === '' ? '/' : $dir . '/');
        if ($r['code'] !== 200 || strpos($r['body'], 'Index of') === false) {
            return null;
        }
        // освобождаем тело ответа до разбора: страницы автоиндекса бывают на
        // десятки тысяч строк, экономим память
        $html = $r['body'];
        unset($r);
        $entries = [];
        if (preg_match_all('#<a href="([^"/][^"]*)/">[^<]*</a>\s+(\d{2}-\w{3}-\d{4})#i', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $row) {
                $entries[] = ['name' => rawurldecode($row[1]), 'is_dir' => true, 'size' => 0, 'mtime' => ''];
            }
            unset($m);
        }
        if (preg_match_all('#<a href="([^"/][^"]*)">[^<]*</a>\s+(\d{2}-\w{3}-\d{4})\s+(\d{2}:\d{2})\s+(\d+)#', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $row) {
                $entries[] = [
                    'name'   => rawurldecode($row[1]),
                    'is_dir' => false,
                    'size'   => (int)$row[4],
                    'mtime'  => $this->parseNginxDate($row[2], $row[3]),
                ];
            }
            unset($m);
        }
        unset($html);
        
        return $entries;
    }

    /** "07-Dec-2026" + "04:01" -> "2026-12-07 04:01" */
    private function parseNginxDate(string $d, string $t): string
    {
        $mon = [
            'jan' => '01', 'feb' => '02', 'mar' => '03', 'apr' => '04', 'may' => '05', 'jun' => '06',
            'jul' => '07', 'aug' => '08', 'sep' => '09', 'oct' => '10', 'nov' => '11', 'dec' => '12',
        ];
        if (!preg_match('#^(\d{2})-(\w{3})-(\d{4})$#', $d, $m)) {
            return '';
        }
        $mm = $mon[strtolower($m[2])] ?? '01';
        return "{$m[3]}-{$mm}-{$m[1]} {$t}";
    }
}
