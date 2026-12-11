<?php

namespace App\Console\Commands;

use App\Imports\FacturesImport;
use App\Models\Client;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Services\FactureRattachementService;
use App\Services\FactureService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class ImportFacturesCommand extends Command
{
    protected $signature = 'factures:importer
                            {--file=Factures.xlsx : Fichier Excel relatif a storage/app}
                            {--execute : Appliquer les ecritures en base}';

    protected $description = "Importe les factures d'un fichier Excel (factures + lignes de detail)";

    private array $clientsRef = [];

    private array $clientsModeles = [];

    private array $fournisseursRef = [];

    private array $numerosSimules = [];

    public function handle(FactureService $service, FactureRattachementService $rattachement): int
    {
        $chemin = storage_path('app/'.$this->option('file'));

        if (! is_file($chemin)) {
            $this->error("Fichier introuvable : {$chemin}");

            return 1;
        }

        if (! \Schema::hasColumn('factures', 'periode')) {
            $this->error("Colonne 'factures.periode' absente de la base : import impossible.");

            return 1;
        }

        $import = new FacturesImport;
        Excel::import($import, $chemin);

        $execute = (bool) $this->option('execute');

        $this->info($execute
            ? '=== IMPORT factures : exécution réelle ==='
            : '=== IMPORT factures : simulation (utiliser --execute pour appliquer) ===');
        $this->line(sprintf(
            '%d ligne(s) de données | %d ligne(s) invalide(s) | %d facture(s) à importer',
            $import->lignesLues,
            count($import->invalides),
            count($import->factures)
        ));

        foreach ($import->invalides as $e) {
            $this->warn("  Ligne {$e['ligne']} : {$e['raison']}");
        }

        if (empty($import->factures)) {
            $this->warn('Rien à importer.');

            return 0;
        }

        $this->clientsRef = [];
        $this->clientsModeles = [];
        $this->fournisseursRef = [];
        $this->numerosSimules = [];

        $rapport = [
            'importees' => [],
            'ecartsTva' => [],
            'doublons' => [],
            'echecs' => [],
            'rattachement' => null,
        ];

        $idsImportes = [];
        $lignesSimulees = [];

        if ($execute) {
            DB::beginTransaction();
        }

        try {
            foreach ($import->factures as $factureExcel) {
                try {
                    $resultat = $this->importerFacture($factureExcel, $service, $execute, $rapport);

                    if ($resultat !== null) {
                        $rapport['importees'][] = $resultat;

                        if ($execute && ($resultat['id'] ?? '-') !== '-') {
                            $idsImportes[] = (int) $resultat['id'];
                        }

                        if (! $execute) {
                            $lignesSimulees[] = $resultat;
                        }
                    }
                } catch (\Throwable $e) {
                    $rapport['echecs'][] = sprintf(
                        'Ligne %s (%s / %s) : %s',
                        $factureExcel['ligne'],
                        $factureExcel['client'],
                        $factureExcel['fournisseur'],
                        $e->getMessage()
                    );
                }
            }

            $rapport['rattachement'] = $this->rattacherFactures(
                $rattachement,
                $idsImportes,
                $lignesSimulees,
                $execute,
                $rapport
            );

            if ($execute) {
                DB::commit();
            }
        } catch (\Throwable $e) {
            if ($execute) {
                DB::rollBack();
            }

            $this->error('Import interrompu (rollback complet) : '.$e->getMessage());
            $this->reporter($rapport);

            return 1;
        }

        $this->reporter($rapport);

        return 0;
    }

    /**
     * Rattache les factures créées à un consultant puis à une mission.
     * Un échec est journalisé et reporté, mais ne remet pas en cause l'import :
     * les factures déjà créées sont conservées et validées par le commit.
     */
    private function rattacherFactures(
        FactureRattachementService $service,
        array $idsImportes,
        array $lignesSimulees,
        bool $execute,
        array &$rapport
    ): array {
        try {
            return $execute
                ? $service->rattacher($idsImportes)
                : $service->previsualiser($lignesSimulees);
        } catch (\Throwable $e) {
            Log::error('ImportFactures.rattachement_echec', [
                'execute' => $execute,
                'factures' => count($idsImportes),
                'error' => $e->getMessage(),
            ]);

            $rapport['echecs'][] = 'Rattachement consultants/missions : '.$e->getMessage();

            return [
                'consultants' => 0,
                'missions' => 0,
                'non_rattachees' => [],
                'ambigus' => [],
                'erreur' => $e->getMessage(),
            ];
        }
    }

    private function importerFacture(array $f, FactureService $service, bool $execute, array &$rapport): ?array
    {
        if ($f['date'] === null) {
            $rapport['echecs'][] = "Ligne {$f['ligne']} : date de facture absente ou invalide ('{$f['dateBrut']}')";

            return null;
        }

        $client = $this->resoudreClient($f, $execute);
        $fournisseur = $this->resoudreFournisseur($f['fournisseur'], $execute);
        $numeroExplicite = trim((string) ($f['numero_facture'] ?? ''));

        $totalHt = round(collect($f['lignes'])->sum(fn ($d) => $d['quantite'] * $d['prix_unitaire']), 2);
        $taux = (float) $client['tva'];
        $ttcCalcule = round($totalHt * (1 + $taux / 100), 2);
        $excelTtc = round(collect($f['lignes'])->sum(fn ($d) => $d['montant_ttc'] ?? ($d['quantite'] * $d['prix_unitaire'])), 2);

        if (abs($ttcCalcule - $excelTtc) > 0.02) {
            $rapport['ecartsTva'][] = sprintf(
                '%s (%s / %s) : taux client %s %% => TTC calculé %s ≠ TTC Excel %s',
                $f['groupe'] !== '' ? "Groupe {$f['groupe']}" : "Ligne {$f['ligne']}",
                $client['nom'],
                $fournisseur['nom'],
                number_format($taux, 2, ',', ' '),
                number_format($ttcCalcule, 2, ',', ' '),
                number_format($excelTtc, 2, ',', ' ')
            );
        }

        if ($numeroExplicite !== '' && $fournisseur['id'] !== null) {
            $doublon = Facture::withTrashed()
                ->where('fournisseur_id', $fournisseur['id'])
                ->where('numero_facture', $numeroExplicite)
                ->first();

            if ($doublon) {
                $rapport['doublons'][] = sprintf(
                    'Ligne %s (%s / %s) : facture %s (id %s) déjà en base (numéro identique)',
                    $f['ligne'],
                    $client['nom'],
                    $fournisseur['nom'],
                    $doublon->numero_facture,
                    $doublon->id
                );

                return null;
            }
        }

        $echeance = $f['date']->copy()->addDays($client['delai_paiement'] ?? 60)->toDateString();

        if (! $execute) {
            return [
                'numero' => $numeroExplicite !== ''
                    ? $numeroExplicite
                    : $this->numeroSimule($fournisseur).' (prévisionnel)',
                'id' => '-',
                'client' => $client['nom'].($client['nouveau'] ? ' [NOUVEAU]' : ''),
                'fournisseur' => $fournisseur['nom'].($fournisseur['nouveau'] ? ' [NOUVEAU]' : ''),
                'date' => $f['date']->format('d/m/Y'),
                'periode' => $f['periode']?->format('m/Y') ?: '-',
                'echeance' => $f['date']->copy()->addDays($client['delai_paiement'] ?? 60)->format('d/m/Y'),
                'total_ht' => $totalHt,
                'montant_ttc' => $ttcCalcule,
                'ligne' => $f['ligne'],
                'beneficiaire' => $f['beneficiaire'] !== '' ? $f['beneficiaire'] : null,
                'client_id' => $client['id'],
                'fournisseur_id' => $fournisseur['id'],
                'date_facture' => $f['date']->toDateString(),
            ];
        }

        $facture = $service->createFacture([
            'fournisseur_id' => $fournisseur['id'],
            'client_id' => $client['id'],
            'numero_facture' => $numeroExplicite,
            'total_ht' => $totalHt,
            'taux_tva' => $taux,
            'montant_ttc' => $ttcCalcule,
            'date_facture' => $f['date']->toDateString(),
            'date_echeance' => $echeance,
            'date_reception' => now()->toDateString(),
            'date_paiement' => $f['paiement_fournisseur']?->toDateString(),
            'date_reglement' => $f['date_paiement_ben']?->toDateString(),
            'reference_reglement' => $f['reference_ben'] !== '' ? $f['reference_ben'] : null,
            'beneficiaire' => $f['beneficiaire'] !== '' ? $f['beneficiaire'] : null,
            'periode' => $f['periode']?->toDateString(),
            'statut' => true,
            'details' => array_map(fn ($d) => [
                'designation' => $d['designation'],
                'quantite' => $d['quantite'],
                'prix_unitaire' => $d['prix_unitaire'],
            ], $f['lignes']),
        ]);

        return [
            'numero' => $facture->numero_facture,
            'id' => $facture->id,
            'client' => $client['nom'].($client['nouveau'] ? ' [NOUVEAU]' : ''),
            'fournisseur' => $fournisseur['nom'].($fournisseur['nouveau'] ? ' [NOUVEAU]' : ''),
            'date' => $f['date']->format('d/m/Y'),
            'total_ht' => $facture->total_ht,
            'montant_ttc' => $facture->montant_ttc,
            'ligne' => $f['ligne'],
            'beneficiaire' => $f['beneficiaire'] !== '' ? $f['beneficiaire'] : null,
            'client_id' => $client['id'],
            'fournisseur_id' => $fournisseur['id'],
            'date_facture' => $f['date']->toDateString(),
        ];
    }

    private function resoudreClient(array $f, bool $execute): array
    {
        $cle = 'client:'.mb_strtolower(trim($f['client']));

        if (isset($this->clientsRef[$cle])) {
            if (isset($this->clientsModeles[$cle])) {
                $this->mettreAJourClient($this->clientsModeles[$cle], $f, $execute);
            }

            return $this->clientsRef[$cle];
        }

        $client = Client::withTrashed()
            ->whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower(trim($f['client']))])
            ->first();

        if ($client) {
            if ($execute && $client->trashed()) {
                $client->restore();
            }

            $this->mettreAJourClient($client, $f, $execute);
            $this->clientsModeles[$cle] = $client;

            return $this->clientsRef[$cle] = [
                'id' => $client->id,
                'nom' => $client->nom,
                'nouveau' => false,
                'tva' => (float) $client->tva,
                'delai_paiement' => $client->delai_paiement,
                'devise' => $client->devise,
            ];
        }

        $doc = $f['lignes'][0];
        $tvaDerivee = $this->deriverTva($doc['montant_ttc'], $doc['quantite'], $doc['prix_unitaire']);
        $nomBd = mb_substr(trim($f['client']), 0, 50);

        if (! $execute) {
            return $this->clientsRef[$cle] = [
                'id' => null,
                'nom' => $nomBd,
                'nouveau' => true,
                'tva' => $tvaDerivee,
                'delai_paiement' => null,
                'devise' => str_contains($f['devise'], '€') ? 'EUR' : 'MAD',
            ];
        }

        $client = Client::create([
            'nom' => $nomBd,
            'adresse' => $nomBd,
            'tva' => $tvaDerivee,
            'devise' => str_contains($f['devise'], '€') ? 'EUR' : 'MAD',
            ...$this->champsClientDepuisLigne($f),
        ]);

        $this->clientsModeles[$cle] = $client;

        return $this->clientsRef[$cle] = [
            'id' => $client->id,
            'nom' => $client->nom,
            'nouveau' => true,
            'tva' => (float) $client->tva,
            'delai_paiement' => null,
            'devise' => $client->devise,
        ];
    }

    /**
     * Champs client à renseigner depuis une ligne Excel (périodicité, livraison, contact).
     * Les valeurs vides ne sont pas renvoyées : elles ne doivent pas écraser l'existant.
     */
    private function champsClientDepuisLigne(array $f): array
    {
        $champs = [];

        $periodicite = $this->normaliserPeriodicite($f['periodicite'] ?? '');
        if ($periodicite !== null) {
            $champs['periodicite'] = $periodicite;
        }

        $livraison = $this->parseLivraison($f['livraison'] ?? '');
        if ($livraison !== []) {
            $champs['mode_livraison'] = $livraison;
        }

        $contact = $this->parseContact($f['contact'] ?? '');
        if ($contact['telephone'] !== null) {
            $champs['telephone'] = $contact['telephone'];
        }
        if ($contact['notifyto'] !== null) {
            $champs['notifyto'] = $contact['notifyto'];
        }
        if ($contact['notifycc'] !== null) {
            $champs['notifycc'] = $contact['notifycc'];
        }

        return $champs;
    }

    private function mettreAJourClient(Client $client, array $f, bool $execute): void
    {
        if (! $execute) {
            return;
        }

        $champs = $this->champsClientDepuisLigne($f);
        unset($champs['mode_livraison']);

        $client->fill($champs);

        if ($client->isDirty()) {
            $client->save();
        }
    }

    private function normaliserPeriodicite(string $valeur): ?string
    {
        $valeur = trim($valeur);

        if ($valeur === '') {
            return null;
        }

        $normalise = Str::ascii(mb_strtolower($valeur));

        if (str_contains($normalise, 'mensu')) {
            return 'Mensuelle';
        }

        if (str_contains($normalise, 'occas')) {
            return 'Occasionnelle';
        }

        return mb_substr($valeur, 0, 50);
    }

    private function parseLivraison(string $valeur): array
    {
        $modes = [];

        foreach (preg_split('/[;,]+/', $valeur) ?: [] as $mode) {
            $mode = trim($mode);

            if ($mode !== '' && ! in_array($mode, $modes, true)) {
                $modes[] = mb_substr($mode, 0, 50);
            }
        }

        return $modes;
    }

    /**
     * Analyse le champ Contact : « email;email;téléphone » -> notifyto (1er email),
     * notifycc (emails suivants) et telephone.
     */
    private function parseContact(string $valeur): array
    {
        $telephone = null;
        $emails = [];

        foreach (preg_split('/[;\n]+/', $valeur) ?: [] as $token) {
            $token = trim($token);

            if ($token === '') {
                continue;
            }

            if (filter_var($token, FILTER_VALIDATE_EMAIL)) {
                if (! in_array($token, $emails, true)) {
                    $emails[] = $token;
                }
            } elseif ($telephone === null && preg_match('/\d/', $token)) {
                $telephone = $token;
            }
        }

        return [
            'telephone' => $telephone !== null ? mb_substr($telephone, 0, 20) : null,
            'notifyto' => $emails !== [] ? mb_substr($emails[0], 0, 250) : null,
            'notifycc' => count($emails) > 1 ? mb_substr(implode(';', array_slice($emails, 1)), 0, 250) : null,
        ];
    }

    private function resoudreFournisseur(string $nomExcel, bool $execute): array
    {
        $cle = 'fournisseur:'.mb_strtolower(trim($nomExcel));

        if (isset($this->fournisseursRef[$cle])) {
            return $this->fournisseursRef[$cle];
        }

        $fournisseur = Fournisseur::withTrashed()
            ->whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower(trim($nomExcel))])
            ->first();

        if ($fournisseur) {
            if ($execute && $fournisseur->trashed()) {
                $fournisseur->restore();
            }

            return $this->fournisseursRef[$cle] = [
                'id' => $fournisseur->id,
                'nom' => $fournisseur->nom,
                'nouveau' => false,
            ];
        }

        $nomBd = mb_substr(trim($nomExcel), 0, 50);

        if (! $execute) {
            return $this->fournisseursRef[$cle] = ['id' => null, 'nom' => $nomBd, 'nouveau' => true];
        }

        $fournisseur = Fournisseur::create(['nom' => $nomBd, 'ice' => $this->genererIceAuto()]);

        return $this->fournisseursRef[$cle] = [
            'id' => $fournisseur->id,
            'nom' => $fournisseur->nom,
            'nouveau' => true,
        ];
    }

    private function deriverTva(?float $ttcExcel, float $quantite, float $prixUnitaire): float
    {
        if ($ttcExcel === null) {
            return 20.0;
        }

        $ht = round($quantite * $prixUnitaire, 2);

        if (abs($ttcExcel - $ht) <= 0.02) {
            return 0.0;
        }

        return 20.0;
    }

    private function genererIceAuto(): string
    {
        for ($n = 1; $n < 1000000; $n++) {
            $ice = 'AUTO'.str_pad((string) $n, 11, '0', STR_PAD_LEFT);

            if (! Fournisseur::withTrashed()->where('ice', $ice)->exists()) {
                return $ice;
            }
        }

        throw new \RuntimeException('Impossible de générer un ICE placeholder unique');
    }

    private function numeroSimule(array $fournisseur): string
    {
        $cle = $fournisseur['nouveau'] ? 'nouveau:'.$fournisseur['nom'] : 'id:'.$fournisseur['id'];

        if (! isset($this->numerosSimules[$cle])) {
            $this->numerosSimules[$cle] = $fournisseur['nouveau']
                ? date('Y').'-000'
                : Facture::genererNumeroFacturePourFournisseur($fournisseur['id']);
        }

        $parts = explode('-', $this->numerosSimules[$cle]);
        $annee = (int) $parts[0];
        $sequence = (int) ($parts[1] ?? 0);
        $this->numerosSimules[$cle] = $annee.'-'.str_pad((string) ($sequence + 1), 3, '0', STR_PAD_LEFT);

        return $this->numerosSimules[$cle];
    }

    private function reporterRattachement(?array $rattachement): void
    {
        if ($rattachement === null) {
            return;
        }

        $this->line('');
        $this->info('--- Rattachement consultants / missions ---');
        $this->line(sprintf(
            '%d facture(s) rattachée(s) à un consultant | %d rattachée(s) à une mission',
            $rattachement['consultants'] ?? 0,
            $rattachement['missions'] ?? 0
        ));

        if (! empty($rattachement['ambigus'])) {
            $this->warn('  Noms de consultants ambigus (id le plus petit retenu) : '
                .implode(', ', array_slice($rattachement['ambigus'], 0, 20)));
        }

        $nonRattachees = $rattachement['non_rattachees'] ?? [];

        if ($nonRattachees) {
            $this->warn(sprintf('  %d facture(s) non rattachée(s) :', count($nonRattachees)));

            foreach (array_slice($nonRattachees, 0, 50) as $nonRattachee) {
                $identifiant = isset($nonRattachee['ligne']) && $nonRattachee['ligne'] !== null
                    ? "Ligne {$nonRattachee['ligne']}"
                    : (isset($nonRattachee['id']) ? "Facture #{$nonRattachee['id']}" : 'Ligne inconnue');

                $this->line(sprintf(
                    '    %s : %s (%s)',
                    $identifiant,
                    $nonRattachee['raison'] ?? 'raison inconnue',
                    $nonRattachee['beneficiaire'] ?? 'bénéficiaire absent'
                ));
            }

            if (count($nonRattachees) > 50) {
                $this->line('    ...');
            }
        }

        if (isset($rattachement['erreur'])) {
            $this->error('  Échec du rattachement : '.$rattachement['erreur']);
        }
    }

    private function reporter(array $rapport): void
    {
        $this->line('');
        $this->info('--- Factures '.($rapport['importees'] ? 'prévues / importées' : '').' ---');

        foreach ($rapport['importees'] as $f) {
            $this->line(sprintf(
                'N° %s (id %s) | %s | %s / %s | HT %s | TTC %s',
                $f['numero'],
                $f['id'],
                $f['date'],
                $f['client'],
                $f['fournisseur'],
                number_format($f['total_ht'], 2, ',', ' '),
                number_format($f['montant_ttc'], 2, ',', ' ')
            ));
        }

        if ($rapport['doublons']) {
            $this->line('');
            $this->warn('--- Doublons ignorés ---');
            foreach ($rapport['doublons'] as $d) {
                $this->line($d);
            }
        }

        if ($rapport['ecartsTva']) {
            $this->line('');
            $this->warn('--- Écarts TTC / TVA (à vérifier) ---');
            foreach ($rapport['ecartsTva'] as $e) {
                $this->line($e);
            }
        }

        $this->reporterRattachement($rapport['rattachement'] ?? null);

        $clientsNouveaux = array_values(array_filter($this->clientsRef, fn ($c) => $c['nouveau']));
        $fournisseursNouveaux = array_values(array_filter($this->fournisseursRef, fn ($fr) => $fr['nouveau']));

        if ($clientsNouveaux) {
            $this->line('');
            $this->info('--- Clients créés automatiquement (à compléter) ---');

            foreach ($clientsNouveaux as $c) {
                $this->line(sprintf('%s | TVA %s %% | devise %s', $c['nom'], number_format($c['tva'], 2), $c['devise']));
            }
        }

        if ($fournisseursNouveaux) {
            $this->line('');
            $this->info('--- Fournisseurs créés automatiquement (ICE placeholder à compléter) ---');

            foreach ($fournisseursNouveaux as $fr) {
                $this->line($fr['nom']);
            }
        }

        if ($rapport['echecs']) {
            $this->line('');
            $this->error('--- Échecs ---');

            foreach ($rapport['echecs'] as $e) {
                $this->line($e);
            }
        }
    }
}
