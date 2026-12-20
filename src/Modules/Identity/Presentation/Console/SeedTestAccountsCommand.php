<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Console;

use App\Environment;
use App\Shared\Database\ConnectionFactory;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'identity:seed-test-accounts', description: 'Create local development accounts')]
final class SeedTestAccountsCommand extends Command
{
    private const ACCOUNTS = [
        ['member@sitc.test', 'Тестовый участник', 'user'],
        ['moderator@sitc.test', 'Тестовый модератор', 'moderator'],
        ['admin@sitc.test', 'Тестовый администратор', 'admin'],
    ];

    public function __construct(private readonly ConnectionFactory $factory)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (Environment::appEnv() !== Environment::DEV) {
            $output->writeln('<error>Test accounts can only be created in the development environment.</error>');
            return self::INVALID;
        }

        $db = $this->factory->create();
        $insert = $db->prepare(
            'INSERT INTO identity.account (email, display_name, password_hash, access_role, email_verified_at)
             VALUES (:email, :name, :password_hash, :role, now()) ON CONFLICT (email) DO NOTHING',
        );
        $created = [];
        $db->beginTransaction();
        try {
            foreach (self::ACCOUNTS as [$email, $name, $role]) {
                $password = bin2hex(random_bytes(16));
                $insert->execute([
                    'email' => $email,
                    'name' => $name,
                    'password_hash' => password_hash($password, PASSWORD_ARGON2ID),
                    'role' => $role,
                ]);
                if ($insert->rowCount() === 1) {
                    $created[] = [$email, $password, $role];
                }
            }
            $db->commit();
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }

        $output->writeln("email\tpassword\trole");
        foreach ($created as $account) {
            $output->writeln(implode("\t", $account));
        }

        return self::SUCCESS;
    }
}
