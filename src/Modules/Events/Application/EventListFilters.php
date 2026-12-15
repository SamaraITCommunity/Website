<?php

declare(strict_types=1);

namespace App\Modules\Events\Application;

final readonly class EventListFilters
{
    public function __construct(
        public string $period,
        public ?string $type,
        public ?string $format,
        public ?string $organizer,
        public ?int $year,
        public int $limit,
    ) {}

    public function scope(): string
    {
        return hash('sha256', json_encode(
            [$this->period, $this->type, $this->format, $this->organizer, $this->year],
            JSON_THROW_ON_ERROR,
        ));
    }
}
