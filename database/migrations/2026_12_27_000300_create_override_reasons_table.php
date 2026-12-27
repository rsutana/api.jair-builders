<?php

use Database\Seeders\LookupSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lookup table for the reasons offered in the Owner authorization window.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('override_reasons', function (Blueprint $table): void {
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

        // Only this table: a full seeder run would bring back entries the Owner deleted from other lists.
        LookupSeeder::seedTable('override_reasons');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('override_reasons');
    }
};
