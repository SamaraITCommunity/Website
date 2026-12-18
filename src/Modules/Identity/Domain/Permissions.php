<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

final class Permissions
{
    public static function allows(string $role, string $permission): bool
    {
        return in_array($permission, self::grantedTo($role), true);
    }

    /** @return list<string> */
    public static function grantedTo(string $role): array
    {
        return match ($role) {
            'user' => ['account.view'],
            'moderator' => ['account.view', 'content.moderate'],
            'admin' => ['account.view', 'content.moderate', 'access.manage'],
            default => [],
        };
    }
}
