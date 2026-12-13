<?php

declare(strict_types=1);

use App\Web\HealthAction;
use Yiisoft\Router\Group;
use Yiisoft\Router\Route;

return [
    Group::create('/api/v1')
        ->routes(
            Route::get('/health')
                ->action(HealthAction::class)
                ->name('health'),
        ),
];
