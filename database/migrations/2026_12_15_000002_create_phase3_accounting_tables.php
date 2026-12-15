<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Paramètres TVA sur boutiques
        if (Schema::hasTable('boutiques')) {
            Schema::table('boutiques', function (Blueprint $table) {
                if (!Schema::hasColumn('boutiques', 'tva_active')) {
                    $table->boolean('tva_active')->default(false)->after('type_etablissement');
                }
                if (!Schema::hasColumn('boutiques', 'taux_tva')) {
                    $table->decimal('taux_tva', 5, 2)->default(18.00)->after('tva_active');
                }
                if (!Schema::hasColumn('boutiques', 'numero_nif')) {
                    $table->string('numero_nif', 80)->nullable()->after('taux_tva');
                }
            });
        }

        // 2. Exercices comptables, pièces justificatives & extournes
        if (!Schema::hasTable('exercices_comptables')) {
            Schema::create('exercices_comptables', function (Blueprint $table) {
                $table->id();
                $table->foreignId('boutique_id')->constrained('boutiques')->cascadeOnDelete();
                $table->string('code', 20);
                $table->string('libelle', 120);
                $table->date('date_debut');
                $table->date('date_fin');
                $table->string('statut', 20)->default('ouvert'); // ouvert | cloture
                $table->date('date_verrouillage')->nullable();
                $table->unsignedBigInteger('cloture_par_user_id')->nullable();
                $table->timestamp('cloture_at')->nullable();
                $table->decimal('resultat_cloture', 15, 2)->nullable();
                $table->timestamps();

                $table->unique(['boutique_id', 'code'], 'uniq_exercice_boutique_code');
            });
        }

        if (Schema::hasTable('ecritures_comptables')) {
            Schema::table('ecritures_comptables', function (Blueprint $table) {
                if (!Schema::hasColumn('ecritures_comptables', 'exercice_id')) {
                    $table->unsignedBigInteger('exercice_id')->nullable()->index()->after('boutique_id');
                }
                if (!Schema::hasColumn('ecritures_comptables', 'piece_jointe_path')) {
                    $table->string('piece_jointe_path', 255)->nullable()->after('statut');
                }
                if (!Schema::hasColumn('ecritures_comptables', 'est_extournee')) {
                    $table->boolean('est_extournee')->default(false)->after('piece_jointe_path');
                }
                if (!Schema::hasColumn('ecritures_comptables', 'extourne_de_id')) {
                    $table->unsignedBigInteger('extourne_de_id')->nullable()->index()->after('est_extournee');
                }
            });
        }

        // 3. Lettrage & Rapprochement bancaire/Mobile Money sur lignes d'écritures
        if (Schema::hasTable('lignes_ecritures')) {
            Schema::table('lignes_ecritures', function (Blueprint $table) {
                if (!Schema::hasColumn('lignes_ecritures', 'lettrage_code')) {
                    $table->string('lettrage_code', 20)->nullable()->index()->after('credit');
                }
                if (!Schema::hasColumn('lignes_ecritures', 'lettree_at')) {
                    $table->timestamp('lettree_at')->nullable()->after('lettrage_code');
                }
                if (!Schema::hasColumn('lignes_ecritures', 'rapprochee')) {
                    $table->boolean('rapprochee')->default(false)->index()->after('lettree_at');
                }
                if (!Schema::hasColumn('lignes_ecritures', 'rapprochee_at')) {
                    $table->timestamp('rapprochee_at')->nullable()->after('rapprochee');
                }
                if (!Schema::hasColumn('lignes_ecritures', 'reference_releve')) {
                    $table->string('reference_releve', 100)->nullable()->after('rapprochee_at');
                }
            });
        }

        // 4. Immobilisations & Dotations aux amortissements
        if (!Schema::hasTable('immobilisations')) {
            Schema::create('immobilisations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('boutique_id')->constrained('boutiques')->cascadeOnDelete();
                $table->string('code', 40);
                $table->string('designation', 180);
                $table->string('categorie', 80)->default('materiel');
                $table->string('compte_actif', 20)->default('244');
                $table->string('compte_amortissement', 20)->default('2844');
                $table->string('compte_dotation', 20)->default('681');
                $table->date('date_acquisition');
                $table->date('date_mise_en_service');
                $table->decimal('valeur_acquisition', 15, 2);
                $table->decimal('valeur_residuelle', 15, 2)->default(0);
                $table->unsignedSmallInteger('duree_annees')->default(5);
                $table->decimal('taux_amortissement', 6, 2)->default(20.00);
                $table->decimal('amortissement_cumule', 15, 2)->default(0);
                $table->string('statut', 20)->default('en_service'); // en_service | amorti | cede
                $table->date('date_derniere_dotation')->nullable();
                $table->text('note')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();

                $table->unique(['boutique_id', 'code'], 'uniq_immo_boutique_code');
            });
        }

        if (!Schema::hasTable('dotations_amortissements')) {
            Schema::create('dotations_amortissements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('immobilisation_id')->constrained('immobilisations')->cascadeOnDelete();
                $table->foreignId('boutique_id')->constrained('boutiques')->cascadeOnDelete();
                $table->string('exercice_code', 20);
                $table->date('date_dotation');
                $table->decimal('montant', 15, 2);
                $table->unsignedBigInteger('ecriture_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        // 5. Salaires & Charges sociales comptabilisés
        if (!Schema::hasTable('salaires_comptables')) {
            Schema::create('salaires_comptables', function (Blueprint $table) {
                $table->id();
                $table->foreignId('boutique_id')->constrained('boutiques')->cascadeOnDelete();
                $table->string('employe_nom', 150);
                $table->string('poste', 120)->nullable();
                $table->string('periode', 7)->index(); // YYYY-MM
                $table->date('date_paiement');
                $table->decimal('salaire_brut', 15, 2);
                $table->decimal('primes', 15, 2)->default(0);
                $table->decimal('avances_deduites', 15, 2)->default(0);
                $table->decimal('retenues_sociales', 15, 2)->default(0);
                $table->decimal('charges_patronales', 15, 2)->default(0);
                $table->decimal('net_a_payer', 15, 2);
                $table->string('moyen_paiement', 40)->default('especes');
                $table->string('statut', 20)->default('paye'); // provisionne | paye
                $table->unsignedBigInteger('ecriture_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('note', 255)->nullable();
                $table->timestamps();
            });
        }

        // 6. Journal d'audit comptable (intangibilité OHADA)
        if (!Schema::hasTable('compta_audit_logs')) {
            Schema::create('compta_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('boutique_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('action', 80);
                $table->string('cible_type', 60)->nullable();
                $table->unsignedBigInteger('cible_id')->nullable();
                $table->json('details')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('compta_audit_logs');
        Schema::dropIfExists('salaires_comptables');
        Schema::dropIfExists('dotations_amortissements');
        Schema::dropIfExists('immobilisations');
        Schema::dropIfExists('exercices_comptables');

        if (Schema::hasTable('lignes_ecritures')) {
            Schema::table('lignes_ecritures', function (Blueprint $table) {
                foreach (['reference_releve', 'rapprochee_at', 'rapprochee', 'lettree_at', 'lettrage_code'] as $col) {
                    if (Schema::hasColumn('lignes_ecritures', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('ecritures_comptables')) {
            Schema::table('ecritures_comptables', function (Blueprint $table) {
                foreach (['extourne_de_id', 'est_extournee', 'piece_jointe_path', 'exercice_id'] as $col) {
                    if (Schema::hasColumn('ecritures_comptables', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('boutiques')) {
            Schema::table('boutiques', function (Blueprint $table) {
                foreach (['numero_nif', 'taux_tva', 'tva_active'] as $col) {
                    if (Schema::hasColumn('boutiques', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
