<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Icon for each product category, shown on the POS filter and the Products side panel.
 */
return new class extends Migration
{
    private const ICONS = [
        'cement' => 'i-lucide-brick-wall',
        'steel' => 'i-lucide-construction',
        'lumber' => 'i-lucide-trees',
        'electrical' => 'i-lucide-zap',
        'plumbing' => 'i-lucide-droplets',
        'paint' => 'i-lucide-paint-roller',
        'fasteners' => 'i-lucide-bolt',
        'tools' => 'i-lucide-hammer',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->string('icon', 60)->nullable()->after('slug');
        });

        foreach (self::ICONS as $slug => $icon) {
            DB::table('categories')->where('slug', $slug)->whereNull('icon')->update(['icon' => $icon]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropColumn('icon');
        });
    }
};
