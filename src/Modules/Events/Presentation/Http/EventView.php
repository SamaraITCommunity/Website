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

    public static function detail(array $row, array $volunteerTasks): array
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
            'schedule' => array_map(self::scheduleItem(...), $row['schedule']),
            'speakers' => array_map(self::person(...), $row['speakers']),
            'organizers' => array_map(self::person(...), $row['organizers']),
            'partners' => array_map(self::partner(...), $row['partners']),
            'faq' => $row['faq'],
            'materials' => $row['materials'],
            'chatUrl' => $row['chat_url'],
            'registration' => $row['timepad_event_id'] === null ? null : [
                'provider' => 'timepad',
                'status' => $row['timepad_registration_status'],
                'timepadEventId' => $row['timepad_event_id'],
                'fallbackUrl' => $row['timepad_fallback_url'],
            ],
            'speakerApplications' => [
                'status' => $row['speaker_call_available'] ? 'open' : 'closed',
                'deadlineAt' => self::date($row['speaker_call_deadline']),
            ],
            'volunteerTasks' => $volunteerTasks,
        ];
    }

    private static function scheduleItem(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'startsAt' => self::date($row['starts_at']),
            'endsAt' => self::date($row['ends_at']),
            'title' => $row['title'],
            'description' => $row['description'],
            'track' => $row['track'],
            'room' => $row['room'],
            'speakerIds' => json_decode($row['speaker_ids'], true, 16, JSON_THROW_ON_ERROR),
        ];
    }

    private static function person(array $row): array
    {
        $links = json_decode($row['links'], true, 16, JSON_THROW_ON_ERROR);

        return [
            'id' => (string) $row['id'],
            'name' => $row['name'],
            'role' => $row['role'],
            'company' => $row['company'],
            'photo' => $row['photo_url'] === null ? null : ['url' => $row['photo_url'], 'alt' => $row['photo_alt']],
            'bio' => $row['bio'],
            'links' => array_map(static fn(array $link): array => [
                'label' => $link['label'],
                'destination' => $link['url'] === null
                    ? ['type' => 'internal', 'path' => $link['path']]
                    : ['type' => 'external', 'url' => $link['url']],
            ], $links),
        ];
    }

    private static function partner(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'name' => $row['name'],
            'logo' => $row['logo_url'] === null ? null : ['url' => $row['logo_url'], 'alt' => $row['logo_alt']],
            'level' => $row['level'],
            'url' => $row['url'],
        ];
    }

    public static function date(?string $date): ?string
    {
        return $date === null ? null
            : (new DateTimeImmutable($date))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP');
    }
}
