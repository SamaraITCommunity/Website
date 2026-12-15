<?php

declare(strict_types=1);

namespace App\Modules\Events\Infrastructure;

use App\Modules\Events\Application\EventCursor;
use App\Modules\Events\Application\EventListFilters;
use App\Shared\Database\ConnectionFactory;
use PDO;
use Throwable;

final readonly class Events
{
    private const CARD_COLUMNS = "
        e.id, e.slug, e.title, e.summary, e.type_id, t.label AS type_label,
        e.format, e.organizer, e.organizer_name, e.city, e.starts_at, e.ends_at, e.timezone,
        e.cover_url, e.cover_alt, e.external_url,
        CASE
            WHEN e.starts_at IS NULL THEN 'tbd'
            WHEN e.starts_at > CURRENT_TIMESTAMP THEN 'upcoming'
            WHEN e.ends_at > CURRENT_TIMESTAMP THEN 'ongoing'
            ELSE 'past'
        END AS period
    ";

    private const EVENT_SOURCE = ' FROM events.event AS e JOIN events.event_type AS t ON t.id = e.type_id';
    private const PUBLISHED = 'e.published_at <= CURRENT_TIMESTAMP';
    private const SAMARA_YEAR = "EXTRACT(YEAR FROM e.starts_at AT TIME ZONE 'Europe/Samara')::integer";

    public function __construct(private ConnectionFactory $factory) {}

    /** @return array{rows: list<array<string, mixed>>, availableYears: list<int>} */
    public function list(EventListFilters $filters, ?EventCursor $cursor): array
    {
        $past = $filters->period === 'past';
        $where = [
            self::PUBLISHED,
            $past
                ? 'COALESCE(e.ends_at, e.starts_at) <= CURRENT_TIMESTAMP'
                : '(e.starts_at IS NULL OR COALESCE(e.ends_at, e.starts_at) > CURRENT_TIMESTAMP)',
        ];
        $params = [];
        foreach (['type_id' => $filters->type, 'format' => $filters->format, 'organizer' => $filters->organizer] as $column => $value) {
            if ($value !== null) {
                $where[] = "e.$column = :$column";
                $params[$column] = $value;
            }
        }

        $db = $this->factory->create();
        $db->beginTransaction();
        try {
            $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $years = $past ? $this->availableYears($db, $where, $params) : [];
            if ($filters->year !== null) {
                $where[] = self::SAMARA_YEAR . ' = :year';
                $params['year'] = $filters->year;
            }
            if ($cursor !== null) {
                $where[] = $this->cursorCondition($cursor, $past);
                $params['cursor_id'] = $cursor->id;
                if ($cursor->startsAt !== null) {
                    $params['cursor_start'] = $cursor->startsAt;
                }
            }

            $order = $past ? 'e.starts_at DESC, e.id DESC' : 'e.starts_at ASC NULLS LAST, e.id ASC';
            $params['limit'] = $filters->limit + 1;
            $query = $db->prepare(
                'SELECT ' . self::CARD_COLUMNS . self::EVENT_SOURCE
                . ' WHERE ' . implode(' AND ', $where)
                . " ORDER BY $order LIMIT :limit",
            );
            $query->execute($params);
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
            $db->commit();

            return ['rows' => $rows, 'availableYears' => $years];
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    public function findPublishedBySlug(string $slug): ?array
    {
        $query = $this->factory->create()->prepare(
            'SELECT ' . self::CARD_COLUMNS
            . ', e.description, e.venue_name, e.venue_address, e.venue_map_url, e.venue_directions, e.chat_url'
            . self::EVENT_SOURCE . ' WHERE ' . self::PUBLISHED . ' AND e.slug = :slug',
        );
        $query->execute(['slug' => $slug]);

        return $query->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<int> */
    private function availableYears(PDO $db, array $where, array $params): array
    {
        $query = $db->prepare(
            'SELECT DISTINCT ' . self::SAMARA_YEAR . ' AS year FROM events.event AS e'
            . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY year DESC',
        );
        $query->execute($params);

        return array_map(intval(...), $query->fetchAll(PDO::FETCH_COLUMN));
    }

    private function cursorCondition(EventCursor $cursor, bool $past): string
    {
        if ($cursor->startsAt === null) {
            return '(e.starts_at IS NULL AND e.id > :cursor_id)';
        }
        $tuple = '(CAST(:cursor_start AS timestamptz), :cursor_id)';

        return $past
            ? "(e.starts_at, e.id) < $tuple"
            : "(e.starts_at IS NULL OR (e.starts_at, e.id) > $tuple)";
    }
}
