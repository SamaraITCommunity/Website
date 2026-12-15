<?php

declare(strict_types=1);

namespace App\Modules\Events\Presentation\Http;

use DateTimeImmutable;
use DateTimeZone;

final class EventView
{
    public static function card(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'slug' => $row['slug'],
            'title' => $row['title'],
            'summary' => $row['summary'],
            'type' => ['id' => $row['type_id'], 'label' => $row['type_label']],
            'format' => $row['format'],
            'organizer' => $row['organizer'],
            'organizerName' => $row['organizer_name'],
            'city' => $row['city'],
            'startsAt' => self::date($row['starts_at']),
            'endsAt' => self::date($row['ends_at']),
            'timezone' => $row['timezone'],
            'dateStatus' => $row['starts_at'] === null ? 'tbd' : 'scheduled',
            'period' => $row['period'],
            'cover' => $row['cover_url'] === null ? null : ['url' => $row['cover_url'], 'alt' => $row['cover_alt']],
            'destination' => $row['organizer'] === 'partner'
                ? ['type' => 'external', 'url' => $row['external_url']]
                : ['type' => 'internal', 'path' => '/events/' . $row['slug']],
        ];
    }

    public static function detail(array $row): array
    {
        return [
            ...self::card($row),
            'description' => $row['description'],
            'venue' => $row['venue_name'] === null ? null : [
                'name' => $row['venue_name'],
                'address' => $row['venue_address'],
                'mapUrl' => $row['venue_map_url'],
                'directions' => $row['venue_directions'],
            ],
            'schedule' => [],
            'speakers' => [],
            'organizers' => [],
            'partners' => [],
            'faq' => [],
            'materials' => [],
            'chatUrl' => $row['chat_url'],
            'registration' => null,
            'speakerApplications' => ['status' => 'closed', 'deadlineAt' => null],
            'volunteerTasks' => [],
        ];
    }

    private static function date(?string $date): ?string
    {
        return $date === null ? null
            : (new DateTimeImmutable($date))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP');
    }
}
