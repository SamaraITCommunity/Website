<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use Closure;
use PDO;
use Throwable;

final readonly class PasswordResets
{
    public function __construct(private ConnectionFactory $factory) {}

    public function request(string $email, ?array $owner = null): void
    {
        $token = bin2hex(random_bytes(32));
        $this->transaction(function (PDO $db) use ($email, $owner, $token): void {
            $accountQuery = 'SELECT id FROM identity.account WHERE email = :email AND is_active AND email_verified_at IS NOT NULL';
            $params = ['email' => $email];
            if ($owner !== null) {
                $accountQuery .= ' AND id = :owner AND auth_version = :version';
                $params += ['owner' => $owner['id'], 'version' => $owner['auth_version']];
            }
            $lock = $db->prepare($accountQuery . ' FOR UPDATE');
            $lock->execute($params);
            $id = $lock->fetchColumn();
            $id = $id === false ? null : $id;

            $invalidate = $db->prepare('UPDATE identity.password_reset SET consumed_at = clock_timestamp(), delivery_token = NULL
                WHERE account_id = :id AND consumed_at IS NULL');
            $invalidate->execute(['id' => $id]);

            $insert = $db->prepare('INSERT INTO identity.password_reset (token_hash, account_id, email, delivery_token)
                SELECT :hash, a.id, a.email, :token FROM identity.account a WHERE a.id = :id');
            $insert->execute(['hash' => hash('sha256', $token), 'token' => $token, 'id' => $id]);
        });
    }

    public function reset(string $token, string $passwordHash): ?string
    {
        return $this->transaction(function (PDO $db) use ($token, $passwordHash): ?string {
            $hash = hash('sha256', $token);
            $lock = $db->prepare('SELECT a.id, a.email, a.email_verified_at, a.is_active
                FROM identity.password_reset r JOIN identity.account a ON a.id = r.account_id
                WHERE r.token_hash = :hash FOR UPDATE OF a');
            $lock->execute(['hash' => $hash]);
            $account = $lock->fetch(PDO::FETCH_ASSOC);
            if ($account === false) {
                return 'TOKEN_INVALID';
            }
            if (!$account['is_active'] || $account['email_verified_at'] === null) {
                return 'TOKEN_EXPIRED_OR_USED';
            }

            $consume = $db->prepare('UPDATE identity.password_reset SET consumed_at = clock_timestamp(), delivery_token = NULL
                WHERE token_hash = :hash AND email = :email AND consumed_at IS NULL AND expires_at > clock_timestamp()');
            $consume->execute(['hash' => $hash, 'email' => $account['email']]);
            if ($consume->rowCount() !== 1) {
                return 'TOKEN_EXPIRED_OR_USED';
            }

            $update = $db->prepare('UPDATE identity.account SET password_hash = :password, auth_version = auth_version + 1 WHERE id = :id');
            $update->execute(['password' => $passwordHash, 'id' => $account['id']]);
            return null;
        });
    }

    /**
     * @template T
     * @param Closure(PDO): T $operation
     * @return T
     */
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
