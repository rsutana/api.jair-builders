<?php

namespace App\Models\Lookups;

use App\Exceptions\BusinessRuleException;
use App\Services\LookupRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rules\Exists;

/**
 * A row in a lookup table (former PHP enum). Keyed by a string `code` that domain tables
 * reference by foreign key. Rows flagged `is_system` are referenced by code and can't be
 * deleted or re-coded; their name, order and flags stay editable.
 *
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string|null $icon Iconify name shown on choice tiles (e.g. i-lucide-package-x)
 * @property string|null $tone primary|secondary|success|warning|error|neutral
 * @property int $sort_order
 * @property bool $is_active
 * @property bool $is_system
 *
 * @phpstan-consistent-constructor
 */
abstract class Lookup extends Model
{
    /**
     * Whether the Owner may add new rows from the admin screen.
     */
    public const ALLOWS_CREATE = false;

    /**
     * Extra columns the Owner may edit, with their validation rules.
     *
     * @var array<string, list<string>>
     */
    public const EXTRA_FIELDS = [];

    /**
     * Extra fields that stay fixed on system rows because code relies on them.
     *
     * @var list<string>
     */
    public const SYSTEM_LOCKED_FIELDS = [];

    /**
     * Colors a row's choice tile may use (Nuxt UI semantic colors).
     *
     * @var list<string>
     */
    public const TONES = ['primary', 'secondary', 'success', 'warning', 'error', 'neutral'];

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
            ...$this->extraCasts(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function extraCasts(): array
    {
        return [];
    }

    protected static function booted(): void
    {
        static::updating(function (Lookup $row): void {
            if ($row->getOriginal('is_system') && $row->isDirty('code')) {
                throw new BusinessRuleException("“{$row->getOriginal('name')}” is used by the system; its code can’t change.");
            }
        });

        static::deleting(function (Lookup $row): void {
            if ($row->is_system) {
                throw new BusinessRuleException("“{$row->name}” is used by the system and can’t be deleted. Turn it off instead.");
            }
        });

        static::saved(fn (Lookup $row) => app(LookupRegistry::class)->forget($row::class));
        static::deleted(fn (Lookup $row) => app(LookupRegistry::class)->forget($row::class));
    }

    /**
     * Every row, keyed by code, cached for the request.
     *
     * @return Collection<string, static>
     */
    public static function cached(): Collection
    {
        return app(LookupRegistry::class)->rows(static::class);
    }

    /**
     * Active rows in display order.
     *
     * @return Collection<string, static>
     */
    public static function options(): Collection
    {
        return static::cached()->filter(fn (Lookup $row): bool => $row->is_active);
    }

    public static function option(string $code): static
    {
        return static::cached()->get($code)
            ?? throw new BusinessRuleException("Unknown {$code}.");
    }

    public static function label(?string $code): string
    {
        return $code === null ? '' : (static::cached()->get($code)->name ?? $code);
    }

    /**
     * Validation rule: an active code of this lookup.
     */
    public static function rule(): Exists
    {
        return (new Exists((new static)->getTable(), 'code'))->where('is_active', true);
    }
}
