<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute le support des ventes à la volée (produits hors-stock) sur ventes et detail_ventes.
     */
    public function up(): void
    {
        Schema::table('ventes', function (Blueprint $table) {
            if (!Schema::hasColumn('ventes', 'is_volee')) {
                $table->boolean('is_volee')->default(false)->index()->after('statut');
            }
        });

        // Rendre detail_ventes.produit_id nullable pour les articles hors-stock
        $driver = DB::connection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE detail_ventes MODIFY produit_id BIGINT UNSIGNED NULL');
        } else {
            Schema::table('detail_ventes', function (Blueprint $table) {
                $table->unsignedBigInteger('produit_id')->nullable()->change();
            });
        }

        Schema::table('detail_ventes', function (Blueprint $table) {
            if (!Schema::hasColumn('detail_ventes', 'designation')) {
                $table->string('designation', 255)->nullable()->after('produit_id');
            }
            if (!Schema::hasColumn('detail_ventes', 'reference_libre')) {
                $table->string('reference_libre', 100)->nullable()->after('designation');
            }
            if (!Schema::hasColumn('detail_ventes', 'prix_achat_unitaire')) {
                $table->decimal('prix_achat_unitaire', 15, 2)->default(0)->after('prix_unitaire');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('detail_ventes', function (Blueprint $table) {
            foreach (['prix_achat_unitaire', 'reference_libre', 'designation'] as $col) {
                if (Schema::hasColumn('detail_ventes', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('ventes', function (Blueprint $table) {
            if (Schema::hasColumn('ventes', 'is_volee')) {
                $table->dropIndex(['is_volee']);
                $table->dropColumn('is_volee');
            }
        });
    }
};
