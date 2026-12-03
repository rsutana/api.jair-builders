<?php

use Database\Seeders\LookupSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Icon and tone for every lookup row, so option lists render as choice tiles
 * (icon box, name, description) on the counter and in the back office.
 */
return new class extends Migration
{
    private const TABLES = [
        'units', 'payment_methods', 'refund_methods', 'adjustment_reasons', 'adjustment_modes', 'authorization_actions',
        'customer_types', 'document_types', 'negative_stock_policies', 'purchase_order_statuses', 'sale_statuses',
        'stock_buckets', 'stock_movement_types', 'permissions', 'roles',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->string('icon', 60)->nullable()->after('description');
                $blueprint->string('tone', 20)->nullable()->after('icon');
            });
        }

        LookupSeeder::applyPresentation();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn(['icon', 'tone']);
            });
        }
    }
};
