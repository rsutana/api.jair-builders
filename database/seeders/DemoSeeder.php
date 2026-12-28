<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Lookups\PaymentMethod;
use App\Models\Lookups\Role;
use App\Models\Lookups\TimePunchType;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockTransferLine;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CustomerAccountService;
use App\Services\PurchaseOrderService;
use App\Services\ReceivingService;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Services\StockTransferService;
use App\Services\TimeClockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * A week of believable store activity, posted through the real services so every ledger,
 * balance and document number lines up. Development only.
 */
class DemoSeeder extends Seeder
{
    public function run(SaleService $sales, ReturnService $returns, PurchaseOrderService $orders, ReceivingService $receiving, CustomerAccountService $accounts, TimeClockService $clock, StockTransferService $transfers): void
    {
        if (Sale::query()->exists()) {
            return;
        }

        $ana = User::query()->where('username', 'ana')->firstOrFail();
        $liza = User::query()->where('username', 'liza')->firstOrFail();
        $main = Store::query()->orderBy('id')->firstOrFail();
        $walkIn = Customer::walkIn();
        $green = Customer::query()->where('name', 'Greenfield Contractors')->firstOrFail();
        $dmc = Customer::query()->where('name', 'D. M. Cruz Construction')->firstOrFail();
        $p = Product::query()->get()->keyBy('sku');
        $line = fn (string $sku, float $qty, float $discount = 0): array => ['product_id' => $p[$sku]->id, 'qty' => $qty, 'discount_pct' => $discount];
        $today = Carbon::today();
        $at = function (int $daysAgo, string $time) use ($today): void {
            Carbon::setTestNow($today->copy()->subDays($daysAgo)->setTimeFromTimeString($time));
        };

        $at(40, '10:00');
        $sales->complete($liza, $main, ['customer_id' => $dmc->id, 'lines' => [$line('RB-010', 20), $line('CEM-001', 12)], 'payment_method' => 'account']);
        $at(25, '15:30');
        $sales->complete($liza, $main, ['customer_id' => $dmc->id, 'lines' => [$line('GI-008', 20), $line('HB-004', 100)], 'payment_method' => 'account']);
        $at(33, '09:40');
        $sales->complete($ana, $main, ['customer_id' => $green->id, 'lines' => [$line('PLY-014', 10)], 'payment_method' => 'account']);

        $basket = [
            [['CEM-001', 6], ['HB-004', 80]], [['WIR-002', 30], ['ET-001', 2]], [['TEF-001', 3], ['SCR-004', 1]],
            [['NL-003', 2.5], ['SCR-004', 2]], [['PNT-005', 2]], [['RB-010', 10], ['CEM-001', 4]], [['TOL-006', 1], ['ET-001', 1]],
        ];

        foreach (range(6, 1) as $day) {
            foreach ($basket as $index => $items) {
                if (($day + $index) % 3 === 0) {
                    continue;
                }

                $at($day, sprintf('%02d:%02d', 8 + $index, ($day * 7) % 60));
                $lines = array_map(fn (array $item): array => $line($item[0], $item[1]), $items);
                $method = ['cash', 'ewallet', 'cash', 'card'][$index % 4];
                $sales->complete($index % 2 ? $liza : $ana, $main, [
                    'customer_id' => $walkIn->id, 'lines' => $lines, 'payment_method' => $method,
                    'amount_received' => 100000, 'payment_reference' => $method === 'cash' ? null : '448'.str_pad((string) ($day * 100 + $index), 3, '0', STR_PAD_LEFT),
                ]);
            }
        }

        $at(1, '15:05');
        $paintSale = $sales->complete($liza, $main, ['customer_id' => $walkIn->id, 'lines' => [$line('PNT-005', 3)], 'payment_method' => 'cash', 'amount_received' => 2100]);
        $at(1, '15:20');
        $returns->create($ana, $paintSale, ['reason' => 'Damaged on handling', 'refund_method' => 'cash', 'lines' => [['sale_line_id' => $paintSale->lines()->value('id'), 'qty_good' => 0, 'qty_damaged' => 1]]]);

        $at(10, '11:00');
        $accounts->postPayment($ana, $main, $green, 5000, PaymentMethod::CHECK, 'BDO 004512');

        $northline = Supplier::query()->where('name', 'Northline Building Supplies')->firstOrFail();
        $metro = Supplier::query()->where('name', 'Metro Electrical Trading')->firstOrFail();

        $at(8, '10:00');
        $received = $orders->create($ana, $main, ['supplier_id' => $northline->id, 'due_date' => $today->copy()->subDays(1)->toDateString(), 'notes' => null, 'status' => 'ordered', 'lines' => [
            ['product_id' => $p['CEM-001']->id, 'qty_ordered' => 100, 'unit_cost' => 245],
        ]]);
        $at(1, '14:10');
        $receiving->post($ana, $main, $received, $northline, [['product_id' => $p['CEM-001']->id, 'purchase_order_line_id' => $received->lines()->value('id'), 'qty_good' => 100, 'qty_damaged' => 0, 'unit_cost' => 245]], 0, 'DR-77120', 'SI-5531');

        $at(7, '09:00');
        $partial = $orders->create($ana, $main, ['supplier_id' => $metro->id, 'due_date' => $today->copy()->addDays(3)->toDateString(), 'notes' => null, 'status' => 'ordered', 'lines' => [
            ['product_id' => $p['WIR-002']->id, 'qty_ordered' => 300, 'unit_cost' => 22],
            ['product_id' => $p['TOL-006']->id, 'qty_ordered' => 12, 'unit_cost' => 360],
        ]]);
        $at(3, '16:00');
        $receiving->post($ana, $main, $partial, $metro, [['product_id' => $p['WIR-002']->id, 'purchase_order_line_id' => $partial->lines()->where('product_id', $p['WIR-002']->id)->value('id'), 'qty_good' => 300, 'qty_damaged' => 0, 'unit_cost' => 22]], 150, 'DR-3381', null);

        $at(4, '13:00');
        $orders->create($ana, $main, ['supplier_id' => $northline->id, 'due_date' => $today->toDateString(), 'notes' => 'Deliver before noon', 'status' => 'ordered', 'lines' => [
            ['product_id' => $p['CEM-001']->id, 'qty_ordered' => 100, 'unit_cost' => 245],
            ['product_id' => $p['PNT-005']->id, 'qty_ordered' => 24, 'unit_cost' => 520],
            ['product_id' => $p['SCR-004']->id, 'qty_ordered' => 60, 'unit_cost' => 41],
        ]]);

        $at(0, '09:12');
        $sales->complete($liza, $main, ['customer_id' => $green->id, 'lines' => [$line('CEM-001', 50), $line('RB-010', 30)], 'payment_method' => 'account']);
        $at(0, '10:02');
        $sales->complete($ana, $main, ['customer_id' => $walkIn->id, 'lines' => [$line('COC-212', 2), $line('TEF-001', 3)], 'payment_method' => 'cash', 'amount_received' => 500]);

        $this->seedSecondStore($main, $transfers, $sales, $line, $at);
        $this->seedTimeClock($clock, $main, $at);

        Carbon::setTestNow();
    }

