<?php

use App\Services\LookupRegistry;
use Database\Seeders\LookupSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Several stores. Everything recorded so far belongs to the first one, "Main store".
 */
return new class extends Migration
{
    private const PERMISSIONS = ['view-all-stores', 'transfer-stock'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 6)->unique();
            $table->string('name', 80)->unique();
            $table->string('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('tin', 40)->nullable();
            $table->string('receipt_footer')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('store_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['store_id', 'user_id']);
        });

        $mainId = DB::table('stores')->insertGetId(['code' => 'MAIN', 'name' => 'Main store', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        DB::table('store_user')->insertUsing(['store_id', 'user_id'], DB::table('users')->selectRaw('? as store_id, id', [$mainId]));

        LookupSeeder::seedTable('permissions');

        // Only the new permissions: the Owner may have taken others away from a role.
        foreach (LookupSeeder::rolePermissions() as $role => $permissions) {
            foreach (array_intersect(self::PERMISSIONS, $permissions) as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['role_code' => $role, 'permission_code' => $permission]);
            }
        }

        app(LookupRegistry::class)->forget();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('permissions')->whereIn('code', self::PERMISSIONS)->delete();
        Schema::dropIfExists('store_user');
        Schema::dropIfExists('stores');
        app(LookupRegistry::class)->forget();
    }
};
