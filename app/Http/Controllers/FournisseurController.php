<?php

// app/Http/Controllers/FournisseurController.php

namespace App\Http\Controllers;

use App\Http\Requests\FournisseurRequest;
use App\Models\Fournisseur;
use App\Support\PdfImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FournisseurController extends Controller
{
    public function __construct()
    {
        // $this->authorizeResource(Fournisseur::class, 'fournisseur');
    }

    public function index(Request $request)
    {
        $query = Fournisseur::query();

        if ($request->filled('search')) {
            $query->recherche($request->search);
        }

        if ($request->filled('statut')) {
            $request->statut == 'actif' ? $query->actif() : $query->inactif();
        }

        // Tri : colonnes autorisées uniquement.
        $colonnesTriables = ['nom', 'email', 'ice', 'taux', 'statut', 'created_at'];
        $sort = in_array($request->get('sort'), $colonnesTriables, true)
            ? $request->get('sort')
            : 'created_at';
        $direction = strtolower((string) $request->get('direction', 'desc')) === 'asc'
            ? 'asc'
            : 'desc';

        $fournisseurs = $query->orderBy($sort, $direction)->paginate(15)->withQueryString();

        return view('fournisseurs.index', compact('fournisseurs'));
    }

    public function create()
    {
        $fournisseur = new Fournisseur;

        return view('fournisseurs.create', compact('fournisseur'));
    }

    public function store(FournisseurRequest $request)
    {
        try {
            DB::beginTransaction();

            $fournisseur = Fournisseur::create($this->prepareFournisseurData($request));

            DB::commit();

            return redirect()
                ->route('fournisseurs.index')
                ->with('success', 'Fournisseur créé avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Erreur lors de la création du fournisseur : '.$e->getMessage());
        }
    }

    public function show(Fournisseur $fournisseur)
    {
        $fournisseur->load(['missions' => function ($query) {
            $query->with(['consultant', 'client'])
                ->orderBy('date_debut', 'desc')
                ->limit(10);
        }]);

        // Une seule requête par table (au lieu de 9 requêtes count()/sum()).
        $missionStats = $fournisseur->missions()
            ->selectRaw(
                'COUNT(*) AS total,
                 COALESCE(SUM(CASE WHEN date_fin IS NULL THEN 1 ELSE 0 END), 0) AS encours,
                 COALESCE(SUM(CASE WHEN date_fin IS NOT NULL THEN 1 ELSE 0 END), 0) AS terminees,
                 COALESCE(SUM(tjm * taux), 0) AS cout_total'
            )
            ->first();

        $factureStats = $fournisseur->factures()
            ->selectRaw(
                'COUNT(*) AS total,
                 COALESCE(SUM(CASE WHEN date_reglement IS NOT NULL THEN 1 ELSE 0 END), 0) AS reglees,
                 COALESCE(SUM(CASE WHEN date_reglement IS NULL THEN 1 ELSE 0 END), 0) AS impayees,
                 COALESCE(SUM(montant_ttc), 0) AS montant_total,
                 COALESCE(SUM(CASE WHEN date_reglement IS NOT NULL THEN montant_ttc ELSE 0 END), 0) AS montant_regle'
            )
            ->first();

        $stats = [
            'missions_total' => (int) $missionStats->total,
            'missions_encours' => (int) $missionStats->encours,
            'missions_terminees' => (int) $missionStats->terminees,
            'cout_total' => (float) $missionStats->cout_total,
            'factures_total' => (int) $factureStats->total,
            'factures_reglees' => (int) $factureStats->reglees,
            'factures_impayees' => (int) $factureStats->impayees,
            'factures_montant_total' => (float) $factureStats->montant_total,
            'factures_montant_regle' => (float) $factureStats->montant_regle,
        ];

        $missionsParAnnee = $fournisseur->missions()
            ->selectRaw('YEAR(date_debut) as annee, COUNT(*) as nb_missions, SUM(tjm * taux) as cout')
            ->groupByRaw('YEAR(date_debut)')
            ->orderBy('annee')
            ->get();

        $facturesParAnnee = $fournisseur->factures()
            ->selectRaw('YEAR(date_facture) as annee, COUNT(*) as nb_factures, SUM(montant_ttc) as montant_total')
            ->groupByRaw('YEAR(date_facture)')
            ->orderBy('annee')
            ->get();

        $annees = $missionsParAnnee->pluck('annee')->merge($facturesParAnnee->pluck('annee'))->unique()->sort()->values();

        $evolution = $annees->map(fn ($annee) => [
            'annee' => $annee,
            'nb_missions' => $missionsParAnnee->where('annee', $annee)->first()->nb_missions ?? 0,
            'cout' => $missionsParAnnee->where('annee', $annee)->first()->cout ?? 0,
            'nb_factures' => $facturesParAnnee->where('annee', $annee)->first()->nb_factures ?? 0,
            'montant_factures' => $facturesParAnnee->where('annee', $annee)->first()->montant_total ?? 0,
        ]);

        return view('fournisseurs.show', compact('fournisseur', 'stats', 'evolution'));
    }

    public function edit(Fournisseur $fournisseur)
    {
        return view('fournisseurs.edit', compact('fournisseur'));
    }

    public function update(FournisseurRequest $request, Fournisseur $fournisseur)
    {
        try {
            DB::beginTransaction();

            $fournisseur->update($this->prepareFournisseurData($request, $fournisseur));

            DB::commit();

            return redirect()
                ->route('fournisseurs.index', $this->filtresCourants($request))
                ->with('success', 'Fournisseur mis à jour avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Erreur lors de la mise à jour du fournisseur : '.$e->getMessage());
        }
    }

    public function destroy(Request $request, Fournisseur $fournisseur)
    {
        try {
            if ($fournisseur->missions()->exists()) {
                return redirect()
                    ->back()
                    ->with('error', 'Impossible de supprimer ce fournisseur car il est lié à des missions.');
            }

            DB::beginTransaction();

            $fournisseur->delete();

            foreach (['signature', 'logo'] as $champ) {
                if ($fournisseur->{$champ}) {
                    PdfImage::forget($fournisseur->{$champ});
                    Storage::disk('public')->delete($fournisseur->{$champ});
                }
            }

            DB::commit();

            return redirect()
                ->route('fournisseurs.index', $this->filtresCourants($request))
                ->with('success', 'Fournisseur supprimé avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->with('error', 'Erreur lors de la suppression du fournisseur : '.$e->getMessage());
        }
    }

    /**
     * Extrait les données validées en gérant l'upload des images :
     * nouveau fichier -> stockage + suppression de l'ancien,
     * aucun fichier -> conserve la valeur existante.
     */
    private function prepareFournisseurData(FournisseurRequest $request, ?Fournisseur $fournisseur = null): array
    {
        $data = $request->validated();

        foreach (['signature', 'logo'] as $champ) {
            if ($request->hasFile($champ)) {
                if ($fournisseur && $fournisseur->{$champ}) {
                    PdfImage::forget($fournisseur->{$champ});
                    Storage::disk('public')->delete($fournisseur->{$champ});
                }

                $data[$champ] = $request->file($champ)->store('fournisseurs', 'public');
            } else {
                unset($data[$champ]);
            }
        }

        return $data;
    }
}
