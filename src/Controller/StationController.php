<?php

namespace App\Controller;

use App\Repository\StationRepository;
use App\Service\CsvExporter;
use App\Service\GapDetector;
use App\Service\Parser\ParserFactory;
use App\Service\Parser\RuTranslator;
use App\Service\RegionSummary;

class StationController
{
    private StationRepository $stations;
    private array $cfg;

    public function __construct(StationRepository $stations, array $stationsCfg)
    {
        $this->stations = $stations;
        $this->cfg = $stationsCfg;
    }

    /** Главная: только регионы (карточки) + поиск по серийнику. */
    public function home(): void
    {
        $q = trim((string)($_GET['q'] ?? ''));
        $rows = $this->stations->findAll();
        $regions = [];
        foreach ($rows as $r) {
            $code = $r['region_code'] ?: 'unknown';
            if (!isset($regions[$code])) {
                $regions[$code] = [
                    'code'  => $code,
                    'title' => $this->regionTitle($code),
                    'stations' => 0,
                    'live' => 0,
                    'last_data_at' => 0,
                    'serials' => [],
                ];
            }
            $regions[$code]['stations']++;
            $regions[$code]['serials'][] = $r['serial'];
            if ($this->isLive($r)) {
                $regions[$code]['live']++;
            }
            $regions[$code]['last_data_at'] = max($regions[$code]['last_data_at'], (int)($r['last_seen_at'] ?? 0));
        }
        // поиск: фильтруем регионы по серийникам станций и названию региона
        $direct = null;
        if ($q !== '') {
            if (preg_match('#^[0-9A-Fa-f]{16}$#', $q) && $this->stations->findBySerial(strtoupper($q))) {
                $direct = strtoupper($q);
            }
            $needle = '/' . preg_quote($q, '/') . '/i';
            $regions = array_filter($regions, fn($g) =>
                preg_match($needle, implode(' ', $g['serials'])) ||
                preg_match($needle, $g['title']));
        }
        uasort($regions, fn($a, $b) => strcasecmp($a['title'], $b['title']));
        $this->render('home', ['regions' => $regions, 'q' => $q, 'direct' => $direct], 'Регионы');
    }

    /** Страница региона: список станций (городов). */
    public function region(string $code): void
    {
        $code = strtolower($code);
        $rows = array_filter($this->stations->findAll(), fn($r) => ($r['region_code'] ?: 'unknown') === $code);
        if (!$rows) {
            http_response_code(404);
            echo 'Регион не найден';
            return;
        }
        foreach ($rows as &$r) {
            $r['title'] = $this->cfg['serial_titles'][$r['serial']] ?? $this->cityTitle($code, $r['serial']);
            $r['is_live'] = $this->isLive($r);
        }
        unset($r);
        usort($rows, fn($a, $b) => strcasecmp($a['title'], $b['title']));
        // операционная сводка из метаданных файлов (без парсинга): свежесть,
        // полнота и пропуски последних 30 дней от сегодня, покрытие по месяцам
        $now = time();
        $summary = [];
        $filesBySerial = [];
        $floor = 0;
        $anchor = 0;
        foreach ($rows as $r) {
            $files = $this->stations->filesOf((int)$r['id']);
            $cadence = $files
                ? ((int)$files[0]['cadence'] ?: ParserFactory::for(strtolower((string)$files[0]['format']))['cadence'])
                : 10;
            $summary[$r['serial']] = RegionSummary::forStation($files, $cadence, $now);
            $filesBySerial[$r['serial']] = [$files, $cadence];
            foreach ($files as $f) {
                if ($f['ts_from'] !== null) {
                    $floor = $floor === 0 ? (int)$f['ts_from'] : min($floor, (int)$f['ts_from']);
                }
                if ($f['ts_to'] !== null) {
                    $anchor = max($anchor, (int)$f['ts_to']);
                }
            }
        }
        // timeline от покрытия региона, а не от сегодня: у замороженных парков
        // календарные месяцы «от сегодня» всегда пустые
        $buckets = RegionSummary::buckets($floor, $anchor);
        $coverage = [];
        foreach ($filesBySerial as $serial => [$files, $cadence]) {
            $coverage[$serial] = RegionSummary::coverage($files, $cadence, $buckets);
        }
        $this->render('region', [
            'regionTitle' => $this->regionTitle($code),
            'regionCode' => $code,
            'rows' => $rows,
            'summary' => $summary,
            'coverage' => $coverage,
            'buckets' => $buckets,
        ], $this->regionTitle($code), [$this->regionTitle($code) => null]);
    }

