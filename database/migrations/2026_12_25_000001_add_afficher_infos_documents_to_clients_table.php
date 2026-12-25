<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('clients') && !Schema::hasColumn('clients', 'afficher_infos_documents')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->boolean('afficher_infos_documents')->default(true)->after('notes');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('clients') && Schema::hasColumn('clients', 'afficher_infos_documents')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->dropColumn('afficher_infos_documents');
            });
        }
    }
};
