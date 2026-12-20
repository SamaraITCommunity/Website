<?php

declare(strict_types=1);

namespace App\Modules\Applications\Presentation\Console;

use App\Modules\Applications\Infrastructure\ApplicationReview;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'applications:pending', description: 'List the oldest pending applications')]
final class PendingCommand extends Command
{
    public function __construct(private readonly ApplicationReview $review)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $table = new Table($output);
        $table->setHeaders(['ID', 'Title', 'Submitted at']);
        foreach ($this->review->pending() as $row) {
            $title = preg_replace('/[\p{Cc}]/u', ' ', $row['title']) ?? '';
            $table->addRow([$row['id'], OutputFormatter::escape($title), $row['submitted_at']]);
        }
        $table->render();
        return self::SUCCESS;
    }
}
