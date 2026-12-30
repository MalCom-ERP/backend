<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('personnels')) {
            Schema::create('personnels', function (Blueprint $table) {
                $table->id();
                $table->foreignId('boutique_id')->constrained('boutiques')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('nom', 160);
                $table->string('telephone', 40)->nullable();
                $table->string('fonction', 40)->default('vendeur');
                $table->string('poste_libelle', 100)->nullable();
                $table->decimal('taux_commission', 6, 2)->default(0);
                $table->decimal('salaire_base', 14, 2)->default(0);
                $table->boolean('actif')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['boutique_id', 'actif']);
                $table->index(['boutique_id', 'fonction']);
            });
        }

        if (!Schema::hasTable('suivi_livraisons')) {
            Schema::create('suivi_livraisons', function (Blueprint $table) {
                $table->id();
                $table->foreignId('boutique_id')->constrained('boutiques')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reference', 40);
                $table->date('date_suivi');
                $table->text('observations')->nullable();
                $table->decimal('total_montant', 14, 2)->default(0);
                $table->decimal('total_quantite_nette', 12, 3)->default(0);
                $table->decimal('total_annulations', 12, 3)->default(0);
                $table->string('statut', 20)->default('valide');
                $table->timestamps();

                $table->index(['boutique_id', 'date_suivi']);
                $table->index(['boutique_id', 'reference']);
            });
        }

        if (!Schema::hasTable('suivi_livraison_lignes')) {
            Schema::create('suivi_livraison_lignes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('suivi_livraison_id')->constrained('suivi_livraisons')->cascadeOnDelete();
                $table->unsignedBigInteger('boutique_id')->index();
                $table->unsignedSmallInteger('ordre')->default(1);
                // Référence produit informative uniquement : aucun impact sur le stock
                $table->unsignedBigInteger('produit_id')->nullable();
                $table->string('libelle', 255);
                $table->decimal('quantite', 12, 3)->default(1);
                $table->decimal('annulation', 12, 3)->default(0);
                $table->decimal('quantite_nette', 12, 3)->default(1);
                $table->decimal('prix_unitaire', 14, 2)->default(0);
                $table->decimal('montant', 14, 2)->default(0);
                $table->foreignId('vendeur_id')->nullable()->constrained('personnels')->nullOnDelete();
                $table->string('vendeur_nom', 160)->nullable();
                $table->foreignId('livreur_id')->nullable()->constrained('personnels')->nullOnDelete();
                $table->string('livreur_nom', 160)->nullable();
                $table->timestamps();

                $table->index(['boutique_id', 'vendeur_id']);
                $table->index(['boutique_id', 'livreur_id']);
            });
        }

        if (Schema::hasTable('ventes') && !Schema::hasColumn('ventes', 'personnel_id')) {
            Schema::table('ventes', function (Blueprint $table) {
                $table->foreignId('personnel_id')->nullable()->after('user_id')->constrained('personnels')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ventes') && Schema::hasColumn('ventes', 'personnel_id')) {
            Schema::table('ventes', function (Blueprint $table) {
                $table->dropConstrainedForeignId('personnel_id');
            });
        }
        Schema::dropIfExists('suivi_livraison_lignes');
        Schema::dropIfExists('suivi_livraisons');
        Schema::dropIfExists('personnels');
    }
};
