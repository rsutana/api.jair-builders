<?php

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

it('answers a wrong reset link the same for known and unknown emails', function () {
    makeOwner(['email' => 'ana@store.ph']);
    $answers = array_map(fn (string $email): array => $this->postJson('/api/v1/reset-password', [
        'email' => $email, 'token' => 'wrong', 'password' => 'brand-new-1', 'password_confirmation' => 'brand-new-1',
    ])->assertUnprocessable()->json(), ['ana@store.ph', 'nobody@store.ph']);

    expect($answers[0])->toBe($answers[1]);
});

it('mails the link after answering, so the time does not tell whether the account exists', function () {
    Notification::fake();
    $owner = makeOwner(['email' => 'ana@store.ph']);
    Event::listen(RequestHandled::class, fn () => Notification::assertNothingSent());

    $this->postJson('/api/v1/forgot-password', ['email' => 'ana@store.ph'])->assertOk();

    Notification::assertSentTo($owner, ResetPassword::class);
});
