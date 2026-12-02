<?php

namespace App\Services;

use App\Models\Facture;
use App\Models\Livraison;
use App\Support\NumeroRetry;
use Illuminate\Support\Facades\DB;

class LivraisonService
{
    public function createLivraison(array $data): Livraison
    {
        return DB::transaction(function () use ($data) {
            if (empty($data['numero_bl'])) {
                $data['numero_bl'] = Livraison::genererNumeroBl();
            }

            $livraison = Livraison::create($data);

            return $livraison->fresh();
        });
    }

    public function updateLivraison(Livraison $livraison, array $data): Livraison
    {
        return DB::transaction(function () use ($livraison, $data) {
            $livraison->update($data);

            return $livraison->fresh();
        });
    }

    public function deleteLivraison(Livraison $livraison): void
    {
        DB::transaction(function () use ($livraison) {
            $livraison->delete();
        });
    }

    /**
     * Génère un bon de livraison pour chaque facture sélectionnée n'en ayant pas.
     * Les factures déjà livrées (y compris BL supprimés, car la contrainte UNIQUE
     * porte sur facture_id) sont ignorées et signalées dans le rapport.
     *
     * @param  array<int, int|string>  $factureIds
     * @return array{crees: int, ignores_existants: int, erreurs: array<int, array<string, mixed>>}
     */
    public function genererEnMasse(array $factureIds, ?string $dateBl = null): array
    {
        $rapport = [
            'crees' => 0,
            'ignores_existants' => 0,
            'erreurs' => [],
        ];

        $factures = Facture::query()
            ->whereIn('id', $factureIds)
            ->get(['id', 'numero_facture', 'date_facture']);

        $existants = array_flip(
            Livraison::withTrashed()
                ->whereIn('facture_id', $factures->pluck('id'))
                ->pluck('facture_id')
                ->all()
        );

        foreach ($factures as $facture) {
            if (isset($existants[$facture->id])) {
                $rapport['ignores_existants']++;

                continue;
            }

            try {
                DB::transaction(function () use ($facture, $dateBl) {
                    NumeroRetry::sauvegarder(
                        fn () => Livraison::genererNumeroBl(),
                        fn (string $numero) => Livraison::create([
                            'facture_id' => $facture->id,
                            'numero_bl' => $numero,
                            'date_bl' => $dateBl ?? $facture->date_facture ?? now(),
                            'statut' => true,
                        ])
                    );
                });

                $rapport['crees']++;
            } catch (\Throwable $e) {
                $rapport['erreurs'][] = [
                    'facture_id' => $facture->id,
                    'numero_facture' => $facture->numero_facture,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return $rapport;
    }

    public function getStats(): array
    {
        $totalLivraisons = Livraison::count();
        $livraisonsActives = Livraison::where('statut', true)->count();
        $livraisonsMoisCourant = Livraison::whereMonth('date_bl', now()->month)
            ->whereYear('date_bl', now()->year)
            ->count();
        $facturesLivrees = Livraison::distinct()->count('facture_id');

        return compact('totalLivraisons', 'livraisonsActives', 'livraisonsMoisCourant', 'facturesLivrees');
    }
}
