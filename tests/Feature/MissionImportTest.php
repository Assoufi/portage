<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Consultant;
use App\Models\Fournisseur;
use App\Models\Mission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class MissionImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function entetes(): array
    {
        return [
            'email',
            'Nom',
            'RIB',
            'Client',
            'Fournisseur',
            'TJM',
            'Prix de vente',
            'Taux',
            'Date Début',
            'Date Fin',
            'Delai Paiement',
            'Remarques',
        ];
    }

    private function fichierExcel(array $lignes, ?array $entetes = null): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $feuille = $spreadsheet->getActiveSheet();
        $feuille->setTitle('Missions');
        $feuille->fromArray(array_merge([$entetes ?? $this->entetes()], $lignes), null, 'A1');

        $chemin = sys_get_temp_dir().DIRECTORY_SEPARATOR.'missions_import_'.uniqid('', true).'.xlsx';
        (new Xlsx($spreadsheet))->save($chemin);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile(
            $chemin,
            'missions.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    private function importer(User $user, array $lignes, ?array $entetes = null)
    {
        return $this->actingAs($user)->post(route('missions.importer'), [
            'fichier' => $this->fichierExcel($lignes, $entetes),
        ]);
    }

    public function test_import_requires_authentication(): void
    {
        $this->post('/missions/importer')->assertRedirect('/login');
    }

    public function test_import_creates_mission_with_existing_references_and_maps_columns(): void
    {
        $user = User::factory()->create();
        $consultant = Consultant::factory()->create(['email' => 'jean@example.com']);
        $client = Client::factory()->create(['nom' => 'Acme']);
        $fournisseur = Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        $response = $this->importer($user, [
            ['jean@example.com', 'Jean Dupont', 'RIB123', 'Acme', 'Partner SARL', 800, 40000, 'Régie', '05/01/2026', '31/03/2026', 45, 'Mission test'],
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('missions.index'));
        $response->assertSessionHas('success');

        $this->assertSame(1, Mission::count());

        $mission = Mission::first();

        $this->assertSame($consultant->id, $mission->consultant_id);
        $this->assertSame($client->id, $mission->client_id);
        $this->assertSame($fournisseur->id, $mission->fournisseur_id);
        $this->assertSame('Régie', $mission->formule);
        $this->assertSame(800.0, (float) $mission->tjm);
        $this->assertSame(40000.0, (float) $mission->prix_vente);
        $this->assertSame('2026-01-05', $mission->date_debut->toDateString());
        $this->assertSame('2026-03-31', $mission->date_fin->toDateString());
        $this->assertSame(45, $mission->delai_paiement);
        $this->assertSame('Mission test', $mission->remarques);
    }

    public function test_import_creates_missing_consultant_and_client(): void
    {
        $user = User::factory()->create();
        Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        $response = $this->importer($user, [
            ['nouveau@example.com', 'Nouveau Consultant', 'RIB-NEW', 'Nouveau Client', 'Partner SARL', 500, 20000, 'Forfait', '2026-02-01', null, 30, null],
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $consultant = Consultant::firstWhere('email', 'nouveau@example.com');
        $this->assertNotNull($consultant);
        $this->assertSame('Nouveau Consultant', $consultant->nom);
        $this->assertSame('RIB-NEW', $consultant->rib);
        $this->assertSame('', $consultant->tel);

        $client = Client::firstWhere('nom', 'Nouveau Client');
        $this->assertNotNull($client);
        $this->assertSame('Nouveau Client', $client->adresse);
        $this->assertTrue((bool) $client->statut);

        $mission = Mission::first();
        $this->assertSame($consultant->id, $mission->consultant_id);
        $this->assertSame($client->id, $mission->client_id);
    }

    public function test_import_creates_consultant_with_telephone_column(): void
    {
        $user = User::factory()->create();
        Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        $entetes = array_merge($this->entetes(), ['Telephone']);

        $response = $this->importer($user, [
            ['nouveau@example.com', 'Nouveau Consultant', 'RIB-NEW', 'Nouveau Client', 'Partner SARL', 500, 20000, 'Forfait', '2026-02-01', null, 30, null, '+212 642-404461'],
        ], $entetes);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $consultant = Consultant::firstWhere('email', 'nouveau@example.com');
        $this->assertNotNull($consultant);
        $this->assertSame('+212 642-404461', $consultant->tel);
    }

    public function test_import_updates_existing_consultant_telephone(): void
    {
        $user = User::factory()->create();
        $consultant = Consultant::factory()->create([
            'email' => 'jean@example.com',
            'tel' => '0600000000',
        ]);
        Client::factory()->create(['nom' => 'Acme']);
        Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        $entetes = array_merge($this->entetes(), ['Telephone']);

        $response = $this->importer($user, [
            ['jean@example.com', 'Jean Dupont', null, 'Acme', 'Partner SARL', 800, 40000, 'Régie', '05/01/2026', null, 30, null, '+212 642-404461'],
        ], $entetes);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $this->assertSame('+212 642-404461', $consultant->fresh()->tel);
    }

    public function test_import_updates_existing_mission_without_overwriting_blanks(): void
    {
        $user = User::factory()->create();
        $consultant = Consultant::factory()->create(['email' => 'jean@example.com']);
        $client = Client::factory()->create(['nom' => 'Acme']);
        $fournisseur = Fournisseur::factory()->create(['nom' => 'Partner SARL']);
        $mission = Mission::factory()->create([
            'consultant_id' => $consultant->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
            'formule' => 'Ancienne formule',
            'tjm' => 900,
            'prix_vente' => 50000,
            'date_debut' => '2026-01-05',
            'date_fin' => '2026-03-31',
            'delai_paiement' => 30,
            'remarques' => 'Ancienne remarque',
        ]);

        $response = $this->importer($user, [
            ['jean@example.com', null, null, 'Acme', 'Partner SARL', null, null, 'Nouvelle formule', '05/01/2026', null, null, null],
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $this->assertSame(1, Mission::count());

        $mission->refresh();

        $this->assertSame('Nouvelle formule', $mission->formule);
        $this->assertSame(900.0, (float) $mission->tjm);
        $this->assertSame(50000.0, (float) $mission->prix_vente);
        $this->assertSame(30, $mission->delai_paiement);
        $this->assertSame('Ancienne remarque', $mission->remarques);
    }

    public function test_import_updates_existing_mission_dates(): void
    {
        $user = User::factory()->create();
        $consultant = Consultant::factory()->create(['email' => 'jean@example.com']);
        $client = Client::factory()->create(['nom' => 'Acme']);
        $fournisseur = Fournisseur::factory()->create(['nom' => 'Partner SARL']);
        $mission = Mission::factory()->create([
            'consultant_id' => $consultant->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
            'date_debut' => '2026-09-01',
            'date_fin' => null,
        ]);

        $response = $this->importer($user, [
            ['jean@example.com', 'Jean Dupont', null, 'Acme', 'Partner SARL', 800, 40000, 'Régie', '01/09/2026', '31/10/2026', 30, null],
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $this->assertSame('2026-10-31', $mission->fresh()->date_fin->toDateString());

        $rapport = $response->getSession()->get('import_rapport');

        $this->assertStringContainsString('Missions mises à jour : 1', $rapport);
        $this->assertStringContainsString('IDs des missions mises à jour : '.$mission->id, $rapport);
    }

    public function test_import_uses_start_date_to_pick_mission_among_several_for_same_fournisseur(): void
    {
        $user = User::factory()->create();
        $consultant = Consultant::factory()->create(['email' => 'jean@example.com']);
        $client = Client::factory()->create(['nom' => 'Acme']);
        $fournisseur = Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        $ancienne = Mission::factory()->create([
            'consultant_id' => $consultant->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
            'date_debut' => '2026-01-05',
            'date_fin' => '2026-03-31',
        ]);
        $mission = Mission::factory()->create([
            'consultant_id' => $consultant->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
            'date_debut' => '2026-09-01',
            'date_fin' => null,
        ]);

        $response = $this->importer($user, [
            ['jean@example.com', 'Jean Dupont', null, 'Acme', 'Partner SARL', 800, 40000, 'Régie', '01/09/2026', '31/10/2026', 30, null],
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $this->assertSame('2026-10-31', $mission->fresh()->date_fin->toDateString());
        $this->assertSame('2026-03-31', $ancienne->fresh()->date_fin->toDateString());
        $this->assertSame(2, Mission::count());
    }

    public function test_import_disambiguates_true_duplicates_with_other_excel_fields(): void
    {
        $user = User::factory()->create();
        $consultant = Consultant::factory()->create(['email' => 'jean@example.com']);
        $client = Client::factory()->create(['nom' => 'Acme']);
        $fournisseur = Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        $missionSansFormule = Mission::factory()->create([
            'consultant_id' => $consultant->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
            'formule' => null,
            'date_debut' => '2026-11-01',
            'date_fin' => null,
        ]);
        $missionFormule = Mission::factory()->create([
            'consultant_id' => $consultant->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
            'formule' => '10% TTC',
            'date_debut' => '2026-11-01',
            'date_fin' => null,
        ]);

        $response = $this->importer($user, [
            ['jean@example.com', 'Jean Dupont', null, 'Acme', 'Partner SARL', 800, 40000, '10% TTC', '01/11/2026', '30/11/2026', 30, null],
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $this->assertSame('2026-11-30', $missionFormule->fresh()->date_fin->toDateString());
        $this->assertNull($missionSansFormule->fresh()->date_fin);
        $this->assertSame(2, Mission::count());

        $rapport = $response->getSession()->get('import_rapport');

        $this->assertStringContainsString('IDs des missions mises à jour : '.$missionFormule->id, $rapport);
    }

    public function test_import_updates_matching_mission_when_several_share_same_start_date(): void
    {
        $user = User::factory()->create();
        $consultant = Consultant::factory()->create(['email' => 'jean@example.com']);
        $client = Client::factory()->create(['nom' => 'Acme']);
        $autreFournisseur = Fournisseur::factory()->create(['nom' => 'Autre SARL']);
        $fournisseur = Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        Mission::factory()->create([
            'consultant_id' => $consultant->id,
            'client_id' => $client->id,
            'fournisseur_id' => $autreFournisseur->id,
            'date_debut' => '2026-09-01',
            'date_fin' => '2026-09-30',
        ]);
        $mission = Mission::factory()->create([
            'consultant_id' => $consultant->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
            'date_debut' => '2026-09-01',
            'date_fin' => null,
        ]);

        $response = $this->importer($user, [
            ['jean@example.com', 'Jean Dupont', null, 'Acme', 'Partner SARL', 800, 40000, 'Régie', '01/09/2026', '31/10/2026', 30, null],
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $this->assertSame('2026-10-31', $mission->fresh()->date_fin->toDateString());
        $this->assertSame(2, Mission::count());
    }

    public function test_missing_fournisseur_is_reported_as_invalid(): void
    {
        $user = User::factory()->create();
        Consultant::factory()->create(['email' => 'jean@example.com']);
        Client::factory()->create(['nom' => 'Acme']);

        $response = $this->importer($user, [
            ['jean@example.com', 'Jean Dupont', null, 'Acme', 'Fournisseur Inconnu', 800, 40000, 'Régie', '05/01/2026', null, 30, null],
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, Mission::count());

        $rapport = $response->getSession()->get('import_rapport');

        $this->assertStringContainsString('Fournisseur introuvable', $rapport);
        $this->assertStringContainsString('Lignes invalides : 1', $rapport);
    }

    public function test_end_date_before_start_date_is_reported_as_invalid(): void
    {
        $user = User::factory()->create();
        Consultant::factory()->create(['email' => 'jean@example.com']);
        Client::factory()->create(['nom' => 'Acme']);
        Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        $response = $this->importer($user, [
            ['jean@example.com', 'Jean Dupont', null, 'Acme', 'Partner SARL', 800, 40000, 'Régie', '10/05/2026', '10/04/2026', 30, null],
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, Mission::count());

        $rapport = $response->getSession()->get('import_rapport');

        $this->assertStringContainsString('postérieure ou égale', $rapport);
    }

    public function test_blank_consultant_email_is_reported_as_invalid(): void
    {
        $user = User::factory()->create();
        Client::factory()->create(['nom' => 'Acme']);
        Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        $response = $this->importer($user, [
            [null, 'Jean Dupont', null, 'Acme', 'Partner SARL', 800, 40000, 'Régie', '05/01/2026', null, 30, null],
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, Mission::count());

        $rapport = $response->getSession()->get('import_rapport');

        $this->assertStringContainsString("L'email du consultant est obligatoire.", $rapport);
    }

    public function test_ambiguous_client_name_is_reported_as_invalid(): void
    {
        $user = User::factory()->create();
        Consultant::factory()->create(['email' => 'jean@example.com']);
        Client::factory()->create(['nom' => 'Doublon']);
        Client::factory()->create(['nom' => 'Doublon']);
        Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        $response = $this->importer($user, [
            ['jean@example.com', 'Jean Dupont', null, 'Doublon', 'Partner SARL', 800, 40000, 'Régie', '05/01/2026', null, 30, null],
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, Mission::count());

        $rapport = $response->getSession()->get('import_rapport');

        $this->assertStringContainsString('Plusieurs clients portent ce nom', $rapport);
    }

    public function test_invalid_file_type_is_rejected(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('missions.importer'), [
            'fichier' => UploadedFile::fake()->create('missions.txt', 10, 'text/plain'),
        ]);

        $response->assertSessionHasErrors('fichier');
        $this->assertSame(0, Mission::count());
    }

    public function test_ignored_columns_are_reported(): void
    {
        $user = User::factory()->create();
        Consultant::factory()->create(['email' => 'jean@example.com']);
        Client::factory()->create(['nom' => 'Acme']);
        Fournisseur::factory()->create(['nom' => 'Partner SARL']);

        $entetes = array_merge($this->entetes(), ['Commentaire interne']);

        $response = $this->importer($user, [
            ['jean@example.com', 'Jean Dupont', null, 'Acme', 'Partner SARL', 800, 40000, 'Régie', '05/01/2026', null, 30, null, 'ignoré'],
        ], $entetes);

        $response->assertSessionHas('success');

        $rapport = $response->getSession()->get('import_rapport');

        $this->assertStringContainsString('Commentaire interne', $rapport);
        $this->assertStringContainsString('Colonnes ignorées (1)', $rapport);
    }
}
