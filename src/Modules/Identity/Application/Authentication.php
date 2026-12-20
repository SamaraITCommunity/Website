<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Infrastructure\Accounts;
use Yiisoft\Session\SessionInterface;

final readonly class Authentication
{
    // Keep password verification comparable when the email has no account.
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$SGg0ZWxBZndJOWhFMi40YQ$xPC2rKRS6NcjuGql1h4vpsKHhb3ZqMmD3Rasep+un+8';
    private const ACCOUNT_KEY = 'identity.account_id';
    private const VERSION_KEY = 'identity.auth_version';

    public function __construct(private Accounts $accounts, private SessionInterface $session) {}

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /** @psalm-assert-if-true string $value */
    public static function validPassword(mixed $value, int $minimumLength = 8): bool
    {
        return is_string($value) && strlen($value) <= 512 && !str_contains($value, "\0")
            && mb_strlen($value) >= $minimumLength && mb_strlen($value) <= 128;
    }

    /** @return array|string A signed-in account or an API error code. */
    public function login(string $email, string $password): array|string
    {
        $account = $this->accounts->findByEmail(self::normalizeEmail($email));
        $hash = $account['password_hash'] ?? self::DUMMY_HASH;
        $valid = self::matchesPassword($password, $hash);
        if (!$valid || $account === null || !$account['is_active']) {
            return 'INVALID_CREDENTIALS';
        }
        if ($account['email_verified_at'] === null) {
            return 'EMAIL_NOT_VERIFIED';
        }

        $this->signIn((int) $account['id'], (int) $account['auth_version']);
        unset($account['password_hash']);
        return $account;
    }

    public static function matchesPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash)
            && (password_get_info($hash)['algoName'] !== 'bcrypt' || strlen($password) <= 72);
    }

    public function signIn(int $id, int $version): void
    {
        $this->session->regenerateId();
        $this->session->set(self::ACCOUNT_KEY, $id);
        $this->session->set(self::VERSION_KEY, $version);
    }

    public function currentUser(): ?array
    {
        $id = $this->session->get(self::ACCOUNT_KEY);
        if (!is_int($id)) {
            return null;
        }
        $account = $this->accounts->findById($id);
        $version = $this->session->get(self::VERSION_KEY) ?? 0;
        if ($account === null || !$account['is_active'] || $account['email_verified_at'] === null || $version !== (int) $account['auth_version']) {
            $this->session->remove(self::ACCOUNT_KEY);
            $this->session->remove(self::VERSION_KEY);
            return null;
        }
        return $account;
    }

    public function logout(): void
    {
        $this->session->clear();
        $this->session->destroy();
    }
}
