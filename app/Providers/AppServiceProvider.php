<?php

namespace App\Providers;

use App\Models\User;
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
    /**
     * Abilities granted per role; see User::permissions().
     *
     * @var list<string>
     */
    public const ABILITIES = [
        'use-pos', 'view-own-sales', 'create-returns', 'quick-add-customers',
        'view-all-sales', 'view-cost', 'manage-products', 'manage-stock', 'manage-purchasing',
        'manage-customers', 'view-reports', 'manage-users', 'manage-settings', 'authorize-overrides',
    ];

    public function register(): void
    {
        $this->app->scoped(SettingsService::class);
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
        foreach (self::ABILITIES as $ability) {
            Gate::define($ability, fn (User $user): bool => in_array($ability, $user->permissions(), true));
        }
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
