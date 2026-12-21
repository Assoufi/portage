<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Rattache les factures sans mission à une mission compatible
 * (même fournisseur, client et consultant) selon la date de facture.
 *
 * Paliers (le plus petit gagne, puis le plus grand id) :
 *  1. mission terminée couvrant la date de facture ;
 *  2. mission terminée dont la date de fin est postérieure à la facture ;
 *  3. mission commencée avant la facture (y compris sans date de fin).
 *
 * Index requis : missions (fournisseur_id, client_id, consultant_id, deleted_at).
 */
class FactureMissionSyncService
{
    private const TAILLE_LOT = 5000;

    private const REQUETE = <<<'SQL'
UPDATE factures f
SET f.mission_id = (
    SELECT m.id
    FROM missions m
    WHERE m.fournisseur_id = f.fournisseur_id
      AND m.client_id = f.client_id
      AND m.consultant_id = f.consultant_id
      AND m.deleted_at IS NULL
      AND (f.date_facture <= m.date_fin OR f.date_facture >= m.date_debut)
    ORDER BY
      CASE
        WHEN f.date_facture >= m.date_debut AND f.date_facture <= m.date_fin THEN 1
        WHEN f.date_facture <= m.date_fin THEN 2
        ELSE 3
      END,
      m.id DESC
    LIMIT 1
)
WHERE f.id BETWEEN ? AND ?
  AND f.mission_id IS NULL
  AND f.deleted_at IS NULL
  AND f.date_facture IS NOT NULL
  AND f.client_id IS NOT NULL
  AND f.consultant_id IS NOT NULL
  AND f.fournisseur_id IS NOT NULL
SQL;

    public function synchroniser(): int
    {
        $candidates = DB::table('factures')
            ->whereNull('mission_id')
            ->whereNull('deleted_at')
            ->whereNotNull('date_facture')
            ->whereNotNull('client_id')
            ->whereNotNull('consultant_id')
            ->whereNotNull('fournisseur_id');

        $min = (clone $candidates)->min('id');
        $max = (clone $candidates)->max('id');

        if ($min === null) {
            return 0;
        }

        $rattachees = 0;

        for ($debut = (int) $min; $debut <= (int) $max; $debut += self::TAILLE_LOT) {
            $rattachees += DB::update(self::REQUETE, [$debut, $debut + self::TAILLE_LOT - 1]);
        }

        if ($rattachees > 0) {
            Cache::forget('factures.stats');
        }

        return $rattachees;
    }
}