    /** Страница станции. */
    public function station(string $serial): void
    {
        $station = $this->stations->findBySerial($serial);
        if (!$station) {
            http_response_code(404);
            echo 'Станция не найдена. Сначала выполните синхронизацию (bin/sync.php).';
            return;
        }
        $station['region_title'] = $this->regionTitle($station['region_code'] ?: 'unknown');
        $station['title'] = $this->cfg['serial_titles'][$serial]
            ?? $this->cityTitle($station['region_code'] ?: 'unknown', $serial);
        $params = json_decode($station['params_json'] ?: '{}', true) ?: [];
        // перевод секций и параметров на русский (оригинал — в подсказке)
        $paramsView = [];
        foreach ($params as $section => $kv) {
            $rows = [];
            foreach ($kv as $k => $v) {
                $rows[] = [
                    'ru'  => RuTranslator::key((string)$k),
                    'orig'=> (string)$k,
                    'val' => (string)$v,
                ];
            }
            $paramsView[] = [
                'title' => RuTranslator::section($section),
                'orig'  => $section,
                'rows'  => $rows,
            ];
        }

        $files = $this->stations->filesOf((int)$station['id']);
        // шаг для поиска пропусков — фактический из БД, иначе шаг формата
        $cadence = $files
            ? ((int)$files[0]['cadence'] ?: ParserFactory::for(strtolower((string)$files[0]['format']))['cadence'])
            : 10;
        $gaps = (new GapDetector($cadence))->detect($files);
        // сколько пропусков попадает под порог восстановления
        $maxGap = CsvExporter::DEFAULT_MAX_GAP;
        $fillable = array_values(array_filter($gaps, fn($g) => $g['missing_points'] <= $maxGap));
        $fillablePoints = array_sum(array_column($fillable, 'missing_points'));

        $this->render('station', [
            'station' => $station,
            'params'  => $paramsView,
            'files'   => $files,
            'gaps'    => $gaps,
            'cadence' => $cadence,
            'maxGap'  => $maxGap,
            'fillableCount' => count($fillable),
            'fillablePoints' => $fillablePoints,
            'unparsed' => $this->stations->countUnparsed((int)$station['id']),
            'from'    => $station['first_data_at'],
            'to'      => $station['last_data_at'],
        ], $station['title'], [
            $station['region_title'] => '/region/' . $station['region_code'],
            $station['title'] => null,
        ]);
    }

    /** Название станции по каталогу региона (город/пункт, если известен подкаталог). */
    private function cityTitle(string $regionCode, string $serial): string
    {
        return 'Станция ' . $serial;
    }

    /**
     * Станция жива, если за последние 7 дней на сервер загружался её файл
     * (last_seen_at из remote_mtime; не зависит от сбитых часов станции).
     */
    private function isLive(array $station): bool
    {
        return !empty($station['last_seen_at']) && (time() - (int)$station['last_seen_at']) < 7 * 86400;
    }

    private function regionTitle(string $code): string
    {
        foreach ($this->cfg['regions'] as $dir => $r) {
            if (strtolower($dir) === $code) {
                return $r['title'];
            }
        }
        return $code !== '' && $code !== 'unknown' ? $code : 'Без региона';
    }

    private function render(string $tpl, array $vars, string $pageTitle, array $breadcrumb = []): void
    {
        extract($vars, EXTR_SKIP);
        $pageTitle = $pageTitle . ' · Данные станций MGR';
        require __DIR__ . '/../../templates/layout_top.php';
        require __DIR__ . '/../../templates/' . $tpl . '.php';
        require __DIR__ . '/../../templates/layout_bottom.php';
    }
}
