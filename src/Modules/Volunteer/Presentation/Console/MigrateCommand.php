<?php

declare(strict_types=1);

namespace App\Modules\Volunteer\Presentation\Console;

use App\Shared\Database\SqlMigrator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'volunteer:migrate', description: 'Apply volunteer database migrations')]
final class MigrateCommand extends Command
{
    public function __construct(private readonly SqlMigrator $migrator)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('Applied volunteer migrations: ' . $this->migrator->migrate('volunteer'));
        return self::SUCCESS;
    }
}
