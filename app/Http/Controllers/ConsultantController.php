<?php

// app/Http/Controllers/ConsultantController.php

namespace App\Http\Controllers;

use App\Enums\ModePaiement;
use App\Http\Requests\ConsultantRequest;
use App\Models\Consultant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConsultantController extends Controller
{
    public function __construct() {}

    /**
     * Affiche la liste des consultants
     */
    public function index(Request $request)
    {
        $query = Consultant::query();

        // Filtre de recherche
        if ($request->filled('search')) {
            $query->recherche($request->search);
        }

        // Filtre par statut
        if ($request->filled('statut')) {
            $request->statut == 'actif' ? $query->actif() : $query->inactif();
        }

        // Tri : colonnes autorisées uniquement.
        $colonnesTriables = ['nom', 'cin', 'email', 'tel', 'statut', 'created_at'];
        $sort = in_array($request->get('sort'), $colonnesTriables, true)
            ? $request->get('sort')
            : 'created_at';
        $direction = strtolower((string) $request->get('direction', 'desc')) === 'asc'
            ? 'asc'
            : 'desc';

        $consultants = $query->orderBy($sort, $direction)->paginate(15)->withQueryString();

        return view('consultants.index', compact('consultants'));
    }

    /**
     * Affiche le formulaire de création
     */
    public function create()
    {
        $consultant = new Consultant;
        $modesPaiement = ModePaiement::cases();

        return view('consultants.create', compact('consultant', 'modesPaiement'));
    }

    /**
     * Enregistre un nouveau consultant
     */
    public function store(ConsultantRequest $request)
    {
        try {
            DB::beginTransaction();

            $consultant = Consultant::create($request->validated());

            DB::commit();

            return redirect()
                ->route('consultants.index')
                ->with('success', 'Consultant créé avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Erreur lors de la création du consultant : '.$e->getMessage());
        }
    }

    /**
     * Affiche les détails d'un consultant
     */
    public function show(Consultant $consultant)
    {
        $consultant->load(['missions' => function ($query) {
            $query->with(['client', 'fournisseur'])
                ->orderBy('date_debut', 'desc')
                ->limit(10);
        }]);

        // Une seule requête par table (au lieu de 9 requêtes count()/sum()).
        $missionStats = $consultant->missions()
            ->selectRaw(
                'COUNT(*) AS total,
                 COALESCE(SUM(CASE WHEN date_fin IS NULL THEN 1 ELSE 0 END), 0) AS encours,
                 COALESCE(SUM(CASE WHEN date_fin IS NOT NULL THEN 1 ELSE 0 END), 0) AS terminees,
                 COALESCE(SUM(prix_vente), 0) AS ca_total'
            )
            ->first();

        $factureStats = $consultant->factures()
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
            'ca_total' => (float) $missionStats->ca_total,
            'factures_total' => (int) $factureStats->total,
            'factures_reglees' => (int) $factureStats->reglees,
            'factures_impayees' => (int) $factureStats->impayees,
            'factures_montant_total' => (float) $factureStats->montant_total,
            'factures_montant_regle' => (float) $factureStats->montant_regle,
        ];

        return view('consultants.show', compact('consultant', 'stats'));
    }

    /**
     * Affiche le formulaire d'édition
     */
    public function edit(Consultant $consultant)
    {
        $modesPaiement = ModePaiement::cases();

        return view('consultants.edit', compact('consultant', 'modesPaiement'));
    }

    /**
     * Met à jour un consultant
     */
    public function update(ConsultantRequest $request, Consultant $consultant)
    {
        try {
            DB::beginTransaction();

            $consultant->update($request->validated());

            DB::commit();

            return redirect()
                ->route('consultants.index', $this->filtresCourants($request))
                ->with('success', 'Consultant mis à jour avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Erreur lors de la mise à jour du consultant : '.$e->getMessage());
        }
    }

    /**
     * Supprime un consultant (soft delete)
     */
    public function destroy(Request $request, Consultant $consultant)
    {
        try {
            // Vérifier si le consultant a des missions
            if ($consultant->missions()->exists()) {
                return redirect()
                    ->back()
                    ->with('error', 'Impossible de supprimer ce consultant car il est lié à des missions.');
            }

            DB::beginTransaction();

            $consultant->delete();

            DB::commit();

            return redirect()
                ->route('consultants.index', $this->filtresCourants($request))
                ->with('success', 'Consultant supprimé avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->with('error', 'Erreur lors de la suppression du consultant : '.$e->getMessage());
        }
    }

    /**
     * Exporte la liste des consultants
     */
    public function export(Request $request)
    {
        $consultants = Consultant::query()
            ->when($request->filled('search'), fn ($q) => $q->recherche($request->search))
            ->get();

        // Logique d'export CSV/Excel à implémenter
        return response()->json($consultants);
    }

    /**
     * Recherche AJAX pour l'autocomplétion
     */
    public function search(Request $request)
    {
        $query = $request->get('q', '');

        $consultants = Consultant::actif()
            ->when($query, fn ($q) => $q->recherche($query))
            ->orderBy('nom')
            ->limit(10)
            ->get(['id', 'nom', 'cin', 'fonction', 'email']);

        return response()->json($consultants);
    }
}
