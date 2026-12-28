<?php

namespace App\Providers;

use App\Models\Lookups\Permission;
use App\Models\User;
use App\Services\CurrentStore;
use App\Services\LookupRegistry;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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

        ResetPassword::createUrlUsing(fn (User $user, string $token): string => config('app.frontend_url').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));
    }

    protected function configureGates(): void
    {
        Gate::before(fn (User $user, string $ability): ?bool => Permission::cached()->has($ability) ? $user->hasPermission($ability) : null);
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
