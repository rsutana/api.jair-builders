<?php

namespace Database\Factories;

use App\Models\Lookups\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    protected static ?string $pin;

    protected static ?string $loginPin;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'pin' => null,
            'role' => Role::CLERK,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Everyone works in the first store, unless `inStores()` says otherwise.
     */
    public function configure(): static
    {
        return $this->afterCreating(fn (User $user) => $user->stores()->sync(Store::query()->orderBy('id')->limit(1)->pluck('id')));
    }

    public function inStores(Store ...$stores): static
    {
        return $this->afterCreating(fn (User $user) => $user->stores()->sync(array_map(fn (Store $store): int => $store->id, $stores)));
    }

    public function owner(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => Role::OWNER,
            'pin' => static::$pin ??= Hash::make('1234'),
        ]);
    }

    public function clerk(): static
    {
        return $this->state(fn (array $attributes): array => ['role' => Role::CLERK]);
    }

    /**
     * Signs in with a mobile number and the PIN 246813.
     */
    public function employee(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => Role::EMPLOYEE,
            'username' => null,
            'email' => null,
            'mobile' => fake()->unique()->numerify('09#########'),
            'login_pin' => static::$loginPin ??= Hash::make('246813'),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }
}
