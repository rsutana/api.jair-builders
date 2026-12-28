<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function __construct(private AuditService $audit) {}

    /**
     * Always answers the same way so the response never reveals whether an account exists.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $credentials = $request->only('email');
        defer(fn () => Password::sendResetLink($credentials));

        return response()->json([
            'message' => 'If the account has an email, a reset link is on its way. It expires in 30 minutes.',
        ]);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'must_change_password' => false])->save();
                $this->audit->record($user, 'auth.password_reset', $user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This reset link doesn’t work any more. Ask for a new one.']);
        }

        return response()->json(['message' => 'Password changed. Sign in with the new password.']);
    }
}
