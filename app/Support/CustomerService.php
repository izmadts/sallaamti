<?php

namespace App\Support;

use App\Models\User;

/**
 * Customer service staff (CSR), owner 20 Dec 2026.
 *
 * A CSR account has the "matchmaker" role (so it can use the NC app and work
 * the leads admin assigns to it, like any counselor) plus a staff role holding
 * the "verification-fee.manage" permission. That permission lets her upload a
 * client's verification-fee receipt from the NC app (admin still confirms it)
 * and shows her as "Customer Service" in the member app's counselor list.
 *
 * checkPermissionTo() is used on purpose instead of can(): the admin role's
 * Gate::before bypass must not turn every admin into a CSR.
 */
class CustomerService
{
    public static function isCsr(?User $user): bool
    {
        if (! $user || ! $user->hasRole('matchmaker')) {
            return false;
        }

        return rescue(fn () => $user->checkPermissionTo('verification-fee.manage'), false, false);
    }

    /** May this NC-app user upload a client's verification-fee receipt? */
    public static function canCollectFee(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        // Owner, 24 Dec 2026: every CR task is allowed to Nikah Counselors
        // too, so any counselor (remote) may upload the receipt, like a CSR
        // (in-office). Admin still confirms the payment either way.
        // Switch: services.nikah.nc_collects_verification_fee (on by default).
        if (config('services.nikah.nc_collects_verification_fee') && MatchmakerStageAccess::stageFor($user) !== null) {
            return true;
        }

        return self::isCsr($user);
    }
}
