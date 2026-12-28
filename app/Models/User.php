<?php

namespace App\Models;

use App\Models\Lookups\Role;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string|null $username
 * @property string|null $email
 * @property string|null $mobile Philippine mobile as 09XXXXXXXXX
 * @property string $password
 * @property string|null $pin Owner override PIN (4 digits)
 * @property string|null $login_pin Sign-in PIN (6 digits) of roles with `is_app_login`
 * @property string $role
 * @property bool $is_active
 * @property string|null $emergency_contact_name
 * @property string|null $emergency_contact_mobile
 * @property string|null $notes
 * @property bool $must_change_password Also for a temporary sign-in PIN
 * @property CarbonImmutable|null $last_login_at
 */
#[Hidden(['password', 'pin', 'login_pin', 'remember_token'])]
class User extends Authenticatable implements CanResetPassword
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * What normalizeMobile() makes of a valid number.
     */
    public const MOBILE_PATTERN = '/^09\d{9}$/';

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
            'login_pin' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    /**
     * Permission codes from the user's role (`roles` + `role_permissions`). The API enforces
     * each one through a gate; the frontend reads the same list from GET /me.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return $this->is_active ? Role::permissionsFor($this->role) : [];
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Holds an override PIN; their own overrides are self-approved and logged.
     */
    public function canAuthorizeOverrides(): bool
    {
        return $this->hasPermission('authorize-overrides');
    }

    /**
     * The stores they work in. What they may open is `accessibleStoreIds()`.
     *
     * @return BelongsToMany<Store, $this>
     */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class);
    }

    public function seesAllStores(): bool
    {
        return $this->hasPermission('view-all-stores');
    }

    /**
     * @return list<int>
     */
    public function accessibleStoreIds(): array
    {
        return array_values(Store::query()
            ->unless($this->seesAllStores(), fn (Builder $query) => $query->whereRelation('users', 'users.id', $this->id))
            ->orderBy('id')
            ->pluck('id')
            ->all());
    }

    public function canAccessStore(int $storeId): bool
    {
        return in_array($storeId, $this->accessibleStoreIds(), true);
    }

    /**
     * The role signs in with a mobile number and PIN (employees).
     */
    public function signsInWithPin(): bool
    {
        return Role::usesAppLogin($this->role);
    }

    /**
     * One way to write a Philippine mobile number: "+63 917 800 1122" and "0917 800 1122" become
     * "09178001122". Anything else comes back as its digits, for validation to refuse.
     */
    public static function normalizeMobile(?string $mobile): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $mobile);

        return match (true) {
            $digits === '' => null,
            strlen($digits) === 12 && str_starts_with($digits, '63') => '0'.substr($digits, 2),
            strlen($digits) === 10 && str_starts_with($digits, '9') => '0'.$digits,
            default => $digits,
        };
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function roleRecord(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'code');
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
