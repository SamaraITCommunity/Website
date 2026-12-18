<?php

declare(strict_types=1);

namespace App\Modules\Profile\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use PDO;
use Throwable;

final readonly class AccountProfiles
{
    public function __construct(private ConnectionFactory $factory, private Avatars $avatars) {}

    /** @return list<array{id: string, label: string}> */
    public function professions(): array
    {
        return $this->factory->create()->query('SELECT id, label FROM profile.profession ORDER BY position, id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function get(int $id, ?string $displayName): array
    {
        $query = $this->factory->create()->prepare('SELECT a.fields, p.id, p.label, v.id AS avatar_id, v.access_key
            FROM profile.account_details a LEFT JOIN profile.profession p ON p.id = a.profession_id
            LEFT JOIN profile.avatar v ON v.id = a.avatar_id WHERE a.account_id = :id');
        $query->execute(['id' => $id]);
        return $this->format($query->fetch(PDO::FETCH_ASSOC) ?: [], $displayName);
    }

    public function update(int $id, ?string $displayName, array $fields): array|string
    {
        $db = $this->factory->create();
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT id FROM identity.account WHERE id = :id AND is_active FOR NO KEY UPDATE');
            $lock->execute(['id' => $id]);
            if ($lock->fetchColumn() === false) {
                $db->rollBack();
                return 'AUTH_REQUIRED';
            }
            $changeAvatar = array_key_exists('avatarId', $fields);
            $avatar = $fields['avatarId'] ?? null;
            $previous = null;
            if ($changeAvatar) {
                $get = $db->prepare('SELECT avatar_id FROM profile.account_details WHERE account_id = :id');
                $get->execute(['id' => $id]);
                $previous = $get->fetchColumn() ?: null;
                if ($avatar !== null && !$this->lockAvatar($db, $id, $avatar)) {
                    $db->rollBack();
                    return 'avatarId';
                }
            }

            $row = $this->upsert($db, $id, $fields, $changeAvatar, $avatar);
            if ($row === null) {
                $db->rollBack();
                return 'professionId';
            }
            if ($changeAvatar && $avatar !== $previous) {
                $update = $db->prepare('UPDATE profile.avatar SET discard_after = CASE WHEN id = :avatar THEN NULL ELSE clock_timestamp() END
                    WHERE account_id = :owner AND (id = :next OR id = :previous)');
                $update->execute(['owner' => $id, 'avatar' => $avatar, 'next' => $avatar, 'previous' => $previous]);
            }
            $result = $this->format($row, $displayName);
            $db->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function lockAvatar(PDO $db, int $account, string $avatar): bool
    {
        $query = $db->prepare('SELECT id FROM profile.avatar WHERE account_id = :owner AND id = :id
            AND (discard_after IS NULL OR discard_after > clock_timestamp()) FOR UPDATE');
        $query->execute(['owner' => $account, 'id' => $avatar]);
        return $query->fetchColumn() !== false;
    }

    private function upsert(PDO $db, int $id, array $fields, bool $changeAvatar, ?string $avatar): ?array
    {
        $changeProfession = array_key_exists('professionId', $fields);
        $profession = $fields['professionId'] ?? null;
        unset($fields['professionId'], $fields['avatarId']);
        $query = $db->prepare(
            'WITH chosen AS (SELECT id FROM profile.profession WHERE id = :profession FOR KEY SHARE), updated AS (
                INSERT INTO profile.account_details (account_id, fields, profession_id, avatar_id)
                SELECT :id, CAST(:fields AS jsonb), (SELECT id FROM chosen), :avatar
                WHERE NOT CAST(:require_profession AS boolean) OR EXISTS (SELECT 1 FROM chosen)
                ON CONFLICT (account_id) DO UPDATE SET fields = profile.account_details.fields || excluded.fields,
                    profession_id = CASE WHEN CAST(:change_profession AS boolean) THEN excluded.profession_id
                        ELSE profile.account_details.profession_id END,
                    avatar_id = CASE WHEN CAST(:change_avatar AS boolean) THEN excluded.avatar_id
                        ELSE profile.account_details.avatar_id END
                RETURNING fields, profession_id, avatar_id
            ) SELECT u.fields, p.id, p.label, v.id AS avatar_id, v.access_key FROM updated u
                LEFT JOIN profile.profession p ON p.id = u.profession_id LEFT JOIN profile.avatar v ON v.id = u.avatar_id',
        );
        $query->execute([
            'id' => $id,
            'fields' => json_encode((object) $fields, JSON_THROW_ON_ERROR),
            'profession' => $profession,
            'avatar' => $avatar,
            'require_profession' => $profession === null ? 'false' : 'true',
            'change_profession' => $changeProfession ? 'true' : 'false',
            'change_avatar' => $changeAvatar ? 'true' : 'false',
        ]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private function format(array $row, ?string $displayName): array
    {
        return [
            ...[
                'fullName' => $displayName,
                'city' => null,
                'bio' => null,
                'company' => null,
                'programmingLanguages' => [],
                'links' => [],
            ],
            ...json_decode($row['fields'] ?? '{}', true, 16, JSON_THROW_ON_ERROR),
            'profession' => isset($row['id']) ? ['id' => $row['id'], 'label' => $row['label']] : null,
            'avatar' => isset($row['avatar_id']) ? $this->avatars->view($row['avatar_id'], $row['access_key']) : null,
        ];
    }
}
