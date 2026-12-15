<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute la gestion des stocks réservés / zones hybrides (Rayon vs Réserve),
     * les transferts en 2 étapes avec transit & écarts, les quantités décimales sur
     * bons d'enlèvement et transferts, et le ciblage multi-entrepôts sur achats fournisseurs.
     */
    public function up(): void
    {
        if (Schema::hasTable('stocks')) {
            Schema::table('stocks', function (Blueprint $table) {
                if (!Schema::hasColumn('stocks', 'quantite_reservee')) {
                    $table->decimal('quantite_reservee', 12, 3)->default(0)->after('quantite');
                }
                if (!Schema::hasColumn('stocks', 'quantite_reserve')) {
                    $table->decimal('quantite_reserve', 12, 3)->default(0)->after('quantite_reservee');
                }
                if (!Schema::hasColumn('stocks', 'seuil_rayon')) {
                    $table->decimal('seuil_rayon', 12, 3)->default(0)->after('seuil_alerte');
                }
                if (!Schema::hasColumn('stocks', 'zone_stockage')) {
                    $table->string('zone_stockage', 60)->nullable()->after('emplacement');
                }
            });
        }

        if (Schema::hasTable('transferts')) {
            try {
                if (Schema::hasColumn('transferts', 'total_quantite')) {
                    Schema::table('transferts', function (Blueprint $table) {
                        $table->decimal('total_quantite', 12, 3)->default(0)->change();
                    });
                }
            } catch (\Throwable $e) {
                if (DB::getDriverName() === 'mysql') {
                    DB::statement("ALTER TABLE transferts MODIFY COLUMN total_quantite DECIMAL(12,3) NOT NULL DEFAULT 0");
                }
            }

            Schema::table('transferts', function (Blueprint $table) {
                if (!Schema::hasColumn('transferts', 'type_flux')) {
                    $table->string('type_flux', 30)->default('direct')->after('statut');
                }
                if (!Schema::hasColumn('transferts', 'demande_par_user_id')) {
                    $table->unsignedBigInteger('demande_par_user_id')->nullable()->after('recepteur_user_id');
                }
                if (!Schema::hasColumn('transferts', 'valide_expedition_user_id')) {
                    $table->unsignedBigInteger('valide_expedition_user_id')->nullable()->after('demande_par_user_id');
                }
                if (!Schema::hasColumn('transferts', 'date_expedition')) {
                    $table->dateTime('date_expedition')->nullable()->after('date_transfert');
                }
                if (!Schema::hasColumn('transferts', 'motif_ecart')) {
                    $table->text('motif_ecart')->nullable()->after('note');
                }
                if (!Schema::hasColumn('transferts', 'compta_imputee')) {
                    $table->boolean('compta_imputee')->default(false)->after('valeur_totale');
                }
            });
        }

        if (Schema::hasTable('transfert_details')) {
            try {
                if (Schema::hasColumn('transfert_details', 'quantite')) {
                    Schema::table('transfert_details', function (Blueprint $table) {
                        $table->decimal('quantite', 12, 3)->default(0)->change();
                    });
                }
            } catch (\Throwable $e) {
                if (DB::getDriverName() === 'mysql') {
                    DB::statement("ALTER TABLE transfert_details MODIFY COLUMN quantite DECIMAL(12,3) NOT NULL DEFAULT 0");
                }
            }

            Schema::table('transfert_details', function (Blueprint $table) {
                if (!Schema::hasColumn('transfert_details', 'quantite_recue')) {
                    $table->decimal('quantite_recue', 12, 3)->nullable()->after('quantite');
                }
                if (!Schema::hasColumn('transfert_details', 'quantite_ecart')) {
                    $table->decimal('quantite_ecart', 12, 3)->default(0)->after('quantite_recue');
                }
                if (!Schema::hasColumn('transfert_details', 'motif_ecart')) {
                    $table->string('motif_ecart', 255)->nullable()->after('quantite_ecart');
                }
            });
        }

        if (Schema::hasTable('bon_enlevement_details')) {
            try {
                Schema::table('bon_enlevement_details', function (Blueprint $table) {
                    if (Schema::hasColumn('bon_enlevement_details', 'quantite_commandee')) {
                        $table->decimal('quantite_commandee', 12, 3)->default(0)->change();
                    }
                    if (Schema::hasColumn('bon_enlevement_details', 'quantite_livree')) {
                        $table->decimal('quantite_livree', 12, 3)->default(0)->change();
                    }
                });
            } catch (\Throwable $e) {
                if (DB::getDriverName() === 'mysql') {
                    DB::statement("ALTER TABLE bon_enlevement_details MODIFY COLUMN quantite_commandee DECIMAL(12,3) NOT NULL DEFAULT 0");
                    DB::statement("ALTER TABLE bon_enlevement_details MODIFY COLUMN quantite_livree DECIMAL(12,3) NOT NULL DEFAULT 0");
                }
            }
        }

        if (Schema::hasTable('commandes_achats')) {
            Schema::table('commandes_achats', function (Blueprint $table) {
                if (!Schema::hasColumn('commandes_achats', 'entrepot_destination_id')) {
                    $table->unsignedBigInteger('entrepot_destination_id')->nullable()->after('boutique_id');
                }
                if (!Schema::hasColumn('commandes_achats', 'vers_reserve')) {
                    $table->boolean('vers_reserve')->default(false)->after('entrepot_destination_id');
                }
                if (!Schema::hasColumn('commandes_achats', 'ventilation_json')) {
                    $table->json('ventilation_json')->nullable()->after('note');
                }
            });
        }
    }

    public function down(): void
    {
        // Conservation non-destructive des colonnes en production
    }
};
