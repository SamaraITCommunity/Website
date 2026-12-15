<?php

declare(strict_types=1);

namespace App\Modules\Events\Application;

use DateTimeImmutable;
use JsonException;

final readonly class EventCursor
{
    public function __construct(public int $id, public ?string $startsAt) {}

    public function encode(string $scope): string
    {
        $data = json_encode([$scope, $this->id, $this->startsAt], JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function decode(string $cursor, EventListFilters $filters): ?self
    {
        if (strlen($cursor) > 256 || preg_match('/\A[a-zA-Z0-9_-]+\z/', $cursor) !== 1) {
            return null;
        }
        $json = base64_decode(strtr($cursor, '-_', '+/'), true);
        if ($json === false) {
            return null;
        }
        try {
            $data = json_decode($json, false, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($data) || count($data) !== 3 || $data[0] !== $filters->scope()
            || !is_int($data[1]) || $data[1] < 1) {
            return null;
        }

        $date = $data[2];
        if ($date === null) {
            return $filters->period === 'upcoming' ? new self($data[1], null) : null;
        }
        if (!is_string($date) || str_contains($date, "\0")
            || str_starts_with($date, '0000-') || !str_ends_with($date, '+00:00')) {
            return null;
        }
        $format = 'Y-m-d\TH:i:s.uP';
        $parsed = DateTimeImmutable::createFromFormat('!' . $format, $date);

        return $parsed !== false && $parsed->format($format) === $date ? new self($data[1], $date) : null;
    }
}
