<?php

declare(strict_types=1);

return [
    'yiisoft/session' => [
        'session' => [
            'options' => [
                'name' => 'sitc_session',
                'cookie_httponly' => 1,
                'cookie_samesite' => 'Lax',
            ],
        ],
    ],
];
