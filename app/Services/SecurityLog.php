<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Failed attempts to get in or to approve something, kept 90 days in `storage/logs/security-*.log`.
 * A log that can't be written goes to the normal one, and never stops anyone from signing in.
 * What someone typed is never written down: it may be a password in the wrong field.
 */
class SecurityLog
{
    public function warning(string $event, ?User $user = null): void
    {
        $context = [
            'user_id' => $user?->id,
            'ip' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 512),
        ];

        try {
            Log::channel('security')->warning($event, $context);
        } catch (Throwable) {
            rescue(fn () => Log::warning($event, $context), report: false);
        }
    }
}
