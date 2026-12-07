<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\Livraison;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LivraisonTest extends TestCase
{
    use RefreshDatabase;

    private int $compteur = 0;

    private function utilisateur(): User
    {
        return User::factory()->create();
    }

    private function creerFacture(array $attributes = []): Facture
    {
        $this->compteur++;

        $donnees = array_merge([
            'numero_facture' => '2026-'.str_pad((string) $this->compteur, 4, '0', STR_PAD_LEFT),
            'date_facture' => '2026-03-15',
            'total_ht' => 100,
            'montant_ttc' => 120,
        ], $attributes);

        $donnees['fournisseur_id'] ??= Fournisseur::factory()->create()->id;
        $donnees['client_id'] ??= Client::factory()->create()->id;

        return Facture::create($donnees);
    }

    public function test_index_affiche_les_bons_de_livraison(): void
    {
        $facture = $this->creerFacture();
        $livraison = Livraison::create([
            'facture_id' => $facture->id,
            'numero_bl' => 'BL-2026-0001',
            'date_bl' => '2026-03-20',
        ]);

        $this->actingAs($this->utilisateur())
            ->get(route('livraisons.index'))
            ->assertOk()
            ->assertSee($livraison->numero_bl)
            ->assertSee($facture->numero_facture);
    }

    public function test_index_recherche_par_plusieurs_numeros_facture(): void
    {
        $factureA = $this->creerFacture();
        $factureB = $this->creerFacture();
        $factureC = $this->creerFacture();

        $livraisonA = Livraison::create([
            'facture_id' => $factureA->id,
            'numero_bl' => 'BL-2026-A001',
            'date_bl' => '2026-03-20',
        ]);
        $livraisonB = Livraison::create([
            'facture_id' => $factureB->id,
            'numero_bl' => 'BL-2026-B001',
            'date_bl' => '2026-03-21',
        ]);
        $livraisonC = Livraison::create([
            'facture_id' => $factureC->id,
            'numero_bl' => 'BL-2026-C001',
            'date_bl' => '2026-03-22',
        ]);

        $response = $this->actingAs($this->utilisateur())->get(route('livraisons.index', [
            'numero_facture' => $factureA->numero_facture.','.$factureB->numero_facture,
        ]));

        $response->assertOk()
            ->assertSee($livraisonA->numero_bl)
            ->assertSee($livraisonB->numero_bl)
            ->assertDontSee($livraisonC->numero_bl);
    }

    public function test_creation_depuis_une_facture_preremplit_la_date_du_bl(): void
    {
        $facture = $this->creerFacture(['date_facture' => '2026-04-10']);

        $this->actingAs($this->utilisateur())
            ->get(route('livraisons.create', ['facture_id' => $facture->id]))
            ->assertOk()
            ->assertSee('value="'.$facture->id.'"', false)
            ->assertSee('value="2026-04-10"', false);
    }

    public function test_page_facture_propose_la_creation_du_bon_de_livraison(): void
    {
        $facture = $this->creerFacture();

        $this->actingAs($this->utilisateur())
            ->get(route('factures.show', $facture))
            ->assertOk()
            ->assertSee(route('livraisons.create', ['facture_id' => $facture->id]), false);
    }

    public function test_page_de_generation_liste_les_factures_et_leur_etat(): void
    {
        $factureSansBl = $this->creerFacture();
        $factureAvecBl = $this->creerFacture();
        Livraison::create([
            'facture_id' => $factureAvecBl->id,
            'numero_bl' => 'BL-2026-0100',
            'date_bl' => '2026-03-20',
        ]);

        $this->actingAs($this->utilisateur())
            ->get(route('livraisons.generation'))
            ->assertOk()
            ->assertSee($factureSansBl->numero_facture)
            ->assertSee($factureAvecBl->numero_facture)
            ->assertSee('À générer')
            ->assertSee('BL existant')
            ->assertSee('Générer les BL');
    }

    public function test_generation_en_masse_cree_les_bl_et_ignore_les_existants(): void
    {
        $facture1 = $this->creerFacture(['date_facture' => '2026-03-15']);
        $facture2 = $this->creerFacture(['date_facture' => '2026-03-16']);
        $facture3 = $this->creerFacture(['date_facture' => '2026-03-17']);
        Livraison::create([
            'facture_id' => $facture3->id,
            'numero_bl' => 'BL-2026-0101',
            'date_bl' => '2026-03-20',
        ]);

        $this->actingAs($this->utilisateur())
            ->post(route('livraisons.generation.store'), [
                'facture_ids' => [$facture1->id, $facture2->id, $facture3->id],
            ])
            ->assertRedirect(route('livraisons.generation'))
            ->assertSessionHas('generation_rapport', function (array $rapport) {
                return $rapport['crees'] === 2 && $rapport['ignores_existants'] === 1;
            });

        $this->assertDatabaseHas('livraisons', [
            'facture_id' => $facture1->id,
            'date_bl' => '2026-03-15 00:00:00',
        ]);
        $this->assertDatabaseHas('livraisons', [
            'facture_id' => $facture2->id,
            'date_bl' => '2026-03-16 00:00:00',
        ]);
        $this->assertDatabaseCount('livraisons', 3);
    }

    public function test_generation_en_masse_applique_la_date_forcee(): void
    {
        $facture = $this->creerFacture(['date_facture' => '2026-03-15']);

        $this->actingAs($this->utilisateur())
            ->post(route('livraisons.generation.store'), [
                'facture_ids' => [$facture->id],
                'date_bl' => '2026-05-01',
            ])
            ->assertRedirect(route('livraisons.generation'));

        $this->assertDatabaseHas('livraisons', [
            'facture_id' => $facture->id,
            'date_bl' => '2026-05-01 00:00:00',
        ]);
    }

    public function test_generation_en_masse_ignore_un_bl_supprime(): void
    {
        $facture = $this->creerFacture();
        $livraison = Livraison::create([
            'facture_id' => $facture->id,
            'numero_bl' => 'BL-2026-0102',
            'date_bl' => '2026-03-20',
        ]);
        $livraison->delete();

        $this->actingAs($this->utilisateur())
            ->post(route('livraisons.generation.store'), [
                'facture_ids' => [$facture->id],
            ])
            ->assertSessionHas('generation_rapport', function (array $rapport) {
                return $rapport['crees'] === 0 && $rapport['ignores_existants'] === 1;
            });

        $this->assertDatabaseCount('livraisons', 1);
        $this->assertSoftDeleted('livraisons', ['id' => $livraison->id]);
    }

    public function test_generation_en_masse_requiert_une_selection(): void
    {
        $this->actingAs($this->utilisateur())
            ->post(route('livraisons.generation.store'), [])
            ->assertSessionHasErrors('facture_ids');
    }

    public function test_index_des_factures_propose_la_generation_groupee(): void
    {
        $this->actingAs($this->utilisateur())
            ->get(route('factures.index'))
            ->assertOk()
            ->assertSee(route('livraisons.generation'), false);
    }

    public function test_creation_d_un_bon_de_livraison(): void
    {
        $facture = $this->creerFacture();

        $this->actingAs($this->utilisateur())
            ->post(route('livraisons.store'), [
                'facture_id' => $facture->id,
                'numero_bl' => 'bl-2026-0002',
                'date_bl' => '2026-03-21',
                'statut' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('livraisons', [
            'facture_id' => $facture->id,
            'numero_bl' => 'BL-2026-0002',
            'date_bl' => '2026-03-21 00:00:00',
        ]);
    }

    public function test_une_facture_ne_peut_avoir_qu_un_seul_bon_de_livraison(): void
    {
        $facture = $this->creerFacture();
        Livraison::create([
            'facture_id' => $facture->id,
            'numero_bl' => 'BL-2026-0003',
            'date_bl' => '2026-03-20',
        ]);

        $this->actingAs($this->utilisateur())
            ->post(route('livraisons.store'), [
                'facture_id' => $facture->id,
                'numero_bl' => 'BL-2026-0004',
                'date_bl' => '2026-03-21',
            ])
            ->assertSessionHasErrors('facture_id');

        $this->assertDatabaseCount('livraisons', 1);
    }

    public function test_mise_a_jour_d_un_bon_de_livraison(): void
    {
        $facture = $this->creerFacture();
        $livraison = Livraison::create([
            'facture_id' => $facture->id,
            'numero_bl' => 'BL-2026-0005',
            'date_bl' => '2026-03-20',
        ]);

        $this->actingAs($this->utilisateur())
            ->put(route('livraisons.update', $livraison), [
                'facture_id' => $facture->id,
                'numero_bl' => 'BL-2026-0006',
                'date_bl' => '2026-03-25',
                'statut' => '0',
            ])
            ->assertRedirect(route('livraisons.index'));

        $this->assertDatabaseHas('livraisons', [
            'id' => $livraison->id,
            'numero_bl' => 'BL-2026-0006',
            'statut' => 0,
        ]);
    }

    public function test_suppression_soft_delete(): void
    {
        $facture = $this->creerFacture();
        $livraison = Livraison::create([
            'facture_id' => $facture->id,
            'numero_bl' => 'BL-2026-0007',
            'date_bl' => '2026-03-20',
        ]);

        $this->actingAs($this->utilisateur())
            ->delete(route('livraisons.destroy', $livraison))
            ->assertRedirect(route('livraisons.index'));

        $this->assertSoftDeleted('livraisons', ['id' => $livraison->id]);
    }

    public function test_pdf_est_genere(): void
    {
        $facture = $this->creerFacture();
        $livraison = Livraison::create([
            'facture_id' => $facture->id,
            'numero_bl' => 'BL-2026-0008',
            'date_bl' => '2026-03-20',
        ]);

        $response = $this->actingAs($this->utilisateur())
            ->get(route('livraisons.pdf', $livraison));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }
}
