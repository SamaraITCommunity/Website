<?php

declare(strict_types=1);

namespace App\Modules\Applications\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use Closure;
use PDO;
use Throwable;

final readonly class ApplicationReview
{
    public function __construct(private ConnectionFactory $factory) {}

    public function pending(): array
    {
        return $this->factory->create()->query(<<<'SQL'
            SELECT 'volunteer-' || a.id AS id, t.title, a.submitted_at
            FROM volunteer.application a JOIN volunteer.task t ON t.id = a.task_id
            WHERE a.status = 'pending'
            UNION ALL
            SELECT 'speaker-' || a.id AS id, a.title, a.submitted_at
            FROM events.speaker_application a WHERE a.status = 'pending'
            ORDER BY submitted_at, id
            LIMIT 100
            SQL)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function decide(string $type, int $id, string $decision): string
    {
        $table = match ($type) {
            'volunteer' => 'volunteer.application',
            'speaker' => 'events.speaker_application',
        };

        return $this->transaction(function (PDO $db) use ($type, $id, $decision, $table): string {
            // Match the lock order used when submitting a volunteer application.
            $task = $type === 'volunteer' ? $this->lockTask($db, $id) : null;
            if ($type === 'volunteer' && $task === null) {
                return 'not_found';
            }

            $columns = $type === 'speaker' ? 'account_id, status, title' : 'account_id, status';
            $get = $db->prepare("SELECT $columns FROM $table WHERE id = :id FOR UPDATE");
            $get->execute(['id' => $id]);
            $application = $get->fetch(PDO::FETCH_ASSOC);
            if ($application === false) {
                return 'not_found';
            }
            if ($application['status'] !== 'pending') {
                return $application['status'] === $decision ? 'already_decided' : 'not_pending';
            }
            if ($decision === 'approved' && $task !== null && !$this->hasCapacity($db, $task)) {
                return 'no_slots';
            }

            $update = $db->prepare("UPDATE $table SET status = :decision, updated_at = clock_timestamp() WHERE id = :id");
            $update->execute(['decision' => $decision, 'id' => $id]);

            $mail = $db->prepare('INSERT INTO identity.application_decision_mail
                (application_type, application_id, account_id, application_title, decision)
                VALUES (:type, :id, :account, :title, :decision)');
            $mail->execute([
                'type' => $type, 'id' => $id, 'account' => $application['account_id'],
                'title' => $task['title'] ?? $application['title'], 'decision' => $decision,
            ]);

            return 'decided';
        });
    }

    private function lockTask(PDO $db, int $applicationId): ?array
    {
        $query = $db->prepare('SELECT t.id, t.title, t.capacity FROM volunteer.task t
            JOIN volunteer.application a ON a.task_id = t.id WHERE a.id = :id FOR UPDATE OF t');
        $query->execute(['id' => $applicationId]);
        $task = $query->fetch(PDO::FETCH_ASSOC);
        return $task === false ? null : $task;
    }

    private function hasCapacity(PDO $db, array $task): bool
    {
        $query = $db->prepare("SELECT count(*) FROM volunteer.application WHERE task_id = :id AND status = 'approved'");
        $query->execute(['id' => $task['id']]);
        return (int) $query->fetchColumn() < (int) $task['capacity'];
    }

    private function transaction(Closure $operation): string
    {
        $db = $this->factory->create();
        $db->beginTransaction();
        try {
            $result = $operation($db);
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
