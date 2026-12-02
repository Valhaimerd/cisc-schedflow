<?php

// Reviewed semester defaults and planning alternatives from docs/subject-catalog.
return [
    1 => [
        'BSIT' => [
            1 => ['itcc41', 'itcc43', 'gec11', 'gec14', 'gec15', 'gec18', 'pe31'],
            2 => ['itcc45', 'itcc47', 'it51', 'it53', 'it55', 'gec17', 'gee11', 'pe33'],
            3 => ['it57', 'it59', 'it61', 'it63', 'it95'],
            4 => ['it65', 'it67', 'it69', 'it71', 'it73'],
        ],
        'ABHIST' => [1 => ['gee13']],
        'ABPOLSCI' => [2 => ['gee13']],
        'BAELS' => [1 => ['gee13']],
        'BSA' => [2 => ['gee13']],
        'BSACCY' => [1 => ['it74']],
        'BSAIS' => [1 => ['it74']],
        'BSAM' => [4 => ['abm83']],
        'BSCE' => [2 => ['esc31']],
        'BSCHEM' => [1 => ['gee13']],
        'BSDC' => [2 => ['gee13']],
        'BSEE' => [2 => ['esc33']],
        'BSHM' => [1 => ['gee13']],
        'BSIA' => [1 => ['it74']],
        'BSMA' => [1 => ['it74']],
        'BSME' => [2 => ['esc31']],
        'BSOA' => [1 => ['oa51'], 3 => ['oa80']],
        'BSPSYCH' => [1 => ['gee13']],
        'TM' => [1 => ['gee13']],
    ],
    2 => [
        'BSIT' => [
            1 => ['itcc42', 'itcc44', 'gec12', 'gec13', 'gec16', 'gec19', 'gee16', 'pe32'],
            2 => ['itcc46', 'itcc48', 'it52', 'it54', 'it56', 'gee15', 'pe34', 'stat22'],
            3 => ['it58', 'it60', 'it62'],
        ],
        'BSACCY' => [1 => ['gee22']],
        'BSAM' => [2 => ['gee13']],
        'BSFT' => [1 => ['gee13']],
        'BSIA' => [1 => ['gee22']],
        'BSMA' => [1 => ['gee22']],
        'BSOA' => [1 => ['oa52']],
    ],
    'alternatives' => [
        1 => ['BSIT' => [1 => ['itcc42', 'itcc44']], 'BSOA' => [4 => ['oa80']]],
        2 => ['BSIT' => [1 => ['gec18']], 'ABPHILO' => [1 => ['gee13'], 2 => ['gee13']]],
    ],
];
