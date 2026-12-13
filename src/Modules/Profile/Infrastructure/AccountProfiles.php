<?php

declare(strict_types=1);

namespace App\Modules\Profile\Infrastructure;

use App\Shared\Database\ConnectionFactory;

final readonly class AccountProfiles
{
    public function __construct(private ConnectionFactory $factory) {}

    public function get(int $id, ?string $displayName): array
    {
        $query = $this->factory->create()->prepare('SELECT fields FROM profile.account_details WHERE account_id = :id');
        $query->execute(['id' => $id]);
        return $this->format($query->fetchColumn() ?: '{}', $displayName);
    }

    public function update(int $id, ?string $displayName, array $fields): array
    {
        $query = $this->factory->create()->prepare(
            'INSERT INTO profile.account_details (account_id, fields) VALUES (:id, CAST(:fields AS jsonb))
             ON CONFLICT (account_id) DO UPDATE SET fields = profile.account_details.fields || excluded.fields
             RETURNING fields',
        );
        $query->execute(['id' => $id, 'fields' => json_encode((object) $fields, JSON_THROW_ON_ERROR)]);
        return $this->format($query->fetchColumn(), $displayName);
    }

    private function format(string $fields, ?string $displayName): array
    {
        return [
            ...[
                'fullName' => $displayName,
                'city' => null,
                'profession' => null,
                'bio' => null,
                'company' => null,
                'programmingLanguages' => [],
                'links' => [],
                'avatar' => null,
            ],
            ...json_decode($fields, true, 16, JSON_THROW_ON_ERROR),
        ];
    }
}
