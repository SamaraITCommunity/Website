<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use Closure;
use PDO;
use PDOException;
use Throwable;

final readonly class EmailChanges
{
    public function __construct(private ConnectionFactory $factory) {}

    public function request(int $id, int $version, string $email): ?string
    {
        return $this->transaction(function (PDO $db) use ($id, $version, $email): ?string {
            $currentEmail = $this->lockAccount($db, $id, $version);
            if ($currentEmail === null) {
                return 'AUTH_REQUIRED';
            }
            if ($currentEmail === $email) {
                return 'EMAIL_UNCHANGED';
            }
            $exists = $db->prepare('SELECT 1 FROM identity.account WHERE email = :email');
            $exists->execute(['email' => $email]);
            if ($exists->fetchColumn() !== false) {
                return 'EMAIL_UNAVAILABLE';
            }

            $this->consumePending($db, 'email_change', $id);
            $token = bin2hex(random_bytes(32));
            $insert = $db->prepare('INSERT INTO identity.email_change (token_hash, account_id, auth_version, new_email, delivery_token)
                VALUES (:hash, :id, :version, :email, :token)');
            $insert->execute(['hash' => hash('sha256', $token), 'id' => $id, 'version' => $version, 'email' => $email, 'token' => $token]);

            return null;
        });
    }

    public function confirm(int $id, int $version, string $token): int|string
    {
        try {
            return $this->transaction(function (PDO $db) use ($id, $version, $token): int|string {
                if ($this->lockAccount($db, $id, $version) === null) {
                    return 'AUTH_REQUIRED';
                }
                $query = $db->prepare('SELECT new_email, auth_version,
                    consumed_at IS NULL AND expires_at > clock_timestamp() AS usable
                    FROM identity.email_change WHERE token_hash = :hash AND account_id = :id');
                $query->execute(['hash' => hash('sha256', $token), 'id' => $id]);
                $change = $query->fetch(PDO::FETCH_ASSOC);
                if ($change === false) {
                    return 'TOKEN_INVALID';
                }
                if (!$change['usable'] || (int) $change['auth_version'] !== $version) {
                    return 'TOKEN_EXPIRED_OR_USED';
                }

                $update = $db->prepare('UPDATE identity.account SET email = :email, email_verified_at = clock_timestamp(),
                    auth_version = auth_version + 1 WHERE id = :id RETURNING auth_version');
                $update->execute(['email' => $change['new_email'], 'id' => $id]);
                $newVersion = (int) $update->fetchColumn();
                $this->consumePending($db, 'email_change', $id);
                $this->consumePending($db, 'password_reset', $id);

                return $newVersion;
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23505') {
                return 'EMAIL_UNAVAILABLE';
            }
            throw $exception;
        }
    }

    private function lockAccount(PDO $db, int $id, int $version): ?string
    {
        $query = $db->prepare('SELECT email FROM identity.account
            WHERE id = :id AND auth_version = :version AND is_active AND email_verified_at IS NOT NULL FOR UPDATE');
        $query->execute(['id' => $id, 'version' => $version]);
        $email = $query->fetchColumn();

        return $email === false ? null : $email;
    }

    /** @param 'email_change'|'password_reset' $table */
    private function consumePending(PDO $db, string $table, int $id): void
    {
        $query = $db->prepare("UPDATE identity.$table SET consumed_at = clock_timestamp(), delivery_token = NULL
            WHERE account_id = :id AND consumed_at IS NULL");
        $query->execute(['id' => $id]);
    }

    /** @template T @param Closure(PDO): T $operation @return T */
    private function transaction(Closure $operation): mixed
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
