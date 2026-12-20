<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http;

use App\Modules\Identity\Application\Authentication;
use App\Modules\Identity\Infrastructure\Accounts;
use App\Modules\Identity\Infrastructure\PasswordResets;
use App\Web\ApiProblem;
use App\Web\ApiResponse;
use App\Web\JsonInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class PasswordAction
{
    public function __construct(
        private Accounts $accounts,
        private CurrentAccount $currentAccount,
        private PasswordResets $resets,
        private ApiResponse $responses,
    ) {}

    public function forgot(ServerRequestInterface $request): ResponseInterface
    {
        $input = JsonInput::read($request)['email'] ?? null;
        $email = is_string($input) ? Authentication::normalizeEmail($input) : '';
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ApiProblem::validation(['email' => ['Введите корректный адрес электронной почты.']]);
        }

        $this->limit($request, 'password_request', $email);
        $this->resets->request($email);

        return $this->responses->json(['accepted' => true], 202);
    }

    public function changeRequest(ServerRequestInterface $request): ResponseInterface
    {
        $account = $this->currentAccount->requirePermission();
        $this->limit($request, 'password_request', $account['email']);
        $this->resets->request($account['email'], $account);

        return $this->responses->json(['accepted' => true], 202);
    }

    public function reset(ServerRequestInterface $request): ResponseInterface
    {
        $input = JsonInput::read($request);
        $this->limit($request, 'password_reset');
        $token = $input['token'] ?? null;
        if (!is_string($token) || preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1) {
            throw new ApiProblem(422, 'TOKEN_INVALID', 'Ссылка для смены пароля недействительна.');
        }
        $password = $input['newPassword'] ?? null;
        if (!Authentication::validPassword($password)) {
            throw ApiProblem::validation(['newPassword' => ['Пароль должен содержать от 8 до 128 символов.']]);
        }

        $error = $this->resets->reset($token, password_hash($password, PASSWORD_ARGON2ID));
        match ($error) {
            'TOKEN_INVALID' => throw new ApiProblem(422, $error, 'Ссылка для смены пароля недействительна.'),
            'TOKEN_EXPIRED_OR_USED' => throw new ApiProblem(409, $error, 'Срок ссылки истёк или она уже использована.'),
            null => null,
        };

        return $this->responses->noContent();
    }

    private function limit(ServerRequestInterface $request, string $kind, ?string $email = null): void
    {
        $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown');
        if (!$this->accounts->allowAttempt($kind . ':ip', $ip, 30)
            || ($email !== null && !$this->accounts->allowAttempt($kind . ':email', $email, 5))) {
            throw new ApiProblem(429, 'RATE_LIMITED', 'Слишком много попыток. Попробуйте через 15 минут.');
        }
    }
}
