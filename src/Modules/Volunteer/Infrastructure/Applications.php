<?php

declare(strict_types=1);

namespace App\Modules\Volunteer\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use Closure;
use LogicException;
use PDO;
use Throwable;

final readonly class Applications
{
    private const SELECT = 'SELECT a.id AS application_id, a.status, a.submitted_at, a.updated_at,
        t.id AS task_id, t.title AS task_title, t.contact_name, t.contact_role, t.contact_email, t.contact_telegram,
        e.id AS event_id, e.slug AS event_slug, e.title AS event_title, e.starts_at AS event_start,
        COALESCE(COALESCE(e.ends_at, e.starts_at) <= CURRENT_TIMESTAMP, false) AS event_past,
        p.id AS project_id, p.title AS project_title
        FROM volunteer.application a JOIN volunteer.task t ON t.id = a.task_id
        LEFT JOIN events.event e ON e.id = t.event_id LEFT JOIN volunteer.project p ON p.id = t.project_id';

    public function __construct(private ConnectionFactory $factory) {}

    public function submit(string $taskId, int $accountId, array $input): array|string
    {
        return $this->transaction(function (PDO $db) use ($taskId, $accountId, $input): array|string {
            $account = $db->prepare('SELECT id FROM identity.account WHERE id = :id AND is_active FOR SHARE');
            $account->execute(['id' => $accountId]);
            if ($account->fetchColumn() === false) {
                return 'AUTH_REQUIRED';
            }
            $lock = $db->prepare('SELECT t.id FROM volunteer.task t LEFT JOIN events.event e ON e.id = t.event_id
                WHERE t.id = :task AND t.published_at <= clock_timestamp()
                AND (t.event_id IS NULL OR e.published_at <= clock_timestamp()) FOR UPDATE OF t');
            $lock->execute(['task' => $taskId]);
            if ($lock->fetchColumn() === false) {
                return 'NOT_FOUND';
            }

            $exists = $db->prepare("SELECT id FROM volunteer.application WHERE task_id = :task AND account_id = :account
                AND status IN ('pending', 'approved', 'rejected')");
            $exists->execute(['task' => $taskId, 'account' => $accountId]);
            if ($exists->fetchColumn() !== false) {
                return 'ALREADY_APPLIED';
            }

            $insert = $db->prepare("INSERT INTO volunteer.application (task_id, account_id, full_name, telegram, availability, comment)
                SELECT t.id, :account, :fullName, :telegram, :availability, :comment FROM volunteer.task t
                WHERE t.id = :task AND t.accepting AND t.deadline_at > clock_timestamp()
                AND t.capacity > (SELECT count(*) FROM volunteer.application a WHERE a.task_id = t.id AND a.status = 'approved')
                RETURNING id");
            $insert->execute(['account' => $accountId, 'task' => $taskId] + $input);
            $id = $insert->fetchColumn();
            if ($id === false) {
                return 'TASK_CLOSED';
            }
            return $this->find($db, $accountId, (int) $id) ?? throw new LogicException('Inserted application was not found.');
        });
    }

    public function list(int $accountId, int $limit, ?int $cursorId): ?array
    {
        $db = $this->factory->create();
        $query = self::SELECT . ' WHERE a.account_id = :account';
        $params = ['account' => $accountId, 'limit' => $limit];
        if ($cursorId !== null) {
            $cursor = $this->find($db, $accountId, $cursorId);
            if ($cursor === null) {
                return null;
            }
            $query .= ' AND (a.submitted_at, a.id) < (CAST(:time AS timestamptz), :id)';
            $params += ['time' => $cursor['submitted_at'], 'id' => $cursorId];
        }
        $statement = $db->prepare($query . ' ORDER BY a.submitted_at DESC, a.id DESC LIMIT :limit');
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function withdraw(int $accountId, int $id): array|string
    {
        return $this->transaction(function (PDO $db) use ($accountId, $id): array|string {
            $query = $db->prepare("UPDATE volunteer.application SET status = 'withdrawn', updated_at = clock_timestamp()
                WHERE account_id = :account AND id = :id AND status = 'pending'");
            $query->execute(['account' => $accountId, 'id' => $id]);
            $result = $this->find($db, $accountId, $id);
            if ($result === null) {
                return 'NOT_FOUND';
            }

            return $query->rowCount() === 1 ? $result : 'APPLICATION_NOT_WITHDRAWABLE';
        });
    }

    private function find(PDO $db, int $accountId, int $id): ?array
    {
        $query = $db->prepare(self::SELECT . ' WHERE a.account_id = :account AND a.id = :id');
        $query->execute(['account' => $accountId, 'id' => $id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    private function transaction(Closure $operation): array|string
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
