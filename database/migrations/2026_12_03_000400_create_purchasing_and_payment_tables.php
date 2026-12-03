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
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('supplier_id')->constrained();
            $table->string('status', 40);
            $table->foreign('status')->references('code')->on('purchase_order_statuses')->cascadeOnUpdate();
            $table->timestamp('ordered_at')->nullable();
            $table->date('due_date')->nullable();
            $table->string('notes')->nullable();
            $table->decimal('total', 12, 2)->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty_ordered', 12, 3);
            $table->decimal('unit_cost', 12, 4);
            $table->decimal('qty_received', 12, 3)->default(0);
            $table->decimal('qty_damaged', 12, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('purchase_order_id')->nullable()->constrained();
            $table->foreignId('supplier_id')->constrained();
            $table->string('delivery_receipt_no');
            $table->string('supplier_invoice_no')->nullable();
            $table->decimal('freight', 12, 2)->default(0);
            $table->decimal('total_value', 12, 2)->default(0);
            $table->decimal('damaged_value', 12, 2)->default(0);
            $table->foreignId('received_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->nullable()->constrained();
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty_good', 12, 3)->default(0);
            $table->decimal('qty_damaged', 12, 3)->default(0);
            $table->decimal('unit_cost', 12, 4);
            $table->decimal('freight_share', 12, 2)->default(0);
            $table->decimal('qty_on_hand_before', 12, 3);
            $table->decimal('avg_cost_before', 12, 4)->nullable();
            $table->decimal('avg_cost_after', 12, 4);
            $table->timestamps();
        });

        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('customer_id')->constrained();
            $table->decimal('amount', 12, 2);
            $table->string('method', 40);
            $table->foreign('method')->references('code')->on('payment_methods')->cascadeOnUpdate();
            $table->string('reference')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained();
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        Schema::create('data_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('status')->default('pending');
            $table->string('path')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('data_exports');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('customer_payments');
        Schema::dropIfExists('goods_receipt_lines');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
    }
};
