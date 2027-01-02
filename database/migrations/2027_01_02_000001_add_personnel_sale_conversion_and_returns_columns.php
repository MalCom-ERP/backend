<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('suivi_livraisons')) {
            Schema::table('suivi_livraisons', function (Blueprint $table) {
                if (!Schema::hasColumn('suivi_livraisons', 'vente_id')) {
                    $table->unsignedBigInteger('vente_id')->nullable()->after('statut')->index();
                }
                if (!Schema::hasColumn('suivi_livraisons', 'converted_at')) {
                    $table->timestamp('converted_at')->nullable()->after('vente_id');
                }
                if (!Schema::hasColumn('suivi_livraisons', 'converted_by')) {
                    $table->unsignedBigInteger('converted_by')->nullable()->after('converted_at');
                }
            });
        }

        if (Schema::hasTable('ventes')) {
            Schema::table('ventes', function (Blueprint $table) {
                if (!Schema::hasColumn('ventes', 'source_type')) {
                    $table->string('source_type', 32)->default('normale')->after('is_volee')->index();
                }
                if (!Schema::hasColumn('ventes', 'suivi_livraison_id')) {
                    $table->unsignedBigInteger('suivi_livraison_id')->nullable()->after('source_type')->index();
                }
                if (!Schema::hasColumn('ventes', 'livreur_id')) {
                    $table->unsignedBigInteger('livreur_id')->nullable()->after('personnel_id')->index();
                }
                if (!Schema::hasColumn('ventes', 'total_qte_annulee')) {
                    $table->decimal('total_qte_annulee', 12, 3)->default(0)->after('suivi_livraison_id');
                }
            });
        }

        if (Schema::hasTable('detail_ventes')) {
            Schema::table('detail_ventes', function (Blueprint $table) {
                if (!Schema::hasColumn('detail_ventes', 'vendeur_id')) {
                    $table->unsignedBigInteger('vendeur_id')->nullable()->after('produit_id')->index();
                }
                if (!Schema::hasColumn('detail_ventes', 'vendeur_nom')) {
                    $table->string('vendeur_nom', 160)->nullable()->after('vendeur_id');
                }
                if (!Schema::hasColumn('detail_ventes', 'livreur_id')) {
                    $table->unsignedBigInteger('livreur_id')->nullable()->after('vendeur_nom')->index();
                }
                if (!Schema::hasColumn('detail_ventes', 'livreur_nom')) {
                    $table->string('livreur_nom', 160)->nullable()->after('livreur_id');
                }
                if (!Schema::hasColumn('detail_ventes', 'suivi_livraison_ligne_id')) {
                    $table->unsignedBigInteger('suivi_livraison_ligne_id')->nullable()->after('livreur_nom')->index();
                }
                if (!Schema::hasColumn('detail_ventes', 'quantite_annulee')) {
                    $table->decimal('quantite_annulee', 12, 3)->default(0)->after('quantite_restante');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('detail_ventes')) {
            $cols = ['vendeur_id', 'vendeur_nom', 'livreur_id', 'livreur_nom', 'suivi_livraison_ligne_id', 'quantite_annulee'];
            $indexes = ['vendeur_id', 'livreur_id', 'suivi_livraison_ligne_id'];
            foreach ($indexes as $idxCol) {
                if (Schema::hasColumn('detail_ventes', $idxCol)) {
                    try {
                        Schema::table('detail_ventes', fn (Blueprint $table) => $table->dropIndex([$idxCol]));
                    } catch (\Throwable $e) {
                    }
                }
            }
            foreach ($cols as $col) {
                if (Schema::hasColumn('detail_ventes', $col)) {
                    Schema::table('detail_ventes', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }

        if (Schema::hasTable('ventes')) {
            $cols = ['source_type', 'suivi_livraison_id', 'livreur_id', 'total_qte_annulee'];
            $indexes = ['source_type', 'suivi_livraison_id', 'livreur_id'];
            foreach ($indexes as $idxCol) {
                if (Schema::hasColumn('ventes', $idxCol)) {
                    try {
                        Schema::table('ventes', fn (Blueprint $table) => $table->dropIndex([$idxCol]));
                    } catch (\Throwable $e) {
                    }
                }
            }
            foreach ($cols as $col) {
                if (Schema::hasColumn('ventes', $col)) {
                    Schema::table('ventes', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }

        if (Schema::hasTable('suivi_livraisons')) {
            $cols = ['vente_id', 'converted_at', 'converted_by'];
            if (Schema::hasColumn('suivi_livraisons', 'vente_id')) {
                try {
                    Schema::table('suivi_livraisons', fn (Blueprint $table) => $table->dropIndex(['vente_id']));
                } catch (\Throwable $e) {
                }
            }
            foreach ($cols as $col) {
                if (Schema::hasColumn('suivi_livraisons', $col)) {
                    Schema::table('suivi_livraisons', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }
    }
};
