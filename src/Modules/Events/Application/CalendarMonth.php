<?php

declare(strict_types=1);

namespace App\Modules\Events\Application;

use DateTimeImmutable;

final readonly class CalendarMonth
{
    public const TIMEZONE = 'Europe/Samara';

    private function __construct(public string $value, private DateTimeImmutable $start) {}

    public static function parse(mixed $value): ?self
    {
        if (!is_string($value) || preg_match('/\A(?!0000)[0-9]{4}-(0[1-9]|1[0-2])\z/', $value) !== 1) {
            return null;
        }

        return new self($value, new DateTimeImmutable($value . '-01T00:00:00Z'));
    }

    /** @return array{string, string} Local calendar dates bounding the half-open interval. */
    public function bounds(): array
    {
        return [
            $this->start->format('Y-m-d'),
            $this->start->modify('+1 month')->format('Y-m-d'),
        ];
    }
}
