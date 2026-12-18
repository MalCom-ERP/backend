<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Categorie;
use App\Models\Client;
use App\Models\Licence;
use App\Models\Produit;
use App\Models\Stock;
use App\Models\User;
use Database\Seeders\SyscohadaPlanComptableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClientBoutiqueIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected Boutique $boutiqueA;
    protected Boutique $boutiqueB;
    protected User $adminA;
    protected User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SyscohadaPlanComptableSeeder::class);

        $this->boutiqueA = Boutique::create([
            'nom' => 'Boutique Alpha',
            'adresse' => 'Bamako',
            'telephone' => '70001001',
            'email' => 'alpha@malcom-lgc.com',
            'is_active' => true,
            'date_expiration_licence' => now()->addYear(),
        ]);

        $this->boutiqueB = Boutique::create([
            'nom' => 'Electronic Shop2',
            'adresse' => 'Bamako ACI',
            'telephone' => '70002002',
            'email' => 'shop2@malcom-lgc.com',
            'is_active' => true,
            'date_expiration_licence' => now()->addYear(),
        ]);

        foreach ([$this->boutiqueA, $this->boutiqueB] as $i => $b) {
            Licence::create([
                'boutique_id' => $b->id,
                'cle_licence' => 'MC-ISO-CLI-' . ($i + 1),
                'duree_jours' => 365,
                'statut' => 'active',
                'date_activation' => now(),
                'date_expiration' => now()->addYear(),
            ]);
        }

        $this->adminA = User::create([
            'name' => 'Admin Alpha',
            'email' => 'admin-alpha@malcom-lgc.com',
            'password' => 'password123',
            'role' => 'admin',
            'boutique_id' => $this->boutiqueA->id,
            'is_active' => true,
        ]);

        $this->adminB = User::create([
            'name' => 'Adama Traore',
            'email' => 'admin-shop2@malcom-lgc.com',
            'password' => 'password123',
            'role' => 'admin',
            'boutique_id' => $this->boutiqueB->id,
            'is_active' => true,
        ]);
    }

    public function test_new_boutique_never_sees_clients_from_other_boutiques(): void
    {
        Sanctum::actingAs($this->adminA);

        $createA = $this->postJson('/api/clients', [
            'nom' => 'OULAYE',
            'telephone' => '50127959',
        ], ['X-Boutique-Id' => $this->boutiqueA->id]);
        $createA->assertStatus(201);
        $clientAId = $createA->json('client.id');

        // Boutique Alpha voit son client
        $listA = $this->getJson('/api/clients', ['X-Boutique-Id' => $this->boutiqueA->id]);
        $listA->assertStatus(200);
        $this->assertCount(1, $listA->json());
        $this->assertSame('OULAYE', $listA->json('0.nom'));

        // Electronic Shop2 (aucun client) ne doit voir AUCUN client d'Alpha
        Sanctum::actingAs($this->adminB);
        $listB = $this->getJson('/api/clients', ['X-Boutique-Id' => $this->boutiqueB->id]);
        $listB->assertStatus(200);
        $this->assertCount(0, $listB->json());

        // Electronic Shop2 ne peut ni consulter, ni modifier, ni supprimer le client d'Alpha
        $this->getJson("/api/clients/{$clientAId}", ['X-Boutique-Id' => $this->boutiqueB->id])
            ->assertStatus(404);
        $this->putJson("/api/clients/{$clientAId}", ['nom' => 'PIRATE'], ['X-Boutique-Id' => $this->boutiqueB->id])
            ->assertStatus(404);
        $this->deleteJson("/api/clients/{$clientAId}", [], ['X-Boutique-Id' => $this->boutiqueB->id])
            ->assertStatus(404);

        // Electronic Shop2 peut créer un client avec le même téléphone / nom dans sa propre boutique
        $createB = $this->postJson('/api/clients', [
            'nom' => 'OULAYE',
            'telephone' => '50127959',
        ], ['X-Boutique-Id' => $this->boutiqueB->id]);
        $createB->assertStatus(201);
        $this->assertNotEquals($clientAId, $createB->json('client.id'));
        $this->assertSame($this->boutiqueB->id, (int) $createB->json('client.boutique_id'));
    }

    public function test_sale_creates_isolated_client_and_ignores_cross_boutique_client_id(): void
    {
        $clientA = Client::create([
            'boutique_id' => $this->boutiqueA->id,
            'nom' => 'ADAMA CLIENT A',
            'telephone' => '77112233',
        ]);

        $cat = Categorie::create([
            'nom' => 'Téléphones',
            'boutique_id' => $this->boutiqueB->id,
        ]);

        $produitB = Produit::create([
            'nom' => 'Chargeur USB-C',
            'reference' => 'CHG-01',
            'categorie_id' => $cat->id,
            'prix_detail' => 5000,
            'prix_master' => 3000,
        ]);

        Stock::create([
            'produit_id' => $produitB->id,
            'boutique_id' => $this->boutiqueB->id,
            'quantite' => 10,
            'prix_vente' => 5000,
            'prix_achat' => 3000,
            'date_reapprovisionnement' => now()->format('Y-m-d'),
        ]);

        Sanctum::actingAs($this->adminB);

        // Même si un payload tente d'injecter le client_id de Boutique A ou utilise le même numéro,
        // VenteController crée/résout uniquement un client dans le périmètre de Boutique B.
        $res = $this->postJson('/api/ventes', [
            'produits' => [[
                'produits' => ['id' => $produitB->id, 'nom' => $produitB->nom, 'reference' => $produitB->reference],
                'quantite' => 1,
                'prix' => 5000,
                'prix_vendu' => 5000,
            ]],
            'montant_total' => 5000,
            'client_id' => $clientA->id,
            'client_nom' => 'ADAMA CLIENT A',
            'client_numero' => '77112233',
            'type_paiement' => 'especes',
            'moyen_paiement' => 'especes',
        ], ['X-Boutique-Id' => $this->boutiqueB->id]);

        $res->assertStatus(201);

        $clientsB = $this->getJson('/api/clients', ['X-Boutique-Id' => $this->boutiqueB->id])
            ->assertStatus(200)
            ->json();

        $this->assertCount(1, $clientsB);
        $this->assertNotEquals($clientA->id, $clientsB[0]['id']);
        $this->assertSame($this->boutiqueB->id, (int) $clientsB[0]['boutique_id']);
    }
}
