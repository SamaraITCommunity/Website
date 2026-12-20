<?php

declare(strict_types=1);

namespace App\Modules\Events\Presentation\Console;

use App\Modules\Events\Infrastructure\Events;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'events:home-hero', description: 'Select or clear the featured event on the home page')]
final class HomeHeroCommand extends Command
{
    public function __construct(private readonly Events $events)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('slug', InputArgument::OPTIONAL)
            ->addOption('clear', null, InputOption::VALUE_NONE);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $slug = $input->getArgument('slug');
        if (($slug === null) !== $input->getOption('clear')) {
            $output->writeln('<error>Provide an event slug or --clear.</error>');
            return self::INVALID;
        }
        if (!$this->events->setHomeHero($slug)) {
            $output->writeln('<error>Event not found.</error>');
            return self::FAILURE;
        }

        $output->writeln($slug === null ? 'Featured event cleared.' : 'Featured event selected.');
        return self::SUCCESS;
    }
}
