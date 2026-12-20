<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Consultant;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\Mission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class FactureMissionSyncTest extends TestCase
{
    use RefreshDatabase;

    private int $compteur = 0;

    private function creerFacture(array $attributes = []): Facture
    {
        $this->compteur++;

        return Facture::create(array_merge([
            'fournisseur_id' => Fournisseur::factory()->create()->id,
            'client_id' => Client::factory()->create()->id,
            'consultant_id' => Consultant::factory()->create()->id,
            'numero_facture' => '2026-'.str_pad((string) $this->compteur, 4, '0', STR_PAD_LEFT),
            'date_facture' => '2026-06-15',
            'total_ht' => 100,
            'montant_ttc' => 120,
            'statut' => true,
        ], $attributes));
    }

    private function creerMission(array $attributes = []): Mission
    {
        return Mission::factory()->create(array_merge([
            'consultant_id' => Consultant::factory()->create()->id,
            'client_id' => Client::factory()->create()->id,
            'fournisseur_id' => Fournisseur::factory()->create()->id,
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
        ], $attributes));
    }

    /**
     * @return array{client: Client, consultant: Consultant, fournisseur: Fournisseur}
     */
    private function contexte(): array
    {
        return [
            'client' => Client::factory()->create(),
            'consultant' => Consultant::factory()->create(),
            'fournisseur' => Fournisseur::factory()->create(),
        ];
    }

    private function lierContexte(array $contexte): array
    {
        return [
            'client_id' => $contexte['client']->id,
            'consultant_id' => $contexte['consultant']->id,
            'fournisseur_id' => $contexte['fournisseur']->id,
        ];
    }

    public function test_palier_1_prioritaire_sur_les_paliers_2_et_3_meme_avec_un_id_plus_faible(): void
    {
        $ctx = $this->contexte();
        $commun = $this->lierContexte($ctx);

        $missionPalier1 = $this->creerMission($commun + [
            'date_debut' => '2026-06-01',
            'date_fin' => '2026-06-30',
        ]);
        // date_fin >= date_facture mais date_debut > date_facture : palier 2 uniquement.
        $this->creerMission($commun + [
            'date_debut' => '2026-07-01',
            'date_fin' => '2026-12-31',
        ]);
        // date_facture >= date_debut mais date_facture > date_fin : palier 3 uniquement.
        $this->creerMission($commun + [
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-05-31',
        ]);

        $facture = $this->creerFacture($commun + ['date_facture' => '2026-06-15']);

        $this->actingAs(User::factory()->create())
            ->postJson(route('factures.synchroniser-missions'))
            ->assertOk()
            ->assertJson(['success' => true, 'rattachees' => 1]);

        $this->assertDatabaseHas('factures', [
            'id' => $facture->id,
            'mission_id' => $missionPalier1->id,
        ]);
    }

    public function test_palier_2_choisit_le_plus_grand_id_et_prime_sur_le_palier_3(): void
    {
        $ctx = $this->contexte();
        $commun = $this->lierContexte($ctx);

        $this->creerMission($commun + [
            'date_debut' => '2026-07-01',
            'date_fin' => '2026-12-31',
        ]);
        $missionPalier2Retenue = $this->creerMission($commun + [
            'date_debut' => '2026-08-01',
            'date_fin' => '2026-12-31',
        ]);
        $this->creerMission($commun + [
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-05-31',
        ]);

        $facture = $this->creerFacture($commun + ['date_facture' => '2026-06-15']);

        $this->actingAs(User::factory()->create())
            ->postJson(route('factures.synchroniser-missions'))
            ->assertOk()
            ->assertJson(['rattachees' => 1]);

        $this->assertDatabaseHas('factures', [
            'id' => $facture->id,
            'mission_id' => $missionPalier2Retenue->id,
        ]);
    }

    public function test_palier_3_choisit_le_plus_grand_id_et_accepte_une_mission_sans_date_fin(): void
    {
        $ctx = $this->contexte();
        $commun = $this->lierContexte($ctx);

        $this->creerMission($commun + [
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-05-31',
        ]);
        $missionEnCours = $this->creerMission($commun + [
            'date_debut' => '2026-01-01',
            'date_fin' => null,
        ]);

        $facture = $this->creerFacture($commun + ['date_facture' => '2026-06-15']);

        $this->actingAs(User::factory()->create())
            ->postJson(route('factures.synchroniser-missions'))
            ->assertOk()
            ->assertJson(['rattachees' => 1]);

        $this->assertDatabaseHas('factures', [
            'id' => $facture->id,
            'mission_id' => $missionEnCours->id,
        ]);
    }

    public function test_ignore_factures_deja_rattachees_supprimees_incompletes_et_missions_supprimees(): void
    {
        $ctx = $this->contexte();
        $commun = $this->lierContexte($ctx);

        $mission = $this->creerMission($commun + [
            'date_debut' => '2026-06-01',
            'date_fin' => '2026-06-30',
        ]);
        // Mission hors période : ne doit pas être candidate au rattachement.
        $autreMission = $this->creerMission($commun + [
            'date_debut' => '2025-01-01',
            'date_fin' => '2025-12-31',
        ]);

        // Déjà rattachée : ne doit jamais être écrasée.
        $factureDejaRattachee = $this->creerFacture($commun + [
            'mission_id' => $autreMission->id,
            'date_facture' => '2026-06-15',
        ]);

        // Supprimée logiquement : ne doit pas être modifiée.
        $factureSupprimee = $this->creerFacture($commun + ['date_facture' => '2026-06-15']);
        $factureSupprimee->delete();

        // Client sans mission compatible : reste NULL.
        $factureSansMission = $this->creerFacture([
            'client_id' => $ctx['client']->id,
            'consultant_id' => $ctx['consultant']->id,
            'fournisseur_id' => Fournisseur::factory()->create()->id,
            'date_facture' => '2026-06-15',
        ]);

        // Mission supprimée logiquement : ne doit pas être choisie.
        $contexteSupprime = $this->contexte();
        $missionSupprimee = $this->creerMission($this->lierContexte($contexteSupprime) + [
            'date_debut' => '2026-06-01',
            'date_fin' => '2026-06-30',
        ]);
        $missionSupprimee->delete();
        $factureMissionSupprimee = $this->creerFacture($this->lierContexte($contexteSupprime) + [
            'date_facture' => '2026-06-15',
        ]);

        // Sans consultant : ignorée par le filtre des clés obligatoires.
        $factureSansConsultant = $this->creerFacture(array_merge($commun, [
            'consultant_id' => null,
            'date_facture' => '2026-06-15',
        ]));

        // Une seule facture doit être rattachée par cette exécution : celle du palier 1 créée avant la suppression.
        $factureRattachable = $this->creerFacture($commun + ['date_facture' => '2026-06-15']);

        $this->actingAs(User::factory()->create())
            ->postJson(route('factures.synchroniser-missions'))
            ->assertOk()
            ->assertJson(['rattachees' => 1]);

        $this->assertDatabaseHas('factures', [
            'id' => $factureDejaRattachee->id,
            'mission_id' => $autreMission->id,
        ]);
        $this->assertDatabaseHas('factures', [
            'id' => $factureRattachable->id,
            'mission_id' => $mission->id,
        ]);
        $this->assertDatabaseHas('factures', [
            'id' => $factureSupprimee->id,
            'mission_id' => null,
        ]);
        $this->assertDatabaseHas('factures', [
            'id' => $factureSansMission->id,
            'mission_id' => null,
        ]);
        $this->assertDatabaseHas('factures', [
            'id' => $factureMissionSupprimee->id,
            'mission_id' => null,
        ]);
        $this->assertDatabaseHas('factures', [
            'id' => $factureSansConsultant->id,
            'mission_id' => null,
        ]);
    }

    public function test_invalide_le_cache_des_statistiques_et_met_a_jour_le_compteur(): void
    {
        $ctx = $this->contexte();
        $commun = $this->lierContexte($ctx);

        $mission = $this->creerMission($commun);
        $facture = $this->creerFacture($commun);

        Cache::put('factures.stats', ['totalFactures' => 0], 60);

        $this->actingAs(User::factory()->create())
            ->postJson(route('factures.synchroniser-missions'))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => '1 facture(s) rattachée(s) à une mission.',
                'rattachees' => 1,
            ]);

        $this->assertDatabaseHas('factures', [
            'id' => $facture->id,
            'mission_id' => $mission->id,
        ]);
        $this->assertFalse(Cache::has('factures.stats'));
    }

    public function test_reponse_redirection_pour_un_formulaire_classique(): void
    {
        $ctx = $this->contexte();
        $commun = $this->lierContexte($ctx);
        $mission = $this->creerMission($commun);
        $facture = $this->creerFacture($commun);

        $this->actingAs(User::factory()->create())
            ->from(route('factures.index'))
            ->post(route('factures.synchroniser-missions'))
            ->assertRedirect(route('factures.index'))
            ->assertSessionHas('success', '1 facture(s) rattachée(s) à une mission.');

        $this->assertDatabaseHas('factures', [
            'id' => $facture->id,
            'mission_id' => $mission->id,
        ]);
    }

    public function test_le_sous_menu_est_affiche_dans_la_navigation(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('factures.index'))
            ->assertOk()
            ->assertSee('Synchroniser Missions')
            ->assertSee(route('factures.synchroniser-missions'), false);
    }

    public function test_la_route_est_protegee_par_authentification(): void
    {
        $this->post(route('factures.synchroniser-missions'))
            ->assertRedirect(route('login'));
    }
}
