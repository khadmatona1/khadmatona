<?php

namespace App\Modules\AdsManager\Application;

use App\Models\User;

/**
 * Who may do what in the Ads Manager (spec §16). Enforced in controllers;
 * routes only let the five roles below in at all.
 *  - Admin: everything, the only one who activates or raises a budget.
 *  - MediaBuyer: creates (paused), pauses, duplicates, lowers budgets and
 *    *requests* activations / increases.
 *  - Manager: reads every figure.
 *  - Commercial / SeniorCommercial: their own prospects and qualification only.
 */
final class AdsAccess
{
    public static function isAdmin(User $user): bool
    {
        return $user->hasRole('Admin');
    }

    public static function canManageCampaigns(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'MediaBuyer']);
    }

    public static function canViewAds(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'MediaBuyer', 'Manager']);
    }

    public static function seesAllProspects(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'MediaBuyer', 'Manager']);
    }
}
