<?php

namespace App\Core\Auth\Application;

use App\Core\Auth\Application\TwoFactor\TwoFactorService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginAction
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    /**
     * @param  array{email: string, password: string}  $credentials
     */
    public function execute(Request $request, array $credentials, bool $remember, ?string $code = null): User
    {
        $guard = Auth::guard('web');
        // Check the password without opening a session, so an account with a
        // second factor gets no session until its code is checked too.
        $candidate = $guard->getProvider()->retrieveByCredentials(['email' => $credentials['email']]);
        if ($candidate instanceof User && $candidate->is_active && $guard->getProvider()->validateCredentials($candidate, $credentials) && $this->twoFactor->enabled($candidate)) {
            if ($code === null || $code === '') {
                throw ValidationException::withMessages(['code' => __('auth.two_factor_required')]);
            }
            if (! $this->twoFactor->check($candidate, $code)) {
                throw ValidationException::withMessages(['code' => __('auth.two_factor_invalid')]);
            }
        }

        if (! $guard->attempt($credentials, $remember)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();

        if (! $user->is_active) {
            Auth::guard('web')->logout();

            throw ValidationException::withMessages([
                'email' => __('auth.deactivated'),
            ]);
        }

        $request->session()->regenerate();

        // Sidebar/dashboard routing need the role immediately after login,
        // not just after a follow-up /auth/me round trip - UserResource
        // reads `roles` via whenLoaded(), which is silently omitted unless
        // this is here.
        return $user->load('roles');
    }
}
