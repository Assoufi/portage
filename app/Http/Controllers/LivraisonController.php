<?php

namespace App\Http\Controllers;

use App\Http\Requests\LivraisonGenerationRequest;
use App\Http\Requests\LivraisonRequest;
use App\Models\Client;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\Livraison;
use App\Services\LivraisonService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LivraisonController extends Controller
{
    public function __construct(
        private readonly LivraisonService $livraisonService
    ) {}

    public function index(Request $request)
    {
        $livraisons = $this->buildIndexQuery($request)
            ->with([
                'facture:id,numero_facture,client_id,fournisseur_id,montant_ttc',
                'facture.client:id,nom',
                'facture.fournisseur:id,nom',
            ])
            ->paginate(15)
            ->withQueryString();

        $stats = $this->livraisonService->getStats();
        $clients = Client::actif()->orderBy('nom')->get(['id', 'nom']);
        $factures = Facture::orderBy('numero_facture')->get(['id', 'numero_facture']);

        return view('livraisons.index', compact('livraisons', 'stats', 'clients', 'factures'));
    }

    private function buildIndexQuery(Request $request): Builder
    {
        $query = Livraison::query();

        if ($request->filled('facture_id')) {
            $query->parFacture($request->facture_id);
        }

        if ($request->filled('client_id')) {
            $query->whereHas('facture', fn ($q) => $q->where('client_id', $request->client_id));
        }

        if ($request->filled('numero_facture')) {
            $numeros = collect(preg_split('/[,;]+/', (string) $request->numero_facture))
                ->map(fn ($numero) => trim($numero))
                ->filter(fn ($numero) => $numero !== '')
                ->values();

            if ($numeros->isNotEmpty()) {
                $query->whereHas('facture', function ($q) use ($numeros) {
                    $q->where(function ($sub) use ($numeros) {
                        foreach ($numeros as $numero) {
                            $sub->orWhere('numero_facture', 'LIKE', '%'.$numero.'%');
                        }
                    });
                });
            }
        }

        if ($request->filled('statut')) {
            $query->where('statut', $request->statut === '1' || $request->statut === 'actif');
        }

        if ($request->filled('date_debut')) {
            $query->where('date_bl', '>=', $request->date_debut);
        }

        if ($request->filled('date_fin')) {
            $query->where('date_bl', '<=', $request->date_fin);
        }

        if ($request->filled('recherche')) {
            $query->recherche($request->recherche);
        }

        $colonnesTriables = ['numero_bl', 'date_bl', 'created_at', 'id'];
        $sort = in_array($request->get('sort'), $colonnesTriables, true)
            ? $request->get('sort')
            : 'date_bl';
        $direction = strtolower((string) $request->get('direction', 'desc')) === 'asc'
            ? 'asc'
            : 'desc';

        $query->orderBy($sort, $direction)->orderBy('id', 'desc');

        return $query;
    }

    public function generation(Request $request)
    {
        $factures = $this->buildGenerationQuery($request)
            ->paginate(20)
            ->withQueryString();

        $clients = Client::actif()->orderBy('nom')->get(['id', 'nom']);
        $fournisseurs = Fournisseur::actif()->orderBy('nom')->get(['id', 'nom']);
        $rapport = session('generation_rapport');

        return view('livraisons.generation', compact('factures', 'clients', 'fournisseurs', 'rapport'));
    }

    private function buildGenerationQuery(Request $request): Builder
    {
        $query = Facture::query()
            ->select(['id', 'numero_facture', 'client_id', 'fournisseur_id', 'date_facture', 'montant_ttc'])
            ->with(['client:id,nom', 'fournisseur:id,nom']);

        if ($request->filled('client_id')) {
            $query->parClient($request->client_id);
        }

        if ($request->filled('fournisseur_id')) {
            $query->parFournisseur($request->fournisseur_id);
        }

        if ($request->filled('date_debut')) {
            $query->where('date_facture', '>=', $request->date_debut);
        }

        if ($request->filled('date_fin')) {
            $query->where('date_facture', '<=', $request->date_fin);
        }

        $periode = (string) $request->get('periode');
        if (preg_match('/^\d{4}-\d{2}$/', $periode)) {
            $debut = Carbon::createFromFormat('Y-m', $periode)->startOfMonth();
            $query->parPeriode($debut->toDateString(), $debut->copy()->endOfMonth()->toDateString());
        }

        if ($request->filled('recherche')) {
            $query->recherche($request->recherche);
        }

        if ($request->get('livraison') === 'sans_bl') {
            $query->whereDoesntHave('livraisons', fn ($q) => $q->withTrashed());
        } elseif ($request->get('livraison') === 'avec_bl') {
            $query->whereHas('livraisons', fn ($q) => $q->withTrashed());
        }

        // withTrashed : un BL supprimé occupe toujours la contrainte UNIQUE facture_id.
        $query->withExists(['livraisons' => fn ($q) => $q->withTrashed()]);

        return $query->orderBy('date_facture', 'desc')->orderBy('id', 'desc');
    }

    public function genererEnMasse(LivraisonGenerationRequest $request)
    {
        $validated = $request->validated();

        $rapport = $this->livraisonService->genererEnMasse(
            $validated['facture_ids'],
            $validated['date_bl'] ?? null
        );

        $message = $rapport['crees'].' bon(s) de livraison créé(s).';

        if ($rapport['ignores_existants'] > 0) {
            $message .= ' '.$rapport['ignores_existants'].' facture(s) ignorée(s) (bon de livraison déjà existant).';
        }

        if (count($rapport['erreurs']) > 0) {
            $message .= ' '.count($rapport['erreurs']).' erreur(s) lors de la génération.';
        }

        return redirect()
            ->route('livraisons.generation')
            ->with('success', $message)
            ->with('generation_rapport', $rapport);
    }

    public function create(Request $request)
    {
        $livraison = new Livraison;
        $numero = Livraison::genererNumeroBl();

        $factureSelectionnee = $request->filled('facture_id')
            ? Facture::with('client')->find($request->facture_id)
            : null;

        if ($factureSelectionnee) {
            // Pré-remplit la facture et reprend sa date (modifiable dans le formulaire).
            $livraison->facture_id = $factureSelectionnee->id;
            $livraison->date_bl = $factureSelectionnee->date_facture ?? now();
        } else {
            $livraison->date_bl = now();
        }

        return view('livraisons.create', array_merge(
            compact('livraison', 'numero', 'factureSelectionnee'),
            $this->formData()
        ));
    }

    public function store(LivraisonRequest $request)
    {
        try {
            $livraison = $this->livraisonService->createLivraison($request->validated());

            return redirect()
                ->route('livraisons.show', $livraison)
                ->with('success', 'Bon de livraison créé avec succès.');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Erreur lors de la création du bon de livraison : '.$e->getMessage());
        }
    }

    public function show(Livraison $livraison)
    {
        $livraison->load(['facture.client', 'facture.fournisseur', 'facture.details']);

        return view('livraisons.show', compact('livraison'));
    }

    public function edit(Livraison $livraison)
    {
        $livraison->load('facture.client');

        return view('livraisons.edit', array_merge(
            compact('livraison'),
            $this->formData($livraison)
        ));
    }

    public function update(LivraisonRequest $request, Livraison $livraison)
    {
        try {
            $this->livraisonService->updateLivraison($livraison, $request->validated());

            return redirect()
                ->route('livraisons.index', $this->filtresCourants($request))
                ->with('success', 'Bon de livraison mis à jour avec succès.');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Erreur lors de la mise à jour du bon de livraison : '.$e->getMessage());
        }
    }

    public function destroy(Request $request, Livraison $livraison)
    {
        try {
            $this->livraisonService->deleteLivraison($livraison);

            return redirect()
                ->route('livraisons.index', $this->filtresCourants($request))
                ->with('success', 'Bon de livraison supprimé avec succès.');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', 'Erreur lors de la suppression du bon de livraison : '.$e->getMessage());
        }
    }

    public function pdf(Livraison $livraison)
    {
        $livraison->load(['facture.client', 'facture.fournisseur', 'facture.details']);

        $facture = $livraison->facture;
        $client = $facture?->client;
        $fournisseur = $facture?->fournisseur;

        $pdf = Pdf::loadView('livraisons.pdf', compact('livraison', 'facture', 'client', 'fournisseur'))
            ->setPaper('a4');

        return $pdf->stream($livraison->nomFichierPdf());
    }

    /**
     * Données communes aux formulaires de création et d'édition.
     * Seules les factures sans bon de livraison sont proposées (relation 1:1).
     */
    private function formData(?Livraison $livraison = null): array
    {
        $factures = Facture::with('client:id,nom')
            // withTrashed : un BL supprimé occupe toujours la contrainte UNIQUE facture_id.
            ->whereDoesntHave('livraisons', fn ($q) => $q->withTrashed())
            ->when($livraison?->facture_id, fn ($q) => $q->orWhere('id', $livraison->facture_id))
            ->orderBy('numero_facture')
            ->get(['id', 'numero_facture', 'client_id', 'date_facture', 'montant_ttc']);

        return compact('factures');
    }
}
