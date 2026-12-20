<?php

namespace App\Core\Auth\Application\TwoFactor;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Opt-in authenticator-app second factor for staff accounts. */
class TwoFactorService
{
    public function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null;
    }

    /** Step 1: a fresh secret, not active until confirmed with a code. */
    public function start(User $user): array
    {
        $secret = Totp::newSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        return ['secret' => $secret, 'otpauth_url' => Totp::uri($secret, $user->email, 'Khadmatona')];
    }

    /** Step 2: the first code from the app turns it on; returns the one-time recovery codes. */
    public function confirm(User $user, string $code): array
    {
        if (! $user->two_factor_secret || ! $this->acceptCode($user, $code)) {
            throw ValidationException::withMessages(['code' => __('auth.two_factor_invalid')]);
        }
        $codes = collect(range(1, 8))->map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => array_map(fn ($c) => Hash::make($c), $codes),
        ])->save();

        return $codes;
    }

    public function disable(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
    }

    /** At login: an app code (once per step) or an unused recovery code. */
    public function check(User $user, string $code): bool
    {
        if ($this->acceptCode($user, $code)) {
            return true;
        }
        $normalized = Str::upper(trim($code));
        $hashes = $user->two_factor_recovery_codes ?? [];
        foreach ($hashes as $index => $hash) {
            if (Hash::check($normalized, $hash)) {
                unset($hashes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();

                return true;
            }
        }

        return false;
    }

    private function acceptCode(User $user, string $code): bool
    {
        $step = Totp::verify((string) $user->two_factor_secret, $code);
        if ($step === null || ($user->two_factor_last_step !== null && $step <= $user->two_factor_last_step)) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }
}
