<?php

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

it('sends a reset link pointing at the Nuxt app', function () {
    Notification::fake();
    $user = makeClerk(['email' => 'liza@store.ph']);

    $this->postJson('/api/v1/forgot-password', ['email' => 'liza@store.ph'])->assertOk();

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        $url = $notification->toMail($user)->actionUrl;

        return str_starts_with($url, config('app.frontend_url').'/reset-password?token=');
    });
});

it('answers the same way for an unknown email', function () {
    Notification::fake();

    $this->postJson('/api/v1/forgot-password', ['email' => 'nobody@store.ph'])
        ->assertOk()
        ->assertJsonStructure(['message']);

    Notification::assertNothingSent();
});

it('resets the password with a valid token', function () {
    $user = makeClerk(['email' => 'liza@store.ph', 'must_change_password' => true]);
    $token = Password::createToken($user);

    $this->postJson('/api/v1/reset-password', [
        'token' => $token, 'email' => 'liza@store.ph', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
    ])->assertOk();

    expect(Hash::check('new-secret-1', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->must_change_password)->toBeFalse();
});

it('rejects an invalid reset token', function () {
    makeClerk(['email' => 'liza@store.ph']);

    $this->postJson('/api/v1/reset-password', [
        'token' => 'bogus', 'email' => 'liza@store.ph', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
    ])->assertJsonValidationErrors(['email']);
});

it('lets a signed-in user change their own password and an owner their PIN', function () {
    $owner = actingAsOwner(['must_change_password' => true]);

    $this->putJson('/api/v1/me/password', [
        'current_password' => 'password', 'password' => 'brand-new-1', 'password_confirmation' => 'brand-new-1', 'pin' => '4321',
    ])->assertOk()->assertJsonPath('must_change_password', false);

    expect(Hash::check('4321', $owner->fresh()->pin))->toBeTrue();
});

it('needs the current password to change it', function () {
    actingAsClerk();

    $this->putJson('/api/v1/me/password', [
        'current_password' => 'nope', 'password' => 'brand-new-1', 'password_confirmation' => 'brand-new-1',
    ])->assertJsonValidationErrors(['current_password']);
});

it('ignores a PIN sent by a clerk', function () {
    $clerk = actingAsClerk();

    $this->putJson('/api/v1/me/password', [
        'current_password' => 'password', 'password' => 'brand-new-1', 'password_confirmation' => 'brand-new-1', 'pin' => '4321',
    ])->assertOk();

    expect($clerk->fresh()->pin)->toBeNull();
});
