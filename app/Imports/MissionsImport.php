<?php

namespace App\Imports;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Lecture du fichier Excel des missions.
 *
 * Le parseur ne fait que normaliser les valeurs ; la résolution des
 * références (consultant, client, fournisseur) et l'écriture en base sont
 * assurées par MissionImportService.
 */
class MissionsImport implements ToCollection, WithCalculatedFormulas
{
    private const CHAMPS = [
        'consultant_email',
        'consultant_nom',
        'consultant_rib',
        'consultant_tel',
        'client_nom',
        'fournisseur_nom',
        'tjm',
        'prix_vente',
        'formule',
        'date_debut',
        'date_fin',
        'delai_paiement',
        'remarques',
    ];

    public array $lignes = [];

    public array $ignorees = [];

    public array $invalides = [];

    public int $lignesLues = 0;

    private bool $feuilleLue = false;

    private array $enTetes = [];

    public function collection(Collection $rows): void
    {
        // Seule la première feuille du classeur est exploitée.
        if ($this->feuilleLue) {
            return;
        }

        $this->feuilleLue = true;

        if ($rows->isEmpty()) {
            $this->invalides[] = [
                'ligne' => 1,
                'raison' => 'La feuille est vide.',
            ];

            return;
        }

        $this->extraireEnTetes($rows->first());

        if (empty($this->enTetes)) {
            $this->invalides[] = [
                'ligne' => 1,
                'raison' => 'Entêtes du fichier non reconnus.',
            ];

            return;
        }

        foreach ($rows as $index => $ligne) {
            if ($index === 0) {
                continue;
            }

            $brut = [];

            foreach (self::CHAMPS as $champ) {
                $colonne = $this->enTetes[$champ] ?? null;
                $brut[$champ] = $colonne !== null ? ($ligne[$colonne] ?? null) : null;
            }

            if ($this->ligneVide($brut)) {
                continue;
            }

            $this->lignesLues++;

            $this->lignes[] = [
                'ligne' => (int) $index + 1,
                'consultant_email' => $this->texteOuNull($brut['consultant_email']),
                'consultant_nom' => $this->texteOuNull($brut['consultant_nom']),
                'consultant_rib' => $this->texteOuNull($brut['consultant_rib']),
                'consultant_tel' => self::parseTelephone($brut['consultant_tel']),
                'client_nom' => $this->texteOuNull($brut['client_nom']),
                'fournisseur_nom' => $this->texteOuNull($brut['fournisseur_nom']),
                'tjm' => self::parseMontant($brut['tjm']),
                'tjm_brut' => $this->texte($brut['tjm']),
                'prix_vente' => self::parseMontant($brut['prix_vente']),
                'prix_vente_brut' => $this->texte($brut['prix_vente']),
                'formule' => $this->texteOuNull($brut['formule']),
                'date_debut' => self::parseDate($brut['date_debut']),
                'date_debut_brut' => $this->texte($brut['date_debut']),
                'date_fin' => self::parseDate($brut['date_fin']),
                'date_fin_brut' => $this->texte($brut['date_fin']),
                'delai_paiement' => self::parseDelai($brut['delai_paiement']),
                'remarques' => $this->texteOuNull($brut['remarques']),
            ];
        }
    }

    private function extraireEnTetes(Collection $entetes): void
    {
        foreach ($entetes as $index => $brut) {
            $entete = $this->normaliserEntete($brut);

            if ($entete === '') {
                continue;
            }

            $champ = match ($entete) {
                'email', 'e mail', 'mail' => 'consultant_email',
                'nom', 'nom consultant', 'nom du consultant' => 'consultant_nom',
                'rib' => 'consultant_rib',
                'telephone', 'tel', 'numero telephone', 'numero de telephone',
                'telephone consultant', 'telephone du consultant' => 'consultant_tel',
                'client', 'nom client' => 'client_nom',
                'fournisseur', 'nom fournisseur' => 'fournisseur_nom',
                'tjm' => 'tjm',
                'prix de vente', 'prix vente' => 'prix_vente',
                'taux' => 'formule',
                'date debut', 'date de debut' => 'date_debut',
                'date fin', 'date de fin' => 'date_fin',
                'delai paiement', 'delai de paiement' => 'delai_paiement',
                'remarques', 'remarque' => 'remarques',
                default => null,
            };

            if ($champ === null) {
                $this->ignorees[] = $this->texte($brut);

                continue;
            }

            if (! isset($this->enTetes[$champ])) {
                $this->enTetes[$champ] = $index;
            }
        }
    }

