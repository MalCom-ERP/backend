<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Étend les colonnes quantités et conditionnements vers DECIMAL(12,3)
     * afin de supporter les ventes fractionnaires (0,5 kg, 0,25 kg, 0,5 L, etc.)
     * et la conversion multi-niveaux (Sac/Carton/Broche/Bidon/Unité).
     */
    public function up(): void
    {
        if (Schema::hasTable('stocks')) {
            Schema::table('stocks', function (Blueprint $table) {
                if (Schema::hasColumn('stocks', 'quantite')) {
                    $table->decimal('quantite', 12, 3)->default(0)->change();
                }
                if (Schema::hasColumn('stocks', 'seuil_alerte')) {
                    $table->decimal('seuil_alerte', 12, 3)->default(5)->change();
                }
            });
        }

        if (Schema::hasTable('detail_ventes')) {
            Schema::table('detail_ventes', function (Blueprint $table) {
                if (Schema::hasColumn('detail_ventes', 'quantite')) {
                    $table->decimal('quantite', 12, 3)->default(0)->change();
                }
                if (Schema::hasColumn('detail_ventes', 'quantite_restante')) {
                    $table->decimal('quantite_restante', 12, 3)->default(0)->change();
                }
                if (Schema::hasColumn('detail_ventes', 'quantite_conditionnement')) {
                    $table->decimal('quantite_conditionnement', 12, 3)->default(1)->change();
                }
            });
        }

        if (Schema::hasTable('inventaires')) {
            Schema::table('inventaires', function (Blueprint $table) {
                if (Schema::hasColumn('inventaires', 'quantite')) {
                    $table->decimal('quantite', 12, 3)->default(0)->change();
                }
            });
        }

        if (Schema::hasTable('produits')) {
            Schema::table('produits', function (Blueprint $table) {
                if (Schema::hasColumn('produits', 'quantite_conditionnement')) {
                    $table->decimal('quantite_conditionnement', 12, 3)->default(1)->change();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Conservation des données décimales sans troncature destructive
    }
};
