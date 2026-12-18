<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Isole les clients par boutique (ajout de boutique_id, suppression des index
     * uniques globaux sur email/telephone et rattachement rétroactif des données).
     */
    public function up(): void
    {
        if (!Schema::hasTable('clients')) {
            return;
        }

        // 1. Supprimer les contraintes uniques globales sur email / telephone
        //    pour permettre à chaque boutique d'avoir son propre portefeuille client.
        if (DB::getDriverName() === 'mysql') {
            $indexes = DB::select(
                "SHOW INDEX FROM clients WHERE Non_unique = 0 AND Column_name IN ('email', 'telephone') AND Key_name != 'PRIMARY'"
            );
            $dropped = [];
            foreach ($indexes as $idx) {
                $keyName = $idx->Key_name ?? '';
                if ($keyName !== '' && !in_array($keyName, $dropped, true)) {
                    DB::statement("ALTER TABLE clients DROP INDEX `{$keyName}`");
                    $dropped[] = $keyName;
                }
            }

            if (Schema::hasColumn('clients', 'email')) {
                DB::statement('ALTER TABLE clients MODIFY COLUMN email VARCHAR(255) NULL');
            }
            if (Schema::hasColumn('clients', 'telephone')) {
                DB::statement('ALTER TABLE clients MODIFY COLUMN telephone VARCHAR(255) NULL');
            }
            if (Schema::hasColumn('clients', 'adresse')) {
                DB::statement('ALTER TABLE clients MODIFY COLUMN adresse VARCHAR(255) NULL');
            }
        } else {
            foreach (['clients_email_unique', 'clients_telephone_unique'] as $idxName) {
                try {
                    DB::statement("DROP INDEX IF EXISTS {$idxName}");
                } catch (\Throwable $e) {
                    // Ignorer si absent selon le moteur SQL
                }
            }
        }

        // 2. Ajouter boutique_id sur clients + index de filtrage
        if (!Schema::hasColumn('clients', 'boutique_id')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->unsignedBigInteger('boutique_id')->nullable()->after('id');
            });
        }

        try {
            Schema::table('clients', function (Blueprint $table) {
                $table->index(['boutique_id', 'nom'], 'idx_clients_boutique_nom');
            });
        } catch (\Throwable $e) {
            // Index déjà existant
        }

        try {
            Schema::table('clients', function (Blueprint $table) {
                $table->index(['boutique_id', 'telephone'], 'idx_clients_boutique_tel');
            });
        } catch (\Throwable $e) {
            // Index déjà existant
        }

        // 3. Rattacher les clients existants (hors client générique ANONYME) à leur(s) boutique(s)
        $hasVentes = Schema::hasTable('ventes') && Schema::hasColumn('ventes', 'boutique_id');
        $hasFactures = Schema::hasTable('factures') && Schema::hasColumn('factures', 'boutique_id');
        $hasBons = Schema::hasTable('bons_enlevement') && Schema::hasColumn('bons_enlevement', 'boutique_emettrice_id');
        $firstBoutiqueId = Schema::hasTable('boutiques')
            ? DB::table('boutiques')->orderBy('id')->value('id')
            : null;

        DB::table('clients')
            ->whereNull('boutique_id')
            ->whereRaw("UPPER(TRIM(COALESCE(nom, ''))) <> 'ANONYME'")
            ->orderBy('id')
            ->chunkById(100, function ($clients) use ($hasVentes, $hasFactures, $hasBons, $firstBoutiqueId) {
                foreach ($clients as $client) {
                    $boutiqueIds = [];

                    if ($hasVentes) {
                        $vBoutiques = DB::table('ventes')
                            ->where('client_id', $client->id)
                            ->whereNotNull('boutique_id')
                            ->distinct()
                            ->pluck('boutique_id')
                            ->all();
                        $boutiqueIds = array_merge($boutiqueIds, $vBoutiques);
                    }

                    if ($hasFactures) {
                        $fBoutiques = DB::table('factures')
                            ->where('client_id', $client->id)
                            ->whereNotNull('boutique_id')
                            ->distinct()
                            ->pluck('boutique_id')
                            ->all();
                        $boutiqueIds = array_merge($boutiqueIds, $fBoutiques);
                    }

                    if ($hasBons) {
                        $bBoutiques = DB::table('bons_enlevement')
                            ->where('client_id', $client->id)
                            ->whereNotNull('boutique_emettrice_id')
                            ->distinct()
                            ->pluck('boutique_emettrice_id')
                            ->all();
                        $boutiqueIds = array_merge($boutiqueIds, $bBoutiques);
                    }

                    $boutiqueIds = array_values(array_unique(array_filter(array_map('intval', $boutiqueIds))));

                    if (empty($boutiqueIds)) {
                        // Client hérité créé manuellement sans vente : rattacher à la boutique historique racine
                        if ($firstBoutiqueId) {
                            DB::table('clients')
                                ->where('id', $client->id)
                                ->update(['boutique_id' => (int) $firstBoutiqueId]);
                        }
                        continue;
                    }

                    $primaryBoutiqueId = $boutiqueIds[0];
                    DB::table('clients')
                        ->where('id', $client->id)
                        ->update(['boutique_id' => $primaryBoutiqueId]);

                    // Si plusieurs boutiques partageaient autrefois la même fiche client globale,
                    // cloner la fiche par boutique supplémentaire et réassocier ses historiques.
                    foreach (array_slice($boutiqueIds, 1) as $otherBoutiqueId) {
                        $clonePayload = [
                            'boutique_id' => $otherBoutiqueId,
                            'nom' => $client->nom,
                            'email' => $client->email,
                            'telephone' => $client->telephone,
                            'adresse' => $client->adresse,
                            'created_at' => $client->created_at ?? now(),
                            'updated_at' => now(),
                        ];

                        foreach (['points_fidelite', 'plafond_credit', 'nif', 'rccm', 'notes'] as $optionalCol) {
                            if (property_exists($client, $optionalCol)) {
                                $clonePayload[$optionalCol] = $client->{$optionalCol};
                            }
                        }

                        $clonedClientId = DB::table('clients')->insertGetId($clonePayload);

                        if ($hasVentes) {
                            DB::table('ventes')
                                ->where('client_id', $client->id)
                                ->where('boutique_id', $otherBoutiqueId)
                                ->update(['client_id' => $clonedClientId]);
                        }

                        if ($hasFactures) {
                            DB::table('factures')
                                ->where('client_id', $client->id)
                                ->where('boutique_id', $otherBoutiqueId)
                                ->update(['client_id' => $clonedClientId]);
                        }

                        if ($hasBons) {
                            DB::table('bons_enlevement')
                                ->where('client_id', $client->id)
                                ->where('boutique_emettrice_id', $otherBoutiqueId)
                                ->update(['client_id' => $clonedClientId]);
                        }
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('clients')) {
            return;
        }

        foreach (['idx_clients_boutique_nom', 'idx_clients_boutique_tel'] as $idxName) {
            try {
                Schema::table('clients', function (Blueprint $table) use ($idxName) {
                    $table->dropIndex($idxName);
                });
            } catch (\Throwable $e) {
                // Ignorer si absent
            }
        }

        if (Schema::hasColumn('clients', 'boutique_id')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->dropColumn('boutique_id');
            });
        }
    }
};