    private function normaliserEntete($valeur): string
    {
        $texte = mb_strtolower(trim((string) $valeur));
        $texte = Str::ascii($texte);
        $texte = (string) preg_replace('/[^a-z0-9]+/', ' ', $texte);

        return trim((string) preg_replace('/\s+/', ' ', $texte));
    }

    private function ligneVide(array $ligne): bool
    {
        foreach ($ligne as $valeur) {
            if ($valeur !== null && trim((string) $valeur) !== '') {
                return false;
            }
        }

        return true;
    }

    private function texte($valeur): string
    {
        return trim(str_replace("\n", ' ', (string) $valeur));
    }

    private function texteOuNull($valeur): ?string
    {
        $texte = $this->texte($valeur);

        return $texte === '' ? null : $texte;
    }

    /**
     * Normalise un numéro de téléphone (les cellules numériques Excel sont
     * converties sans notation scientifique ; les espaces sont compactés).
     */
    private static function parseTelephone($valeur): ?string
    {
        if ($valeur === null) {
            return null;
        }

        if (is_float($valeur)) {
            $valeur = floor($valeur) === $valeur ? (string) (int) $valeur : (string) $valeur;
        } elseif (is_int($valeur)) {
            $valeur = (string) $valeur;
        }

        $texte = trim(str_replace(["\n", "\r"], ' ', (string) $valeur));
        $texte = trim((string) preg_replace('/\s+/', ' ', $texte));

        return $texte === '' ? null : $texte;
    }

    private static function parseDelai($valeur): int|string|null
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }

        if (is_int($valeur)) {
            return $valeur;
        }

        if (is_float($valeur)) {
            return floor($valeur) === $valeur ? (int) $valeur : (string) $valeur;
        }

        $texte = trim((string) $valeur);

        if ($texte === '') {
            return null;
        }

        // Une valeur non entière est conservée telle quelle pour que le
        // service puisse la signaler comme invalide.
        return preg_match('/^-?\d+$/', $texte) === 1 ? (int) $texte : $texte;
    }

    /**
     * Convertit une valeur monétaire (espaces, virgules, symbole €) en float.
     */
    public static function parseMontant($valeur): ?float
    {
        if ($valeur === null) {
            return null;
        }

        $s = (string) preg_replace('/[^\d,.\-]/', '', str_replace(' ', '', (string) $valeur));

        if ($s === '' || $s === '-') {
            return null;
        }

        $virgules = substr_count($s, ',');
        $points = substr_count($s, '.');

        if ($virgules > 0 && $points > 0) {
            $s = str_replace(',', '', $s);
        } elseif ($virgules > 1) {
            $s = str_replace(',', '', $s);
        } elseif ($virgules === 1) {
            $decimales = strlen(substr($s, strrpos($s, ',') + 1));
            $s = $decimales === 3 ? str_replace(',', '', $s) : str_replace(',', '.', $s);
        }

        return (float) $s;
    }

    /**
     * Convertit une date Excel (série numérique ou chaîne) en Carbon.
     */
    public static function parseDate($valeur): ?Carbon
    {
        $s = trim((string) $valeur);

        if ($s === '' || $s === '-') {
            return null;
        }

        if (is_numeric($s)) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $s))->startOfDay();
        }

        foreach (['d/m/Y', 'm/d/Y', 'Y-m-d', 'd-m-Y'] as $format) {
            if (Carbon::hasFormat($s, $format)) {
                return Carbon::createFromFormat($format, $s)->startOfDay();
            }
        }

        try {
            return Carbon::parse($s)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
