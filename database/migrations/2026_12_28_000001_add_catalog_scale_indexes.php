<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    private function addIndexSafely(string $table, array $columns, string $indexName): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        foreach ($columns as $col) {
            if (!Schema::hasColumn($table, $col)) {
                return;
            }
        }
        try {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName) {
                $blueprint->index($columns, $indexName);
            });
        } catch (\Throwable $e) {
            // Index déjà existant : ignorer silencieusement pour rester idempotent
        }
    }

    private function dropIndexSafely(string $table, string $indexName): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        try {
            Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                $blueprint->dropIndex($indexName);
            });
        } catch (\Throwable $e) {
            // Ignorer si absent
        }
    }

    public function up(): void
    {
        // Optimisations catalogue 10 000+ produits
        $this->addIndexSafely('produits', ['nom'], 'idx_produits_nom');
        $this->addIndexSafely('produits', ['deleted_at', 'nom'], 'idx_produits_deleted_nom');
        $this->addIndexSafely('produits', ['code_barre'], 'idx_produits_code_barre');
        $this->addIndexSafely('produits', ['updated_at'], 'idx_produits_updated_at');

        $this->addIndexSafely('stocks', ['boutique_id', 'quantite', 'produit_id'], 'idx_stocks_boutique_qte_prod');
        $this->addIndexSafely('stocks', ['boutique_id', 'date_peremption'], 'idx_stocks_boutique_peremption');
    }

    public function down(): void
    {
        $this->dropIndexSafely('produits', 'idx_produits_nom');
        $this->dropIndexSafely('produits', 'idx_produits_deleted_nom');
        $this->dropIndexSafely('produits', 'idx_produits_code_barre');
        $this->dropIndexSafely('produits', 'idx_produits_updated_at');

        $this->dropIndexSafely('stocks', 'idx_stocks_boutique_qte_prod');
        $this->dropIndexSafely('stocks', 'idx_stocks_boutique_peremption');
    }
};
