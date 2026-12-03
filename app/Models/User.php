<?php

namespace App\Models;

use App\Enums\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $username
 * @property string|null $email
 * @property string $password
 * @property string|null $pin
 * @property UserRole $role
 * @property bool $is_active
 * @property bool $must_change_password
 * @property CarbonImmutable|null $last_login_at
 */
#[Hidden(['password', 'pin', 'remember_token'])]
class User extends Authenticatable implements CanResetPassword
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'pin' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    public function isOwner(): bool
    {
        return $this->role === UserRole::Owner;
    }

    public function isClerk(): bool
    {
        return $this->role === UserRole::Clerk;
    }

    /**
     * Abilities the frontend uses to shape menus. The API enforces each one separately.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        $clerk = ['use-pos', 'view-own-sales', 'create-returns', 'quick-add-customers'];

        if (! $this->isOwner()) {
            return $clerk;
        }

        return [
            ...$clerk,
            'view-all-sales',
            'view-cost',
            'manage-products',
            'manage-stock',
            'manage-purchasing',
            'manage-customers',
            'view-reports',
            'manage-users',
            'manage-settings',
            'authorize-overrides',
        ];
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];

        return strtoupper(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 2))));
    }

    /**
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'cashier_id');
    }

    public function getEmailForPasswordReset(): string
    {
        return (string) $this->email;
    }
}
