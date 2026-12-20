<?php

declare(strict_types=1);

namespace App\Modules\Events\Presentation\Console;

use App\Modules\Events\Infrastructure\Events;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'events:publication', description: 'Show, publish or unpublish an event')]
final class PublicationCommand extends Command
{
    public function __construct(private readonly Events $events)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('slug', InputArgument::REQUIRED, 'Event slug')
            ->addArgument('action', InputArgument::OPTIONAL, 'status, publish or unpublish', 'status');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $slug = $input->getArgument('slug');
        $action = $input->getArgument('action');
        if (strlen($slug) > 120 || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) !== 1) {
            $output->writeln('<error>Invalid event slug.</error>');
            return self::INVALID;
        }
        if (!in_array($action, ['status', 'publish', 'unpublish'], true)) {
            $output->writeln('<error>Use status, publish or unpublish.</error>');
            return self::INVALID;
        }

        $publication = $this->events->publication($slug, match ($action) {
            'status' => null,
            'publish' => true,
            'unpublish' => false,
        });
        if ($publication === null) {
            $output->writeln('<error>Event not found.</error>');
            return self::FAILURE;
        }

        $message = $publication['slug'] . ': ' . $publication['status'];
        if ($publication['published_at'] !== null) {
            $message .= ' (' . $publication['published_at'] . ')';
        }
        $output->writeln($message);
        return self::SUCCESS;
    }
}
