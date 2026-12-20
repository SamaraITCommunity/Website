<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Console;

use App\Modules\Identity\Infrastructure\PasswordResetMail;
use App\Shared\Mail\MailSettings;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Mailer\Transport;
use Throwable;

#[AsCommand(name: 'identity:send-password-reset-mail', description: 'Deliver queued password reset emails')]
final class SendPasswordResetMailCommand extends Command
{
    public function __construct(private readonly PasswordResetMail $mail)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $settings = MailSettings::fromEnvironment();
        if ($settings === null) {
            $output->writeln('<error>Configure MAILER_DSN, MAIL_FROM and FRONTEND_URL.</error>');
            return self::INVALID;
        }

        try {
            $result = $this->mail->deliver(Transport::fromDsn($settings->dsn), $settings);
        } catch (Throwable) {
            $output->writeln('<error>Password reset mail delivery failed.</error>');
            return self::FAILURE;
        }
        $output->writeln(sprintf('Sent: %d. Retrying later: %d.', $result['sent'], $result['postponed']));

        return $result['postponed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
