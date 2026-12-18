<?php

return [
    // Удалённый сервер данных MGR.
    // Логин и пароль берутся из переменных окружения (docker compose читает
    // их из файла .env рядом с docker-compose.yml — в git он не попадает).
    'remote' => [
        'base_url' => 'http://mgr.imces.ru',
        'user'     => getenv('MGR_USER') ?: '',
        'password' => getenv('MGR_PASS') ?: '',
        'timeout'  => 60,
    ],

    // Пути (от корня проекта)
    'data_dir'   => __DIR__ . '/../data',
    'mirror_dir' => __DIR__ . '/../data/mirror',
    'db_path'    => __DIR__ . '/../data/app.sqlite',
    'log_path'   => __DIR__ . '/../var/logs/app.log',

    // Максимальная глубина рекурсивного обхода каталогов сервера
    'scan_max_depth' => 4,

    // Каталоги сервера, которые не нужно обходить.
    // Имя сопоставляется на ЛЮБОЙ глубине: исключает и корневые mgr-test*,
    // и вложенные test/ внутри регионов (mgr-irkutsk/test, mgr-k/test).
    'scan_exclude' => ['Software', 'temp', 'test', 'ttt', 'mgr-test', 'mgr-test2025', 'Archive Kireevsk'],

    // Шаг дискретизации по форматам, с (справочно; фактический шаг для
    // поиска пропусков и аналитики берётся из ParserFactory)
    'cadence' => [
        'gr1' => 1,
        'gr2' => 10,
    ],
];
