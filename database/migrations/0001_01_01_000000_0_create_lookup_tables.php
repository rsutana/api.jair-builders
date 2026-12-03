<?php

use Database\Seeders\LookupSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lookup tables (formerly PHP enums). Domain tables reference them by `code`.
 * Runs first so every later table can declare its foreign keys.
 */
return new class extends Migration
{
    /**
     * @return array<string, callable(Blueprint): mixed>
     */
    private function tables(): array
    {
        return [
            'units' => fn (Blueprint $t) => $t->boolean('allows_decimal')->default(false),
            'payment_methods' => function (Blueprint $t): void {
                $t->string('behavior', 20);
                $t->unsignedTinyInteger('min_reference_length')->default(0);
                $t->string('reference_label')->nullable();
                $t->boolean('is_pos')->default(true);
                $t->boolean('is_account_payment')->default(false);
            },
            'refund_methods' => fn (Blueprint $t) => $t->string('behavior', 20),
            'adjustment_reasons' => fn (Blueprint $t) => null,
            'adjustment_modes' => fn (Blueprint $t) => null,
            'authorization_actions' => fn (Blueprint $t) => $t->boolean('is_pin_required')->default(true),
            'customer_types' => fn (Blueprint $t) => null,
            'document_types' => function (Blueprint $t): void {
                $t->string('prefix', 8);
                $t->unsignedTinyInteger('pad_length')->default(5);
            },
            'negative_stock_policies' => fn (Blueprint $t) => $t->boolean('allows_override')->default(false),
            'purchase_order_statuses' => fn (Blueprint $t) => $t->boolean('is_receivable')->default(false),
            'sale_statuses' => fn (Blueprint $t) => null,
            'stock_buckets' => fn (Blueprint $t) => $t->boolean('is_sellable')->default(true),
            'stock_movement_types' => fn (Blueprint $t) => null,
            'permissions' => fn (Blueprint $t) => $t->string('group', 40)->default(''),
            'roles' => fn (Blueprint $t) => null,
        ];
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->tables() as $name => $extra) {
            Schema::create($name, function (Blueprint $table) use ($extra): void {
                $table->string('code', 40)->primary();
                $table->string('name');
                $table->string('description')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->boolean('is_system')->default(false);
                $extra($table);
                $table->timestamps();
            });
        }

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->string('role_code', 40);
            $table->string('permission_code', 40);
            $table->primary(['role_code', 'permission_code']);
            $table->foreign('role_code')->references('code')->on('roles')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('permission_code')->references('code')->on('permissions')->cascadeOnUpdate()->cascadeOnDelete();
        });

        (new LookupSeeder)->run();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('role_permissions');

        foreach (array_reverse(array_keys($this->tables())) as $name) {
            Schema::dropIfExists($name);
        }
    }
};
