<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use Closure;
use PDO;
use PDOException;
use Throwable;

final readonly class Registration
{
    public function __construct(private ConnectionFactory $factory) {}

    public function register(string $email, string $hash, ?string $returnTo): ?int
    {
        return $this->transaction(function (PDO $db) use ($email, $hash, $returnTo): ?int {
            $query = $db->prepare(
                'INSERT INTO identity.account (email, password_hash, registration_return_to)
                 VALUES (:email, :hash, :return_to) ON CONFLICT (email) DO NOTHING RETURNING id',
            );
            $query->execute(['email' => $email, 'hash' => $hash, 'return_to' => $returnTo]);
            $id = $query->fetchColumn();
            if ($id === false) {
                return null;
            }

            $this->issueToken($db, (int) $id);
            return (int) $id;
        });
    }

    public function resend(string $email): void
    {
        $this->transaction(function (PDO $db) use ($email): void {
            $query = $db->prepare(
                'SELECT id FROM identity.account
                 WHERE email = :email AND is_active AND email_verified_at IS NULL FOR UPDATE',
            );
            $query->execute(['email' => $email]);
            $id = $query->fetchColumn();
            if ($id !== false) {
                $this->issueToken($db, (int) $id);
            }
        });
    }

    public function correctEmail(int $id, string $email): ?string
    {
        try {
            return $this->transaction(function (PDO $db) use ($id, $email): ?string {
                $query = $db->prepare(
                    'UPDATE identity.account SET email = :email
                     WHERE id = :id AND is_active AND email_verified_at IS NULL',
                );
                $query->execute(['id' => $id, 'email' => $email]);
                if ($query->rowCount() === 0) {
                    return 'REGISTRATION_CONTEXT_EXPIRED';
                }

                $this->issueToken($db, $id);
                return null;
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23505') {
                return 'EMAIL_UNAVAILABLE';
            }

            throw $exception;
        }
    }

    /** @return array{id: int, version: int, returnTo: ?string}|string */
    public function verify(string $token): array|string
    {
        return $this->transaction(function (PDO $db) use ($token): array|string {
            $hash = hash('sha256', $token);
            $query = $db->prepare(
                'SELECT account.id, account.registration_return_to, account.email_verified_at, account.is_active, account.auth_version
                 FROM identity.email_verification AS verification
                 JOIN identity.account AS account ON account.id = verification.account_id
                 WHERE verification.token_hash = :hash FOR UPDATE OF account',
            );
            $query->execute(['hash' => $hash]);
            $account = $query->fetch(PDO::FETCH_ASSOC);
            if ($account === false) {
                return 'TOKEN_INVALID';
            }
            if (!$account['is_active'] || $account['email_verified_at'] !== null) {
                return 'TOKEN_EXPIRED_OR_USED';
            }

            $consume = $db->prepare(
                'UPDATE identity.email_verification SET consumed_at = now(), delivery_token = NULL
                 WHERE token_hash = :hash AND consumed_at IS NULL AND expires_at > now()',
            );
            $consume->execute(['hash' => $hash]);
            if ($consume->rowCount() !== 1) {
                return 'TOKEN_EXPIRED_OR_USED';
            }

            $activate = $db->prepare(
                'UPDATE identity.account SET email_verified_at = now(), registration_return_to = NULL WHERE id = :id',
            );
            $activate->execute(['id' => $account['id']]);
            return ['id' => (int) $account['id'], 'version' => (int) $account['auth_version'], 'returnTo' => $account['registration_return_to']];
        });
    }

    private function issueToken(PDO $db, int $id): void
    {
        $invalidate = $db->prepare(
            'UPDATE identity.email_verification SET consumed_at = now(), delivery_token = NULL
             WHERE account_id = :id AND consumed_at IS NULL',
        );
        $invalidate->execute(['id' => $id]);

        $token = bin2hex(random_bytes(32));
        $insert = $db->prepare(
            'INSERT INTO identity.email_verification (account_id, token_hash, delivery_token) VALUES (:id, :hash, :token)',
        );
        $insert->execute(['id' => $id, 'hash' => hash('sha256', $token), 'token' => $token]);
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
            $db->rollBack();
            throw $exception;
        }
    }
}
