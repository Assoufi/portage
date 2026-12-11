<?php

namespace Tests\Feature;

use App\Models\Avoir;
use App\Models\Client;
use App\Models\Consultant;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\Paiement;
use App\Models\Repartition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function creerFacture(
        Fournisseur $fournisseur,
        Client $client,
        Consultant $consultant,
        float $montantTtc,
        string $numero,
        string $dateFacture,
        array $overrides = []
    ): Facture {
        return Facture::create(array_merge([
            'fournisseur_id' => $fournisseur->id,
            'client_id' => $client->id,
            'consultant_id' => $consultant->id,
            'numero_facture' => $numero,
            'date_facture' => $dateFacture,
            'total_ht' => $montantTtc / 1.2,
            'montant_ttc' => $montantTtc,
        ], $overrides));
    }

    public function test_dashboard_filtre_les_fournisseurs_actifs_et_calcule_le_ca_par_consultant(): void
    {
        $utilisateur = User::factory()->create();
        $client = Client::factory()->create();
        $consultant = Consultant::factory()->create();

        $fournisseurActif = Fournisseur::factory()->create(['nom' => 'Fournisseur Actif']);
        $fournisseurInactif = Fournisseur::factory()->inactif()->create(['nom' => 'Fournisseur Inactif']);

        $dateFacture = now()->toDateString();

        $this->creerFacture($fournisseurActif, $client, $consultant, 1200.00, '2026-001', $dateFacture);
        $this->creerFacture($fournisseurActif, $client, $consultant, 300.00, '2026-002', $dateFacture);
        $this->creerFacture($fournisseurInactif, $client, $consultant, 800.00, '2026-003', $dateFacture);

        $response = $this->actingAs($utilisateur)->get(route('dashboard'));

        $response->assertOk();

        $response->assertViewHas('stats', fn (array $stats) => $stats['fournisseurs'] === 1);

        $response->assertViewHas('topFournisseurs', function ($topFournisseurs) {
            return $topFournisseurs->count() === 1
                && $topFournisseurs->first()->fournisseur->nom === 'Fournisseur Actif'
                && (float) $topFournisseurs->first()->ca === 1500.0;
        });

        $response->assertViewHas('topConsultants', function ($topConsultants) use ($consultant) {
            $ligne = $topConsultants->first();

            return $ligne !== null
                && $ligne->id === $consultant->id
                && (float) $ligne->factures_sum_montant_ttc === 2300.0
                && (int) $ligne->factures_count === 3;
        });

        $response->assertViewHas('evolution', function ($evolution) {
            $moisCourant = $evolution->last();

            return $moisCourant !== null
                && $moisCourant['nb_factures'] === 3
                && (float) $moisCourant['facture'] === 2300.0;
        });
    }

    public function test_dashboard_deduit_les_avoirs_exclut_les_factures_inactives_et_respecte_la_periode(): void
    {
        $utilisateur = User::factory()->create();
        $client = Client::factory()->create();
        $consultant = Consultant::factory()->create();
        $fournisseur = Fournisseur::factory()->create();

        $factureRecente = $this->creerFacture(
            $fournisseur,
            $client,
            $consultant,
            2400.00,
            '2026-010',
            now()->subDays(10)->toDateString()
        );

        // Facture inactive : ne doit pas entrer dans le CA net
        $this->creerFacture(
            $fournisseur,
            $client,
            $consultant,
            5000.00,
            '2026-011',
            now()->subDays(5)->toDateString(),
            ['statut' => false]
        );

        // Facture ancienne (> 6 mois) : exclue en periode=3, incluse en periode=0
        $this->creerFacture(
            $fournisseur,
            $client,
            $consultant,
            1200.00,
            '2025-001',
            now()->subMonths(8)->toDateString()
        );

        Avoir::create([
            'facture_id' => $factureRecente->id,
            'fournisseur_id' => $fournisseur->id,
            'client_id' => $client->id,
            'consultant_id' => $consultant->id,
            'numero_avoir' => 'AV-2026-0001',
            'date_avoir' => now()->subDays(2)->toDateString(),
            'type' => 'partiel',
            'motif' => 'Remise commerciale',
            'total_ht' => 500.00,
            'taux_tva' => 20.00,
            'montant_ttc' => 600.00,
            'statut' => true,
        ]);

        // Sur 3 mois : 2400 - 600 = 1800 MAD
        $res3 = $this->actingAs($utilisateur)->get(route('dashboard', ['periode' => 3]));
        $res3->assertOk();
        $res3->assertViewHas('stats', function (array $stats) {
            return (float) $stats['ca_facture'] === 1800.0
                && (float) $stats['avoirs_ttc'] === 600.0;
        });

        // Sur tout l'historique : 2400 + 1200 - 600 = 3000 MAD
        $resAll = $this->actingAs($utilisateur)->get(route('dashboard', ['periode' => 0]));
        $resAll->assertOk();
        $resAll->assertViewHas('stats', fn (array $stats) => (float) $stats['ca_facture'] === 3000.0);
    }

    public function test_dashboard_calcule_encours_retards_dso_et_reste_a_repartir(): void
    {
        $utilisateur = User::factory()->create();
        $client = Client::factory()->create();
        $consultant = Consultant::factory()->create();
        $fournisseur = Fournisseur::factory()->create();

        // Facture réglée en 20 jours (DSO = 20)
        $this->creerFacture(
            $fournisseur,
            $client,
            $consultant,
            1000.00,
            '2026-020',
            now()->subDays(25)->toDateString(),
            ['date_reglement' => now()->subDays(5)->toDateString()]
        );

        // Facture en retard de 10 jours (non réglée)
        $this->creerFacture(
            $fournisseur,
            $client,
            $consultant,
            1500.00,
            '2026-021',
            now()->subDays(40)->toDateString(),
            ['date_echeance' => now()->subDays(10)->toDateString()]
        );

        // Facture échue mais totalement annulée par un avoir : ne doit pas compter en retard
        $factureAnnulee = $this->creerFacture(
            $fournisseur,
            $client,
            $consultant,
            600.00,
            '2026-022',
            now()->subDays(35)->toDateString(),
            ['date_echeance' => now()->subDays(5)->toDateString()]
        );
        Avoir::create([
            'facture_id' => $factureAnnulee->id,
            'fournisseur_id' => $fournisseur->id,
            'client_id' => $client->id,
            'consultant_id' => $consultant->id,
            'numero_avoir' => 'AV-2026-0002',
            'date_avoir' => now()->subDays(2)->toDateString(),
            'type' => 'total',
            'motif' => 'Annulation',
            'total_ht' => 500.00,
            'taux_tva' => 20.00,
            'montant_ttc' => 600.00,
            'statut' => true,
        ]);

        // Paiement reçu 1000, réparti 650 => reste à répartir 350
        $paiement = Paiement::create([
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
            'reference' => 'PAY-DASH-001',
            'montant' => 1000.00,
            'montant_recu' => 1000.00,
            'date_paiement' => now()->subDays(3)->toDateString(),
            'mode_paiement' => 'virement',
        ]);
        Repartition::create([
            'paiement_id' => $paiement->id,
            'consultant_id' => $consultant->id,
            'montant' => 650.00,
            'date_paiement' => now()->subDays(2)->toDateString(),
            'mode_paiement' => 'virement',
        ]);

        $response = $this->actingAs($utilisateur)->get(route('dashboard'));
        $response->assertOk();

        $response->assertViewHas('stats', function (array $stats) {
            return (float) $stats['encours_client'] === 1500.0
                && $stats['factures_en_retard_count'] === 1
                && (float) $stats['factures_en_retard_montant'] === 1500.0
                && (float) $stats['dso_jours'] === 20.0
                && (float) $stats['total_reparti'] === 650.0
                && (float) $stats['reste_a_repartir'] === 350.0
                && (float) $stats['taux_repartition'] === 65.0;
        });
    }

    public function test_dashboard_peut_filtrer_par_fournisseur(): void
    {
        $utilisateur = User::factory()->create();
        $client = Client::factory()->create();
        $consultant = Consultant::factory()->create();
        $f1 = Fournisseur::factory()->create(['nom' => 'Fournisseur A']);
        $f2 = Fournisseur::factory()->create(['nom' => 'Fournisseur B']);

        $this->creerFacture($f1, $client, $consultant, 1000.00, '2026-030', now()->toDateString());
        $this->creerFacture($f2, $client, $consultant, 2500.00, '2026-031', now()->toDateString());

        $response = $this->actingAs($utilisateur)->get(route('dashboard', ['fournisseur_id' => $f1->id]));
        $response->assertOk();

        $response->assertViewHas('stats', fn (array $stats) => (float) $stats['ca_facture'] === 1000.0);
        $response->assertViewHas('topFournisseurs', fn ($items) => $items->count() === 1 && $items->first()->fournisseur_id === $f1->id);
    }
}
