<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Lookups\CustomerType;
use App\Models\Lookups\Role;
use App\Models\Lookups\StockBucket;
use App\Models\Lookups\StockMovementType;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreSetting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\BarcodeService;
use App\Services\SettingsService;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed a working store: settings, the walk-in customer and, outside production, demo data.
     */
    public function run(StockService $stock, BarcodeService $barcodes): void
    {
        StoreSetting::query()->firstOrCreate([], SettingsService::defaults());
        Customer::query()->firstOrCreate(['is_system' => true], ['name' => 'Walk-in Customer', 'type' => CustomerType::SYSTEM]);

        if (app()->isProduction()) {
            return;
        }

        $owner = $this->seedUsers();
        $categories = $this->seedCategories();
        $suppliers = $this->seedSuppliers();
        $this->seedCustomers();
        $this->seedProducts($stock, $barcodes, $owner, $categories, $suppliers);
        $this->call(DemoSeeder::class);
    }

    private function seedUsers(): User
    {
        $owner = User::query()->updateOrCreate(['username' => 'ana'], [
            'name' => 'Ana Reyes', 'email' => 'ana@jairbuilders.test', 'password' => 'password', 'pin' => '1234', 'role' => Role::OWNER,
        ]);
        User::query()->updateOrCreate(['username' => 'liza'], [
            'name' => 'Liza Santos', 'email' => 'liza@jairbuilders.test', 'password' => 'password', 'role' => Role::CLERK,
        ]);
        User::query()->updateOrCreate(['username' => 'mark'], [
            'name' => 'Mark Dizon', 'email' => null, 'password' => 'password', 'role' => Role::CLERK, 'is_active' => false,
        ]);

        User::query()->updateOrCreate(['mobile' => '09178001122'], [
            'name' => 'Rey Mendoza', 'password' => Str::random(64), 'login_pin' => '246813', 'role' => Role::EMPLOYEE,
            'emergency_contact_name' => 'Nena Mendoza', 'emergency_contact_mobile' => '0918 200 3344',
        ]);

        Store::query()->orderBy('id')->firstOrFail()->users()->syncWithoutDetaching(User::query()->pluck('id'));

        return $owner;
    }

    /**
     * @return array<string, int>
     */
    private function seedCategories(): array
    {
        $categories = [
            'cement' => ['Cement & masonry', 'i-lucide-brick-wall'],
            'steel' => ['Steel & roofing', 'i-lucide-construction'],
            'lumber' => ['Lumber', 'i-lucide-trees'],
            'electrical' => ['Electrical', 'i-lucide-zap'],
            'plumbing' => ['Plumbing', 'i-lucide-droplets'],
            'paint' => ['Paint', 'i-lucide-paint-roller'],
            'fasteners' => ['Fasteners', 'i-lucide-bolt'],
            'tools' => ['Tools', 'i-lucide-hammer'],
        ];
        $ids = [];
        $order = 0;

        foreach ($categories as $slug => [$name, $icon]) {
            $ids[$slug] = Category::query()->updateOrCreate(['slug' => $slug], ['name' => $name, 'icon' => $icon, 'sort_order' => ++$order])->id;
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
            ['Greenfield Contractors', CustomerType::BUSINESS, '0917 555 0142', '008-221-450-000', 'Engr. Paolo Lim', 'Brgy. San Isidro, Antipolo', 50000, 30],
            ['D. M. Cruz Construction', CustomerType::BUSINESS, '0928 410 7781', '214-339-001-000', 'Dante Cruz', 'Cainta, Rizal', 20000, 15],
            ['Bayanihan Builders', CustomerType::BUSINESS, '0915 220 3390', '311-090-772-000', 'Marites Ocampo', 'Marikina', 30000, 30],
            ['Jun Villanueva', CustomerType::INDIVIDUAL, '0906 771 2045', null, null, 'Regular walk-in, renovating his house', 0, 0],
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
    private function seedProducts(StockService $stock, BarcodeService $barcodes, User $owner, array $categories, array $suppliers): void
    {
        // sku, name, category, unit, price, cost, on hand, damaged, reorder, max, min price, supplier, decimal, wholesale [price, from qty]
        $rows = [
            ['CEM-001', 'Portland Cement 40kg', 'cement', 'bag', 285, 245, 120, 1, 50, 300, 265, 'northline', false, [275, 20]],
            ['HB-004', 'Hollow Block 4 in', 'cement', 'piece', 16, 12.5, 1200, 0, 300, 3000, 15, 'northline', false, null],
            ['RB-010', 'Deformed Bar 10mm × 6m', 'steel', 'length', 215, 182, 340, 0, 80, 500, 200, 'northline', false, null],
            ['GI-008', 'GI Corrugated Sheet 8 ft', 'steel', 'sheet', 390, 330, 64, 0, 20, 120, 360, 'northline', false, null],
            ['PLY-014', 'Marine Plywood ¼ in', 'lumber', 'sheet', 560, 470, 22, 0, 10, 60, 520, 'bayan', false, null],
            ['COC-212', 'Coco Lumber 2×2×12', 'lumber', 'piece', 120, 95, 8, 0, 20, 80, 105, 'bayan', false, null],
            ['WIR-002', 'THHN Wire 2.0 mm²', 'electrical', 'meter', 28, 22, 450, 0, 100, 1000, 25, 'metro', true, null],
            ['ET-001', 'Electrical Tape', 'electrical', 'roll', 45, 34, 60, 0, 15, 100, 38, 'metro', false, null],
            ['PVC-012', 'PVC Pipe ½ in × 3m', 'plumbing', 'length', 145, 118, 0, 0, 30, 120, 130, 'riverside', false, null],
            ['TEF-001', 'Teflon Tape', 'plumbing', 'roll', 20, 13, 140, 0, 30, 200, 15, 'riverside', false, null],
            ['PNT-005', 'Latex Paint White 4L', 'paint', 'can', 620, 520, 18, 2, 20, 60, 580, 'northline', false, null],
            ['NL-003', 'Common Nail 3 in', 'fasteners', 'kilo', 85, 68, 96.5, 0, 20, 200, 78, 'northline', true, null],
            ['SCR-004', 'Wood Screw 2 in (box of 100)', 'fasteners', 'box', 55, 41, 40, 0, 10, 100, 50, 'northline', false, null],
            ['TOL-006', 'Adjustable Wrench 10 in', 'tools', 'piece', 480, 360, 9, 0, 10, 24, 440, 'metro', false, null],
        ];

        $brands = $this->seedBrands($categories);
        $store = Store::query()->orderBy('id')->firstOrFail();

        foreach ($rows as [$sku, $name, $category, $unit, $price, $cost, $onHand, $damaged, $reorder, $max, $min, $supplier, $isDecimal, $wholesale]) {
            if (Product::query()->where('sku', $sku)->exists()) {
                continue;
            }

            $product = Product::query()->create([
                'sku' => $sku, 'name' => $name, 'category_id' => $categories[$category], 'brand_id' => $brands[$sku] ?? null, 'preferred_supplier_id' => $suppliers[$supplier],
                'unit' => $unit, 'barcode' => $this->makerBarcode($sku, $isDecimal),
                'price' => $price, 'min_price' => $min, 'average_cost' => $cost,
                'is_decimal_qty' => $isDecimal,
                'wholesale_price' => $wholesale[0] ?? null,
                'wholesale_min_qty' => $wholesale[1] ?? null,
            ]);

            $product->stocks()->where('store_id', $store->id)->update(['reorder_level' => $reorder, 'max_stock' => $max]);
            $barcodes->assign($product);

            if ($onHand > 0) {
                $stock->move($product, $store, StockMovementType::ADJUSTMENT, StockBucket::SELLABLE, $onHand, $owner, note: 'Opening balance');
            }

            if ($damaged > 0) {
                $stock->move($product, $store, StockMovementType::ADJUSTMENT, StockBucket::DAMAGED, $damaged, $owner, note: 'Opening balance · damaged');
            }
        }
    }

    /**
     * Made-up brands for some of the demo products, one of them in two categories.
     *
     * @param  array<string, int>  $categories
     * @return array<string, int> brand id by product SKU
     */
    private function seedBrands(array $categories): array
    {
        $rows = [
            'Tibay' => [['cement'], ['CEM-001', 'HB-004']],
            'Kidlat' => [['electrical'], ['WIR-002', 'ET-001']],
            'Agos' => [['plumbing'], ['PVC-012', 'TEF-001']],
            'Kulay Pro' => [['paint'], ['PNT-005']],
            'Panday' => [['fasteners', 'tools'], ['TOL-006']],
        ];
        $ids = [];

        foreach ($rows as $name => [$slugs, $skus]) {
            $brand = Brand::query()->firstOrCreate(['name' => $name]);
            $brand->categories()->sync(array_map(fn (string $slug): int => $categories[$slug], $slugs));
            $ids += array_fill_keys($skus, $brand->id);
        }

        return $ids;
    }

    /**
     * A stand-in maker barcode (valid EAN-13, Philippine 480 prefix); bulk items sold by meter/kilo get a store code instead.
     */
    private function makerBarcode(string $sku, bool $isBulk): ?string
    {
        if ($isBulk) {
            return null;
        }

        $base = '480'.str_pad((string) (crc32($sku) % 1_000_000_000), 9, '0', STR_PAD_LEFT);

        return $base.BarcodeService::checkDigit($base);
    }
}
