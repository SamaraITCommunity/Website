<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Console;

use App\Environment;
use App\Modules\Identity\Infrastructure\VerificationMail;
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
        $dsn = getenv('MAILER_DSN');
        $sender = getenv('MAIL_FROM');
        $url = getenv('FRONTEND_URL');
        if (!$dsn || !$sender || filter_var($sender, FILTER_VALIDATE_EMAIL) === false || !$url
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || !in_array(parse_url($url, PHP_URL_SCHEME), Environment::isProd() ? ['https'] : ['http', 'https'], true)
            || parse_url($url, PHP_URL_QUERY) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null
            || parse_url($url, PHP_URL_USER) !== null) {
            $output->writeln('<error>Configure MAILER_DSN, MAIL_FROM and FRONTEND_URL.</error>');
            return Command::INVALID;
        }

        try {
            $result = $this->mail->deliver(Transport::fromDsn($dsn), $sender, $url);
        } catch (Throwable) {
            $output->writeln('<error>Verification mail delivery failed.</error>');
            return Command::FAILURE;
        }
        $output->writeln(sprintf('Sent: %d. Retrying later: %d.', $result['sent'], $result['postponed']));

        return $result['postponed'] === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
