<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->text('value')->nullable();
                $table->boolean('is_encrypted')->default(false);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('telegram_alert_logs')) {
            Schema::create('telegram_alert_logs', function (Blueprint $table) {
                $table->id();
                $table->string('level', 20)->default('error');
                $table->string('event_type', 40)->default('exception_500');
                $table->string('title', 255);
                $table->smallInteger('http_status')->nullable();
                $table->string('route', 255)->nullable();
                $table->unsignedBigInteger('boutique_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->boolean('delivered')->default(false);
                $table->string('response_summary', 500)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['created_at']);
                $table->index(['event_type', 'delivered']);
            });
        }

        if (!Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('boutique_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_name', 120)->nullable();
                $table->string('user_role', 40)->nullable();
                $table->string('module', 50);
                $table->string('action', 60);
                $table->string('entity_type', 80)->nullable();
                $table->unsignedBigInteger('entity_id')->nullable();
                $table->string('summary', 500);
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['boutique_id', 'created_at']);
                $table->index(['module', 'created_at']);
                $table->index(['user_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('api_traffic_buckets')) {
            Schema::create('api_traffic_buckets', function (Blueprint $table) {
                $table->id();
                $table->timestamp('bucket_at')->unique();
                $table->unsignedInteger('total_requests')->default(0);
                $table->unsignedInteger('status_2xx')->default(0);
                $table->unsignedInteger('status_4xx')->default(0);
                $table->unsignedInteger('status_5xx')->default(0);
                $table->unsignedBigInteger('total_latency_ms')->default(0);
                $table->unsignedInteger('max_latency_ms')->default(0);
                $table->json('top_routes')->nullable();
                $table->json('top_boutiques')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('api_traffic_buckets');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('telegram_alert_logs');
        Schema::dropIfExists('system_settings');
    }
};
