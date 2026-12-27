<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('rayons')) {
            Schema::create('rayons', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('boutique_id')->index();
                $table->string('code', 30)->nullable();
                $table->string('nom', 120);
                $table->string('description', 255)->nullable();
                $table->string('icone', 60)->default('bi-grid-3x3-gap');
                $table->string('couleur', 20)->default('#16A36A');
                $table->integer('ordre')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['boutique_id', 'nom']);
            });
        }

        if (!Schema::hasTable('marques')) {
            Schema::create('marques', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('boutique_id')->index();
                $table->string('nom', 120);
                $table->string('logo', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['boutique_id', 'nom']);
            });
        }

        if (!Schema::hasTable('produit_barcodes')) {
            Schema::create('produit_barcodes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('boutique_id')->index();
                $table->unsignedBigInteger('produit_id')->index();
                $table->string('code', 64);
                $table->string('format', 20)->default('EAN13');
                $table->boolean('is_internal')->default(false);
                $table->boolean('is_primary')->default(false);
                $table->string('libelle_conditionnement', 60)->default('Unité');
                $table->decimal('facteur_conversion', 10, 3)->default(1);
                $table->decimal('prix_vente_override', 12, 2)->nullable();
                $table->decimal('prix_achat_override', 12, 2)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['boutique_id', 'code']);
                $table->index(['boutique_id', 'produit_id']);
            });
        }

        if (!Schema::hasTable('promotions')) {
            Schema::create('promotions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('boutique_id')->index();
                $table->string('nom', 160);
                $table->string('code', 50)->nullable();
                $table->string('type', 40);
                $table->decimal('valeur', 12, 2)->default(0);
                $table->decimal('quantite_min', 10, 3)->default(1);
                $table->decimal('quantite_offerte', 10, 3)->nullable();
                $table->dateTime('date_debut')->nullable();
                $table->dateTime('date_fin')->nullable();
                $table->integer('priorite')->default(10);
                $table->boolean('cumulable')->default(false);
                $table->boolean('vip_uniquement')->default(false);
                $table->integer('limite_utilisations')->nullable();
                $table->integer('utilisations_actuelles')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['boutique_id', 'is_active']);
            });
        }

        if (!Schema::hasTable('promotion_produits')) {
            Schema::create('promotion_produits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('promotion_id')->index();
                $table->unsignedBigInteger('produit_id')->index();
                $table->decimal('quantite_requise', 10, 3)->default(1);
                $table->timestamps();
                $table->unique(['promotion_id', 'produit_id']);
            });
        }

        if (!Schema::hasTable('promotion_categories')) {
            Schema::create('promotion_categories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('promotion_id')->index();
                $table->unsignedBigInteger('categorie_id')->index();
                $table->timestamps();
                $table->unique(['promotion_id', 'categorie_id']);
            });
        }

        if (!Schema::hasTable('promotion_usages')) {
            Schema::create('promotion_usages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('promotion_id')->index();
                $table->unsignedBigInteger('boutique_id')->index();
                $table->unsignedBigInteger('vente_id')->nullable()->index();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->decimal('montant_remise', 12, 2)->default(0);
                $table->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::hasTable('stock_pertes')) {
            Schema::create('stock_pertes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('boutique_id')->index();
                $table->unsignedBigInteger('produit_id')->index();
                $table->unsignedBigInteger('stock_lot_id')->nullable();
                $table->unsignedBigInteger('rayon_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->decimal('quantite', 12, 3);
                $table->decimal('cout_unitaire', 12, 2)->default(0);
                $table->decimal('cout_total', 12, 2)->default(0);
                $table->string('motif', 40);
                $table->text('note')->nullable();
                $table->string('justificatif_path', 255)->nullable();
                $table->date('date_perte');
                $table->unsignedBigInteger('ecriture_comptable_id')->nullable();
                $table->timestamps();
                $table->index(['boutique_id', 'date_perte']);
            });
        }

        if (!Schema::hasTable('produit_audit_logs')) {
            Schema::create('produit_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('boutique_id')->index();
                $table->unsignedBigInteger('produit_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('action', 40);
                $table->json('changements_json')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        // Colonnes additives sur produits
        if (Schema::hasTable('produits')) {
            Schema::table('produits', function (Blueprint $table) {
                if (!Schema::hasColumn('produits', 'code_barre')) {
                    $table->string('code_barre', 64)->nullable()->index()->after('reference');
                }
                if (!Schema::hasColumn('produits', 'marque_id')) {
                    $table->unsignedBigInteger('marque_id')->nullable()->index()->after('categorie_id');
                }
                if (!Schema::hasColumn('produits', 'tva_taux')) {
                    $table->decimal('tva_taux', 5, 2)->nullable()->after('prix_conditionnement');
                }
            });
        }

        // Colonnes additives sur stocks
        if (Schema::hasTable('stocks')) {
            Schema::table('stocks', function (Blueprint $table) {
                if (!Schema::hasColumn('stocks', 'rayon_id')) {
                    $table->unsignedBigInteger('rayon_id')->nullable()->index()->after('boutique_id');
                }
                if (!Schema::hasColumn('stocks', 'stock_min')) {
                    $table->decimal('stock_min', 12, 3)->nullable()->after('seuil_rayon');
                }
                if (!Schema::hasColumn('stocks', 'stock_max')) {
                    $table->decimal('stock_max', 12, 3)->nullable()->after('stock_min');
                }
                if (!Schema::hasColumn('stocks', 'emplacement_secondaire')) {
                    $table->string('emplacement_secondaire', 120)->nullable()->after('emplacement');
                }
            });
        }

        // Colonnes additives sur stock_lots
        if (Schema::hasTable('stock_lots')) {
            Schema::table('stock_lots', function (Blueprint $table) {
                if (!Schema::hasColumn('stock_lots', 'date_fabrication')) {
                    $table->date('date_fabrication')->nullable()->after('numero_lot');
                }
                if (!Schema::hasColumn('stock_lots', 'type_date')) {
                    $table->string('type_date', 10)->default('DLC')->after('date_expiration');
                }
                if (!Schema::hasColumn('stock_lots', 'rayon_id')) {
                    $table->unsignedBigInteger('rayon_id')->nullable()->index()->after('emplacement');
                }
            });
        }

        // Colonnes additives sur inventaires_physiques
        if (Schema::hasTable('inventaires_physiques')) {
            Schema::table('inventaires_physiques', function (Blueprint $table) {
                if (!Schema::hasColumn('inventaires_physiques', 'rayon_id')) {
                    $table->unsignedBigInteger('rayon_id')->nullable()->index()->after('zone');
                }
                if (!Schema::hasColumn('inventaires_physiques', 'codes_inconnus_json')) {
                    $table->json('codes_inconnus_json')->nullable()->after('note');
                }
            });
        }

        // Colonne additive sur boutiques
        if (Schema::hasTable('boutiques') && !Schema::hasColumn('boutiques', 'superette_config')) {
            Schema::table('boutiques', function (Blueprint $table) {
                $table->json('superette_config')->nullable()->after('facture_config');
            });
        }

        // Seed additif de la nature "superette"
        if (Schema::hasTable('natures')) {
            $exists = DB::table('natures')->where('slug', 'superette')->exists();
            $payload = [
                'name' => 'Superette & Supermarché',
                'slug' => 'superette',
                'description' => 'Superettes, libre-services et supermarchés avec gestion douchette code-barres, rayons, lots FEFO, promotions et encaissement rapide',
                'is_active' => true,
                'config' => json_encode([
                    'units' => ['unité', 'paquet', 'pack', 'carton', 'sac', 'bouteille', 'lot', 'kg', 'litre'],
                    'unit_label' => 'Unités / Colis',
                    'barcode_first' => true,
                    'enable_rayons' => true,
                    'enable_fefo' => true,
                    'enable_promotions' => true,
                ], JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ];
            if ($exists) {
                DB::table('natures')->where('slug', 'superette')->update($payload);
            } else {
                $payload['created_at'] = now();
                DB::table('natures')->insert($payload);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('boutiques') && Schema::hasColumn('boutiques', 'superette_config')) {
            Schema::table('boutiques', function (Blueprint $table) {
                $table->dropColumn('superette_config');
            });
        }

        if (Schema::hasTable('inventaires_physiques')) {
            Schema::table('inventaires_physiques', function (Blueprint $table) {
                if (Schema::hasColumn('inventaires_physiques', 'rayon_id')) {
                    try {
                        $table->dropIndex(['rayon_id']);
                    } catch (\Throwable $e) {
                        // Index déjà absent
                    }
                    $table->dropColumn('rayon_id');
                }
                if (Schema::hasColumn('inventaires_physiques', 'codes_inconnus_json')) {
                    $table->dropColumn('codes_inconnus_json');
                }
            });
        }

        if (Schema::hasTable('stock_lots')) {
            Schema::table('stock_lots', function (Blueprint $table) {
                if (Schema::hasColumn('stock_lots', 'rayon_id')) {
                    try {
                        $table->dropIndex(['rayon_id']);
                    } catch (\Throwable $e) {
                        // Index déjà absent
                    }
                    $table->dropColumn('rayon_id');
                }
                foreach (['date_fabrication', 'type_date'] as $col) {
                    if (Schema::hasColumn('stock_lots', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('stocks')) {
            Schema::table('stocks', function (Blueprint $table) {
                if (Schema::hasColumn('stocks', 'rayon_id')) {
                    try {
                        $table->dropIndex(['rayon_id']);
                    } catch (\Throwable $e) {
                        // Index déjà absent
                    }
                    $table->dropColumn('rayon_id');
                }
                foreach (['stock_min', 'stock_max', 'emplacement_secondaire'] as $col) {
                    if (Schema::hasColumn('stocks', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('produits')) {
            Schema::table('produits', function (Blueprint $table) {
                foreach (['code_barre', 'marque_id'] as $indexedCol) {
                    if (Schema::hasColumn('produits', $indexedCol)) {
                        try {
                            $table->dropIndex([$indexedCol]);
                        } catch (\Throwable $e) {
                            // Index déjà absent
                        }
                        $table->dropColumn($indexedCol);
                    }
                }
                if (Schema::hasColumn('produits', 'tva_taux')) {
                    $table->dropColumn('tva_taux');
                }
            });
        }

        foreach ([
            'produit_audit_logs',
            'stock_pertes',
            'promotion_usages',
            'promotion_categories',
            'promotion_produits',
            'promotions',
            'produit_barcodes',
            'marques',
            'rayons',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        if (Schema::hasTable('natures')) {
            DB::table('natures')->where('slug', 'superette')->delete();
        }
    }
};
