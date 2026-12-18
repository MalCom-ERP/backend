<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crée les tables de sécurité d'accès au panneau SuperAdmin :
     * - admin_access_keys : clés d'accès stockées chiffrées (AES-256) et hachées en BDD.
     * - admin_trusted_browsers : navigateurs reconnus liés à un jeton HMAC et une signature plateforme.
     */
    public function up(): void
    {
        if (!Schema::hasTable('admin_access_keys')) {
            Schema::create('admin_access_keys', function (Blueprint $table) {
                $table->id();
                $table->string('label', 120)->default('Clé maître navigateur SuperAdmin');
                $table->text('key_encrypted');
                $table->string('key_hash', 255);
                $table->string('key_hint', 40)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('last_used_at')->nullable();
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('admin_trusted_browsers')) {
            Schema::create('admin_trusted_browsers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('admin_access_key_id')
                    ->nullable()
                    ->constrained('admin_access_keys')
                    ->nullOnDelete();
                $table->string('token_hash', 64)->unique();
                $table->string('platform_signature', 64)->index();
                $table->string('browser_label', 120);
                $table->text('user_agent_encrypted')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->index();
                $table->timestamp('revoked_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_trusted_browsers');
        Schema::dropIfExists('admin_access_keys');
    }
};
