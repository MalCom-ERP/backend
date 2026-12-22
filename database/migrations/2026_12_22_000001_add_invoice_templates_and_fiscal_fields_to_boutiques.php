<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('boutiques')) {
            return;
        }

        Schema::table('boutiques', function (Blueprint $table) {
            if (!Schema::hasColumn('boutiques', 'modele_facture')) {
                $table->string('modele_facture', 40)->default('default')->after('format_facture');
            }
            if (!Schema::hasColumn('boutiques', 'numero_rccm')) {
                $table->string('numero_rccm', 120)->nullable()->after('numero_nif');
            }
            if (!Schema::hasColumn('boutiques', 'compte_bancaire')) {
                $table->string('compte_bancaire', 180)->nullable()->after('numero_rccm');
            }
            if (!Schema::hasColumn('boutiques', 'facture_config')) {
                $table->json('facture_config')->nullable()->after('compte_bancaire');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('boutiques')) {
            return;
        }

        Schema::table('boutiques', function (Blueprint $table) {
            $toDrop = [];
            foreach (['facture_config', 'compte_bancaire', 'numero_rccm', 'modele_facture'] as $col) {
                if (Schema::hasColumn('boutiques', $col)) {
                    $toDrop[] = $col;
                }
            }
            if (!empty($toDrop)) {
                $table->dropColumn($toDrop);
            }
        });
    }
};
