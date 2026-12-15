<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('boutiques')) {
            Schema::table('boutiques', function (Blueprint $table) {
                if (!Schema::hasColumn('boutiques', 'inventaire_permanent')) {
                    $table->boolean('inventaire_permanent')->default(false)->after('taux_tva');
                }
            });
        }

        if (!Schema::hasTable('stock_lots')) {
            Schema::create('stock_lots', function (Blueprint $table) {
                $table->id();
                $table->foreignId('boutique_id')->constrained('boutiques')->cascadeOnDelete();
                $table->foreignId('produit_id')->constrained('produits')->cascadeOnDelete();
                $table->string('numero_lot', 80);
                $table->date('date_expiration')->nullable()->index();
                $table->decimal('quantite_initiale', 15, 3)->default(0);
                $table->decimal('quantite_restante', 15, 3)->default(0);
                $table->decimal('prix_achat_unitaire', 15, 2)->default(0);
                $table->string('emplacement', 100)->nullable();
                $table->unsignedBigInteger('fournisseur_id')->nullable();
                $table->string('statut', 20)->default('actif')->index(); // actif | epuise | expire
                $table->timestamps();

                $table->index(['boutique_id', 'produit_id', 'statut']);
            });
        }

        if (!Schema::hasTable('inventaires_physiques')) {
            Schema::create('inventaires_physiques', function (Blueprint $table) {
                $table->id();
                $table->foreignId('boutique_id')->constrained('boutiques')->cascadeOnDelete();
                $table->string('reference', 60)->unique();
                $table->string('zone', 100)->nullable();
                $table->string('statut', 20)->default('en_cours')->index(); // en_cours | soumis | valide | annule
                $table->unsignedBigInteger('cree_par_user_id')->nullable();
                $table->unsignedBigInteger('valide_par_user_id')->nullable();
                $table->timestamp('valide_at')->nullable();
                $table->decimal('valeur_ecart_total', 15, 2)->default(0);
                $table->text('note')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('inventaire_physique_lignes')) {
            Schema::create('inventaire_physique_lignes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('inventaire_physique_id')->constrained('inventaires_physiques')->cascadeOnDelete();
                $table->foreignId('produit_id')->constrained('produits')->cascadeOnDelete();
                $table->string('emplacement', 100)->nullable();
                $table->decimal('quantite_theorique', 15, 3)->default(0);
                $table->decimal('quantite_comptee', 15, 3)->nullable();
                $table->decimal('ecart', 15, 3)->default(0);
                $table->decimal('cout_unitaire', 15, 2)->default(0);
                $table->decimal('valeur_ecart', 15, 2)->default(0);
                $table->string('motif', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventaire_physique_lignes');
        Schema::dropIfExists('inventaires_physiques');
        Schema::dropIfExists('stock_lots');

        if (Schema::hasTable('boutiques') && Schema::hasColumn('boutiques', 'inventaire_permanent')) {
            Schema::table('boutiques', function (Blueprint $table) {
                $table->dropColumn('inventaire_permanent');
            });
        }
    }
};
