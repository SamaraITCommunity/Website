<?php

declare(strict_types=1);

namespace App\Modules\Events\Application;

final readonly class EventListFilters
{
    public function __construct(
        public string $period,
        public EventFilters $event,
        public ?int $year,
        public int $limit,
    ) {}

    public function scope(): string
    {
        return hash('sha256', json_encode(
            [$this->period, $this->event->type, $this->event->format, $this->event->organizer, $this->year],
            JSON_THROW_ON_ERROR,
        ));
    }
}
