<?php

use App\Core\Auth\Application\TwoFactor\Totp;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

beforeEach(fn () => $this->withHeader('Referer', config('app.url'))->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class));

test('the TOTP codes match RFC 6238 test vectors', function () {
    // RFC 6238 appendix B, SHA1 secret "12345678901234567890" (base32 below), T=59 -> 94287082 (last 6 digits).
    expect(Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv(59, 30)))->toBe('287082')
        ->and(Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv(1111111109, 30)))->toBe('081804');
});

test('a user turns on 2FA, then needs a code to log in, each code works once, recovery codes work', function () {
    $user = User::factory()->create(['password' => 'Password123']);

    $secret = $this->actingAs($user)->postJson('/api/v1/auth/two-factor')->assertOk()
        ->assertJsonPath('data.otpauth_url', fn ($url) => str_starts_with($url, 'otpauth://totp/Khadmatona'))
        ->json('data.secret');
    $this->actingAs($user)->postJson('/api/v1/auth/two-factor/confirm', ['code' => '000000'])->assertUnprocessable();
    $codes = $this->actingAs($user)->postJson('/api/v1/auth/two-factor/confirm', ['code' => Totp::code($secret, intdiv(time(), 30))])
        ->assertOk()->assertJsonCount(8, 'data.recovery_codes')->json('data.recovery_codes');
    expect($user->fresh()->toArray())->not->toHaveKey('two_factor_secret');

    Auth::guard('web')->logout();
    $this->app['auth']->forgetGuards();

    // Right password, no code: no session.
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password123'])
        ->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->assertGuest();

    // Wrong password never reveals that 2FA is on.
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'nope', 'code' => '123456'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    // The code used to confirm can't be replayed; the next step's code works.
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password123', 'code' => Totp::code($secret, intdiv(time(), 30))])
        ->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password123', 'code' => Totp::code($secret, intdiv(time(), 30) + 1)])
        ->assertOk()->assertJsonPath('data.two_factor_enabled', true);

    Auth::guard('web')->logout();
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password123', 'code' => strtolower($codes[0])])->assertOk();
    Auth::guard('web')->logout();
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password123', 'code' => $codes[0]])->assertUnprocessable();

    // Turning it off needs the password.
    $this->actingAs($user)->postJson('/api/v1/auth/two-factor/disable', ['password' => 'bad'])->assertUnprocessable();
    $this->actingAs($user)->postJson('/api/v1/auth/two-factor/disable', ['password' => 'Password123'])->assertOk()->assertJsonPath('data.enabled', false);
});

test('accounts without 2FA log in as before', function () {
    $user = User::factory()->create(['password' => 'Password123']);
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Password123'])->assertOk()->assertJsonPath('data.two_factor_enabled', false);
});
