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
        Schema::create('store_settings', function (Blueprint $table) {
            $table->id();
            $table->string('business_name');
            $table->string('business_tagline')->nullable();
            $table->string('tin')->nullable();
            $table->string('address')->nullable();
            $table->string('receipt_footer')->nullable();
            $table->boolean('is_vat_registered')->default(true);
            $table->boolean('is_vat_inclusive')->default(false);
            $table->decimal('vat_rate', 5, 2)->default(12);
            $table->decimal('clerk_discount_limit', 5, 2)->default(5);
            $table->string('negative_stock_policy', 40)->default('override');
            $table->foreign('negative_stock_policy')->references('code')->on('negative_stock_policies')->cascadeOnUpdate();
            $table->unsignedSmallInteger('return_window_days')->default(7);
            $table->timestamps();
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->foreign('type')->references('code')->on('document_types')->cascadeOnUpdate();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('next_number')->default(1);
            $table->timestamps();
            $table->unique(['type', 'year']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('auditable_type')->nullable();
            $table->string('auditable_id', 40)->nullable();
            $table->index(['auditable_type', 'auditable_id']);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamps();
        });

        Schema::create('owner_authorizations', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->string('action', 40);
            $table->foreign('action')->references('code')->on('authorization_actions')->cascadeOnUpdate();
            $table->string('reason');
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('authorized_by')->constrained('users');
            $table->json('context')->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->nullableMorphs('used_for');
            $table->timestamps();
            $table->index(['action', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('owner_authorizations');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('store_settings');
    }
};
