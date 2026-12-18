<?php

declare(strict_types=1);

namespace App\Shared\Mail;

use App\Environment;

final readonly class MailSettings
{
    private function __construct(public string $dsn, public string $sender, public string $frontendUrl) {}

    public static function fromEnvironment(): ?self
    {
        $dsn = getenv('MAILER_DSN');
        $sender = getenv('MAIL_FROM');
        $url = getenv('FRONTEND_URL');
        if (!$dsn || !$sender || filter_var($sender, FILTER_VALIDATE_EMAIL) === false || !$url
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || !in_array(parse_url($url, PHP_URL_SCHEME), Environment::isProd() ? ['https'] : ['http', 'https'], true)
            || parse_url($url, PHP_URL_QUERY) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null
            || parse_url($url, PHP_URL_USER) !== null) {
            return null;
        }

        return new self($dsn, $sender, $url);
    }
}
