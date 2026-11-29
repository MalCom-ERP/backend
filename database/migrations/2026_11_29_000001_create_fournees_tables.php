<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crée les tables dédiées aux fournées de boulangerie et à leurs lignes de production / rassis.
     */
    public function up(): void
    {
        if (!Schema::hasTable('fournees')) {
            Schema::create('fournees', function (Blueprint $table) {
                $table->id();
                $table->foreignId('boutique_id')->constrained('boutiques')->onDelete('cascade');
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reference', 64)->index();
                $table->date('date_fournee')->index();
                $table->string('heure_fournee', 10)->nullable();
                $table->string('creneau', 40)->default('matin'); // matin | midi | soir | special
                $table->string('type_operation', 30)->default('production'); // production | invendu_rassis
                $table->string('boulanger_nom', 120)->nullable();
                $table->decimal('sacs_farine', 10, 2)->default(0);
                $table->decimal('cout_matieres', 14, 2)->default(0);
                $table->decimal('total_pieces', 12, 2)->default(0);
                $table->decimal('valeur_estimee', 14, 2)->default(0);
                $table->string('statut', 20)->default('validee'); // validee | annulee
                $table->text('note')->nullable();
                $table->unsignedBigInteger('annulee_par')->nullable();
                $table->timestamp('annulee_at')->nullable();
                $table->timestamps();

                $table->index(['boutique_id', 'date_fournee', 'statut'], 'idx_fournees_boutique_date_statut');
            });
        }

        if (!Schema::hasTable('fournee_lignes')) {
            Schema::create('fournee_lignes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('fournee_id')->constrained('fournees')->onDelete('cascade');
                $table->foreignId('produit_id')->constrained('produits')->onDelete('cascade');
                $table->decimal('quantite', 12, 2);
                $table->decimal('stock_avant', 12, 2)->default(0);
                $table->decimal('stock_apres', 12, 2)->default(0);
                $table->decimal('cout_unitaire', 14, 2)->default(0);
                $table->decimal('prix_vente_unitaire', 14, 2)->default(0);
                $table->string('note', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fournee_lignes');
        Schema::dropIfExists('fournees');
    }
};
