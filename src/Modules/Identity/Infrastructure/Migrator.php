<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Shared\Database\SqlMigrator;

final readonly class Migrator
{
    public function __construct(private SqlMigrator $migrator) {}

    public function migrate(): int
    {
        return $this->migrator->migrate('identity');
    }
}
