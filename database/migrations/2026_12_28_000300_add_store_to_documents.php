<?php

use App\Services\LookupRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every document says in which store it happened, and each store numbers its own documents.
 */
return new class extends Migration
{
    private const TABLES = [
        'sales', 'held_sales', 'purchase_orders', 'goods_receipts', 'stock_movements', 'stock_adjustments',
        'customer_payments', 'owner_authorizations', 'time_shifts',
    ];

    private const COMPANY_WIDE = ['PRC', 'AUD'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $mainId = DB::table('stores')->min('id');

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('store_id')->nullable()->constrained();
            });

            DB::table($name)->update(['store_id' => $mainId]);

            Schema::table($name, function (Blueprint $table): void {
                $table->unsignedBigInteger('store_id')->nullable(false)->change();
            });
        }

        Schema::table('sales', fn (Blueprint $table) => $table->index(['store_id', 'created_at']));
        Schema::table('stock_movements', fn (Blueprint $table) => $table->index(['store_id', 'created_at']));

        // Empty: the normal price of every store.
        Schema::table('price_changes', function (Blueprint $table): void {
            $table->foreignId('store_id')->nullable()->constrained();
        });

        // What the company had when the average cost was worked out; the other quantity is the store's.
        Schema::table('goods_receipt_lines', function (Blueprint $table): void {
            $table->decimal('company_qty_before', 12, 3)->nullable();
        });

        Schema::table('document_types', function (Blueprint $table): void {
            $table->boolean('is_per_store')->default(true);
        });
        DB::table('document_types')->whereIn('code', self::COMPANY_WIDE)->update(['is_per_store' => false]);

        // The new index first: MySQL needs one that starts with the foreign key.
        Schema::table('document_sequences', function (Blueprint $table): void {
            $table->string('series', 10)->default('');
            $table->unique(['type', 'series', 'year']);
        });
        Schema::table('document_sequences', fn (Blueprint $table) => $table->dropUnique(['type', 'year']));

        app(LookupRegistry::class)->forget();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('document_sequences')->where('series', '!=', '')->delete();
        Schema::table('document_sequences', fn (Blueprint $table) => $table->unique(['type', 'year']));
        Schema::table('document_sequences', function (Blueprint $table): void {
            $table->dropUnique(['type', 'series', 'year']);
            $table->dropColumn('series');
        });
        Schema::table('document_types', fn (Blueprint $table) => $table->dropColumn('is_per_store'));
        Schema::table('goods_receipt_lines', fn (Blueprint $table) => $table->dropColumn('company_qty_before'));

        foreach (['price_changes', ...self::TABLES] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropForeign(['store_id']);
            });
        }

        Schema::table('sales', fn (Blueprint $table) => $table->dropIndex(['store_id', 'created_at']));
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropIndex(['store_id', 'created_at']));

        foreach (['price_changes', ...self::TABLES] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('store_id'));
        }

        app(LookupRegistry::class)->forget();
    }
};
