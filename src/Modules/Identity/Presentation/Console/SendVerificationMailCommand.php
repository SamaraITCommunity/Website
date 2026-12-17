<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Console;

use App\Modules\Identity\Infrastructure\VerificationMail;
use App\Shared\Mail\MailSettings;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Mailer\Transport;
use Throwable;

#[AsCommand(name: 'identity:send-verification-mail', description: 'Deliver queued registration emails')]
final class SendVerificationMailCommand extends Command
{
    public function __construct(private readonly VerificationMail $mail)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $settings = MailSettings::fromEnvironment();
        if ($settings === null) {
            $output->writeln('<error>Configure MAILER_DSN, MAIL_FROM and FRONTEND_URL.</error>');
            return Command::INVALID;
        }

        try {
            $result = $this->mail->deliver(Transport::fromDsn($settings->dsn), $settings->sender, $settings->frontendUrl);
        } catch (Throwable) {
            $output->writeln('<error>Verification mail delivery failed.</error>');
            return Command::FAILURE;
        }
        $output->writeln(sprintf('Sent: %d. Retrying later: %d.', $result['sent'], $result['postponed']));

        return $result['postponed'] === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
