<?php

declare(strict_types=1);

namespace App\Modules\Profile\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use PDO;

final readonly class AccountProfiles
{
    public function __construct(private ConnectionFactory $factory) {}

    /** @return list<array{id: string, label: string}> */
    public function professions(): array
    {
        return $this->factory->create()->query('SELECT id, label FROM profile.profession ORDER BY position, id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function get(int $id, ?string $displayName): array
    {
        $query = $this->factory->create()->prepare('SELECT a.fields, p.id, p.label FROM profile.account_details a
            LEFT JOIN profile.profession p ON p.id = a.profession_id WHERE a.account_id = :id');
        $query->execute(['id' => $id]);
        return $this->format($query->fetch(PDO::FETCH_ASSOC) ?: [], $displayName);
    }

    public function update(int $id, ?string $displayName, array $fields): ?array
    {
        $changeProfession = array_key_exists('professionId', $fields);
        $profession = $fields['professionId'] ?? null;
        unset($fields['professionId']);
        $query = $this->factory->create()->prepare(
            'WITH chosen AS (SELECT id FROM profile.profession WHERE id = :profession FOR KEY SHARE), updated AS (
                INSERT INTO profile.account_details (account_id, fields, profession_id)
                SELECT :id, CAST(:fields AS jsonb), (SELECT id FROM chosen)
                WHERE NOT CAST(:require_profession AS boolean) OR EXISTS (SELECT 1 FROM chosen)
                ON CONFLICT (account_id) DO UPDATE SET fields = profile.account_details.fields || excluded.fields,
                    profession_id = CASE WHEN CAST(:change_profession AS boolean) THEN excluded.profession_id
                        ELSE profile.account_details.profession_id END
                RETURNING fields, profession_id
            ) SELECT u.fields, p.id, p.label FROM updated u LEFT JOIN profile.profession p ON p.id = u.profession_id',
        );
        $query->execute([
            'id' => $id,
            'fields' => json_encode((object) $fields, JSON_THROW_ON_ERROR),
            'profession' => $profession,
            'require_profession' => $profession === null ? 'false' : 'true',
            'change_profession' => $changeProfession ? 'true' : 'false',
        ]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $this->format($row, $displayName);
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
                'avatar' => null,
            ],
            ...json_decode($row['fields'] ?? '{}', true, 16, JSON_THROW_ON_ERROR),
            'profession' => isset($row['id']) ? ['id' => $row['id'], 'label' => $row['label']] : null,
        ];
    }
}
