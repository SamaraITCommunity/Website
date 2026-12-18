<?php

declare(strict_types=1);

namespace App\Modules\Volunteer\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use PDO;

final readonly class Tasks
{
    private const SOURCE = ' FROM volunteer.task t
        LEFT JOIN events.event e ON e.id = t.event_id
        LEFT JOIN volunteer.project p ON p.id = t.project_id
        CROSS JOIN LATERAL (SELECT GREATEST(0, t.capacity - count(*)) AS remaining_slots
            FROM volunteer.application a WHERE a.task_id = t.id AND a.status = \'approved\') AS availability';
    private const PUBLIC = 't.published_at <= CURRENT_TIMESTAMP
        AND (t.event_id IS NULL OR e.published_at <= CURRENT_TIMESTAMP)';
    private const OPEN = 't.accepting AND availability.remaining_slots > 0 AND t.deadline_at > CURRENT_TIMESTAMP';
    private const CARD = 't.id, t.title, t.summary, t.format, t.deadline_at, t.estimated_minutes, availability.remaining_slots,
        e.id AS event_id, e.slug AS event_slug, e.title AS event_title, e.starts_at AS event_start,
        p.id AS project_id, p.title AS project_title,
        COALESCE(COALESCE(e.ends_at, e.starts_at) <= CURRENT_TIMESTAMP, false) AS event_past,
        (' . self::OPEN . ') AS open,
        COALESCE((SELECT json_agg(json_build_object(\'id\', s.id, \'label\', s.label) ORDER BY s.id)
            FROM volunteer.task_skill ts JOIN volunteer.skill s ON s.id = ts.skill_id
            WHERE ts.task_id = t.id), \'[]\') AS skills';

    public function __construct(private ConnectionFactory $factory) {}

    /** @param array<string, string> $filters */
    public function open(array $filters, int $limit, ?array $cursor = null): array
    {
        $where = [self::PUBLIC, self::OPEN];
        $params = ['limit' => $limit];
        foreach ($filters as $field => $value) {
            $where[] = match ($field) {
                'eventId' => 't.event_id = :eventId',
                'projectId' => 't.project_id = :projectId',
                'skillId' => 'EXISTS (SELECT 1 FROM volunteer.task_skill ts WHERE ts.task_id = t.id AND ts.skill_id = :skillId)',
                'deadlineFrom' => "t.deadline_at >= (CAST(:deadlineFrom AS timestamp) AT TIME ZONE 'Europe/Samara')",
                'deadlineTo' => "t.deadline_at < ((CAST(:deadlineTo AS timestamp) + interval '1 day') AT TIME ZONE 'Europe/Samara')",
            };
            $params[$field] = $value;
        }
        if ($cursor !== null) {
            $where[] = '(t.deadline_at, t.id) > (CAST(:deadline AS timestamptz), :id)';
            $params += ['deadline' => $cursor[0], 'id' => $cursor[1]];
        }

        return $this->query('SELECT ' . self::CARD . self::SOURCE . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY t.deadline_at, t.id LIMIT :limit', $params);
    }

    public function find(string $id): ?array
    {
        $result = $this->query('SELECT ' . self::CARD . ', t.description, t.conditions, t.shift_starts_at, t.shift_ends_at,
            t.contact_name, t.contact_role, t.contact_email, t.contact_telegram' . self::SOURCE
            . ' WHERE ' . self::PUBLIC . ' AND t.id = :id', ['id' => $id]);

        return $result[0] ?? null;
    }

    public function skills(): array
    {
        return $this->query('SELECT id, label FROM volunteer.skill ORDER BY id', []);
    }

    public function targets(): array
    {
        $where = ' WHERE ' . self::PUBLIC . ' AND ' . self::OPEN;

        return $this->query("SELECT DISTINCT 'event' AS type, e.id::text AS id, e.title AS label"
            . self::SOURCE . $where . " AND e.id IS NOT NULL UNION ALL SELECT DISTINCT 'project', p.id, p.title"
            . self::SOURCE . $where . ' AND p.id IS NOT NULL ORDER BY type, label, id', []);
    }

    private function query(string $sql, array $params): array
    {
        $query = $this->factory->create()->prepare($sql);
        $query->execute($params);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }
}
