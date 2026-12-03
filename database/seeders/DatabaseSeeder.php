<?php

namespace Database\Seeders;

use App\Enums\CustomerType;
use App\Enums\StockBucket;
use App\Enums\StockMovementType;
use App\Enums\Unit;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\StockService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed a working store: settings, the walk-in customer and, outside production, demo data.
     */
    public function run(StockService $stock): void
    {
        StoreSetting::query()->firstOrCreate([], SettingsService::defaults());
        Customer::query()->firstOrCreate(['is_system' => true], ['name' => 'Walk-in Customer', 'type' => CustomerType::System]);

        if (app()->isProduction()) {
            return;
        }

        $owner = $this->seedUsers();
        $categories = $this->seedCategories();
        $suppliers = $this->seedSuppliers();
        $this->seedCustomers();
        $this->seedProducts($stock, $owner, $categories, $suppliers);
        $this->call(DemoSeeder::class);
    }

    private function seedUsers(): User
    {
        $owner = User::query()->updateOrCreate(['username' => 'ana'], [
            'name' => 'Ana Reyes', 'email' => 'ana@jairbuilders.test', 'password' => 'password', 'pin' => '1234', 'role' => UserRole::Owner,
        ]);
        User::query()->updateOrCreate(['username' => 'liza'], [
            'name' => 'Liza Santos', 'email' => 'liza@jairbuilders.test', 'password' => 'password', 'role' => UserRole::Clerk,
        ]);
        User::query()->updateOrCreate(['username' => 'mark'], [
            'name' => 'Mark Dizon', 'email' => null, 'password' => 'password', 'role' => UserRole::Clerk, 'is_active' => false,
        ]);

        return $owner;
    }

    /**
     * @return array<string, int>
     */
    private function seedCategories(): array
    {
        $names = ['cement' => 'Cement & masonry', 'steel' => 'Steel & roofing', 'lumber' => 'Lumber', 'electrical' => 'Electrical', 'plumbing' => 'Plumbing', 'paint' => 'Paint', 'fasteners' => 'Fasteners', 'tools' => 'Tools'];
        $ids = [];
        $order = 0;

        foreach ($names as $slug => $name) {
            $ids[$slug] = Category::query()->updateOrCreate(['slug' => $slug], ['name' => $name, 'sort_order' => ++$order])->id;
        }

        return $ids;
    }

    /**
     * @return array<string, int>
     */
    private function seedSuppliers(): array
    {
        $rows = [
            'northline' => ['Northline Building Supplies', 'Rico Tan', '0917 800 1122'],
            'metro' => ['Metro Electrical Trading', 'Grace Lim', '0918 330 4455'],
            'riverside' => ['Riverside Plumbing Depot', 'Ben Aquino', '0919 220 7788'],
            'bayan' => ['Bayan Lumber Yard', 'Nestor Bayan', '0920 115 6600'],
        ];
        $ids = [];

        foreach ($rows as $key => [$name, $contact, $phone]) {
            $ids[$key] = Supplier::query()->updateOrCreate(['name' => $name], ['contact_person' => $contact, 'phone' => $phone])->id;
        }

        return $ids;
    }

    private function seedCustomers(): void
    {
        $rows = [
            ['Greenfield Contractors', CustomerType::Business, '0917 555 0142', '008-221-450-000', 'Engr. Paolo Lim', 'Brgy. San Isidro, Antipolo', 50000, 30],
            ['D. M. Cruz Construction', CustomerType::Business, '0928 410 7781', '214-339-001-000', 'Dante Cruz', 'Cainta, Rizal', 20000, 15],
            ['Bayanihan Builders', CustomerType::Business, '0915 220 3390', '311-090-772-000', 'Marites Ocampo', 'Marikina', 30000, 30],
            ['Jun Villanueva', CustomerType::Individual, '0906 771 2045', null, null, 'Regular walk-in, renovating his house', 0, 0],
        ];

        foreach ($rows as [$name, $type, $phone, $tin, $contact, $address, $limit, $terms]) {
            Customer::query()->updateOrCreate(['name' => $name], [
                'type' => $type, 'phone' => $phone, 'tin' => $tin, 'contact_person' => $contact,
                'address' => $address, 'credit_limit' => $limit, 'terms_days' => $terms,
            ]);
        }
    }

    /**
     * @param  array<string, int>  $categories
     * @param  array<string, int>  $suppliers
     */
    private function seedProducts(StockService $stock, User $owner, array $categories, array $suppliers): void
    {
        // sku, name, category, unit, price, cost, on hand, damaged, reorder, max, min price, supplier, decimal, wholesale [price, from qty]
        $rows = [
            ['CEM-001', 'Portland Cement 40kg', 'cement', Unit::Bag, 285, 245, 120, 1, 50, 300, 265, 'northline', false, [275, 20]],
            ['HB-004', 'Hollow Block 4 in', 'cement', Unit::Piece, 16, 12.5, 1200, 0, 300, 3000, 15, 'northline', false, null],
            ['RB-010', 'Deformed Bar 10mm × 6m', 'steel', Unit::Length, 215, 182, 340, 0, 80, 500, 200, 'northline', false, null],
            ['GI-008', 'GI Corrugated Sheet 8 ft', 'steel', Unit::Sheet, 390, 330, 64, 0, 20, 120, 360, 'northline', false, null],
            ['PLY-014', 'Marine Plywood ¼ in', 'lumber', Unit::Sheet, 560, 470, 22, 0, 10, 60, 520, 'bayan', false, null],
            ['COC-212', 'Coco Lumber 2×2×12', 'lumber', Unit::Piece, 120, 95, 8, 0, 20, 80, 105, 'bayan', false, null],
            ['WIR-002', 'THHN Wire 2.0 mm²', 'electrical', Unit::Meter, 28, 22, 450, 0, 100, 1000, 25, 'metro', true, null],
            ['ET-001', 'Electrical Tape', 'electrical', Unit::Roll, 45, 34, 60, 0, 15, 100, 38, 'metro', false, null],
            ['PVC-012', 'PVC Pipe ½ in × 3m', 'plumbing', Unit::Length, 145, 118, 0, 0, 30, 120, 130, 'riverside', false, null],
            ['TEF-001', 'Teflon Tape', 'plumbing', Unit::Roll, 20, 13, 140, 0, 30, 200, 15, 'riverside', false, null],
            ['PNT-005', 'Latex Paint White 4L', 'paint', Unit::Can, 620, 520, 18, 2, 20, 60, 580, 'northline', false, null],
            ['NL-003', 'Common Nail 3 in', 'fasteners', Unit::Kilo, 85, 68, 96.5, 0, 20, 200, 78, 'northline', true, null],
            ['SCR-004', 'Wood Screw 2 in (box of 100)', 'fasteners', Unit::Box, 55, 41, 40, 0, 10, 100, 50, 'northline', false, null],
            ['TOL-006', 'Adjustable Wrench 10 in', 'tools', Unit::Piece, 480, 360, 9, 0, 10, 24, 440, 'metro', false, null],
        ];

        foreach ($rows as [$sku, $name, $category, $unit, $price, $cost, $onHand, $damaged, $reorder, $max, $min, $supplier, $isDecimal, $wholesale]) {
            if (Product::query()->where('sku', $sku)->exists()) {
                continue;
            }

            $product = Product::query()->create([
                'sku' => $sku, 'name' => $name, 'category_id' => $categories[$category], 'preferred_supplier_id' => $suppliers[$supplier],
                'unit' => $unit, 'barcode' => '480'.str_pad((string) crc32($sku), 10, '0', STR_PAD_LEFT),
                'price' => $price, 'min_price' => $min, 'average_cost' => $cost, 'reorder_level' => $reorder, 'max_stock' => $max,
                'is_decimal_qty' => $isDecimal,
                'wholesale_price' => $wholesale[0] ?? null,
                'wholesale_min_qty' => $wholesale[1] ?? null,
            ]);

            if ($onHand > 0) {
                $stock->move($product, StockMovementType::Adjustment, StockBucket::Sellable, $onHand, $owner, note: 'Opening balance');
            }

            if ($damaged > 0) {
                $stock->move($product, StockMovementType::Adjustment, StockBucket::Damaged, $damaged, $owner, note: 'Opening balance · damaged');
            }
        }

    }
}
