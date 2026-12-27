<?php

use App\Models\Lookups\Role;
use App\Services\LookupRegistry;
use Database\Seeders\LookupSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Employees sign in with their mobile number and a 6-digit PIN instead of a username and password.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['use-time-clock', 'manage-time-records'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->boolean('is_app_login')->default(false)->after('is_system');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('username')->nullable()->change();
            $table->string('mobile', 20)->nullable()->unique()->after('email');
            $table->string('login_pin')->nullable()->after('pin');
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_mobile', 40)->nullable();
            $table->text('notes')->nullable();
        });

        LookupSeeder::seedTable('permissions');
        LookupSeeder::seedTable('roles');

        // Only the new permissions: the Owner may have taken others away from a role.
        foreach (LookupSeeder::rolePermissions() as $role => $permissions) {
            foreach (array_intersect(self::PERMISSIONS, $permissions) as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['role_code' => $role, 'permission_code' => $permission]);
            }
        }

        [$icon, $tone] = LookupSeeder::presentation()['roles'][Role::EMPLOYEE];
        DB::table('roles')->where('code', Role::EMPLOYEE)->update(['is_app_login' => true, 'icon' => $icon, 'tone' => $tone]);
        app(LookupRegistry::class)->forget();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('users')->where('role', Role::EMPLOYEE)->delete();
        DB::table('roles')->where('code', Role::EMPLOYEE)->delete();
        DB::table('permissions')->whereIn('code', self::PERMISSIONS)->delete();

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['mobile']);
            $table->dropColumn(['mobile', 'login_pin', 'emergency_contact_name', 'emergency_contact_mobile', 'notes']);
            $table->string('username')->nullable(false)->change();
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropColumn('is_app_login');
        });
    }
};
