<?php

declare(strict_types=1);

namespace App\Modules\Events\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use PDO;
use Throwable;

final readonly class SpeakerApplications
{
    public const OPEN = "e.organizer = 'sitc' AND e.speaker_call_open AND e.published_at <= statement_timestamp()
        AND (e.speaker_call_deadline IS NULL OR e.speaker_call_deadline > statement_timestamp())
        AND (e.starts_at IS NULL OR COALESCE(e.ends_at, e.starts_at) > statement_timestamp())";

    private const ROW = 'SELECT a.id, a.title, a.status, a.submitted_at, a.updated_at,
        e.id AS target_id, e.slug AS target_slug, e.title AS target_title, e.starts_at AS target_starts_at,
        COALESCE(COALESCE(e.ends_at, e.starts_at) <= statement_timestamp(), false) AS target_past,
        s.id AS assigned_id, s.slug AS assigned_slug, s.title AS assigned_title, s.starts_at AS assigned_starts_at,
        COALESCE(COALESCE(s.ends_at, s.starts_at) <= statement_timestamp(), false) AS assigned_past';

    private const JOINS = ' LEFT JOIN events.event e ON e.id = a.target_event_id
        LEFT JOIN events.event s ON s.id = a.assigned_event_id';

    public function __construct(private ConnectionFactory $factory) {}

    public function targets(): array
    {
        return $this->factory->create()->query('SELECT e.id, e.slug, e.title, e.starts_at, e.city, e.speaker_call_deadline
            FROM events.event e WHERE ' . self::OPEN . ' ORDER BY e.starts_at NULLS LAST, e.id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function submit(int $account, ?int $target, array $fields): ?array
    {
        $destination = $target === null ? 'SELECT NULL::bigint AS id'
            : 'SELECT e.id FROM events.event e WHERE e.id = :target AND ' . self::OPEN . ' FOR UPDATE';
        $query = $this->factory->create()->prepare('WITH active_account AS (
            SELECT id FROM identity.account WHERE id = :account AND is_active FOR SHARE
            ), destination AS (' . $destination . '), inserted AS (
            INSERT INTO events.speaker_application (account_id, target_event_id, full_name, city, phone, email, telegram,
                title, description, bio, company, position, photo_url)
            SELECT active_account.id, destination.id, :fullName, :city, :phone, :email, :telegram,
                :title, :description, :bio, :company, :position, :photoUrl FROM active_account CROSS JOIN destination
            RETURNING id, title, status, submitted_at, updated_at, target_event_id, assigned_event_id)
            ' . self::ROW . ' FROM inserted a' . self::JOINS);
        $params = ['account' => $account] + $fields;
        if ($target !== null) {
            $params['target'] = $target;
        }
        $query->execute($params);

        return $query->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function belongsTo(int $account, int $id): bool
    {
        $query = $this->factory->create()->prepare('SELECT id FROM events.speaker_application WHERE account_id = :account AND id = :id');
        $query->execute(['account' => $account, 'id' => $id]);
        return $query->fetchColumn() !== false;
    }

    public function assignEvent(int $id, string $slug): string
    {
        $db = $this->factory->create();
        $db->beginTransaction();
        try {
            $result = $this->assignPublishedEvent($db, $id, $slug);
            $db->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function assignPublishedEvent(PDO $db, int $id, string $slug): string
    {
        $event = $db->prepare("SELECT id FROM events.event WHERE slug = :slug AND organizer = 'sitc'
            AND published_at <= statement_timestamp() FOR SHARE");
        $event->execute(['slug' => $slug]);
        $eventId = $event->fetchColumn();
        if ($eventId === false) {
            return 'event_unavailable';
        }

        $application = $db->prepare('SELECT target_event_id, assigned_event_id, status FROM events.speaker_application WHERE id = :id FOR UPDATE');
        $application->execute(['id' => $id]);
        $row = $application->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return 'not_found';
        }
        if ($row['status'] === 'cancelled') {
            return 'cancelled';
        }
        if ($row['target_event_id'] !== null) {
            return 'not_talk_bank';
        }
        if ($row['assigned_event_id'] === $eventId) {
            return 'already_assigned';
        }

        $update = $db->prepare('UPDATE events.speaker_application SET assigned_event_id = :event, updated_at = clock_timestamp() WHERE id = :id');
        $update->execute(['event' => $eventId, 'id' => $id]);

        return 'assigned';
    }

    public function list(int $account, int $limit, ?int $cursorId): ?array
    {
        if ($cursorId !== null && !$this->belongsTo($account, $cursorId)) {
            return null;
        }
        $query = self::ROW . ' FROM events.speaker_application a' . self::JOINS . ' WHERE a.account_id = :account';
        $params = ['account' => $account, 'limit' => $limit];
        if ($cursorId !== null) {
            $query .= ' AND (a.submitted_at, a.id) < (SELECT submitted_at, id FROM events.speaker_application WHERE id = :cursor)';
            $params['cursor'] = $cursorId;
        }
        $statement = $this->factory->create()->prepare($query . ' ORDER BY a.submitted_at DESC, a.id DESC LIMIT :limit');
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
