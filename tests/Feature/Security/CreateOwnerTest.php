<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

function askForOwner(string $password = 'long-enough-1', string $pin = '7391')
{
    return test()->artisan('users:create-owner')
        ->expectsQuestion('Full name', 'Ana Reyes')
        ->expectsQuestion('Username', 'Ana')
        ->expectsQuestion('Email, for "Forgot password?"', 'ana@store.ph')
        ->expectsQuestion('Password', $password)
        ->expectsQuestion('Password again', $password)
        ->expectsQuestion('4-digit PIN to approve overrides', $pin);
}

it('creates the first Owner of a new installation', function () {
    askForOwner()->assertSuccessful()->run();

    $owner = User::query()->sole();
    expect($owner->role)->toBe('owner')
        ->and($owner->username)->toBe('ana')
        ->and($owner->must_change_password)->toBeFalse()
        ->and(Hash::check('long-enough-1', $owner->password))->toBeTrue()
        ->and(Hash::check('7391', $owner->pin))->toBeTrue();
});

it('refuses a weak password or PIN', function (string $password, string $pin) {
    askForOwner($password, $pin)->assertFailed()->run();

    expect(User::query()->count())->toBe(0);
})->with(['password' => ['short', '7391'], 'PIN' => ['long-enough-1', '1234']]);

it('is of no use once there is an Owner', function () {
    makeOwner();

    $this->artisan('users:create-owner')->assertFailed();
    expect(User::query()->count())->toBe(1);
});
