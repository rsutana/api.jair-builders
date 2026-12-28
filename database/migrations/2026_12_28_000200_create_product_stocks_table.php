<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quantities and levels move from the product to one row per product and store.
 */
return new class extends Migration
{
    private const COLUMNS = ['qty_on_hand', 'qty_reserved', 'qty_damaged', 'reorder_level', 'max_stock'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('product_stocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained();
            $this->quantities($table);
            $table->boolean('is_stocked')->default(false);
            $table->decimal('price', 12, 2)->nullable();
            $table->decimal('min_price', 12, 2)->nullable();
            $table->decimal('wholesale_price', 12, 2)->nullable();
            $table->decimal('wholesale_min_qty', 12, 3)->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'store_id']);
        });

        $mainId = DB::table('stores')->min('id');

        DB::table('product_stocks')->insertUsing(
            ['product_id', 'store_id', ...self::COLUMNS, 'is_stocked', 'created_at', 'updated_at'],
            DB::table('products')->selectRaw('id, ?, '.implode(', ', self::COLUMNS).', 1, created_at, updated_at', [$mainId]),
        );

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(self::COLUMNS);
        });
    }

    /**
     * Reverse the migrations. Stock of all stores is added up again.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $this->quantities($table);
        });

        DB::table('product_stocks')
            ->groupBy('product_id')
            ->selectRaw('product_id, '.implode(', ', array_map(fn (string $column): string => "SUM({$column}) as {$column}", self::COLUMNS)))
            ->get()
            ->each(fn (object $row) => DB::table('products')->where('id', $row->product_id)->update(array_intersect_key((array) $row, array_flip(self::COLUMNS))));

        Schema::dropIfExists('product_stocks');
    }

    private function quantities(Blueprint $table): void
    {
        foreach (self::COLUMNS as $column) {
            $table->decimal($column, 12, 3)->default(0);
        }
    }
};
