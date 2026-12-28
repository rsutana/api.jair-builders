<?php

use App\Services\LookupRegistry;
use Database\Seeders\LookupSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock sent from one store to another: out of the first at once, into the second when counted there.
 */
return new class extends Migration
{
    private const MOVEMENT_TYPES = ['transfer_out', 'transfer_in', 'transfer_in_damaged', 'transfer_cancelled'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transfer_statuses', function (Blueprint $table): void {
            $table->string('code', 40)->primary();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('icon', 60)->nullable();
            $table->string('tone', 20)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        LookupSeeder::seedTable('transfer_statuses');
        LookupSeeder::seedTable('document_types');
        LookupSeeder::seedTable('stock_movement_types');

        Schema::create('stock_transfers', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('from_store_id')->constrained('stores');
            $table->foreignId('to_store_id')->constrained('stores');
            $table->string('status', 40);
            $table->foreign('status')->references('code')->on('transfer_statuses')->cascadeOnUpdate();
            $table->string('note')->nullable();
            $table->foreignId('sent_by')->constrained('users');
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->dateTime('closed_at')->nullable();
            $table->string('closing_note')->nullable();
            $table->timestamps();
            $table->index(['status', 'to_store_id']);
        });

        Schema::create('stock_transfer_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty_sent', 12, 3);
            $table->decimal('qty_received', 12, 3)->default(0);
            $table->decimal('qty_damaged', 12, 3)->default(0);
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_lines');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('transfer_statuses');
        DB::table('stock_movements')->whereIn('type', self::MOVEMENT_TYPES)->delete();
        DB::table('stock_movement_types')->whereIn('code', self::MOVEMENT_TYPES)->delete();
        DB::table('document_sequences')->where('type', 'TRF')->delete();
        DB::table('document_types')->where('code', 'TRF')->delete();
        app(LookupRegistry::class)->forget();
    }
};
