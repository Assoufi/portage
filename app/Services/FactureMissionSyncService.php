<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Rattache les factures sans mission à une mission compatible
 * (même fournisseur, client et consultant) selon la date de facture.
 *
 * Les 3 paliers de recherche sont fusionnés en un seul UPDATE :
 *  1. mission terminée couvrant la date de facture (date_debut <= date <= date_fin) ;
 *  2. mission terminée dont la date de fin est postérieure à la facture ;
 *  3. mission commencée avant la facture (y compris mission sans date de fin).
 * À palier égal, la mission avec le plus grand id est retenue.
 */
class FactureMissionSyncService
{
    public function synchroniser(): int
    {
        $requete = <<<'SQL'
UPDATE factures f
SET f.mission_id = (
    SELECT m.id
    FROM missions m
    WHERE m.fournisseur_id = f.fournisseur_id
      AND m.client_id = f.client_id
      AND m.consultant_id = f.consultant_id
      AND m.deleted_at IS NULL
      AND (
          (m.date_fin IS NOT NULL AND f.date_facture <= m.date_fin)
          OR f.date_facture >= m.date_debut
      )
    ORDER BY
      CASE
        WHEN m.date_fin IS NOT NULL
          AND f.date_facture >= m.date_debut
          AND f.date_facture <= m.date_fin THEN 1
        WHEN m.date_fin IS NOT NULL
          AND f.date_facture <= m.date_fin THEN 2
        ELSE 3
      END,
      m.id DESC
    LIMIT 1
)
WHERE f.mission_id IS NULL
  AND f.deleted_at IS NULL
  AND f.date_facture IS NOT NULL
  AND f.client_id IS NOT NULL
  AND f.consultant_id IS NOT NULL
  AND f.fournisseur_id IS NOT NULL
SQL;

        $rattachees = DB::transaction(fn () => DB::update($requete));

        if ($rattachees > 0) {
            Cache::forget('factures.stats');
        }

        return $rattachees;
    }
}
