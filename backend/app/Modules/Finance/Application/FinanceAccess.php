<?php

namespace App\Modules\Finance\Application;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who sees what in the expense / advance module:
 *  - Admin: everything.
 *  - Manager: everything, and validates operations.
 *  - Commercial / SeniorCommercial: only their own expenses and advances.
 */
class FinanceAccess
{
    public const COLLABORATOR_ROLES = ['Admin', 'Manager', 'SeniorCommercial', 'Commercial'];

    public static function canManage(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager']);
    }

    /** Null = no restriction, otherwise the only collaborator this user may see. */
    public static function ownScope(User $user): ?int
    {
        return self::canManage($user) ? null : $user->id;
    }

    /** @return Collection<int, User> */
    public static function collaborators(?int $only = null): Collection
    {
        return User::role(self::COLLABORATOR_ROLES)
            ->when($only !== null, fn ($query) => $query->whereKey($only))
            ->with('roles:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    public static function money(int|string|float|null $mad): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) ($mad ?? 0)), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
