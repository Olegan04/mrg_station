<?php

/**
 * Карта "каталог сервера -> регион с нормальным названием".
 * Ключи сравниваются без учёта регистра с именами каталогов на сервере.
 * Для станций из неизвестных каталогов названием служит серийник.
 */

return [
    'regions' => [
        'China'        => ['title' => 'Китай',            'stations' => ['cn1' => 'Китай, станция CN1', 'cn2' => 'Китай, станция CN2', 'cn3' => 'Китай, станция CN3']],
        'Crimea'       => ['title' => 'Крым',             'stations' => []],
        'ECROPR'       => ['title' => 'ЕКРОПР (z1–z5)',   'stations' => []],
        'Kazakhstan'   => ['title' => 'Казахстан',        'stations' => []],
        'buriatia'     => ['title' => 'Бурятия',          'stations' => ['ulan-ude' => 'Улан-Удэ']],
        'kavkaz'       => ['title' => 'Кавказ',           'stations' => []],
        'kavkaz-geo'   => ['title' => 'Кавказ (геофизика)', 'stations' => ['hsg' => 'Хсг', '2012' => '2012', '2013' => '2013', '2014' => '2014', '2015' => '2015', '2016' => '2016']],
        'khabarovsk'   => ['title' => 'Хабаровск',        'stations' => []],
        'manval'       => ['title' => 'Manval',           'stations' => []],
        'mgr'          => ['title' => 'MGR (основные)',   'stations' => []],
        'mgr-baikal'   => ['title' => 'Байкал',           'stations' => []],
        'mgr-irkutsk'  => ['title' => 'Иркутск',          'stations' => ['enhaluk' => 'Енхалук', 'tyrgan' => 'Тырган']],
        'mgr-k'        => ['title' => 'Киреевск',         'stations' => []],
        'mgr-kamchatka'=> ['title' => 'Камчатка',         'stations' => []],
        'mgr-kireevsk2025' => ['title' => 'Киреевск 2025','stations' => []],
        'mgr-lgit'     => ['title' => 'ЛГИТ',             'stations' => []],
        'mgr-nsk'      => ['title' => 'Новосибирск',      'stations' => []],
        'mgr-pol'      => ['title' => 'Полярная станция', 'stations' => []],
        'mgr-talaya'   => ['title' => 'Талая',            'stations' => []],
        'mgr-tusur'    => ['title' => 'ТУСУР',            'stations' => []],
        'mgr-udm'      => ['title' => 'Удмуртия',         'stations' => []],
        'mgr-udm2025'  => ['title' => 'Удмуртия 2025',    'stations' => []],
        'mgr-vietnam'  => ['title' => 'Вьетнам',          'stations' => []],
        'mgr-zhigansk' => ['title' => 'Жиганск',          'stations' => []],
        'mtz'          => ['title' => 'МТЗ',              'stations' => []],
    ],

    // Известные серийники -> нормальные названия станций (дополняется по мере выяснения)
    'serial_titles' => [
        '5CE1514A38395631' => 'Киреевск, станция MGR-K',
        '48EA746D34325647' => 'Manval, станция 00018',
        // '333547318787FF34' => 'Кавказ (геофизика)',
    ],
];
