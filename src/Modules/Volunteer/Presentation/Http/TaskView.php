<?php

declare(strict_types=1);

namespace App\Modules\Volunteer\Presentation\Http;

use DateTimeImmutable;
use DateTimeZone;

final class TaskView
{
    public static function card(array $row): array
    {
        return [
            'id' => $row['id'],
            'title' => $row['title'],
            'summary' => $row['summary'],
            'format' => $row['format'],
            'event' => self::event($row),
            'project' => self::project($row),
            'deadlineAt' => self::date($row['deadline_at']),
            'estimatedMinutes' => $row['estimated_minutes'] === null ? null : (int) $row['estimated_minutes'],
            'skills' => json_decode($row['skills'], true, 16, JSON_THROW_ON_ERROR),
            'remainingSlots' => (int) $row['remaining_slots'],
            'applicationStatus' => $row['open'] ? 'open' : 'closed',
        ];
    }

    public static function detail(array $row): array
    {
        return [
            ...self::card($row),
            'description' => $row['description'],
            'conditions' => $row['conditions'],
            'shiftStartsAt' => self::date($row['shift_starts_at']),
            'shiftEndsAt' => self::date($row['shift_ends_at']),
            'publicContact' => self::contact($row),
        ];
    }

    public static function event(array $row): ?array
    {
        return $row['event_id'] === null ? null : [
            'id' => (string) $row['event_id'], 'slug' => $row['event_slug'], 'title' => $row['event_title'],
            'startsAt' => self::date($row['event_start']), 'isPast' => (bool) $row['event_past'],
        ];
    }

    public static function project(array $row): ?array
    {
        return $row['project_id'] === null ? null : ['id' => $row['project_id'], 'title' => $row['project_title']];
    }

    public static function contact(array $row): ?array
    {
        $contact = [
            'name' => $row['contact_name'], 'role' => $row['contact_role'],
            'email' => $row['contact_email'], 'telegram' => $row['contact_telegram'],
        ];
        return array_filter($contact, static fn(?string $value): bool => $value !== null) === [] ? null : $contact;
    }

    public static function date(?string $value): ?string
    {
        return $value === null ? null : (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP');
    }
}
