<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A temporary password or PIN is good for one thing: choosing your own.
 */
class EnsureSecretIsChanged
{
    /**
     * What still works meanwhile, by route name.
     *
     * @var list<string>
     */
    private const ALLOWED = ['me', 'logout', 'me.password', 'me.pin'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->routeIs(...self::ALLOWED)) {
            return response()->json([
                'message' => $request->user()->signsInWithPin() ? 'Choose your own PIN first.' : 'Choose your own password first.',
                'must_change_password' => true,
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
