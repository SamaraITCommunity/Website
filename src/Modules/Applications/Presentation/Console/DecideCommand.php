<?php

declare(strict_types=1);

namespace App\Modules\Applications\Presentation\Console;

use App\Modules\Applications\Infrastructure\ApplicationReview;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'applications:decide', description: 'Approve or reject a pending application')]
final class DecideCommand extends Command
{
    public function __construct(private readonly ApplicationReview $review)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'volunteer-N or speaker-N')
            ->addArgument('decision', InputArgument::REQUIRED, 'approve or reject');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = $input->getArgument('id');
        $decision = match ($input->getArgument('decision')) {
            'approve' => 'approved',
            'reject' => 'rejected',
            default => null,
        };
        if ($decision === null || preg_match('/\A(volunteer|speaker)-([1-9][0-9]*)\z/', $id, $match) !== 1
            || ($number = filter_var($match[2], FILTER_VALIDATE_INT)) === false) {
            $output->writeln('<error>Use an application ID and approve or reject.</error>');
            return self::INVALID;
        }

        $result = $this->review->decide($match[1], $number, $decision);
        $output->writeln(match ($result) {
            'decided' => 'Application ' . $decision . '. Decision email queued.',
            'already_decided' => 'Application already ' . $decision . '.',
            'not_found' => '<error>Application not found.</error>',
            'not_pending' => '<error>Only a pending application can receive a decision.</error>',
            'no_slots' => '<error>No volunteer slots left for this task.</error>',
        });

        return in_array($result, ['decided', 'already_decided'], true) ? self::SUCCESS : self::FAILURE;
    }
}
