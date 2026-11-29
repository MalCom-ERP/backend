<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Categorie;
use App\Models\Fournee;
use App\Models\Inventaire;
use App\Models\Licence;
use App\Models\Produit;
use App\Models\Stock;
use App\Models\User;
use Database\Seeders\SyscohadaPlanComptableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FourneeControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Boutique $boutiqueA;
    protected Boutique $boutiqueB;
    protected User $admin;
    protected User $gestionnaire;
    protected Produit $baguette;
    protected Produit $croissant;
    protected Produit $produitB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SyscohadaPlanComptableSeeder::class);

        $this->boutiqueA = Boutique::create([
            'nom' => 'Boulangerie Test A',
            'adresse' => 'Bamako',
            'telephone' => '70000101',
            'email' => 'boul-a@malcom-lgc.com',
            'is_active' => true,
            'date_expiration_licence' => now()->addYear(),
        ]);

        $this->boutiqueB = Boutique::create([
            'nom' => 'Boulangerie Test B',
            'adresse' => 'Sikasso',
            'telephone' => '70000102',
            'email' => 'boul-b@malcom-lgc.com',
            'is_active' => true,
            'date_expiration_licence' => now()->addYear(),
        ]);

        foreach ([$this->boutiqueA, $this->boutiqueB] as $i => $b) {
            Licence::create([
                'boutique_id' => $b->id,
                'cle_licence' => 'MC-BOUL-TEST-' . ($i + 1),
                'duree_jours' => 365,
                'statut' => 'active',
                'date_activation' => now(),
                'date_expiration' => now()->addYear(),
            ]);
        }

        $this->admin = User::create([
            'name' => 'Chef Fournil Admin',
            'email' => 'admin-boul@malcom-lgc.com',
            'password' => 'password123',
            'role' => 'admin',
            'boutique_id' => $this->boutiqueA->id,
            'is_active' => true,
        ]);

        $this->gestionnaire = User::create([
            'name' => 'Gérant Fournil',
            'email' => 'gest-boul@malcom-lgc.com',
            'password' => 'password123',
            'role' => 'gestionnaire',
            'boutique_id' => $this->boutiqueA->id,
            'is_active' => true,
        ]);

        $cat = Categorie::create(['nom' => 'Pains & Viennoiseries', 'description' => 'Fournil']);

        $this->baguette = Produit::create([
            'nom' => 'Baguette Tradition',
            'reference' => 'BAG-TRD',
            'categorie_id' => $cat->id,
            'prix_detail' => 250,
            'prix_master' => 200,
            'unite_base' => 'baguette',
        ]);

        Stock::create([
            'produit_id' => $this->baguette->id,
            'boutique_id' => $this->boutiqueA->id,
            'quantite' => 20,
            'prix_achat' => 100,
            'prix_vente' => 250,
            'seuil_alerte' => 10,
            'date_reapprovisionnement' => now(),
        ]);

        $this->croissant = Produit::create([
            'nom' => 'Croissant Beurre',
            'reference' => 'CRO-BR',
            'categorie_id' => $cat->id,
            'prix_detail' => 400,
            'prix_master' => 325,
            'unite_base' => 'pièce',
        ]);

        Stock::create([
            'produit_id' => $this->croissant->id,
            'boutique_id' => $this->boutiqueA->id,
            'quantite' => 10,
            'prix_achat' => 180,
            'prix_vente' => 400,
            'seuil_alerte' => 5,
            'date_reapprovisionnement' => now(),
        ]);

        $this->produitB = Produit::create([
            'nom' => 'Pain Spécial B',
            'reference' => 'PAIN-B',
            'categorie_id' => $cat->id,
            'prix_detail' => 300,
            'unite_base' => 'pièce',
        ]);

        Stock::create([
            'produit_id' => $this->produitB->id,
            'boutique_id' => $this->boutiqueB->id,
            'quantite' => 40,
            'prix_achat' => 120,
            'prix_vente' => 300,
            'seuil_alerte' => 10,
            'date_reapprovisionnement' => now(),
        ]);
    }

    public function test_production_and_rassis_workflow_and_permissions(): void
    {
        Sanctum::actingAs($this->gestionnaire);

        // 1. Gestionnaire can record a multi-product batch fournee
        $res = $this->postJson('/api/fournees', [
            'type_operation' => 'production',
            'creneau' => 'matin',
            'boulanger_nom' => 'Moussa',
            'sacs_farine' => 2.5,
            'lignes' => [
                ['produit_id' => $this->baguette->id, 'quantite' => 80],
                ['produit_id' => $this->croissant->id, 'quantite' => 30],
            ],
        ]);
        $res->assertStatus(201);
        $fourneeId = $res->json('fournee.id');

        $this->assertEquals(100, Stock::where('produit_id', $this->baguette->id)->where('boutique_id', $this->boutiqueA->id)->value('quantite'));
        $this->assertEquals(40, Stock::where('produit_id', $this->croissant->id)->where('boutique_id', $this->boutiqueA->id)->value('quantite'));
        $this->assertEquals(2, Inventaire::where('boutique_id', $this->boutiqueA->id)->where('type', 'ajout')->count());

        // 2. Rassis > available stock rejected (422), valid rassis accepted
        $this->postJson('/api/fournees', [
            'type_operation' => 'invendu_rassis',
            'creneau' => 'soir',
            'lignes' => [['produit_id' => $this->baguette->id, 'quantite' => 500]],
        ])->assertStatus(422);

        $this->postJson('/api/fournees', [
            'type_operation' => 'invendu_rassis',
            'creneau' => 'soir',
            'lignes' => [['produit_id' => $this->baguette->id, 'quantite' => 10]],
        ])->assertStatus(201);

        $this->assertEquals(90, Stock::where('produit_id', $this->baguette->id)->where('boutique_id', $this->boutiqueA->id)->value('quantite'));

        // 3. Summary & index isolation
        $index = $this->getJson('/api/fournees?period=today')->assertStatus(200);
        $this->assertEquals(110, $index->json('summary.total_produit_jour'));
        $this->assertEquals(10, $index->json('summary.total_rassis_jour'));

        // 4. Gestionnaire cannot cancel a fournee (403) nor access generic reappro
        $this->postJson("/api/fournees/{$fourneeId}/annuler")->assertStatus(403);
        $this->postJson('/api/reappro', ['produits' => [['produit_id' => $this->baguette->id, 'quantite' => 10]]])->assertStatus(403);

        // 5. Admin can cancel fournee and roll back stock atomically
        Sanctum::actingAs($this->admin);
        $this->withHeaders(['X-Boutique-Id' => (string) $this->boutiqueA->id])
            ->postJson("/api/fournees/{$fourneeId}/annuler")
            ->assertStatus(200);

        $this->assertEquals(10, Stock::where('produit_id', $this->baguette->id)->where('boutique_id', $this->boutiqueA->id)->value('quantite'));
        $this->assertEquals(10, Stock::where('produit_id', $this->croissant->id)->where('boutique_id', $this->boutiqueA->id)->value('quantite'));
        $this->assertEquals('annulee', Fournee::find($fourneeId)->statut);

        // 6. Boutique B cannot see Boutique A fournees
        $bIndex = $this->withHeaders(['X-Boutique-Id' => (string) $this->boutiqueB->id])
            ->getJson('/api/fournees?period=all')
            ->assertStatus(200);
        $this->assertCount(0, $bIndex->json('fournees'));
    }
}
