<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ChangePinRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\PinLoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * How long an employee's own phone stays signed in.
     */
    private const REMEMBER_MINUTES = 60 * 24 * 30;

    public function __construct(private AuditService $audit) {}

    /**
     * Never remembered: the counter is shared, and the back office opens everything.
     */
    public function login(LoginRequest $request): UserResource
    {
        return $this->signIn($request, $request->authenticatedUser(), isRemembered: false);
    }

    public function loginWithPin(PinLoginRequest $request): UserResource
    {
        return $this->signIn($request, $request->authenticatedUser(), isRemembered: $request->boolean('remember'));
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function changePassword(ChangePasswordRequest $request): UserResource
    {
        $user = $request->user();
        $data = $request->validated();

        $user->forceFill(array_filter([
            'password' => $data['password'],
            'pin' => $user->canAuthorizeOverrides() ? ($data['pin'] ?? null) : null,
            'must_change_password' => false,
        ], fn (mixed $value): bool => $value !== null))->save();
        $this->audit->record($user, 'auth.password_changed', $user);

        return new UserResource($user);
    }

    /**
     * The new password nobody knows ends the sessions on other phones, as in `UserService`; this one goes on.
     */
    public function changePin(ChangePinRequest $request): UserResource
    {
        $user = $request->user();
        $user->forceFill(['login_pin' => $request->validated('pin'), 'must_change_password' => false, 'password' => Str::random(64)])->save();
        $this->audit->record($user, 'auth.pin_changed', $user);
        $this->startSession($user, isRemembered: $request->hasCookie($this->guard()->getRecallerName()));

        return new UserResource($user);
    }

    private function signIn(Request $request, User $user, bool $isRemembered): UserResource
    {
        $this->startSession($user, $isRemembered);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->record($user, 'auth.signed_in', $user);

        return new UserResource($user);
    }

    private function startSession(User $user, bool $isRemembered): void
    {
        $this->guard()->setRememberDuration(self::REMEMBER_MINUTES)->login($user, $isRemembered);
    }

    private function guard(): SessionGuard
    {
        /** @var SessionGuard */
        return Auth::guard('web');
    }
}
