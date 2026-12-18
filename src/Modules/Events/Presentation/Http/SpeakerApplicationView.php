<?php

declare(strict_types=1);

namespace App\Modules\Events\Presentation\Http;

final class SpeakerApplicationView
{
    public static function application(array $row): array
    {
        $event = self::event($row, 'target');

        return [
            'id' => 'speaker-' . $row['id'],
            'type' => 'speaker',
            'title' => $row['title'],
            'status' => $row['status'],
            'submittedAt' => EventView::date($row['submitted_at']),
            'updatedAt' => EventView::date($row['updated_at']),
            'organizerContact' => null,
            'target' => $event === null ? ['type' => 'talk_bank'] : ['type' => 'event', 'event' => $event],
            'assignedEvent' => self::event($row, 'assigned'),
        ];
    }

    public static function target(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'slug' => $row['slug'],
            'title' => $row['title'],
            'startsAt' => EventView::date($row['starts_at']),
            'city' => $row['city'],
            'deadlineAt' => EventView::date($row['speaker_call_deadline']),
        ];
    }

    private static function event(array $row, string $prefix): ?array
    {
        return $row[$prefix . '_id'] === null ? null : [
            'id' => (string) $row[$prefix . '_id'],
            'slug' => $row[$prefix . '_slug'],
            'title' => $row[$prefix . '_title'],
            'startsAt' => EventView::date($row[$prefix . '_starts_at']),
            'isPast' => (bool) $row[$prefix . '_past'],
        ];
    }
}
