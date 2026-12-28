<?php

namespace App\Http\Middleware;

use App\Models\Concerns\BelongsToStore;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A record in the URL (sale, purchase order, held sale …) must be from a store the user may open.
 */
class EnsureStoreAccess
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->route()?->parameters() ?? [] as $record) {
            if ($record instanceof Model
                && in_array(BelongsToStore::class, class_uses_recursive($record), true)
                && ! $request->user()?->canAccessStore((int) $record->getAttribute('store_id'))) {
                throw new AuthorizationException('This belongs to another store.');
            }
        }

        return $next($request);
    }
}
