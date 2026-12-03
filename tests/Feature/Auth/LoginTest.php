<?php

use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    RateLimiter::clear('login:liza');
});

it('signs in with a username and returns the profile with permissions', function () {
    makeClerk(['username' => 'liza', 'name' => 'Liza Santos']);

    $this->postJson('/api/v1/login', ['login' => 'liza', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('username', 'liza')
        ->assertJsonPath('role', 'clerk')
        ->assertJsonPath('initials', 'LS')
        ->assertJsonMissingPath('pin')
        ->assertJsonFragment(['permissions' => ['use-pos', 'view-own-sales', 'create-returns', 'quick-add-customers']]);

    $this->assertAuthenticated();
});

it('signs in with an email address, case-insensitively', function () {
    makeOwner(['email' => 'ana@store.ph']);

    $this->postJson('/api/v1/login', ['login' => 'ANA@store.ph', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('role', 'owner');
});

it('records the sign-in time', function () {
    $user = makeClerk(['username' => 'liza']);

    $this->postJson('/api/v1/login', ['login' => 'liza', 'password' => 'password'])->assertOk();

    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('rejects a wrong password with one message that does not reveal which part was wrong', function () {
    makeClerk(['username' => 'liza']);

    $this->postJson('/api/v1/login', ['login' => 'liza', 'password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['login']);

    $this->postJson('/api/v1/login', ['login' => 'nobody', 'password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['login']);

    $this->assertGuest();
});

it('locks the account after five failed attempts', function () {
    makeClerk(['username' => 'liza']);

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/login', ['login' => 'liza', 'password' => 'wrong'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/login', ['login' => 'liza', 'password' => 'password'])
        ->assertStatus(423)
        ->assertJsonStructure(['message', 'retry_after']);

    $this->assertGuest();
});

it('refuses a deactivated account', function () {
    makeClerk(['username' => 'mark', 'is_active' => false]);

    $this->postJson('/api/v1/login', ['login' => 'mark', 'password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.login.0', 'This account is deactivated. Ask the Owner to reactivate it.');
});

it('requires both fields', function (array $payload, string $field) {
    $this->postJson('/api/v1/login', $payload)->assertJsonValidationErrors([$field]);
})->with([
    'no login' => [['password' => 'x'], 'login'],
    'no password' => [['login' => 'liza'], 'password'],
]);

it('returns the signed-in user from me and 401 for guests', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();

    $owner = actingAsOwner();

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('id', $owner->id)
        ->assertJsonPath('has_pin', true)
        ->assertJsonFragment(['view-cost']);
});

it('signs out a session that was deactivated meanwhile', function () {
    $clerk = actingAsClerk();
    $clerk->update(['is_active' => false]);

    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('signs out', function () {
    makeClerk(['username' => 'liza']);
    $this->postJson('/api/v1/login', ['login' => 'liza', 'password' => 'password'])->assertOk();

    $this->postJson('/api/v1/logout')->assertNoContent();

    $this->assertGuest('web');
});
