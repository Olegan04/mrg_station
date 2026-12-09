<?php

namespace App\Controller;

use App\Repository\StationRepository;
use App\Service\GapDetector;

class StationController
{
    private StationRepository $stations;
    private array $cfg;

    public function __construct(StationRepository $stations, array $stationsCfg)
    {
        $this->stations = $stations;
        $this->cfg = $stationsCfg;
    }

    /** Главная: только регионы (карточки). */
    public function home(): void
    {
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
                ];
            }
            $regions[$code]['stations']++;
            if ($r['last_data_at'] && (time() - $r['last_data_at']) < 7 * 86400) {
                $regions[$code]['live']++;
            }
            $regions[$code]['last_data_at'] = max($regions[$code]['last_data_at'], (int)($r['last_data_at'] ?? 0));
        }
        uasort($regions, fn($a, $b) => strcasecmp($a['title'], $b['title']));
        $this->render('home', ['regions' => $regions], 'Регионы');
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
            $r['is_live'] = $r['last_data_at'] && (time() - $r['last_data_at']) < 7 * 86400;
        }
        unset($r);
        usort($rows, fn($a, $b) => strcasecmp($a['title'], $b['title']));
        $this->render('region', [
            'regionTitle' => $this->regionTitle($code),
            'regionCode' => $code,
            'rows' => $rows,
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

        $files = $this->stations->filesOf((int)$station['id']);
        $gaps = (new GapDetector(10))->detectBetweenFiles($files);

        $this->render('station', [
            'station' => $station,
            'params'  => $params,
            'files'   => $files,
            'gaps'    => $gaps,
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
