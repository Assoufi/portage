<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Consultant;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\Mission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MissionsTermineesTest extends TestCase
{
    use RefreshDatabase;

    private int $compteur = 0;

    private function creerMission(array $attributes = []): Mission
    {
        return Mission::factory()->create(array_merge([
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
        ], $attributes));
    }

    private function creerFacture(Mission $mission, string $dateFacture): Facture
    {
        $this->compteur++;

        return Facture::create([
            'fournisseur_id' => $mission->fournisseur_id,
            'client_id' => $mission->client_id,
            'consultant_id' => $mission->consultant_id,
            'mission_id' => $mission->id,
            'numero_facture' => '2026-'.str_pad((string) $this->compteur, 4, '0', STR_PAD_LEFT),
            'date_facture' => $dateFacture,
            'total_ht' => 100,
            'montant_ttc' => 120,
            'statut' => true,
        ]);
    }

    public function test_la_route_est_protegee_par_authentification(): void
    {
        $this->get(route('stats.missions-terminees'))
            ->assertRedirect(route('login'));
    }

    public function test_la_page_affiche_le_formulaire_et_les_filtres(): void
    {
        $user = User::factory()->create();
        $clientActif = Client::factory()->create(['nom' => 'Client Avec Mission Active']);
        $clientSansMission = Client::factory()->create(['nom' => 'Client Sans Mission']);
        $fournisseurActif = Fournisseur::factory()->create(['nom' => 'FOURNISSEUR ACTIF']);
        $fournisseurInactif = Fournisseur::factory()->inactif()->create(['nom' => 'FOURNISSEUR INACTIF']);

        $this->creerMission([
            'client_id' => $clientActif->id,
            'fournisseur_id' => $fournisseurActif->id,
        ]);

        $this->actingAs($user)
            ->get(route('stats.missions-terminees'))
            ->assertOk()
            ->assertSee('Missions Terminées')
            ->assertSee('Date Calcul')
            ->assertSee('Client Avec Mission Active')
            ->assertDontSee('Client Sans Mission')
            ->assertSee('FOURNISSEUR ACTIF')
            ->assertDontSee('FOURNISSEUR INACTIF')
            ->assertSee('Choisissez une date de calcul');
    }

    public function test_la_date_de_calcul_doit_etre_valide(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('stats.missions-terminees', ['date_calcul' => 'pas-une-date']))
            ->assertRedirect()
            ->assertSessionHasErrors('date_calcul');
    }

    public function test_detecte_les_missions_en_cours_sans_facture_apres_date_calcul(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['nom' => 'Client Cible']);
        $fournisseur = Fournisseur::factory()->create(['nom' => 'FOURNISSEUR CIBLE']);

        $sansFacture = $this->creerMission([
            'consultant_id' => Consultant::factory()->create(['nom' => 'Consultant Sans Facture'])->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
        ]);

        $factureAvant = $this->creerMission([
            'consultant_id' => Consultant::factory()->create(['nom' => 'Consultant Facture Avant'])->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
        ]);
        $this->creerFacture($factureAvant, '2026-06-01');

        $factureApres = $this->creerMission([
            'consultant_id' => Consultant::factory()->create(['nom' => 'Consultant Facture Apres'])->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
        ]);
        $this->creerFacture($factureApres, '2026-07-01');

        $factureSupprimee = $this->creerMission([
            'consultant_id' => Consultant::factory()->create(['nom' => 'Consultant Facture Supprimee'])->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
        ]);
        $this->creerFacture($factureSupprimee, '2026-07-15')->delete();

        $missionTerminee = $this->creerMission([
            'consultant_id' => Consultant::factory()->create(['nom' => 'Consultant Mission Terminee'])->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
            'date_fin' => '2026-05-31',
        ]);

        $missionFuture = $this->creerMission([
            'consultant_id' => Consultant::factory()->create(['nom' => 'Consultant Mission Future'])->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
            'date_debut' => '2026-07-01',
        ]);

        $response = $this->actingAs($user)
            ->get(route('stats.missions-terminees', ['date_calcul' => '2026-06-15']))
            ->assertOk()
            ->assertSee('Consultant Sans Facture')
            ->assertSee('Consultant Facture Avant')
            ->assertSee('Consultant Facture Supprimee')
            ->assertDontSee('Consultant Facture Apres')
            ->assertDontSee('Consultant Mission Terminee')
            ->assertDontSee('Consultant Mission Future')
            ->assertSee((string) $sansFacture->id);

        $response->assertSeeInOrder(['Mission ID', 'Consultant', 'Client', 'Fournisseur']);
        $this->assertSame($missionTerminee->client_id, $client->id);
        $this->assertSame($missionFuture->fournisseur_id, $fournisseur->id);
    }

    public function test_filtre_par_client_et_fournisseur(): void
    {
        $user = User::factory()->create();
        $clientA = Client::factory()->create(['nom' => 'Client A']);
        $clientB = Client::factory()->create(['nom' => 'Client B']);
        $fournisseurA = Fournisseur::factory()->create(['nom' => 'FOURNISSEUR A']);
        $fournisseurB = Fournisseur::factory()->create(['nom' => 'FOURNISSEUR B']);

        $missionA = $this->creerMission([
            'consultant_id' => Consultant::factory()->create(['nom' => 'Consultant Mission A'])->id,
            'client_id' => $clientA->id,
            'fournisseur_id' => $fournisseurA->id,
        ]);
        $missionB = $this->creerMission([
            'consultant_id' => Consultant::factory()->create(['nom' => 'Consultant Mission B'])->id,
            'client_id' => $clientB->id,
            'fournisseur_id' => $fournisseurB->id,
        ]);

        $this->actingAs($user)
            ->get(route('stats.missions-terminees', [
                'date_calcul' => '2026-06-15',
                'client_id' => $clientA->id,
            ]))
            ->assertOk()
            ->assertSee('Consultant Mission A')
            ->assertDontSee('Consultant Mission B');

        $this->actingAs($user)
            ->get(route('stats.missions-terminees', [
                'date_calcul' => '2026-06-15',
                'fournisseur_id' => $fournisseurB->id,
            ]))
            ->assertOk()
            ->assertSee('Consultant Mission B')
            ->assertDontSee('Consultant Mission A');

        $this->assertNotSame($missionA->client_id, $missionB->client_id);
    }
}
