<?php

namespace Database\Seeders;

use App\Models\Lookups\Role;
use App\Services\LookupRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rows every store needs in the lookup tables. Run by the lookup migration (so tests have them)
 * and safe to re-run: existing rows, including names the Owner edited, are left alone.
 */
class LookupSeeder extends Seeder
{
    /**
     * table => list of rows. Missing common columns default to: description null, is_active true, is_system true.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function data(): array
    {
        return [
            'units' => self::rows([
                ['piece', 'piece'], ['bag', 'bag'], ['box', 'box'], ['can', 'can'], ['kilo', 'kilo', ['allows_decimal' => true]],
                ['length', 'length'], ['meter', 'meter', ['allows_decimal' => true]], ['roll', 'roll'], ['sheet', 'sheet'],
            ], ['allows_decimal' => false], system: false),
            'payment_methods' => self::rows([
                ['cash', 'Cash', ['behavior' => 'cash', 'is_pos' => true, 'is_account_payment' => true]],
                ['ewallet', 'GCash / Maya', ['behavior' => 'reference', 'min_reference_length' => 6, 'reference_label' => 'Reference no.', 'is_pos' => true, 'is_account_payment' => true]],
                ['card', 'Card', ['behavior' => 'reference', 'min_reference_length' => 4, 'reference_label' => 'Approval code', 'is_pos' => true, 'is_account_payment' => false]],
                ['account', 'Charge to account', ['behavior' => 'account', 'is_pos' => true, 'is_account_payment' => false]],
                ['check', 'Check', ['behavior' => 'reference', 'min_reference_length' => 0, 'reference_label' => 'Bank and check no.', 'is_pos' => false, 'is_account_payment' => true]],
                ['bank', 'Bank transfer', ['behavior' => 'reference', 'min_reference_length' => 0, 'reference_label' => 'Reference no.', 'is_pos' => false, 'is_account_payment' => true]],
            ], ['min_reference_length' => 0, 'reference_label' => null]),
            'refund_methods' => self::rows([
                ['cash', 'Cash', ['behavior' => 'cash']],
                ['original', 'Original method', ['behavior' => 'original']],
                ['credit', 'Credit to account', ['behavior' => 'credit']],
            ]),
            'adjustment_reasons' => self::rows([
                ['damaged', 'Damaged'], ['expired', 'Expired'], ['theft_or_loss', 'Theft or loss'],
                ['count_correction', 'Count correction'], ['found_stock', 'Found stock'], ['opening_balance', 'Opening balance'],
            ]),
            'override_reasons' => self::rows([
                ['bulk_or_regular_buyer', 'Bulk or regular buyer', ['icon' => 'i-lucide-users', 'tone' => 'secondary', 'description' => 'Big order, or buys here often']],
                ['price_match', 'Price match', ['icon' => 'i-lucide-scale', 'tone' => 'success', 'description' => 'Same price as another store']],
                ['damaged_packaging', 'Damaged packaging', ['icon' => 'i-lucide-package-open', 'tone' => 'warning', 'description' => 'The item itself is fine']],
                ['stock_count_is_wrong', 'Stock count is wrong', ['icon' => 'i-lucide-clipboard-x', 'tone' => 'error', 'description' => 'The item is here, the count is off']],
            ], system: false),
            'adjustment_modes' => self::rows([['count', 'Counted quantity'], ['delta', 'Adjust by ±']]),
            'authorization_actions' => self::rows([
                ['discount_over_limit', 'Discount above clerk limit', ['description' => 'Line or whole-sale discount']],
                ['below_min_price', 'Price below minimum', ['description' => 'Set per product']],
                ['over_stock', 'Sold over stock', ['description' => 'Product is flagged for review']],
                ['void', 'Void', ['description' => 'Clerks can only void same-day sales']],
                ['refund', 'Refund', ['description' => 'Any amount']],
                ['late_return', 'Return after window', ['description' => 'Window set in counter rules']],
            ], ['is_pin_required' => true]),
            'customer_types' => self::rows([['system', 'System'], ['business', 'Business'], ['individual', 'Individual']]),
            'document_types' => self::rows([
                ['INV', 'Sales invoice'], ['RET', 'Return'], ['VOID', 'Void'], ['PO', 'Purchase order'], ['GR', 'Goods receipt'],
                ['ADJ', 'Adjustment'], ['PAY', 'Payment'], ['AUTH', 'Owner authorization'], ['PRC', 'Price change'],
                ['AUD', 'Settings change'], ['HLD', 'Held sale'], ['TRF', 'Stock transfer'],
            ], ['pad_length' => 5], prefixFromCode: true),
            'negative_stock_policies' => self::rows([
                ['override', 'Block, Owner can override', ['description' => 'Recommended. Override needs PIN and a reason.', 'allows_override' => true]],
                ['block', 'Always block', ['description' => 'Nobody can sell below zero', 'allows_override' => false]],
            ]),
            'purchase_order_statuses' => self::rows([
                ['draft', 'Draft', ['is_receivable' => false]], ['ordered', 'Ordered', ['is_receivable' => true]],
                ['partially_received', 'Partially received', ['is_receivable' => true]], ['received', 'Received', ['is_receivable' => false]],
                ['cancelled', 'Cancelled', ['is_receivable' => false]],
            ]),
            'sale_statuses' => self::rows([['completed', 'Completed'], ['voided', 'Voided']]),
            'stock_buckets' => self::rows([['sellable', 'Sellable', ['is_sellable' => true]], ['damaged', 'Damaged', ['is_sellable' => false]]]),
            'stock_movement_types' => self::rows([
                ['sale', 'Sale'], ['sale_void', 'Void'], ['return_good', 'Return'], ['return_damaged', 'Return · to Damaged'],
                ['receipt', 'Receipt'], ['receipt_damaged', 'Receipt · to Damaged'], ['adjustment', 'Adjustment'],
                ['damaged_restore', 'Damaged → sellable'], ['write_off', 'Write-off'],
                ['transfer_out', 'Transfer out'], ['transfer_in', 'Transfer in'], ['transfer_in_damaged', 'Transfer in · to Damaged'],
                ['transfer_cancelled', 'Transfer cancelled'],
            ]),
            'transfer_statuses' => self::rows([
                ['in_transit', 'In transit', ['icon' => 'i-lucide-truck', 'tone' => 'warning', 'description' => 'Sent, not counted at the other store yet']],
                ['received', 'Received', ['icon' => 'i-lucide-package-check', 'tone' => 'success']],
                ['cancelled', 'Cancelled', ['icon' => 'i-lucide-undo-2', 'tone' => 'neutral', 'description' => 'Back in the store that sent it']],
            ]),
            'permissions' => self::rows(array_map(
                fn (array $p): array => [$p[0], $p[1], ['group' => $p[2], 'description' => $p[3]]],
                self::permissions(),
            )),
            'roles' => self::rows([
                ['owner', 'Owner / Admin', ['description' => 'Everything']],
                ['clerk', 'Sales Clerk', ['description' => 'POS, sales, returns']],
                ['employee', 'Employee', ['description' => 'Time clock on their phone']],
            ]),
            'time_punch_types' => self::rows([
                ['time_in', 'Time in', ['icon' => 'i-lucide-log-in', 'tone' => 'success']],
                ['break_start', 'Break', ['icon' => 'i-lucide-coffee', 'tone' => 'warning']],
                ['break_end', 'End break', ['icon' => 'i-lucide-play', 'tone' => 'success']],
                ['time_out', 'Time out', ['icon' => 'i-lucide-log-out', 'tone' => 'error']],
            ]),
            'time_entry_types' => self::rows([
                ['work', 'Work', ['icon' => 'i-lucide-briefcase', 'tone' => 'success', 'is_counted' => true]],
                ['break', 'Break', ['icon' => 'i-lucide-coffee', 'tone' => 'warning', 'description' => 'Not counted as hours worked', 'is_counted' => false]],
            ]),
        ];
    }

    /**
     * How choice tiles show each row: Iconify icon, tone (primary|secondary|success|warning|error|neutral)
     * and a one-line description. Applied only where the row has none yet, so Owner edits stay.
     *
     * @return array<string, array<string, array{0: string, 1: string, 2?: string}>>
     */
    public static function presentation(): array
    {
        return [
            'adjustment_reasons' => [
                'damaged' => ['i-lucide-package-x', 'error', 'Broken or unusable'],
                'expired' => ['i-lucide-calendar-x', 'warning', 'Past its use-by date'],
                'theft_or_loss' => ['i-lucide-shield-alert', 'error', "Missing, can't be found"],
                'count_correction' => ['i-lucide-clipboard-check', 'secondary', "Shelf count doesn't match"],
                'found_stock' => ['i-lucide-package-search', 'success', 'Turned up after a count'],
                'opening_balance' => ['i-lucide-flag', 'neutral', 'Starting quantity'],
            ],
            'adjustment_modes' => [
                'count' => ['i-lucide-clipboard-list', 'secondary', "Type what's on the shelf"],
                'delta' => ['i-lucide-diff', 'secondary', 'Add or take away units'],
            ],
            'customer_types' => [
                'business' => ['i-lucide-building-2', 'secondary', 'Contractor or company, can buy on credit'],
                'individual' => ['i-lucide-user', 'neutral', 'A person, pays on the spot'],
            ],
            'payment_methods' => [
                'cash' => ['i-lucide-banknote', 'success'],
                'ewallet' => ['i-lucide-smartphone', 'secondary'],
                'card' => ['i-lucide-credit-card', 'secondary'],
                'account' => ['i-lucide-notebook-pen', 'warning'],
                'check' => ['i-lucide-file-check', 'secondary'],
                'bank' => ['i-lucide-landmark', 'secondary'],
            ],
            'refund_methods' => [
                'cash' => ['i-lucide-banknote', 'success', 'Hand back cash'],
                'original' => ['i-lucide-undo-2', 'secondary', 'Back to the card or e-wallet used'],
                'credit' => ['i-lucide-wallet', 'warning', "Lowers the customer's balance"],
            ],
            'negative_stock_policies' => [
                'override' => ['i-lucide-shield-check', 'warning'],
                'block' => ['i-lucide-ban', 'error'],
            ],
            'roles' => [
                'owner' => ['i-lucide-crown', 'primary'],
                'clerk' => ['i-lucide-scan-barcode', 'secondary'],
                'employee' => ['i-lucide-hard-hat', 'success'],
            ],
        ];
    }