    /**
     * A small branch: opened four days ago with stock from the main store, sells a little, and waits for a delivery.
     *
     * @param  callable(string, float, float=): array{product_id: int, qty: float, discount_pct: float}  $line
     * @param  callable(int, string): void  $at
     */
    private function seedSecondStore(Store $main, StockTransferService $transfers, SaleService $sales, callable $line, callable $at): void
    {
        $at(5, '09:00');
        $branch = Store::query()->create([
            'code' => 'ANT', 'name' => 'Antipolo', 'address' => 'Sumulong Highway, Antipolo City', 'phone' => '0917 600 7788', 'is_active' => true,
        ]);
        $ana = User::query()->where('username', 'ana')->firstOrFail();
        $nico = User::query()->create(['username' => 'nico', 'name' => 'Nico Ramos', 'password' => 'password', 'role' => Role::CLERK]);
        $branch->users()->sync([$nico->id, User::query()->where('mobile', '09178001122')->value('id')]);

        $send = fn (array $quantities): array => array_map(
            fn (string $sku, float $qty): array => ['product_id' => $line($sku, $qty)['product_id'], 'qty' => $qty],
            array_keys($quantities),
            array_values($quantities),
        );

        $at(4, '08:00');
        $first = $transfers->send($ana, $main, $branch, $send(['HB-004' => 200.0, 'TEF-001' => 40.0, 'NL-003' => 20.0, 'ET-001' => 12.0]), 'Opening stock');
        $at(4, '11:30');
        $transfers->receive($ana, $first, array_values($first->lines()->with('product')->get()->map(fn (StockTransferLine $sent): array => [
            'line_id' => $sent->id,
            'qty_good' => (float) $sent->qty_sent - ($sent->product->sku === 'HB-004' ? 6 : 0),
            'qty_damaged' => $sent->product->sku === 'HB-004' ? 4.0 : 0.0,
        ])->all()), 'Two blocks not on the truck');
        $branch->stocks()->whereHas('product', fn ($query) => $query->where('sku', 'ET-001'))->update(['reorder_level' => 10, 'max_stock' => 40]);

        foreach ([[3, '10:15', 'HB-004', 40], [2, '14:20', 'NL-003', 3.5], [1, '09:35', 'ET-001', 4], [0, '08:50', 'TEF-001', 5]] as [$day, $time, $sku, $qty]) {
            $at($day, $time);
            $sales->complete($nico, $branch, ['customer_id' => Customer::walkIn()->id, 'lines' => [$line($sku, $qty)], 'payment_method' => 'cash', 'amount_received' => 2000]);
        }

        $at(0, '08:10');
        $transfers->send($ana, $main, $branch, $send(['CEM-001' => 20.0, 'ET-001' => 10.0]), 'For this week');
    }

    /**
     * Six days on the time clock, one of them without a time out.
     *
     * @param  callable(int, string): void  $at
     */
    private function seedTimeClock(TimeClockService $clock, Store $main, callable $at): void
    {
        $rey = User::query()->where('mobile', '09178001122')->firstOrFail();
        $forgottenDay = 4;

        foreach (range(6, 1) as $day) {
            $late = ($day * 7) % 20;
            $taps = [
                [sprintf('08:%02d', $late), TimePunchType::TIME_IN], [sprintf('12:%02d', $late), TimePunchType::BREAK_START],
                [sprintf('12:%02d', $late + 35), TimePunchType::BREAK_END], [sprintf('17:%02d', $late + 10), TimePunchType::TIME_OUT],
            ];

            foreach ($day === $forgottenDay ? array_slice($taps, 0, 3) : $taps as [$time, $type]) {
                $at($day, $time);
                $clock->punch($rey, fn (): Store => $main, $type, [
                    'ip_address' => '192.0.2.24', 'latitude' => 14.5995, 'longitude' => 120.9842, 'location_accuracy_m' => 12 + $day,
                    'device_id' => 'demo-phone', 'device_model' => 'SM-A546E', 'platform' => 'Android', 'user_agent' => null, 'device_time' => null,
                ]);
            }
        }
    }
}
