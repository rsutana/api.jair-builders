<?php

namespace App\Providers;

use App\Models\Lookups\Permission;
use App\Models\User;
use App\Services\CurrentStore;
use App\Services\LookupRegistry;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentStore::class);
        $this->app->scoped(SettingsService::class);
        $this->app->scoped(LookupRegistry::class);
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
        $this->configureRateLimits();

        ResetPassword::createUrlUsing(fn (User $user, string $token): string => config('app.frontend_url').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));
    }

    protected function configureGates(): void
    {
        Gate::before(fn (User $user, string $ability): ?bool => Permission::cached()->has($ability) ? $user->hasPermission($ability) : null);
    }

    /**
     * Named, because unnamed `throttle:n,m` limits of a person all count together.
     */
    protected function configureRateLimits(): void
    {
        RateLimiter::for('sign-in', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()));
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(600)->by((string) $request->user()?->id));
        RateLimiter::for('secrets', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->user()?->id));
        RateLimiter::for('heavy', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->user()?->id));
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);
        Model::preventLazyLoading(! app()->isProduction());
        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());
        JsonResource::withoutWrapping();

        DB::prohibitDestructiveCommands(app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : null,
        );
    }
}
