<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use App\Models\Lookups\PaymentMethod;
use App\Models\Lookups\SaleStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property string $status
 * @property string $payment_method
 * @property CarbonImmutable|null $due_date
 * @property CarbonImmutable|null $voided_at
 */
class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use BelongsToStore, HasFactory;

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
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'vat_total' => 'decimal:2',
            'total' => 'decimal:2',
            'cost_total' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'change_due' => 'decimal:2',
            'due_date' => 'date',
            'balance_due' => 'decimal:2',
            'returned_total' => 'decimal:2',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return HasMany<SaleLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class);
    }

    /**
     * @return HasMany<SaleReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /**
     * @return MorphMany<OwnerAuthorization, $this>
     */
    public function authorizations(): MorphMany
    {
        return $this->morphMany(OwnerAuthorization::class, 'used_for');
    }

    public function isVoided(): bool
    {
        return $this->status === SaleStatus::VOIDED;
    }

    /**
     * What its badge says, from the payment, returns and void together.
     *
     * @return 'voided'|'returned'|'partly_returned'|'on_account'|'paid'
     */
    public function displayStatus(): string
    {
        $returned = (float) $this->returned_total;

        return match (true) {
            $this->isVoided() => 'voided',
            $returned > 0 && $returned + 0.01 >= (float) $this->total => 'returned',
            $returned > 0 => 'partly_returned',
            (float) $this->balance_due > 0 && PaymentMethod::option($this->payment_method)->isCharge() => 'on_account',
            default => 'paid',
        };
    }

    public function netSales(): float
    {
        return round((float) $this->total - (float) $this->vat_total, 2);
    }
}
