<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Consultant;
use App\Models\Facture;
use App\Models\Fournisseur;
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
        string $dateFacture
    ): Facture {
        return Facture::create([
            'fournisseur_id' => $fournisseur->id,
            'client_id' => $client->id,
            'consultant_id' => $consultant->id,
            'numero_facture' => $numero,
            'date_facture' => $dateFacture,
            'total_ht' => $montantTtc / 1.2,
            'montant_ttc' => $montantTtc,
        ]);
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
}
