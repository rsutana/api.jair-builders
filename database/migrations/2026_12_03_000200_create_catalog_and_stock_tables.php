<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('name');
            $table->foreignId('category_id')->constrained();
            $table->foreignId('preferred_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('unit', 40);
            $table->foreign('unit')->references('code')->on('units')->cascadeOnUpdate();
            $table->string('barcode')->nullable()->unique();
            $table->decimal('price', 12, 2);
            $table->decimal('wholesale_price', 12, 2)->nullable();
            $table->decimal('wholesale_min_qty', 12, 3)->nullable();
            $table->decimal('min_price', 12, 2);
            $table->decimal('average_cost', 12, 4)->nullable();
            $table->decimal('reorder_level', 12, 3)->default(0);
            $table->decimal('max_stock', 12, 3)->default(0);
            $table->decimal('qty_on_hand', 12, 3)->default(0);
            $table->decimal('qty_reserved', 12, 3)->default(0);
            $table->decimal('qty_damaged', 12, 3)->default(0);
            $table->boolean('is_decimal_qty')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('name');
        });

        Schema::create('price_changes', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('old_price', 12, 2)->nullable();
            $table->decimal('new_price', 12, 2);
            $table->decimal('old_min_price', 12, 2)->nullable();
            $table->decimal('new_min_price', 12, 2)->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->foreign('type')->references('code')->on('stock_movement_types')->cascadeOnUpdate();
            $table->string('bucket', 40);
            $table->foreign('bucket')->references('code')->on('stock_buckets')->cascadeOnUpdate();
            $table->decimal('qty_change', 12, 3);
            $table->decimal('balance_after', 12, 3);
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->nullableMorphs('reference');
            $table->string('reference_number')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('product_id')->constrained();
            $table->string('mode', 40);
            $table->foreign('mode')->references('code')->on('adjustment_modes')->cascadeOnUpdate();
            $table->decimal('counted_qty', 12, 3)->nullable();
            $table->decimal('qty_before', 12, 3);
            $table->decimal('qty_change', 12, 3);
            $table->decimal('qty_after', 12, 3);
            $table->string('reason', 40);
            $table->foreign('reason')->references('code')->on('adjustment_reasons')->cascadeOnUpdate();
            $table->string('note')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('price_changes');
        Schema::dropIfExists('products');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('categories');
    }
};
