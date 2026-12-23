<?php

namespace App\Services;

use App\Imports\MissionsImport;
use App\Models\Client;
use App\Models\Consultant;
use App\Models\Fournisseur;
use App\Models\Mission;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Import des missions depuis un fichier Excel déjà lu par MissionsImport.
 *
 * - Une mission existante (même consultant, même client, même date de début)
 *   est mise à jour ; les cellules vides n'écrasent jamais les valeurs en base.
 * - La résolution des références est déléguée à MissionReferenceResolver.
 */
class MissionImportService
{
    private const MONTANT_MAX = 99999999.99;

    public function __construct(
        private readonly MissionReferenceResolver $resolver
    ) {}

    public function importer(MissionsImport $import): array
    {
        // Chargement unique des référentiels en mémoire.
        $consultants = $this->resolver->indexerConsultants();
        $clients = $this->resolver->indexerClients();
        $fournisseurs = $this->resolver->indexerFournisseurs();

        $details = [];
        $creees = 0;
        $misesAJour = 0;
        $idsMisesAJour = [];
        $invalides = 0;

        foreach ($import->invalides as $invalide) {
            $invalides++;
            $details[] = $this->detail(
                $invalide['ligne'] ?? null,
                null,
                'invalide',
                $invalide['raison'] ?? 'Ligne invalide.'
            );
        }

        foreach ($import->lignes as $ligne) {
            $numero = $ligne['ligne'] ?? null;
            $nom = $ligne['client_nom'] ?? $ligne['consultant_email'] ?? null;
            $erreurs = $this->valider($ligne);

            if ($erreurs !== []) {
                $invalides++;
                $details[] = $this->detail($numero, $nom, 'invalide', implode(' ', $erreurs));

                continue;
            }

            try {
                $resultat = DB::transaction(function () use ($ligne, $consultants, $clients, $fournisseurs) {
                    [$consultant, $consultantCree] = $this->resolver->resoudreConsultant($ligne, $consultants);
                    [$client, $clientCree] = $this->resolver->resoudreClient($ligne, $clients);
                    $fournisseur = $this->resolver->resoudreFournisseur($ligne, $fournisseurs);

                    $enregistrement = $this->enregistrerMission($ligne, $consultant, $client, $fournisseur);

                    return [
                        'statut' => $enregistrement['statut'],
                        'mission_id' => $enregistrement['mission_id'],
                        'consultant' => $consultant,
                        'consultant_cree' => $consultantCree,
                        'client' => $client,
                        'client_cree' => $clientCree,
                    ];
                });
            } catch (Throwable $e) {
                $invalides++;
                $details[] = $this->detail($numero, $nom, 'invalide', $e->getMessage());

                continue;
            }

            // Mise à jour des caches uniquement après validation de la transaction.
            if ($resultat['consultant_cree']) {
                $consultants[$this->resolver->cleEmail($resultat['consultant']->email)] = $resultat['consultant'];
            }

            if ($resultat['client_cree']) {
                $clients[$this->resolver->cleNom($resultat['client']->nom)][] = $resultat['client'];
            }

            if ($resultat['statut'] === 'creee') {
                $creees++;
                $message = 'Mission créée.';
            } else {
                $misesAJour++;
                $idsMisesAJour[] = $resultat['mission_id'];
                $message = 'Mission mise à jour.';
            }

            $details[] = $this->detail($numero, $nom, $resultat['statut'], $message, $resultat['mission_id']);
        }

        return [
            'lignes' => $import->lignesLues,
            'creees' => $creees,
            'mises_a_jour' => $misesAJour,
            'ids_mises_a_jour' => $idsMisesAJour,
            'ignorees' => count($import->ignorees),
            'invalides' => $invalides,
            'details' => $details,
            'colonnes_ignorees' => $import->ignorees,
        ];
    }

