<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http;

use App\Modules\Identity\Application\Authentication;
use App\Modules\Identity\Infrastructure\AccountDeletion;
use App\Modules\Identity\Infrastructure\Accounts;
use App\Modules\Identity\Infrastructure\Registration;
use App\Web\ApiProblem;
use App\Web\ApiResponse;
use App\Web\JsonInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Session\SessionInterface;

final readonly class AuthAction
{
    private const REGISTRATION_KEY = 'identity.pending_registration';
    private const IP_ATTEMPT_LIMIT = 100;
    private const EMAIL_ATTEMPT_LIMIT = 10;

    public function __construct(
        private Accounts $accounts,
        private Authentication $auth,
        private Registration $registration,
        private AccountDeletion $deletion,
        private CurrentAccount $currentAccount,
        private SessionInterface $session,
        private CsrfTokenInterface $csrf,
        private ApiResponse $responses,
    ) {}

    public function csrf(): ResponseInterface
    {
        return $this->responses->json(['token' => $this->csrf->getValue()]);
    }

    public function register(ServerRequestInterface $request): ResponseInterface
    {
        $input = JsonInput::read($request);
        [$email, $password] = $this->credentials($input, true);
        $this->limit($request, 'register', $email);

        $id = $this->registration->register($email, password_hash($password, PASSWORD_ARGON2ID), $this->returnTo($input));
        if ($id !== null) {
            $this->session->set(self::REGISTRATION_KEY, ['id' => $id, 'expiresAt' => time() + 1800]);
        }

        return $this->verificationRequired();
    }

    public function resend(ServerRequestInterface $request): ResponseInterface
    {
        $input = JsonInput::read($request);
        $email = $this->requireEmail($input, 'email');
        $this->limit($request, 'resend', $email);
        $this->registration->resend($email);

        return $this->responses->json(['accepted' => true], 202);
    }

    public function correctEmail(ServerRequestInterface $request): ResponseInterface
    {
        $pending = $this->session->get(self::REGISTRATION_KEY);
        if ($pending === null || $pending['expiresAt'] <= time()) {
            throw new ApiProblem(401, 'REGISTRATION_CONTEXT_EXPIRED', 'Начните регистрацию заново.');
        }

        $email = $this->requireEmail(JsonInput::read($request), 'newEmail');
        $this->limit($request, 'correct_email', $email);
        $result = $this->registration->correctEmail($pending['id'], $email);
        if ($result === 'EMAIL_UNAVAILABLE') {
            throw new ApiProblem(409, $result, 'Адрес уже используется.');
        }
        if ($result !== null) {
            throw new ApiProblem(401, $result, 'Регистрация уже завершена или недоступна.');
        }

        return $this->verificationRequired();
    }

    public function verify(ServerRequestInterface $request): ResponseInterface
    {
        $token = JsonInput::read($request)['token'] ?? null;
        if (!is_string($token) || preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1) {
            throw new ApiProblem(422, 'TOKEN_INVALID', 'Ссылка подтверждения недействительна.');
        }
        $this->limit($request, 'verify');

        $result = $this->registration->verify($token);
        if ($result === 'TOKEN_INVALID') {
            throw new ApiProblem(422, $result, 'Ссылка подтверждения недействительна.');
        }
        if ($result === 'TOKEN_EXPIRED_OR_USED') {
            throw new ApiProblem(409, $result, 'Срок ссылки истёк или она уже использована.');
        }

        $this->auth->signIn($result['id'], $result['version']);
        $this->session->remove(self::REGISTRATION_KEY);
        $account = $this->currentAccount->requirePermission();

        return $this->authenticated($account, $result['returnTo']);
    }

    public function login(ServerRequestInterface $request): ResponseInterface
    {
        $input = JsonInput::read($request);
        [$email, $password] = $this->credentials($input, false);
        $this->limit($request, 'login', $email);

        $result = $this->auth->login($email, $password);
        if ($result === 'INVALID_CREDENTIALS') {
            throw new ApiProblem(401, $result, 'Неверный email или пароль.');
        }
        if ($result === 'EMAIL_NOT_VERIFIED') {
            throw new ApiProblem(403, $result, 'Подтвердите адрес электронной почты.');
        }
        $this->session->remove(self::REGISTRATION_KEY);

        return $this->authenticated($result, $this->returnTo($input));
    }

    public function logout(ServerRequestInterface $request): ResponseInterface
    {
        $this->currentAccount->requirePermission();
        return $this->endSession($request);
    }

    public function deleteAccount(ServerRequestInterface $request): ResponseInterface
    {
        $account = $this->currentAccount->requirePermission();
        $this->limit($request, 'delete_account', $account['email']);
        $password = JsonInput::read($request)['currentPassword'] ?? null;
        if (!Authentication::validPassword($password, 1)) {
            throw ApiProblem::validation(['currentPassword' => ['Введите текущий пароль.']]);
        }
        $result = $this->deletion->delete((int) $account['id'], (int) $account['auth_version'], $password);
        if ($result === 'AUTH_REQUIRED') {
            throw new ApiProblem(401, $result, 'Войдите в аккаунт.');
        }
        if ($result === 'INVALID_CURRENT_PASSWORD') {
            throw new ApiProblem(403, $result, 'Неверный текущий пароль.');
        }

        return $this->endSession($request);
    }

    private function endSession(ServerRequestInterface $request): ResponseInterface
    {
        $cookie = $this->session->getCookieParameters();
        $name = $this->session->getName();
        $this->auth->logout();

        $domain = $cookie['domain'] ?: $request->getUri()->getHost();
        $expired = $name . '=; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
        $expired .= '; Path=' . $cookie['path'] . '; Domain=' . $domain . '; HttpOnly; SameSite=Lax';
        if ($cookie['secure']) {
            $expired .= '; Secure';
        }

        return $this->responses->noContent()->withAddedHeader('Set-Cookie', $expired);
    }

    private function authenticated(array $account, ?string $returnTo): ResponseInterface
    {
        return $this->responses->json(['user' => $this->currentAccount->payload($account), 'returnTo' => $returnTo]);
    }

    private function verificationRequired(): ResponseInterface
    {
        return $this->responses->json(['nextStep' => 'verify_email'], 202);
    }

    private function requireEmail(array $input, string $field): string
    {
        $email = $this->email($input[$field] ?? null);
        if ($email === null) {
            throw ApiProblem::validation([$field => ['Введите корректный адрес электронной почты.']]);
        }
        return $email;
    }

    private function email(mixed $value): ?string
    {
        $value = is_string($value) ? Authentication::normalizeEmail($value) : '';
        return strlen($value) <= 254 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : null;
    }

    /** @return array{string, string} */
    private function credentials(array $input, bool $register): array
    {
        $email = $this->email($input['email'] ?? null);
        $password = $input['password'] ?? null;
        $errors = [];
        if ($email === null) {
            $errors['email'] = ['Введите корректный адрес электронной почты.'];
        }
        if (!Authentication::validPassword($password, $register ? 8 : 1)) {
            $errors['password'] = [$register ? 'Пароль должен содержать от 8 до 128 символов.' : 'Введите пароль.'];
        }
        if ($errors !== []) {
            throw ApiProblem::validation($errors);
        }

        return [$email, $password];
    }

    private function limit(ServerRequestInterface $request, string $operation, ?string $email = null): void
    {
        $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown');
        if (!$this->accounts->allowAttempt($operation . ':ip', $ip, self::IP_ATTEMPT_LIMIT)
            || ($email !== null && !$this->accounts->allowAttempt($operation . ':email', $email, self::EMAIL_ATTEMPT_LIMIT))) {
            throw new ApiProblem(429, 'RATE_LIMITED', 'Слишком много попыток. Попробуйте через 15 минут.');
        }
    }

    private function returnTo(array $input): ?string
    {
        $value = $input['returnTo'] ?? null;
        $routes = '~\A(?:/profile(?:/settings|/applications)?|/volunteer/[a-zA-Z0-9_-]+(?:/apply)?'
            . '|/speaker/apply(?:\?event=[a-zA-Z0-9_-]+)?)\z~';
        return is_string($value) && strlen($value) <= 256 && preg_match($routes, $value) === 1 ? $value : null;
    }
}
