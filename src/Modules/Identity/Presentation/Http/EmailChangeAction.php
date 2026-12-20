<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http;

use App\Modules\Identity\Application\Authentication;
use App\Modules\Identity\Infrastructure\Accounts;
use App\Modules\Identity\Infrastructure\EmailChanges;
use App\Web\ApiProblem;
use App\Web\ApiResponse;
use App\Web\JsonInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class EmailChangeAction
{
    public function __construct(
        private Accounts $accounts,
        private CurrentAccount $currentAccount,
        private Authentication $auth,
        private EmailChanges $changes,
        private ApiResponse $responses,
    ) {}

    public function request(ServerRequestInterface $request): ResponseInterface
    {
        $account = $this->currentAccount->requirePermission();
        $input = JsonInput::read($request)['newEmail'] ?? null;
        $email = is_string($input) ? Authentication::normalizeEmail($input) : '';
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ApiProblem::validation(['newEmail' => ['Введите корректный адрес электронной почты.']]);
        }
        $this->limit('request', (string) $account['id'], 5);
        $error = $this->changes->request((int) $account['id'], (int) $account['auth_version'], $email);
        if ($error !== null) {
            $this->fail($error);
        }

        return $this->responses->json(['accepted' => true], 202);
    }

    public function confirm(ServerRequestInterface $request): ResponseInterface
    {
        $account = $this->currentAccount->requirePermission();
        $this->limit('confirm', (string) $account['id'], 15);
        $token = JsonInput::read($request)['token'] ?? null;
        if (!is_string($token) || preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1) {
            $this->fail('TOKEN_INVALID');
        }
        $result = $this->changes->confirm((int) $account['id'], (int) $account['auth_version'], $token);
        if (is_string($result)) {
            $this->fail($result);
        }
        $this->auth->signIn((int) $account['id'], $result);

        return $this->responses->noContent();
    }

    private function limit(string $action, string $id, int $maximum): void
    {
        if (!$this->accounts->allowAttempt('email_change:' . $action, $id, $maximum)) {
            throw new ApiProblem(429, 'RATE_LIMITED', 'Слишком много попыток. Попробуйте через 15 минут.');
        }
    }

    private function fail(string $error): never
    {
        throw match ($error) {
            'AUTH_REQUIRED' => new ApiProblem(401, $error, 'Войдите в аккаунт.'),
            'EMAIL_UNAVAILABLE' => new ApiProblem(409, $error, 'Адрес уже используется.'),
            'EMAIL_UNCHANGED' => ApiProblem::validation(['newEmail' => ['Введите новый адрес электронной почты.']]),
            'TOKEN_INVALID' => new ApiProblem(422, $error, 'Ссылка подтверждения недействительна.'),
            'TOKEN_EXPIRED_OR_USED' => new ApiProblem(409, $error, 'Срок ссылки истёк или она уже использована.'),
        };
    }
}
