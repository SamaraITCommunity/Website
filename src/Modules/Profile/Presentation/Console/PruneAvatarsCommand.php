<?php

declare(strict_types=1);

namespace App\Modules\Profile\Presentation\Console;

use App\Modules\Profile\Infrastructure\Avatars;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'profile:prune-avatars', description: 'Remove expired avatar uploads')]
final class PruneAvatarsCommand extends Command
{
    public function __construct(private readonly Avatars $avatars)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('Removed avatars: ' . $this->avatars->prune());
        return self::SUCCESS;
    }
}
