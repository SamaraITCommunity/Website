<?php

declare(strict_types=1);

namespace App\Modules\Profile\Presentation\Http;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Infrastructure\Accounts;
use App\Modules\Identity\Presentation\Http\CurrentAccount;
use App\Modules\Profile\Infrastructure\AccountProfiles;
use App\Web\ApiProblem;
use App\Web\ApiResponse;
use App\Web\JsonInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class AccountAction
{
    private const TEXT_LIMITS = ['fullName' => 100, 'city' => 100, 'bio' => 2000, 'company' => 150];

    public function __construct(
        private CurrentAccount $currentAccount,
        private Accounts $accounts,
        private AccountProfiles $profiles,
        private ApiResponse $responses,
    ) {}

    public function me(): ResponseInterface
    {
        return $this->responses->json($this->currentAccount->payload($this->currentAccount->requirePermission()));
    }

    public function access(): ResponseInterface
    {
        $account = $this->currentAccount->requirePermission();
        $role = $account['access_role'];

        return $this->responses->json([
            'role' => $role,
            'permissions' => Permissions::grantedTo($role),
            'communityRoles' => $this->accounts->activeCommunityRoles((int) $account['id']),
        ]);
    }

    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $account = $this->currentAccount->requirePermission();
        $id = (int) $account['id'];
        $displayName = $account['display_name'];
        $fields = $this->validate(JsonInput::read($request));

        if (!isset($fields['fullName']) && $this->profiles->get($id, $displayName)['fullName'] === null) {
            throw ApiProblem::validation(['fullName' => ['Укажите имя и фамилию.']]);
        }

        $updated = $this->profiles->update($id, $displayName, $fields);
        if ($updated === 'AUTH_REQUIRED') {
            throw new ApiProblem(401, $updated, 'Войдите в аккаунт.');
        }
        if (is_string($updated)) {
            throw ApiProblem::validation([$updated => [$updated === 'avatarId'
                ? 'Загрузите изображение заново.' : 'Выберите профессию из справочника.']]);
        }

        return $this->responses->json($updated);
    }

    private function validate(array $input): array
    {
        $fields = [];
        $errors = [];
        foreach ($input as $field => $value) {
            if (isset(self::TEXT_LIMITS[$field])) {
                $text = is_string($value) ? trim($value) : null;
                if ($field !== 'fullName' && $value === null) {
                    $fields[$field] = null;
                } elseif ($text === null || $text === '' || str_contains($text, "\0")
                    || mb_strlen($text) > self::TEXT_LIMITS[$field]) {
                    $errors[$field] = ['Введите непустое значение до ' . self::TEXT_LIMITS[$field] . ' символов.'];
                } else {
                    $fields[$field] = $text;
                }
                continue;
            }

            if ($field === 'programmingLanguages' || $field === 'links') {
                $list = $this->validateList($value, $field === 'links');
                if ($list === null) {
                    $errors[$field] = ['Проверьте значения списка и его длину. Допускается до 20 элементов.'];
                } else {
                    $fields[$field] = $list;
                }
                continue;
            }

            if ($field === 'professionId') {
                if ($value === null || (is_string($value) && strlen($value) <= 64 && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $value) === 1)) {
                    $fields[$field] = $value;
                } else {
                    $errors[$field] = ['Выберите профессию из справочника.'];
                }
                continue;
            }

            if ($field === 'avatarId') {
                if ($value === null || (is_string($value) && preg_match('/\A[0-9a-f]{32}\z/', $value) === 1)) {
                    $fields[$field] = $value;
                } else {
                    $errors[$field] = ['Загрузите изображение заново.'];
                }
                continue;
            }

            $errors[$field] = ['Поле недоступно для редактирования.'];
        }
        if ($errors !== []) {
            throw ApiProblem::validation($errors);
        }

        return $fields;
    }

    private function validateList(mixed $value, bool $links): ?array
    {
        if (!is_array($value) || count($value) > 20) {
            return null;
        }
        $items = [];
        foreach ($value as $item) {
            $item = is_string($item) ? trim($item) : '';
            if ($item === '' || str_contains($item, "\0") || mb_strlen($item) > ($links ? 2048 : 50)) {
                return null;
            }
            if ($links && (!str_starts_with($item, 'https://') || filter_var($item, FILTER_VALIDATE_URL) === false
                || parse_url($item, PHP_URL_USER) !== null || parse_url($item, PHP_URL_PASS) !== null)) {
                return null;
            }
            $items[] = $item;
        }
        return $items;
    }
}
