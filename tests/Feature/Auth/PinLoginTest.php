<?php

use App\Models\User;
use App\Services\UserService;
use Illuminate\Support\Facades\Auth;

it('signs an employee in with a mobile number written in any usual way', function (string $mobile) {
    makeEmployee(['mobile' => '09178001122', 'name' => 'Rey Mendoza', 'notes' => 'Often late']);

    $this->postJson('/api/v1/login/pin', ['mobile' => $mobile, 'pin' => '246813'])
        ->assertOk()
        ->assertJsonPath('name', 'Rey Mendoza')
        ->assertJsonPath('signs_in_with_pin', true)
        ->assertJsonPath('permissions', ['use-time-clock'])
        ->assertJsonMissingPath('login_pin')
        ->assertJsonMissingPath('notes');

    $this->assertAuthenticated();
    $this->getJson('/api/v1/me')->assertOk()->assertJsonMissingPath('notes')->assertJsonMissingPath('emergency_contact_name');
})->with(['09178001122', '0917 800 1122', '+63 917 800 1122', '9178001122']);

it('gives the same answer for an unknown number and a wrong PIN', function () {
    makeEmployee(['mobile' => '09178001122']);

    $wrongPin = $this->postJson('/api/v1/login/pin', ['mobile' => '09178001122', 'pin' => '000000'])->assertUnprocessable()->json();
    $unknown = $this->postJson('/api/v1/login/pin', ['mobile' => '09990000000', 'pin' => '246813'])->assertUnprocessable()->json();

    expect($wrongPin)->toBe($unknown);
    $this->assertGuest();
});

it('locks after five wrong PINs, however the number is written', function () {
    makeEmployee(['mobile' => '09178001122']);

    foreach (['09178001122', '0917 800 1122', '+639178001122', '09178001122', '09178001122'] as $mobile) {
        $this->postJson('/api/v1/login/pin', ['mobile' => $mobile, 'pin' => '000000'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/login/pin', ['mobile' => '09178001122', 'pin' => '246813'])->assertStatus(423);
    $this->assertGuest();
});

it('refuses people without an app login', function (Closure $make, string $message) {
    $make();

    $this->postJson('/api/v1/login/pin', ['mobile' => '09178001122', 'pin' => '246813'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.mobile.0', $message);
    $this->assertGuest();
})->with([
    'deactivated' => [fn () => makeEmployee(['mobile' => '09178001122', 'is_active' => false]), 'This account is deactivated. Ask the Owner to reactivate it.'],
    'no PIN given' => [fn () => makeEmployee(['mobile' => '09178001122', 'login_pin' => null]), 'Mobile number or PIN is incorrect. After 5 failed attempts the account locks for 15 minutes.'],
    'a password role' => [fn () => makeClerk(['mobile' => '09178001122', 'login_pin' => '246813']), 'Mobile number or PIN is incorrect. After 5 failed attempts the account locks for 15 minutes.'],
]);

it('answers bad input with a validation error', function (array $payload, string $field) {
    $this->postJson('/api/v1/login/pin', $payload)->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with([
    'no mobile' => [['pin' => '246813'], 'mobile'],
    'mobile as a list' => [['mobile' => ['0917'], 'pin' => '246813'], 'mobile'],
    'short PIN' => [['mobile' => '09178001122', 'pin' => '123'], 'pin'],
]);

it('lets an employee choose their own PIN', function () {
    $employee = actingAsEmployee(['must_change_password' => true]);

    $this->putJson('/api/v1/me/pin', ['current_pin' => '246813', 'pin' => '739152', 'pin_confirmation' => '739152'])
        ->assertOk()
        ->assertJsonPath('must_change_password', false);

    expect(Hash::check('739152', $employee->fresh()->login_pin))->toBeTrue();
});

it('refuses a PIN that is wrong, reused or easy to guess', function (array $payload, string $field) {
    actingAsEmployee();

    $this->putJson('/api/v1/me/pin', ['current_pin' => '246813', 'pin' => '739152', 'pin_confirmation' => $payload['pin'] ?? '739152', ...$payload])
        ->assertJsonValidationErrors([$field]);
})->with([
    'wrong current PIN' => [['current_pin' => '111222'], 'current_pin'],
    'same as now' => [['pin' => '246813'], 'pin'],
    'not repeated' => [['pin_confirmation' => '739153'], 'pin'],
    'one digit' => [['pin' => '444444'], 'pin'],
    'counting up' => [['pin' => '123456'], 'pin'],
    'counting down' => [['pin' => '987654'], 'pin'],
]);

it('is not for people who sign in with a password', function () {
    actingAsClerk();

    $this->putJson('/api/v1/me/pin', ['current_pin' => '1', 'pin' => '739152', 'pin_confirmation' => '739152'])->assertForbidden();
});

it('signs the phone out when the Owner changes or removes the PIN', function (?string $pin) {
    $employee = makeEmployee(['mobile' => '09178001122']);
    $this->actingAs($employee)->getJson('/api/v1/me')->assertOk();

    $session = ['password_hash_web' => session('password_hash_web')];
    expect($session['password_hash_web'])->not->toBeNull();
    app(UserService::class)->update(makeOwner(), User::query()->findOrFail($employee->id), ['login_pin' => $pin]);

    Auth::forgetGuards();
    $this->withSession($session)->actingAs($employee->fresh())->getJson('/api/v1/me')->assertUnauthorized();
})->with(['new PIN' => '739152', 'login removed' => null]);
