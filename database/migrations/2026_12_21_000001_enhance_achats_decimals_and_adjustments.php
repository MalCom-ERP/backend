<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commande_achat_details')) {
            $driver = DB::getDriverName();
            try {
                Schema::table('commande_achat_details', function (Blueprint $table) {
                    $table->decimal('quantite_conditionnement', 12, 3)->default(1)->change();
                    $table->decimal('nombre_colis', 12, 3)->nullable()->change();
                    $table->decimal('quantite_commandee', 12, 3)->default(0)->change();
                    $table->decimal('quantite_recue', 12, 3)->default(0)->change();
                });
            } catch (\Throwable $e) {
                if (in_array($driver, ['mysql', 'mariadb'], true)) {
                    DB::statement('ALTER TABLE commande_achat_details MODIFY quantite_conditionnement DECIMAL(12,3) NOT NULL DEFAULT 1');
                    DB::statement('ALTER TABLE commande_achat_details MODIFY nombre_colis DECIMAL(12,3) NULL');
                    DB::statement('ALTER TABLE commande_achat_details MODIFY quantite_commandee DECIMAL(12,3) NOT NULL DEFAULT 0');
                    DB::statement('ALTER TABLE commande_achat_details MODIFY quantite_recue DECIMAL(12,3) NOT NULL DEFAULT 0');
                } else {
                    throw $e;
                }
            }
        }

        if (Schema::hasTable('commandes_achats')) {
            Schema::table('commandes_achats', function (Blueprint $table) {
                if (!Schema::hasColumn('commandes_achats', 'ajustements_log')) {
                    $table->json('ajustements_log')->nullable()->after('ventilation_json');
                }
                if (!Schema::hasColumn('commandes_achats', 'ajuste_at')) {
                    $table->timestamp('ajuste_at')->nullable()->after('ajustements_log');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('commandes_achats')) {
            Schema::table('commandes_achats', function (Blueprint $table) {
                if (Schema::hasColumn('commandes_achats', 'ajuste_at')) {
                    $table->dropColumn('ajuste_at');
                }
                if (Schema::hasColumn('commandes_achats', 'ajustements_log')) {
                    $table->dropColumn('ajustements_log');
                }
            });
        }

        if (Schema::hasTable('commande_achat_details')) {
            $driver = DB::getDriverName();
            try {
                Schema::table('commande_achat_details', function (Blueprint $table) {
                    $table->integer('quantite_conditionnement')->default(1)->change();
                    $table->integer('nombre_colis')->nullable()->change();
                    $table->integer('quantite_commandee')->default(0)->change();
                    $table->integer('quantite_recue')->default(0)->change();
                });
            } catch (\Throwable $e) {
                if (in_array($driver, ['mysql', 'mariadb'], true)) {
                    DB::statement('ALTER TABLE commande_achat_details MODIFY quantite_conditionnement INT NOT NULL DEFAULT 1');
                    DB::statement('ALTER TABLE commande_achat_details MODIFY nombre_colis INT NULL');
                    DB::statement('ALTER TABLE commande_achat_details MODIFY quantite_commandee INT NOT NULL DEFAULT 0');
                    DB::statement('ALTER TABLE commande_achat_details MODIFY quantite_recue INT NOT NULL DEFAULT 0');
                }
            }
        }
    }
};
