<?php

declare(strict_types=1);

namespace App\Modules\Events\Application;

final readonly class EventFilters
{
    public const FORMATS = ['online' => 'Онлайн', 'offline' => 'Офлайн'];
    public const ORGANIZERS = ['sitc' => 'SITC', 'partner' => 'Партнёры'];

    public function __construct(
        public ?string $type = null,
        public ?string $format = null,
        public ?string $organizer = null,
    ) {}
}
