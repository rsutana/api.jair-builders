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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 40);
            $table->foreign('type')->references('code')->on('customer_types')->cascadeOnUpdate();
            $table->string('phone')->nullable();
            $table->string('tin')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('address')->nullable();
            $table->decimal('credit_limit', 12, 2)->default(0);
            $table->unsignedSmallInteger('terms_days')->default(0);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('name');
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('cashier_id')->constrained('users');
            $table->string('status', 40);
            $table->foreign('status')->references('code')->on('sale_statuses')->cascadeOnUpdate();
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('vat_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('cost_total', 12, 2)->default(0);
            $table->string('payment_method', 40);
            $table->foreign('payment_method')->references('code')->on('payment_methods')->cascadeOnUpdate();
            $table->string('payment_reference')->nullable();
            $table->decimal('amount_received', 12, 2)->nullable();
            $table->decimal('change_due', 12, 2)->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('balance_due', 12, 2)->default(0);
            $table->decimal('returned_total', 12, 2)->default(0);
            $table->string('idempotency_key')->nullable()->unique();
            $table->string('void_number')->nullable()->unique();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->string('void_reason')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['customer_id', 'balance_due']);
        });

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty', 12, 3);
            $table->decimal('regular_price', 12, 2);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2);
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->decimal('qty_returned', 12, 3)->default(0);
            $table->boolean('is_over_stock')->default(false);
            $table->boolean('is_below_min_price')->default(false);
            $table->timestamps();
        });

        Schema::create('held_sales', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });

        Schema::create('held_sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('held_sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty', 12, 3);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('sale_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('reason');
            $table->string('refund_method', 40);
            $table->foreign('refund_method')->references('code')->on('refund_methods')->cascadeOnUpdate();
            $table->decimal('refund_total', 12, 2);
            $table->timestamps();
        });

        Schema::create('sale_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_line_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty_good', 12, 3)->default(0);
            $table->decimal('qty_damaged', 12, 3)->default(0);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_return_lines');
        Schema::dropIfExists('sale_returns');
        Schema::dropIfExists('held_sale_lines');
        Schema::dropIfExists('held_sales');
        Schema::dropIfExists('sale_lines');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('customers');
    }
};
