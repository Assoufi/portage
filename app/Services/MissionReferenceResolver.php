<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Consultant;
use App\Models\Fournisseur;
use RuntimeException;

/**
 * Résout les références d'une ligne d'import de mission.
 *
 * Le consultant est rapproché par email, le client et le fournisseur par nom.
 * Un consultant ou un client manquant est créé ; un fournisseur manquant
 * (ou ambigu, ou inactif) lève une exception afin que la ligne soit rejetée.
 */
class MissionReferenceResolver
{
    /**
     * @return array<string, Consultant> indexé par email normalisé
     */
    public function indexerConsultants(): array
    {
        $index = [];

        foreach (Consultant::withTrashed()->get() as $consultant) {
            $cle = $this->cleEmail($consultant->email);

            if ($cle !== '') {
                $index[$cle] = $consultant;
            }
        }

        return $index;
    }

    /**
     * @return array<string, array<int, Client>> indexé par nom normalisé
     */
    public function indexerClients(): array
    {
        $index = [];

        foreach (Client::withTrashed()->get() as $client) {
            $index[$this->cleNom($client->nom)][] = $client;
        }

        return $index;
    }

    /**
     * @return array<string, array<int, Fournisseur>> indexé par nom normalisé
     */
    public function indexerFournisseurs(): array
    {
        $index = [];

        foreach (Fournisseur::all() as $fournisseur) {
            $index[$this->cleNom($fournisseur->nom)][] = $fournisseur;
        }

        return $index;
    }

    /**
     * @param  array<string, Consultant>  $parEmail
     * @return array{0: Consultant, 1: bool} [consultant, créé]
     */
    public function resoudreConsultant(array $ligne, array $parEmail): array
    {
        $cle = $this->cleEmail($ligne['consultant_email']);

        if (isset($parEmail[$cle])) {
            $consultant = $parEmail[$cle];

            if ($consultant->trashed()) {
                $consultant->restore();
            }

            // La colonne téléphone du fichier met à jour le consultant existant
            // lorsqu'elle est renseignée.
            $tel = $ligne['consultant_tel'] ?? null;

            if ($tel !== null && $tel !== $consultant->tel) {
                $consultant->update(['tel' => $tel]);
            }

            return [$consultant, false];
        }

        if (($ligne['consultant_nom'] ?? null) === null) {
            throw new RuntimeException(
                "Nom du consultant manquant pour l'email « ".$ligne['consultant_email'].' ».'
            );
        }

        $consultant = Consultant::create([
            'nom' => $ligne['consultant_nom'],
            'email' => $ligne['consultant_email'],
            'rib' => $ligne['consultant_rib'],
            // La colonne tel est NOT NULL sans valeur par défaut.
            'tel' => $ligne['consultant_tel'] ?? '',
            'statut' => true,
        ]);

        return [$consultant, true];
    }

    /**
     * @param  array<string, array<int, Client>>  $parNom
     * @return array{0: Client, 1: bool} [client, créé]
     */
    public function resoudreClient(array $ligne, array $parNom): array
    {
        $candidats = $parNom[$this->cleNom($ligne['client_nom'])] ?? [];

        if (count($candidats) > 1) {
            throw new RuntimeException(
                'Plusieurs clients portent ce nom ; la ligne ne peut pas être rapprochée.'
            );
        }

        if (count($candidats) === 1) {
            $client = $candidats[0];

            if ($client->trashed()) {
                $client->restore();
            }

            return [$client, false];
        }

        $client = Client::create([
            'nom' => $ligne['client_nom'],
            // La colonne adresse est NOT NULL : on reprend le nom par défaut.
            'adresse' => $ligne['client_nom'],
            'statut' => true,
        ]);

        return [$client, true];
    }

    /**
     * @param  array<string, array<int, Fournisseur>>  $parNom
     */
    public function resoudreFournisseur(array $ligne, array $parNom): Fournisseur
    {
        $candidats = $parNom[$this->cleNom($ligne['fournisseur_nom'])] ?? [];

        if (count($candidats) === 0) {
            throw new RuntimeException(
                'Fournisseur introuvable : « '.$ligne['fournisseur_nom'].' ».'
            );
        }

        if (count($candidats) > 1) {
            throw new RuntimeException(
                'Plusieurs fournisseurs portent ce nom ; la ligne ne peut pas être rapprochée.'
            );
        }

        $fournisseur = $candidats[0];

        if (! $fournisseur->statut) {
            throw new RuntimeException(
                'Fournisseur inactif : « '.$ligne['fournisseur_nom'].' ».'
            );
        }

        return $fournisseur;
    }

    public function cleNom(?string $nom): string
    {
        $nom = mb_strtolower(trim((string) $nom));

        return trim((string) preg_replace('/\s+/u', ' ', $nom));
    }

    public function cleEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }
}
