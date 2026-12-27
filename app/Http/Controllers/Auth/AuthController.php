<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ChangePinRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\PinLoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(LoginRequest $request): UserResource
    {
        return $this->signIn($request, $request->authenticatedUser());
    }

    public function loginWithPin(PinLoginRequest $request): UserResource
    {
        return $this->signIn($request, $request->authenticatedUser());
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

        return new UserResource($user);
    }

    public function changePin(ChangePinRequest $request): UserResource
    {
        $user = $request->user();
        $user->forceFill(['login_pin' => $request->validated('pin'), 'must_change_password' => false])->save();

        return new UserResource($user);
    }

    private function signIn(Request $request, User $user): UserResource
    {
        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();

        return new UserResource($user);
    }
}
