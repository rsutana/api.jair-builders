<?php

use Database\Seeders\LookupSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employee time clock. A shift runs from time in to time out; its entries are the stretches of work
 * and break the reports list; punches keep what was recorded at each tap and are never changed.
 */
return new class extends Migration
{
    /**
     * @return array<string, callable(Blueprint): mixed>
     */
    private function lookups(): array
    {
        return [
            'time_punch_types' => fn (Blueprint $table) => null,
            'time_entry_types' => fn (Blueprint $table) => $table->boolean('is_counted')->default(true),
        ];
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->lookups() as $name => $extra) {
            Schema::create($name, function (Blueprint $table) use ($extra): void {
                $table->string('code', 40)->primary();
                $table->string('name');
                $table->string('description')->nullable();
                $table->string('icon', 60)->nullable();
                $table->string('tone', 20)->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->boolean('is_system')->default(false);
                $extra($table);
                $table->timestamps();
            });

            LookupSeeder::seedTable($name);
        }

        Schema::create('time_shifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->date('work_date')->index();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'started_at']);
        });

        Schema::create('time_punches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('time_shift_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('type', 40);
            $table->foreign('type')->references('code')->on('time_punch_types')->cascadeOnUpdate();
            $table->dateTime('punched_at');
            $table->dateTime('device_time')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('location_accuracy_m')->nullable();
            $table->string('device_id', 40)->nullable()->index();
            $table->string('device_model', 120)->nullable();
            $table->string('platform', 60)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'punched_at']);
        });

        Schema::create('time_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('time_shift_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('type', 40);
            $table->foreign('type')->references('code')->on('time_entry_types')->cascadeOnUpdate();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->foreignId('start_punch_id')->nullable()->constrained('time_punches');
            $table->foreignId('end_punch_id')->nullable()->constrained('time_punches');
            $table->foreignId('corrected_by')->nullable()->constrained('users');
            $table->dateTime('corrected_at')->nullable();
            $table->string('correction_reason')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'started_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('time_punches');
        Schema::dropIfExists('time_shifts');

        foreach (array_keys($this->lookups()) as $name) {
            Schema::dropIfExists($name);
        }
    }
};
