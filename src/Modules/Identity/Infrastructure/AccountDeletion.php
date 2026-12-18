<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Application\Authentication;
use App\Shared\Database\ConnectionFactory;
use PDO;
use Throwable;

final readonly class AccountDeletion
{
    public function __construct(private ConnectionFactory $factory) {}

    public function delete(int $id, int $version, string $password): ?string
    {
        $db = $this->factory->create();
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT password_hash FROM identity.account WHERE id = :id
                AND auth_version = :version AND is_active AND email_verified_at IS NOT NULL FOR NO KEY UPDATE');
            $lock->execute(['id' => $id, 'version' => $version]);
            $hash = $lock->fetchColumn();
            if ($hash === false || !Authentication::matchesPassword($password, $hash)) {
                $db->rollBack();
                return $hash === false ? 'AUTH_REQUIRED' : 'INVALID_CURRENT_PASSWORD';
            }

            $this->deactivate($db, $id);
            $db->commit();
            return null;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function deactivate(PDO $db, int $id): void
    {
        $statements = [
            'UPDATE identity.account SET is_active = false, deleted_at = clock_timestamp(),
                auth_version = auth_version + 1 WHERE id = :id',
            "UPDATE volunteer.application SET status = 'cancelled', cancellation_reason = 'account_deleted', updated_at = clock_timestamp()
                WHERE account_id = :id AND status IN ('pending', 'approved')",
            "UPDATE events.speaker_application SET status = 'cancelled', cancellation_reason = 'account_deleted', updated_at = clock_timestamp()
                WHERE account_id = :id AND status IN ('pending', 'approved')",
            'DELETE FROM identity.application_decision_mail WHERE account_id = :id AND sent_at IS NULL',
            'DELETE FROM identity.password_reset WHERE account_id = :id',
            'DELETE FROM identity.email_change WHERE account_id = :id',
            'DELETE FROM identity.email_verification WHERE account_id = :id',
            'DELETE FROM profile.account_details WHERE account_id = :id',
            'UPDATE profile.avatar SET discard_after = clock_timestamp() WHERE account_id = :id',
        ];
        foreach ($statements as $statement) {
            $db->prepare($statement)->execute(['id' => $id]);
        }
    }
}
