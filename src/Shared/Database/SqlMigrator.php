<?php

declare(strict_types=1);

namespace App\Shared\Database;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

final readonly class SqlMigrator
{
    public function __construct(private ConnectionFactory $connectionFactory) {}

    public function migrate(string $schema): int
    {
        if (preg_match('/\A[a-z][a-z0-9_]*\z/', $schema) !== 1) {
            throw new InvalidArgumentException('Invalid migration schema.');
        }

        $directory = dirname(__DIR__, 3) . '/migrations/' . $schema;
        $files = glob($directory . '/*.sql');
        if ($files === false || $files === []) {
            throw new RuntimeException("Unable to read $schema migrations.");
        }
        sort($files, SORT_STRING);

        $db = $this->connectionFactory->create();
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT pg_advisory_xact_lock(hashtext(:key))');
            $lock->execute(['key' => "sitc.$schema.migrations"]);
            $db->exec("CREATE SCHEMA IF NOT EXISTS \"$schema\"");
            $table = "\"$schema\".schema_migration";
            $db->exec("CREATE TABLE IF NOT EXISTS $table (name text PRIMARY KEY, checksum text NOT NULL)");
            $get = $db->prepare("SELECT checksum FROM $table WHERE name = :name");
            $insert = $db->prepare("INSERT INTO $table (name, checksum) VALUES (:name, :checksum)");

            $count = 0;
            foreach ($files as $file) {
                $name = basename($file);
                $sql = file_get_contents($file);
                if ($sql === false) {
                    throw new RuntimeException("Unable to read migration: $name");
                }
                $checksum = hash('sha256', $sql);
                $get->execute(['name' => $name]);
                $existing = $get->fetchColumn();
                if ($existing !== false) {
                    if (!hash_equals((string) $existing, $checksum)) {
                        throw new RuntimeException("Applied migration was changed: $name");
                    }
                    continue;
                }

                $db->exec($sql);
                $insert->execute(['name' => $name, 'checksum' => $checksum]);
                ++$count;
            }
            $db->commit();
            return $count;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }
}
