<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

function signInFrom(string $ip, string $login, string $password = 'wrong')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/login', ['login' => $login, 'password' => $password]);
}

function rememberCookie($response)
{
    return collect($response->headers->getCookies())->first(fn ($cookie): bool => str_starts_with($cookie->getName(), 'remember_web'));
}

it('lets the Owner in while someone elsewhere is guessing their password', function () {
    makeOwner(['username' => 'ana']);

    foreach (range(1, 5) as $attempt) {
        signInFrom('203.0.113.9', 'ana');
    }

    signInFrom('203.0.113.9', 'ana', 'password')->assertStatus(423);
    signInFrom('198.51.100.4', 'ana', 'password')->assertOk();
});

it('locks an account that is guessed at from many addresses', function () {
    makeOwner(['username' => 'ana']);

    foreach (range(1, 25) as $attempt) {
        signInFrom("203.0.113.{$attempt}", 'ana')->assertUnprocessable();
    }

    signInFrom('198.51.100.4', 'ana', 'password')->assertStatus(423);
});

it('locks an address that tries many accounts, also after signing in once itself', function () {
    makeClerk(['username' => 'liza']);

    foreach (range(1, 50) as $attempt) {
        if ($attempt % 25 === 0) {
            $this->travel(61)->seconds();
        }
        signInFrom('203.0.113.9', "someone{$attempt}")->assertUnprocessable();

        if ($attempt === 30) {
            signInFrom('203.0.113.9', 'liza', 'password')->assertOk();
            Auth::forgetGuards();
        }
    }

    signInFrom('203.0.113.9', 'liza', 'password')->assertStatus(423);
});

it('counts username and email as one account', function () {
    makeClerk(['username' => 'liza', 'email' => 'liza@store.ph']);

    foreach (['liza', 'liza@store.ph', 'liza', 'liza@store.ph', 'LIZA'] as $login) {
        signInFrom('203.0.113.9', $login)->assertUnprocessable();
    }

    signInFrom('203.0.113.9', 'liza', 'password')->assertStatus(423);
});

it('ignores an address the browser claims to have', function () {
    makeClerk(['username' => 'liza']);

    foreach (range(1, 5) as $attempt) {
        $this->withHeader('X-Forwarded-For', "198.51.100.{$attempt}")->postJson('/api/v1/login', ['login' => 'liza', 'password' => 'wrong']);
    }

    $this->withHeader('X-Forwarded-For', '198.51.100.99')->postJson('/api/v1/login', ['login' => 'liza', 'password' => 'password'])->assertStatus(423);
});

it('checks a password for unknown accounts too, so the time does not tell them apart', function (string $path, array $payload) {
    Hash::spy()->shouldReceive('check')->once()->andReturnFalse();

    $this->postJson("/api/v1/{$path}", $payload)->assertUnprocessable();
})->with([
    'password' => ['login', ['login' => 'nobody', 'password' => 'x']],
    'PIN' => ['login/pin', ['mobile' => '09170000000', 'pin' => '246813']],
]);

it('never remembers a password sign-in, whatever the browser asks', function () {
    makeOwner(['username' => 'ana']);

    expect(rememberCookie($this->postJson('/api/v1/login', ['login' => 'ana', 'password' => 'password', 'remember' => true])->assertOk()))->toBeNull();
});

it('remembers a phone for 30 days when asked', function () {
    makeEmployee(['mobile' => '09178001122']);

    $cookie = rememberCookie($this->postJson('/api/v1/login/pin', ['mobile' => '09178001122', 'pin' => '246813', 'remember' => true])->assertOk());

    expect($cookie)->not->toBeNull()
        ->and(round(($cookie->getExpiresTime() - now()->timestamp) / 86400))->toBe(30.0);
});

it('signs other phones out when an employee chooses a new PIN, and keeps this one', function () {
    $employee = makeEmployee();
    $this->actingAs($employee)->getJson('/api/v1/me')->assertOk();
    $phone = ['password_hash_web' => session('password_hash_web')];

    $useOtherPhone = function () use ($employee, $phone) {
        Auth::forgetGuards();

        return $this->withSession($phone)->actingAs(User::query()->findOrFail($employee->id), 'web')->getJson('/api/v1/me');
    };
    $useOtherPhone()->assertOk();

    $this->putJson('/api/v1/me/pin', ['current_pin' => '246813', 'pin' => '739152', 'pin_confirmation' => '739152'])->assertOk();
    $this->getJson('/api/v1/me')->assertOk();

    $useOtherPhone()->assertUnauthorized();
});

it('allows nothing but choosing a new one with a temporary password', function (string $method, string $path) {
    actingAsOwner(['must_change_password' => true]);

    $this->json($method, "/api/v1/{$path}")
        ->assertForbidden()
        ->assertJsonPath('must_change_password', true);
})->with([
    ['GET', 'dashboard'], ['GET', 'customers'], ['GET', 'users'], ['POST', 'exports'], ['POST', 'sales'], ['GET', 'lookups'],
]);

it('allows nothing but choosing a new one with a temporary PIN', function () {
    actingAsEmployee(['must_change_password' => true]);

    $this->getJson('/api/v1/time-clock')->assertForbidden();
    $this->getJson('/api/v1/me')->assertOk();
    $this->putJson('/api/v1/me/pin', ['current_pin' => '246813', 'pin' => '739152', 'pin_confirmation' => '739152'])->assertOk();
    $this->getJson('/api/v1/time-clock')->assertOk();
});

it('refuses easy PINs wherever one is set', function (string $pin) {
    $owner = actingAsOwner();

    $this->putJson("/api/v1/users/{$owner->id}/pin", ['pin' => $pin])->assertJsonValidationErrors('pin');
    $this->putJson('/api/v1/me/password', ['current_password' => 'password', 'password' => 'brand-new-1', 'password_confirmation' => 'brand-new-1', 'pin' => $pin])->assertJsonValidationErrors('pin');
    $this->postJson('/api/v1/users', ['name' => 'Bea', 'username' => 'bea', 'role' => 'owner', 'pin' => $pin])->assertJsonValidationErrors('pin');
})->with(['0000', '1234', '9876']);

it('records who signed in, from where, and locks', function () {
    $clerk = makeClerk(['username' => 'liza']);
    $this->withHeader('User-Agent', 'Counter browser');

    signInFrom('203.0.113.9', 'liza', 'password')->assertOk();
    Auth::forgetGuards();

    foreach (range(1, 5) as $attempt) {
        signInFrom('203.0.113.9', 'liza');
    }

    $entry = AuditLog::query()->where('action', 'auth.signed_in')->sole();
    expect($entry->user_id)->toBe($clerk->id)
        ->and($entry->ip_address)->toBe('203.0.113.9')
        ->and($entry->user_agent)->toBe('Counter browser')
        ->and(AuditLog::query()->where('action', 'auth.locked')->sole()->auditable_id)->toBe((string) $clerk->id);
});

it('logs a failed sign-in without what was typed', function () {
    $channel = Log::spy();
    $channel->shouldReceive('channel')->with('security')->andReturnSelf();

    signInFrom('203.0.113.9', 'MySecretPassword');

    $channel->shouldHaveReceived('warning')->once()->withArgs(fn (string $event, array $context): bool => $event === 'sign-in.failed'
        && $context['ip'] === '203.0.113.9'
        && ! str_contains(strtolower((string) json_encode($context)), 'mysecret'));
});

it('still answers when the security log cannot be written', function () {
    config(['logging.channels.security' => ['driver' => 'single', 'path' => '/proc/nowhere/security.log']]);

    signInFrom('203.0.113.9', 'nobody')->assertUnprocessable();
});