    private function valider(array $ligne): array
    {
        $erreurs = [];

        if (($ligne['consultant_email'] ?? null) === null) {
            $erreurs[] = "L'email du consultant est obligatoire.";
        }

        if (($ligne['client_nom'] ?? null) === null) {
            $erreurs[] = 'Le client est obligatoire.';
        } elseif (mb_strlen($ligne['client_nom']) > 50) {
            $erreurs[] = 'Le nom du client ne doit pas dépasser 50 caractères.';
        }

        if (($ligne['fournisseur_nom'] ?? null) === null) {
            $erreurs[] = 'Le fournisseur est obligatoire.';
        }

        if (($ligne['date_debut_brut'] ?? '') === '') {
            $erreurs[] = 'La date de début est obligatoire.';
        } elseif (($ligne['date_debut'] ?? null) === null) {
            $erreurs[] = 'La date de début est invalide.';
        }

        if (($ligne['date_fin_brut'] ?? '') !== '' && ($ligne['date_fin'] ?? null) === null) {
            $erreurs[] = 'La date de fin est invalide.';
        }

        if (($ligne['date_debut'] ?? null) && ($ligne['date_fin'] ?? null)
            && $ligne['date_fin']->lt($ligne['date_debut'])) {
            $erreurs[] = 'La date de fin doit être postérieure ou égale à la date de début.';
        }

        if (($ligne['tjm_brut'] ?? '') !== '' && ($ligne['tjm'] ?? null) === null) {
            $erreurs[] = 'Le TJM est invalide.';
        } elseif (($ligne['tjm'] ?? null) !== null
            && ($ligne['tjm'] < 0 || $ligne['tjm'] > self::MONTANT_MAX)) {
            $erreurs[] = 'Le TJM doit être un montant positif valide.';
        }

        if (($ligne['prix_vente_brut'] ?? '') !== '' && ($ligne['prix_vente'] ?? null) === null) {
            $erreurs[] = 'Le prix de vente est invalide.';
        } elseif (($ligne['prix_vente'] ?? null) !== null
            && ($ligne['prix_vente'] < 0 || $ligne['prix_vente'] > self::MONTANT_MAX)) {
            $erreurs[] = 'Le prix de vente doit être un montant positif valide.';
        }

        if (($ligne['formule'] ?? null) !== null && mb_strlen($ligne['formule']) > 50) {
            $erreurs[] = 'Le taux (formule) ne doit pas dépasser 50 caractères.';
        }

        if (($ligne['consultant_tel'] ?? null) !== null && mb_strlen($ligne['consultant_tel']) > 20) {
            $erreurs[] = 'Le téléphone du consultant ne doit pas dépasser 20 caractères.';
        }

        $delai = $ligne['delai_paiement'] ?? null;

        if ($delai !== null && ! is_int($delai)) {
            $erreurs[] = 'Le délai de paiement doit être un nombre entier.';
        } elseif (is_int($delai) && ($delai < 0 || $delai > 365)) {
            $erreurs[] = 'Le délai de paiement doit être compris entre 0 et 365 jours.';
        }

        if (($ligne['remarques'] ?? null) !== null && mb_strlen($ligne['remarques']) > 5000) {
            $erreurs[] = 'Les remarques ne doivent pas dépasser 5000 caractères.';
        }

        return $erreurs;
    }

    private function enregistrerMission(
        array $ligne,
        Consultant $consultant,
        Client $client,
        Fournisseur $fournisseur
    ): array {
        $existantes = Mission::where('consultant_id', $consultant->id)
            ->where('client_id', $client->id)
            ->where('fournisseur_id', $fournisseur->id)
            ->get();

        // Plusieurs missions peuvent exister pour le même consultant, client
        // et fournisseur : la date de début de la ligne Excel identifie celle
        // à mettre à jour.
        if ($existantes->count() > 1) {
            $existantes = $existantes
                ->filter(fn (Mission $mission) => $mission->date_debut?->isSameDay($ligne['date_debut']))
                ->values();

            // S'il reste de vrais doublons, on départage avec les autres
            // valeurs renseignées dans la ligne Excel.
            if ($existantes->count() > 1) {
                $existantes = $this->departagerMissions($existantes, $ligne);
            }
        }

        $mission = $existantes->first();

        if ($mission !== null && $mission->date_debut?->isSameDay($ligne['date_debut'])) {
            $mission->update($this->donnees($ligne, $consultant, $client, $fournisseur, false));

            return ['statut' => 'mise_a_jour', 'mission_id' => $mission->id];
        }

        $mission = Mission::create($this->donnees($ligne, $consultant, $client, $fournisseur, true));

        return ['statut' => 'creee', 'mission_id' => $mission->id];
    }

