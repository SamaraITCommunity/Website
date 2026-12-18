<?php

declare(strict_types=1);

namespace App\Modules\Events\Infrastructure;

use App\Modules\Events\Application\CalendarMonth;
use App\Modules\Events\Application\EventCursor;
use App\Modules\Events\Application\EventFilters;
use App\Modules\Events\Application\EventListFilters;
use App\Shared\Database\ConnectionFactory;
use Closure;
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
    private const PUBLICATION_COLUMNS = "slug, published_at, CASE
        WHEN published_at IS NULL THEN 'draft'
        WHEN published_at > clock_timestamp() THEN 'scheduled'
        ELSE 'published'
        END AS status";
    private const UPCOMING = '(e.starts_at IS NULL OR COALESCE(e.ends_at, e.starts_at) > CURRENT_TIMESTAMP)';
    private const SAMARA_YEAR = "EXTRACT(YEAR FROM e.starts_at AT TIME ZONE '" . CalendarMonth::TIMEZONE . "')::integer";

    public function __construct(private ConnectionFactory $factory) {}

    /** @return list<array{id: string, label: string}> */
    public function types(): array
    {
        return $this->factory->create()
            ->query('SELECT id, label FROM events.event_type ORDER BY id')
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{slug: string, published_at: string|null, status: string}|null */
    public function publication(string $slug, ?bool $publish = null): ?array
    {
        $sql = match ($publish) {
            null => 'SELECT ' . self::PUBLICATION_COLUMNS . ' FROM events.event WHERE slug = :slug',
            true => 'UPDATE events.event SET published_at = LEAST(published_at, clock_timestamp())'
                . ' WHERE slug = :slug RETURNING ' . self::PUBLICATION_COLUMNS,
            false => 'UPDATE events.event SET published_at = NULL'
                . ' WHERE slug = :slug RETURNING ' . self::PUBLICATION_COLUMNS,
        };
        $query = $this->factory->create()->prepare($sql);
        $query->execute(['slug' => $slug]);
        $publication = $query->fetch(PDO::FETCH_ASSOC);

        return $publication === false ? null : $publication;
    }

    /** @return array{rows: list<array<string, mixed>>, availableYears: list<int>} */
    public function list(EventListFilters $filters, ?EventCursor $cursor): array
    {
        $past = $filters->period === 'past';
        [$where, $params] = $this->publishedFilters($filters->event);
        $where[] = $past
            ? 'COALESCE(e.ends_at, e.starts_at) <= CURRENT_TIMESTAMP'
            : self::UPCOMING;

        return $this->readSnapshot(function (PDO $db) use ($filters, $cursor, $past, $where, $params): array {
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
            return ['rows' => $query->fetchAll(PDO::FETCH_ASSOC), 'availableYears' => $years];
        });
    }

    /** @return list<array<string, mixed>> */
    public function calendar(CalendarMonth $month, EventFilters $filters): array
    {
        [$start, $end] = $month->bounds();
        [$where, $params] = $this->publishedFilters($filters);
        $where[] = 'e.starts_at < bounds.month_end';
        $where[] = '(e.starts_at >= bounds.month_start OR e.ends_at > bounds.month_start)';
        $params += ['month_start' => $start, 'month_end' => $end];

        $timezone = CalendarMonth::TIMEZONE;
        $query = $this->factory->create()->prepare(
            'WITH bounds AS (SELECT '
            . "CAST(:month_start AS timestamp) AT TIME ZONE '$timezone' AS month_start, "
            . "CAST(:month_end AS timestamp) AT TIME ZONE '$timezone' AS month_end)"
            . ' SELECT ' . self::CARD_COLUMNS . self::EVENT_SOURCE . ' CROSS JOIN bounds'
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY e.starts_at, e.id',
        );
        $query->execute($params);

        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findPublishedBySlug(string $slug): ?array
    {
        return $this->readSnapshot(function (PDO $db) use ($slug): ?array {
            $query = $db->prepare(
                'SELECT ' . self::CARD_COLUMNS
                . ', e.description, e.venue_name, e.venue_address, e.venue_map_url, e.venue_directions, e.chat_url'
                . ', e.timepad_event_id, e.timepad_fallback_url, e.timepad_registration_status'
                . ', e.speaker_call_deadline, (' . SpeakerApplications::OPEN . ') AS speaker_call_available'
                . self::EVENT_SOURCE . ' WHERE ' . self::PUBLISHED . ' AND e.slug = :slug',
            );
            $query->execute(['slug' => $slug]);
            $event = $query->fetch(PDO::FETCH_ASSOC);
            if ($event === false) {
                return null;
            }

            $id = (int) $event['id'];
            $event['schedule'] = $this->schedule($db, $id);
            $event['speakers'] = $this->speakers($db, $id);
            $event['organizers'] = $this->organizers($db, $id);
            $event['partners'] = $this->eventRows($db, $id, 'SELECT id, name, logo_url, logo_alt, level, url'
                . ' FROM events.partner WHERE event_id = :event_id ORDER BY position, id');
            $event['faq'] = $this->eventRows($db, $id, 'SELECT question, answer'
                . ' FROM events.faq_item WHERE event_id = :event_id ORDER BY position, id');
            $event['materials'] = $this->eventRows($db, $id, 'SELECT type, title, url'
                . ' FROM events.material WHERE event_id = :event_id ORDER BY position, id');

            return $event;
        });
    }

    /** @return array{hero: array<string, mixed>|null, upcoming: list<array<string, mixed>>} */
    public function home(): array
    {
        return $this->readSnapshot(static function (PDO $db): array {
            $hero = $db->query(
                'SELECT ' . self::CARD_COLUMNS . self::EVENT_SOURCE
                . ' JOIN events.home_hero AS h ON h.event_id = e.id WHERE ' . self::PUBLISHED,
            )->fetch(PDO::FETCH_ASSOC);
            $upcoming = $db->query(
                'SELECT ' . self::CARD_COLUMNS . self::EVENT_SOURCE
                . ' WHERE ' . self::PUBLISHED . ' AND ' . self::UPCOMING
                . ' ORDER BY e.starts_at ASC NULLS LAST, e.id ASC LIMIT 3',
            )->fetchAll(PDO::FETCH_ASSOC);

            return ['hero' => $hero === false ? null : $hero, 'upcoming' => $upcoming];
        });
    }

    public function setHomeHero(?string $slug): bool
    {
        $db = $this->factory->create();
        if ($slug === null) {
            $db->exec('UPDATE events.home_hero SET event_id = NULL');
            return true;
        }

        $query = $db->prepare(
            'UPDATE events.home_hero SET event_id = e.id FROM events.event AS e WHERE e.slug = :slug',
        );
        $query->execute(['slug' => $slug]);

        return $query->rowCount() === 1;
    }

    private function schedule(PDO $db, int $eventId): array
    {
        return $this->eventRows($db, $eventId, <<<'SQL'
            SELECT s.id, s.starts_at, s.ends_at, s.title, s.description, s.track, s.room,
                COALESCE((
                    SELECT json_agg(a.speaker_id::text ORDER BY a.position, a.speaker_id)
                    FROM events.schedule_speaker AS a
                    WHERE a.schedule_item_id = s.id
                ), '[]'::json) AS speaker_ids
            FROM events.schedule_item AS s
            WHERE s.event_id = :event_id
            ORDER BY s.starts_at, s.id
            SQL);
    }

    private function speakers(PDO $db, int $eventId): array
    {
        return $this->eventRows($db, $eventId, <<<'SQL'
            SELECT s.id, s.name, s.role, s.company, s.photo_url, s.photo_alt, s.bio,
                COALESCE((
                    SELECT json_agg(json_build_object('label', l.label, 'path', l.path, 'url', l.url) ORDER BY l.position, l.id)
                    FROM events.speaker_link AS l
                    WHERE l.speaker_id = s.id
                ), '[]'::json) AS links
            FROM events.speaker AS s
            WHERE s.event_id = :event_id
            ORDER BY s.position, s.id
            SQL);
    }

    private function organizers(PDO $db, int $eventId): array
    {
        return $this->eventRows($db, $eventId, <<<'SQL'
            SELECT o.id, o.name, o.role, o.company, o.photo_url, o.photo_alt, o.bio,
                COALESCE((
                    SELECT json_agg(json_build_object('label', l.label, 'path', l.path, 'url', l.url) ORDER BY l.position, l.id)
                    FROM events.organizer_link AS l
                    WHERE l.organizer_id = o.id
                ), '[]'::json) AS links
            FROM events.organizer AS o
            WHERE o.event_id = :event_id
            ORDER BY o.position, o.id
            SQL);
    }

    private function eventRows(PDO $db, int $eventId, string $sql): array
    {
        $query = $db->prepare($sql);
        $query->execute(['event_id' => $eventId]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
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

    /** @return array{list<string>, array<string, string>} */
    private function publishedFilters(EventFilters $filters): array
    {
        $where = [self::PUBLISHED];
        $params = [];
        foreach (['type_id' => $filters->type, 'format' => $filters->format, 'organizer' => $filters->organizer] as $column => $value) {
            if ($value !== null) {
                $where[] = "e.$column = :$column";
                $params[$column] = $value;
            }
        }

        return [$where, $params];
    }

    /**
     * @template T
     * @param Closure(PDO): T $read
     * @return T
     */
    private function readSnapshot(Closure $read): mixed
    {
        $db = $this->factory->create();
        $db->beginTransaction();
        try {
            $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $result = $read($db);
            $db->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }
}
