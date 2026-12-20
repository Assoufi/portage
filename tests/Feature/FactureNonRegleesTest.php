<?php

namespace Tests\Feature;

use App\Mail\FacturesNonReglees;
use App\Models\Client;
use App\Models\Consultant;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FactureNonRegleesTest extends TestCase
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
            'date_facture' => '2026-01-15',
            'total_ht' => 100,
            'montant_ttc' => 120,
            'statut' => true,
        ], $attributes));
    }

    public function test_affiche_uniquement_les_factures_non_reglees_et_actives(): void
    {
        $nonReglee = $this->creerFacture(['beneficiaire' => 'NON REGLEE']);
        $reglee = $this->creerFacture(['date_reglement' => '2026-01-20', 'beneficiaire' => 'DEJA REGLEE']);
        $inactive = $this->creerFacture(['statut' => false, 'beneficiaire' => 'INACTIVE']);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('factures.non-reglees'))
            ->assertOk()
            ->assertSee('Factures non réglées');

        $response->assertSee($nonReglee->numero_facture);
        $response->assertDontSee($reglee->numero_facture);
        $response->assertDontSee($inactive->numero_facture);
    }

    public function test_filtre_par_client_et_consultant(): void
    {
        $clientA = Client::factory()->create(['nom' => 'CLIENT ALPHA']);
        $clientB = Client::factory()->create(['nom' => 'CLIENT BETA']);
        $consultantA = Consultant::factory()->create(['nom' => 'CONSULTANT ALPHA']);
        $consultantB = Consultant::factory()->create(['nom' => 'CONSULTANT BETA']);

        $factureA = $this->creerFacture(['client_id' => $clientA->id, 'consultant_id' => $consultantA->id]);
        $factureB = $this->creerFacture(['client_id' => $clientB->id, 'consultant_id' => $consultantB->id]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('factures.non-reglees', ['client_id' => $clientA->id]))
            ->assertOk()
            ->assertSee($factureA->numero_facture)
            ->assertDontSee($factureB->numero_facture);

        $this->actingAs($user)
            ->get(route('factures.non-reglees', ['consultant_id' => $consultantB->id]))
            ->assertOk()
            ->assertSee($factureB->numero_facture)
            ->assertDontSee($factureA->numero_facture);
    }

    public function test_filtre_par_date_debut_et_date_fin_sur_date_facture(): void
    {
        $janvier = $this->creerFacture(['date_facture' => '2026-01-10']);
        $fevrier = $this->creerFacture(['date_facture' => '2026-02-10']);
        $mars = $this->creerFacture(['date_facture' => '2026-03-10']);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('factures.non-reglees', [
                'date_debut' => '2026-02-01',
                'date_fin' => '2026-02-28',
            ]))
            ->assertOk();

        $response->assertSee($fevrier->numero_facture);
        $response->assertDontSee($janvier->numero_facture);
        $response->assertDontSee($mars->numero_facture);
    }

    public function test_les_dropdowns_ne_contiennent_que_les_clients_et_consultants_avec_factures_non_reglees(): void
    {
        $clientAvecImpaye = Client::factory()->create(['nom' => 'CLIENT AVEC IMPAYE']);
        $clientRegle = Client::factory()->create(['nom' => 'CLIENT TOUT REGLE']);
        $consultantAvecImpaye = Consultant::factory()->create(['nom' => 'CONSULTANT AVEC IMPAYE']);
        $consultantRegle = Consultant::factory()->create(['nom' => 'CONSULTANT TOUT REGLE']);

        $this->creerFacture([
            'client_id' => $clientAvecImpaye->id,
            'consultant_id' => $consultantAvecImpaye->id,
        ]);
        $this->creerFacture([
            'client_id' => $clientRegle->id,
            'consultant_id' => $consultantRegle->id,
            'date_reglement' => '2026-01-20',
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('factures.non-reglees'))
            ->assertOk();

        $response->assertSee($clientAvecImpaye->nom);
        $response->assertDontSee($clientRegle->nom);
        $response->assertSee($consultantAvecImpaye->nom);
        $response->assertDontSee($consultantRegle->nom);
    }

    public function test_filtre_par_fournisseur_et_liste_les_fournisseurs_actifs(): void
    {
        $fournisseurA = Fournisseur::factory()->create(['nom' => 'FOURNISSEUR ACTIF A']);
        $fournisseurB = Fournisseur::factory()->create(['nom' => 'FOURNISSEUR ACTIF B']);
        $fournisseurInactif = Fournisseur::factory()->create(['nom' => 'FOURNISSEUR INACTIF', 'statut' => false]);

        $factureA = $this->creerFacture(['fournisseur_id' => $fournisseurA->id]);
        $factureB = $this->creerFacture(['fournisseur_id' => $fournisseurB->id]);

        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('factures.non-reglees', ['fournisseur_id' => $fournisseurA->id]))
            ->assertOk();

        $response->assertSee($factureA->numero_facture);
        $response->assertDontSee($factureB->numero_facture);
        $response->assertSee($fournisseurA->nom);
        $response->assertDontSee($fournisseurInactif->nom);

        $this->actingAs($user)
            ->get(route('factures.non-reglees'))
            ->assertOk()
            ->assertSee('FOURNISSEUR ACTIF A')
            ->assertSee('FOURNISSEUR ACTIF B')
            ->assertDontSee('FOURNISSEUR INACTIF');
    }

    public function test_affiche_les_totaux_ht_et_ttc_des_factures_filtrees(): void
    {
        $clientA = Client::factory()->create(['nom' => 'CLIENT TOTAUX A']);
        $clientB = Client::factory()->create(['nom' => 'CLIENT TOTAUX B']);

        $this->creerFacture([
            'client_id' => $clientA->id,
            'total_ht' => 100,
            'montant_ttc' => 120,
        ]);
        $this->creerFacture([
            'client_id' => $clientB->id,
            'total_ht' => 200,
            'montant_ttc' => 240,
        ]);
        // Facture réglée : ne doit pas entrer dans les totaux.
        $this->creerFacture([
            'client_id' => $clientB->id,
            'total_ht' => 500,
            'montant_ttc' => 600,
            'date_reglement' => '2026-01-20',
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('factures.non-reglees'))
            ->assertOk()
            ->assertSee('2 factures non réglées')
            ->assertSee('300,00')
            ->assertSee('360,00')
            ->assertDontSee('960,00');

        $this->actingAs($user)
            ->get(route('factures.non-reglees', ['client_id' => $clientA->id]))
            ->assertOk()
            ->assertSee('100,00')
            ->assertSee('120,00');
    }

    public function test_notifie_le_client_avec_ses_factures_selectionnees_en_pdf(): void
    {
        Mail::fake();

        $client = Client::factory()->create([
            'nom' => 'CLIENT A NOTIFIER',
            'notifyto' => 'destinataire@example.com',
            'notifycc' => 'copie@example.com',
        ]);
        $facture1 = $this->creerFacture(['client_id' => $client->id]);
        $facture2 = $this->creerFacture(['client_id' => $client->id]);

        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('factures.notifier'), [
                'facture_ids' => [$facture1->id, $facture2->id],
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'envoyes' => 1]);

        Mail::assertSent(FacturesNonReglees::class, function (FacturesNonReglees $mail) use ($facture1, $facture2) {
            $html = $mail->build()->render();

            return $mail->hasTo('destinataire@example.com')
                && $mail->hasCc('copie@example.com')
                && $mail->factures->count() === 2
                && $mail->factures->contains($facture1)
                && $mail->factures->contains($facture2)
                && str_contains($html, $facture1->numero_facture)
                && str_contains($html, $facture2->numero_facture)
                && collect($mail->rawAttachments)->count() === 2
                && collect($mail->rawAttachments)->every(
                    fn ($attachement) => ($attachement['options']['mime'] ?? null) === 'application/pdf'
                        && str_ends_with($attachement['name'], '.pdf')
                );
        });
    }

    public function test_notifie_separement_chaque_client_et_ignore_les_factures_reglees(): void
    {
        Mail::fake();

        $clientA = Client::factory()->create([
            'nom' => 'CLIENT A',
            'notifyto' => 'a@example.com',
            'notifycc' => 'a-cc@example.com',
        ]);
        $clientB = Client::factory()->create([
            'nom' => 'CLIENT B',
            'notifyto' => 'b@example.com,b2@example.com',
            'notifycc' => null,
        ]);

        $factureA = $this->creerFacture(['client_id' => $clientA->id]);
        $factureB = $this->creerFacture(['client_id' => $clientB->id]);
        $factureReglee = $this->creerFacture([
            'client_id' => $clientA->id,
            'date_reglement' => '2026-01-20',
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('factures.notifier'), [
                'facture_ids' => [$factureA->id, $factureB->id, $factureReglee->id],
            ])
            ->assertOk()
            ->assertJson(['envoyes' => 2, 'success' => false])
            ->assertJsonFragment(['1 facture(s) ignorée(s) car déjà réglée(s) ou inactive(s).']);

        Mail::assertSent(FacturesNonReglees::class, 2);
        Mail::assertSent(FacturesNonReglees::class, fn (FacturesNonReglees $mail) => $mail->hasTo('a@example.com')
            && $mail->hasCc('a-cc@example.com')
            && $mail->factures->count() === 1
            && $mail->factures->first()->is($factureA));
        Mail::assertSent(FacturesNonReglees::class, fn (FacturesNonReglees $mail) => $mail->hasTo('b@example.com')
            && $mail->hasTo('b2@example.com')
            && ! $mail->hasCc('a-cc@example.com')
            && $mail->factures->count() === 1
            && $mail->factures->first()->is($factureB));
    }

    public function test_notifier_sans_destinataire_renvoie_une_erreur_sans_envoi(): void
    {
        Mail::fake();

        $client = Client::factory()->create([
            'nom' => 'CLIENT SANS EMAIL',
            'notifyto' => null,
            'notifycc' => null,
        ]);
        $facture = $this->creerFacture(['client_id' => $client->id]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('factures.notifier'), ['facture_ids' => [$facture->id]])
            ->assertOk()
            ->assertJson([
                'success' => false,
                'envoyes' => 0,
                'erreurs' => ['Aucun destinataire (notifyto) pour le client Client Sans Email.'],
            ]);

        Mail::assertNothingSent();
    }

    public function test_notifier_valide_la_selection(): void
    {
        Mail::fake();

        $this->actingAs(User::factory()->create())
            ->postJson(route('factures.notifier'), ['facture_ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('facture_ids');

        Mail::assertNothingSent();
    }

    public function test_la_route_est_protegee_par_authentification(): void
    {
        $this->get(route('factures.non-reglees'))
            ->assertRedirect(route('login'));
    }
}