    /**
     * Fill icon, tone and description from presentation() where still empty.
     */
    public static function applyPresentation(): void
    {
        foreach (self::presentation() as $table => $rows) {
            foreach ($rows as $code => $look) {
                DB::table($table)->where('code', $code)->whereNull('icon')->update(['icon' => $look[0]]);
                DB::table($table)->where('code', $code)->whereNull('tone')->update(['tone' => $look[1]]);

                if (isset($look[2])) {
                    DB::table($table)->where('code', $code)->whereNull('description')->update(['description' => $look[2]]);
                }
            }
        }

        app(LookupRegistry::class)->forget();
    }

    /**
     * Every permission the code checks: code, name, group, description.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function permissions(): array
    {
        return [
            ['use-pos', 'Use the point of sale', 'Counter', 'Ring up sales, hold carts, pick customers'],
            ['view-own-sales', 'See own sales', 'Counter', 'Sales history for sales they rang up'],
            ['create-returns', 'Take returns', 'Counter', 'Refunds still follow the PIN rules'],
            ['quick-add-customers', 'Quick-add customers', 'Counter', 'Name and phone only, no credit'],
            ['view-all-sales', 'See every sale', 'Back office', 'All cashiers'],
            ['void-past-sales', 'Void sales from earlier days', 'Back office', 'Without it, only same-day sales'],
            ['view-cost', 'See cost and margins', 'Back office', 'Average cost, margin, stock value, balances'],
            ['manage-products', 'Manage products and prices', 'Back office', ''],
            ['manage-stock', 'Adjust stock', 'Back office', 'Adjustments, damaged stock, ledger'],
            ['transfer-stock', 'Transfer stock between stores', 'Back office', 'Send from and receive into the stores they work in'],
            ['manage-purchasing', 'Purchasing and receiving', 'Back office', ''],
            ['manage-customers', 'Customers and charge accounts', 'Back office', 'Credit limits, payments, statements'],
            ['view-reports', 'Dashboard and reports', 'Back office', ''],
            ['manage-time-records', 'Employee time records', 'Back office', 'See and correct when employees timed in and out'],
            ['view-all-stores', 'See every store', 'Admin', 'Without it, only the stores ticked on their account'],
            ['manage-users', 'Users and roles', 'Admin', ''],
            ['manage-settings', 'Settings, lists and backups', 'Admin', ''],
            ['authorize-overrides', 'Approve overrides', 'Admin', 'Has a PIN; their own overrides are self-approved and logged'],
            ['use-time-clock', 'Use the time clock', 'Employee', 'Time in, break and time out on their phone'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function rolePermissions(): array
    {
        return [
            Role::OWNER => array_column(self::permissions(), 0),
            Role::CLERK => ['use-pos', 'view-own-sales', 'create-returns', 'quick-add-customers'],
            Role::EMPLOYEE => ['use-time-clock'],
        ];
    }

    public function run(): void
    {
        foreach (array_keys(self::data()) as $table) {
            // The first migration runs this before the tables of later migrations exist; those seed themselves.
            if (Schema::hasTable($table)) {
                self::seedTable($table);
            }
        }

        foreach (self::rolePermissions() as $role => $permissions) {
            DB::table('role_permissions')->insertOrIgnore(array_map(fn (string $permission): array => ['role_code' => $role, 'permission_code' => $permission], $permissions));
        }

        if (Schema::hasColumn('units', 'icon')) {
            self::applyPresentation();
        }

        app(LookupRegistry::class)->forget();
    }

    /**
     * Add the missing default rows of one lookup table.
     */
    public static function seedTable(string $table): void
    {
        $now = now();

        DB::table($table)->insertOrIgnore(array_map(fn (array $row): array => [...$row, 'created_at' => $now, 'updated_at' => $now], self::data()[$table]));
        app(LookupRegistry::class)->forget();
    }

    /**
     * @param  list<array{0: string, 1: string, 2?: array<string, mixed>}>  $rows
     * @param  array<string, mixed>  $defaults
     * @return list<array<string, mixed>>
     */
    private static function rows(array $rows, array $defaults = [], bool $system = true, bool $prefixFromCode = false): array
    {
        return array_map(fn (array $row, int $index): array => [
            'code' => $row[0],
            'name' => $row[1],
            'description' => null,
            'sort_order' => $index + 1,
            'is_active' => true,
            'is_system' => $system,
            ...($prefixFromCode ? ['prefix' => $row[0]] : []),
            ...$defaults,
            ...($row[2] ?? []),
        ], $rows, array_keys($rows));
    }
}
