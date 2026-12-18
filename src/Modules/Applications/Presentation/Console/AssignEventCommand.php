<?php

declare(strict_types=1);

namespace App\Modules\Applications\Presentation\Console;

use App\Modules\Events\Infrastructure\SpeakerApplications;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'applications:assign-event', description: 'Assign a published SITC event to a talk from the bank')]
final class AssignEventCommand extends Command
{
    public function __construct(private readonly SpeakerApplications $applications)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'speaker-N')
            ->addArgument('slug', InputArgument::REQUIRED, 'Event slug');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $slug = $input->getArgument('slug');
        if (preg_match('/\Aspeaker-([1-9][0-9]*)\z/', $input->getArgument('id'), $match) !== 1
            || ($id = filter_var($match[1], FILTER_VALIDATE_INT)) === false
            || strlen($slug) > 120 || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) !== 1) {
            $output->writeln('<error>Use a speaker application ID and an event slug.</error>');
            return self::INVALID;
        }

        $result = $this->applications->assignEvent($id, $slug);
        $output->writeln(match ($result) {
            'assigned' => 'Event assigned.',
            'already_assigned' => 'Event already assigned.',
            'event_unavailable' => '<error>Published SITC event not found.</error>',
            'not_found' => '<error>Speaker application not found.</error>',
            'cancelled' => '<error>A cancelled application cannot be assigned.</error>',
            'not_talk_bank' => '<error>Only applications from the talk bank can receive an assignment.</error>',
        });

        return in_array($result, ['assigned', 'already_assigned'], true) ? self::SUCCESS : self::FAILURE;
    }
}
