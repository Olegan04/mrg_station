<?php

return [
    // Удалённый сервер данных MGR
    'remote' => [
        'base_url' => 'http://mgr.imces.ru',
        'user'     => 'adv',
        'password' => 'ujhlttd',
        'timeout'  => 60,
    ],

    // Пути (от корня проекта)
    'data_dir'   => __DIR__ . '/../data',
    'mirror_dir' => __DIR__ . '/../data/mirror',
    'db_path'    => __DIR__ . '/../data/app.sqlite',
    'log_path'   => __DIR__ . '/../var/logs/app.log',

    // Максимальная глубина рекурсивного обхода каталогов сервера
    'scan_max_depth' => 4,

    // Каталоги сервера, которые не нужно обходить
    'scan_exclude' => ['Software', 'temp', 'ttt', 'mgr-test', 'mgr-test2025', 'Archive Kireevsk'],

    // Шаг дискретизации по форматам, с (для поиска пропусков)
    'cadence' => [
        'gr2' => 10,
        // 'gr1' => 1,  // этап .gr1 — не реализуется пока
    ],
];
