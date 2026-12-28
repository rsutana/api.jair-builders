<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Lookups\AdjustmentMode;
use App\Models\Lookups\AdjustmentReason;
use App\Models\Lookups\AuthorizationAction;
use App\Models\Lookups\CustomerType;
use App\Models\Lookups\DocumentType;
use App\Models\Lookups\Lookup;
use App\Models\Lookups\NegativeStockPolicy;
use App\Models\Lookups\OverrideReason;
use App\Models\Lookups\PaymentMethod;
use App\Models\Lookups\Permission;
use App\Models\Lookups\PurchaseOrderStatus;
use App\Models\Lookups\RefundMethod;
use App\Models\Lookups\Role;
use App\Models\Lookups\SaleStatus;
use App\Models\Lookups\StockBucket;
use App\Models\Lookups\StockMovementType;
use App\Models\Lookups\TimeEntryType;
use App\Models\Lookups\TimePunchType;
use App\Models\Lookups\TransferStatus;
use App\Models\Lookups\Unit;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every lookup list the API exposes, by URL slug, and the generic create/update/delete rules.
 * Roles and permissions are listed here too but edited through RoleController.
 */
class LookupCatalog
{
    /**
     * @var array<string, class-string<Lookup>>
     */
    public const LISTS = [
        'units' => Unit::class,
        'payment-methods' => PaymentMethod::class,
        'refund-methods' => RefundMethod::class,
        'adjustment-reasons' => AdjustmentReason::class,
        'override-reasons' => OverrideReason::class,
        'adjustment-modes' => AdjustmentMode::class,
        'authorization-actions' => AuthorizationAction::class,
        'customer-types' => CustomerType::class,
        'document-types' => DocumentType::class,
        'negative-stock-policies' => NegativeStockPolicy::class,
        'purchase-order-statuses' => PurchaseOrderStatus::class,
        'sale-statuses' => SaleStatus::class,
        'stock-buckets' => StockBucket::class,
        'stock-movement-types' => StockMovementType::class,
        'transfer-statuses' => TransferStatus::class,
        'time-punch-types' => TimePunchType::class,
        'time-entry-types' => TimeEntryType::class,
        'roles' => Role::class,
        'permissions' => Permission::class,
    ];

    /**
     * Where each creatable list is referenced: table => column. Override reasons are missing on purpose:
     * approvals keep their wording.
     *
     * @var array<string, array<string, string>>
     */
    public const REFERENCES = [
        'units' => ['products' => 'unit'],
        'payment-methods' => ['sales' => 'payment_method', 'customer_payments' => 'method'],
        'refund-methods' => ['sale_returns' => 'refund_method'],
        'adjustment-reasons' => ['stock_adjustments' => 'reason'],
        'customer-types' => ['customers' => 'type'],
    ];

    /**
     * Lists edited through their own screens, not the generic list editor.
     *
     * @var list<string>
     */
    public const MANAGED_ELSEWHERE = ['roles', 'permissions'];

    /**
     * @return class-string<Lookup>
     */
    public function classFor(string $list): string
    {
        return self::LISTS[$list] ?? throw new BusinessRuleException('Unknown list.', status: 404);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, string $list, array $data, AuditService $audit): Lookup
    {
        $class = $this->classFor($list);

        if (! $class::ALLOWS_CREATE || in_array($list, self::MANAGED_ELSEWHERE, true)) {
            throw new BusinessRuleException('This list is fixed; rename its entries instead.');
        }

        // The column holds 40 characters; names may be longer.
        $code = rtrim(Str::substr(Str::slug((string) ($data['code'] ?? $data['name']), '_'), 0, 40), '_');

        if ($class::query()->whereKey($code)->exists()) {
            throw new BusinessRuleException("“{$code}” already exists.", ['code' => ['Already used.']]);
        }

        return DB::transaction(function () use ($class, $data, $code, $actor, $list, $audit): Lookup {
            $row = $class::query()->create([
                ...$data,
                'code' => $code,
                'is_system' => false,
                'sort_order' => $data['sort_order'] ?? ((int) $class::query()->max('sort_order') + 1),
            ]);
            $audit->record($actor, "lookup.{$list}.created", $row, [], $row->only(['code', 'name']));

            return $row;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, string $list, Lookup $row, array $data, AuditService $audit): Lookup
    {
        if ($row->is_system) {
            $locked = array_intersect(array_keys($data), $row::SYSTEM_LOCKED_FIELDS);

            if ($locked !== []) {
                throw new BusinessRuleException('“'.$row->name.'” is used by the system; '.implode(', ', $locked).' can’t change.');
            }
        }

        if (array_key_exists('is_active', $data) && ! $row::ALLOWS_CREATE) {
            throw new BusinessRuleException('Entries of this list can’t be turned off.');
        }

        return DB::transaction(function () use ($row, $data, $actor, $list, $audit): Lookup {
            $old = $row->only(array_keys($data));
            $row->update($data);
            $audit->record($actor, "lookup.{$list}.updated", $row, $old, $row->only(array_keys($data)));

            return $row;
        });
    }

    /**
     * Number the list 1, 2, 3 … in the given order. It must name every row: a list that changed
     * in the meantime is refused instead of being half sorted.
     *
     * @param  list<string>  $codes
     * @return Collection<string, covariant Lookup>
     */
    public function reorder(User $actor, string $list, array $codes, AuditService $audit): Collection
    {
        $class = $this->classFor($list);

        if (in_array($list, self::MANAGED_ELSEWHERE, true)) {
            throw new BusinessRuleException('This list has its own screen.');
        }

        $rows = $class::cached();
        $old = $rows->pluck('code')->all();

        if (count($codes) !== count($old) || array_diff($old, $codes) !== []) {
            throw new BusinessRuleException('This list changed in the meantime. Check it and move the entry again.');
        }

        if ($codes === $old) {
            return $rows;
        }

        DB::transaction(function () use ($actor, $list, $codes, $old, $rows, $audit): void {
            foreach ($codes as $index => $code) {
                $rows->get($code)?->update(['sort_order' => $index + 1]);
            }

            $audit->record($actor, "lookup.{$list}.reordered", null, ['order' => $old], ['order' => $codes]);
        });

        return $class::cached();
    }

    public function delete(User $actor, string $list, Lookup $row, AuditService $audit): void
    {
        foreach (self::REFERENCES[$list] ?? [] as $table => $column) {
            if (DB::table($table)->where($column, $row->code)->exists()) {
                throw new BusinessRuleException("“{$row->name}” is in use. Turn it off instead.");
            }
        }

        $row->delete();

        $audit->record($actor, "lookup.{$list}.deleted", null, $row->only(['code', 'name']));
    }
}