    private function departagerMissions($missions, array $ligne)
    {
        $criteres = [];

        if (($ligne['formule'] ?? null) !== null) {
            $criteres['formule'] = $ligne['formule'];
        }

        if (($ligne['tjm_brut'] ?? '') !== '') {
            $criteres['tjm'] = (float) $ligne['tjm'];
        }

        if (($ligne['prix_vente_brut'] ?? '') !== '') {
            $criteres['prix_vente'] = (float) $ligne['prix_vente'];
        }

        if (($ligne['date_fin_brut'] ?? '') !== '') {
            $criteres['date_fin'] = $ligne['date_fin']?->toDateString();
        }

        if (($ligne['delai_paiement'] ?? null) !== null) {
            $criteres['delai_paiement'] = $ligne['delai_paiement'];
        }

        if (($ligne['remarques'] ?? null) !== null) {
            $criteres['remarques'] = $ligne['remarques'];
        }

        return $missions->sort(function (Mission $a, Mission $b) use ($criteres) {
            return [
                $this->scoreCorrespondance($b, $criteres),
                $a->id,
            ] <=> [
                $this->scoreCorrespondance($a, $criteres),
                $b->id,
            ];
        })->values();
    }

    private function scoreCorrespondance(Mission $mission, array $criteres): int
    {
        $score = 0;

        foreach ($criteres as $champ => $valeur) {
            if ($champ === 'date_fin') {
                if ($mission->date_fin?->toDateString() === $valeur) {
                    $score++;
                }
            } elseif (in_array($champ, ['tjm', 'prix_vente'], true)) {
                if ($mission->{$champ} !== null
                    && abs((float) $mission->{$champ} - (float) $valeur) < 0.001) {
                    $score++;
                }
            } elseif ((string) $mission->{$champ} === (string) $valeur) {
                $score++;
            }
        }

        return $score;
    }

    private function donnees(
        array $ligne,
        Consultant $consultant,
        Client $client,
        Fournisseur $fournisseur,
        bool $creation
    ): array {
        $donnees = [
            'consultant_id' => $consultant->id,
            'client_id' => $client->id,
            'fournisseur_id' => $fournisseur->id,
        ];

        if ($creation) {
            return $donnees + [
                'formule' => $ligne['formule'],
                'tjm' => $ligne['tjm'] ?? 0,
                'prix_vente' => $ligne['prix_vente'] ?? 0,
                'date_debut' => $ligne['date_debut']->toDateString(),
                'date_fin' => $ligne['date_fin']?->toDateString(),
                'delai_paiement' => $ligne['delai_paiement'] ?? 30,
                'remarques' => $ligne['remarques'],
            ];
        }

        // Mise à jour : seules les cellules renseignées écrasent l'existant.
        if (($ligne['formule'] ?? null) !== null) {
            $donnees['formule'] = $ligne['formule'];
        }

        if (($ligne['tjm_brut'] ?? '') !== '') {
            $donnees['tjm'] = $ligne['tjm'] ?? 0;
        }

        if (($ligne['prix_vente_brut'] ?? '') !== '') {
            $donnees['prix_vente'] = $ligne['prix_vente'] ?? 0;
        }

        if (($ligne['date_fin_brut'] ?? '') !== '') {
            $donnees['date_fin'] = $ligne['date_fin']?->toDateString();
        }

        if (($ligne['delai_paiement'] ?? null) !== null) {
            $donnees['delai_paiement'] = $ligne['delai_paiement'];
        }

        if (($ligne['remarques'] ?? null) !== null) {
            $donnees['remarques'] = $ligne['remarques'];
        }

        return $donnees;
    }

    private function detail($ligne, $nom, string $statut, string $message, ?int $missionId = null): array
    {
        return [
            'ligne' => $ligne,
            'nom' => $nom,
            'statut' => $statut,
            'message' => $message,
            'mission_id' => $missionId,
        ];
    }
}
