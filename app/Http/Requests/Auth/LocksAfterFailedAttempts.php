<?php

namespace App\Http\Requests\Auth;

use App\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Five wrong tries lock an account for 15 minutes, for both ways to sign in.
 */
trait LocksAfterFailedAttempts
{
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 900;

    abstract protected function throttleKey(): string;

    protected function ensureIsNotLocked(): void
    {
        $key = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw BusinessRuleException::locked(
                "Too many failed attempts. The account is locked for {$minutes} more ".($minutes === 1 ? 'minute' : 'minutes').'.',
                RateLimiter::availableIn($key),
            );
        }
    }

    protected function recordFailedAttempt(): void
    {
        RateLimiter::hit($this->throttleKey(), self::LOCK_SECONDS);
    }

    protected function clearFailedAttempts(): void
    {
        RateLimiter::clear($this->throttleKey());
    }
}
