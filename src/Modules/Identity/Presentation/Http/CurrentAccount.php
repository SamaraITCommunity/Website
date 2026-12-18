<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http;

use App\Modules\Identity\Application\Authentication;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Profile\Infrastructure\AccountProfiles;
use App\Web\ApiProblem;

final readonly class CurrentAccount
{
    public function __construct(private Authentication $auth, private AccountProfiles $profiles) {}

    public function requirePermission(string $permission = 'account.view'): array
    {
        $account = $this->auth->currentUser();
        if ($account === null) {
            throw new ApiProblem(401, 'AUTH_REQUIRED', 'Войдите в аккаунт.');
        }
        if (!Permissions::allows($account['access_role'], $permission)) {
            throw new ApiProblem(403, 'FORBIDDEN', 'Недостаточно прав.');
        }
        return $account;
    }

    public function payload(array $account): array
    {
        return [
            'id' => (string) $account['id'],
            'email' => $account['email'],
            'emailVerified' => $account['email_verified_at'] !== null,
            'profile' => $this->profiles->get((int) $account['id'], $account['display_name']),
        ];
    }
}
