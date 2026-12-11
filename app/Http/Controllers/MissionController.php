<?php

// app/Http/Controllers/MissionController.php

namespace App\Http\Controllers;

use App\Http\Requests\MissionRequest;
use App\Imports\MissionsImport;
use App\Models\Client;
use App\Models\Consultant;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\Mission;
use App\Models\Paiement;
use App\Services\MissionImportService;
use App\Support\MissionImportReport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class MissionController extends Controller
{
    // Pas de constructeur avec authorizeResource pour l'instant

    public function index(Request $request)
    {
        $query = Mission::with([
            'consultant' => fn ($q) => $q->withTrashed(),
            'client' => fn ($q) => $q->withTrashed(),
            'fournisseur' => fn ($q) => $q->withTrashed(),
        ]);

        // Recherche générale multi-champs
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('consultant', fn ($q) => $q->recherche($search))
                    ->orWhereHas('client', fn ($q) => $q->recherche($search))
                    ->orWhereHas('fournisseur', fn ($q) => $q->recherche($search))
                    ->orWhere('titre', 'LIKE', "%{$search}%")
                    ->orWhere('formule', 'LIKE', "%{$search}%");
            });
        }

        // Filtre par consultant (via ID ou nom)
        if ($request->filled('consultant_id')) {
            $query->parConsultant($request->consultant_id);
        } elseif ($request->filled('consultant_nom')) {
            $query->whereHas('consultant', fn ($q) => $q->where('nom', 'LIKE', "%{$request->consultant_nom}%"));
        }

        if ($request->filled('client_id')) {
            $query->parClient($request->client_id);
        }

        if ($request->filled('fournisseur_id')) {
            $query->where('fournisseur_id', $request->fournisseur_id);
        }

        if ($request->filled('statut')) {
            switch ($request->statut) {
                case 'encours':
                    $query->enCours();
                    break;
                case 'terminees':
                    $query->terminees();
                    break;
            }
        }

        if ($request->filled('date_debut') && $request->filled('date_fin')) {
            $query->parPeriode($request->date_debut, $request->date_fin);
        }

        // Tri : colonnes autorisées uniquement.
        $colonnesTriables = [
            'consultant_id', 'client_id', 'fournisseur_id', 'titre', 'formule',
            'tjm', 'prix_vente', 'date_debut', 'date_fin', 'created_at',
        ];
        $sort = in_array($request->get('sort'), $colonnesTriables, true)
            ? $request->get('sort')
            : 'date_debut';
        $direction = strtolower((string) $request->get('direction', 'desc')) === 'asc'
            ? 'asc'
            : 'desc';

        $missions = $query->orderBy($sort, $direction)->paginate(15)->withQueryString();

        // Uniquement les consultants/clients/fournisseurs ayant des missions en cours
        $consultants = Consultant::whereHas('missions', fn ($q) => $q->enCours())->orderBy('nom')->get(['id', 'nom']);
        $clients = Client::whereHas('missions', fn ($q) => $q->enCours())->orderBy('nom')->get(['id', 'nom']);
        $fournisseurs = Fournisseur::whereHas('missions', fn ($q) => $q->enCours())->orderBy('nom')->get(['id', 'nom']);

        return view('missions.index', compact('missions', 'consultants', 'clients', 'fournisseurs'));
    }

    /**
     * Importe les missions depuis un fichier Excel.
     */
    public function importer(Request $request)
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        try {
            $request->validate([
                'fichier' => 'required|file|mimes:xlsx,xls|max:20480',
            ]);
        } catch (ValidationException $e) {
            return redirect()->route('missions.index')
                ->withErrors($e->errors())
                ->with('error', 'Import Excel : '.($e->errors()['fichier'][0] ?? 'fichier invalide (xlsx/xls, 20 Mo max).'));
        }

        $nom = null;

        try {
            $fichier = $request->file('fichier');
            $nomOriginal = preg_replace('/[\\\\\/:*?"<>|]/', '_', $fichier->getClientOriginalName());
            $nom = now()->format('Ymd_His').'_'.$nomOriginal;

            $enregistre = Storage::disk('local')->putFileAs('imports/missions', $fichier, $nom);

            if ($enregistre === false) {
                throw new \RuntimeException("Impossible d'enregistrer le fichier importé.");
            }

            $chemin = Storage::disk('local')->path('imports/missions/'.$nom);

            $import = new MissionsImport;
            Excel::import($import, $chemin);

            $service = app(MissionImportService::class);
            $rapport = $service->importer($import);
            $texte = MissionImportReport::format($rapport);
            $success = $rapport['invalides'] === 0;

            return redirect()->route('missions.index')
                ->with('import_rapport', $texte)
                ->with('import_fichier', $nom)
                ->with($success ? 'success' : 'error', $success
                    ? 'Import Excel exécuté - rapport détaillé ci-dessous.'
                    : 'Import Excel terminé avec des erreurs - rapport détaillé ci-dessous.');
        } catch (Throwable $e) {
            return redirect()->route('missions.index')
                ->with('import_rapport', "Rapport d'import des missions\n\nErreur : ".$e->getMessage())
                ->with('import_fichier', $nom)
                ->with('error', 'Import Excel interrompu - voir le rapport ci-dessous.');
        }
    }

    public function create(Request $request)
    {
        $mission = new Mission;
        $clone = null;

        if ($request->filled('clone')) {
            $missionSource = Mission::find($request->integer('clone'));

            if ($missionSource) {
                $clone = $missionSource->only([
                    'consultant_id', 'client_id', 'fournisseur_id', 'titre',
                    'formule', 'taux', 'tjm', 'prix_vente', 'delai_paiement', 'remarques',
                ]);
                $clone['date_debut'] = $missionSource->date_debut->format('Y-m-d');
                $clone['date_fin'] = $missionSource->date_fin?->format('Y-m-d');
            }
        }

        $consultants = Consultant::actif()->orderBy('nom')->get();
        $clients = Client::actif()->orderBy('nom')->get();
        $fournisseurs = Fournisseur::orderBy('nom')->get();

        return view('missions.create', compact('mission', 'consultants', 'clients', 'fournisseurs', 'clone'));
    }

    public function dupliquer(Mission $mission)
    {
        return redirect()->route('missions.create', ['clone' => $mission->id]);
    }

    public function store(MissionRequest $request)
    {
        try {
            DB::beginTransaction();

            $mission = Mission::create($request->validated());

            DB::commit();

            return redirect()
                ->route('missions.index')
                ->with('success', 'Mission créée avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Erreur lors de la création de la mission : '.$e->getMessage());
        }
    }

    public function show(Mission $mission)
    {
        $mission->load(['consultant', 'client', 'fournisseur']);

        $duree = $mission->duree;
        $coutTotal = $mission->tjm * $mission->taux;
        $marge = $mission->prix_vente - $coutTotal;
        $margePourcentage = $coutTotal > 0 ? ($marge / $coutTotal) * 100 : 0;

        return view('missions.show', compact('mission', 'duree', 'coutTotal', 'marge', 'margePourcentage'));
    }

    public function edit(Mission $mission)
    {
        $consultants = Consultant::actif()->orderBy('nom')->get();
        $clients = Client::actif()->orderBy('email')->get();
        $fournisseurs = Fournisseur::orderBy('nom')->get();

        return view('missions.edit', compact('mission', 'consultants', 'clients', 'fournisseurs'));
    }

    public function update(MissionRequest $request, Mission $mission)
    {
        try {
            DB::beginTransaction();

            $mission->update($request->validated());

            DB::commit();

            return redirect()
                ->route('missions.index', $this->filtresCourants($request))
                ->with('success', 'Mission mise à jour avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Erreur lors de la mise à jour de la mission : '.$e->getMessage());
        }
    }

    public function destroy(Request $request, Mission $mission)
    {
        try {
            DB::beginTransaction();

            $mission->delete();

            DB::commit();

            return redirect()
                ->route('missions.index', $this->filtresCourants($request))
                ->with('success', 'Mission supprimée avec succès.');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()
                ->back()
                ->with('error', 'Erreur lors de la suppression de la mission : '.$e->getMessage());
        }
    }

    public function calculatePrixVente(Request $request)
    {
        $tjm = floatval($request->tjm);
        $taux = floatval($request->taux);
        $margeSouhaitee = floatval($request->marge_souhaitee ?? 20);

        $coutTotal = $tjm * $taux;
        $prixVenteSuggere = $coutTotal * (1 + $margeSouhaitee / 100);

        return response()->json([
            'cout_total' => $coutTotal,
            'prix_vente_suggere' => round($prixVenteSuggere, 2),
            'marge' => round($prixVenteSuggere - $coutTotal, 2),
        ]);
    }

    public function dashboard(Request $request)
    {
        $periode = (int) $request->input('periode', 12);
        if (! in_array($periode, [3, 6, 12], true)) {
            $periode = 12;
        }

        $now = Carbon::now();
        $debutMoisCourant = $now->copy()->startOfMonth();
        $finMoisCourant = $now->copy()->endOfMonth();
        $debutMoisPrecedent = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $finMoisPrecedent = $now->copy()->subMonthNoOverflow()->endOfMonth();

        $pourcentageEvolution = function (float $actuel, float $precedent): ?float {
            if ($precedent <= 0) {
                return $actuel > 0 ? 100.0 : null;
            }

            return round((($actuel - $precedent) / $precedent) * 100, 1);
        };

        // Chiffre d'affaires facturé (TTC) et réellement encaissé
        $caFactureTotal = (float) Facture::sum('montant_ttc');
        $caEncaisseTotal = (float) Paiement::sum('montant_recu');

        $caFactureMois = (float) Facture::whereBetween('date_facture', [$debutMoisCourant, $finMoisCourant])->sum('montant_ttc');
        $caFactureMoisPrecedent = (float) Facture::whereBetween('date_facture', [$debutMoisPrecedent, $finMoisPrecedent])->sum('montant_ttc');

        $caEncaisseMois = (float) Paiement::whereBetween('date_paiement', [$debutMoisCourant, $finMoisCourant])->sum('montant_recu');
        $caEncaisseMoisPrecedent = (float) Paiement::whereBetween('date_paiement', [$debutMoisPrecedent, $finMoisPrecedent])->sum('montant_recu');

        $totalMissions = Mission::count();
        $missionsEncours = Mission::enCours()->count();
        $missionsTerminees = Mission::terminees()->count();
        $missionsMois = Mission::whereBetween('date_debut', [$debutMoisCourant, $finMoisCourant])->count();
        $missionsMoisPrecedent = Mission::whereBetween('date_debut', [$debutMoisPrecedent, $finMoisPrecedent])->count();

        $consultantsActifs = Consultant::whereHas('missions', fn ($q) => $q->enCours())->count();
        $prestationsNonDeclarees = Mission::enCours()->whereNull('date_fin')->count();

        $stats = [
            'ca_facture' => $caFactureTotal,
            'ca_encaisse' => $caEncaisseTotal,
            'ca_facture_mois' => $caFactureMois,
            'ca_encaisse_mois' => $caEncaisseMois,
            'evolution_facture' => $pourcentageEvolution($caFactureMois, $caFactureMoisPrecedent),
            'evolution_encaisse' => $pourcentageEvolution($caEncaisseMois, $caEncaisseMoisPrecedent),
            'total_missions' => $totalMissions,
            'missions_encours' => $missionsEncours,
            'missions_terminees' => $missionsTerminees,
            'missions_mois' => $missionsMois,
            'evolution_missions' => $pourcentageEvolution($missionsMois, $missionsMoisPrecedent),
            'consultants_actifs' => $consultantsActifs,
            'clients' => Client::count(),
            'fournisseurs' => Fournisseur::actif()->count(),
            'prestations_non_declarees' => $prestationsNonDeclarees,
            'taux_encaissement' => $caFactureTotal > 0 ? round(($caEncaisseTotal / $caFactureTotal) * 100, 1) : 0.0,
        ];

        // Évolution mensuelle (facturé vs encaissé) sur la période choisie
        $debutEvolution = $now->copy()->subMonths($periode - 1)->startOfMonth();

        $factureParMois = Facture::selectRaw("DATE_FORMAT(date_facture, '%Y-%m') as mois, SUM(montant_ttc) as total, COUNT(*) as nb")
            ->where('date_facture', '>=', $debutEvolution)
            ->groupBy('mois')
            ->get()
            ->keyBy('mois');

        $encaisseParMois = Paiement::selectRaw("DATE_FORMAT(date_paiement, '%Y-%m') as mois, SUM(montant_recu) as total")
            ->where('date_paiement', '>=', $debutEvolution)
            ->groupBy('mois')
            ->pluck('total', 'mois');

        $moisCourts = [1 => 'Jan', 2 => 'Fév', 3 => 'Mar', 4 => 'Avr', 5 => 'Mai', 6 => 'Juin', 7 => 'Juil', 8 => 'Août', 9 => 'Sept', 10 => 'Oct', 11 => 'Nov', 12 => 'Déc'];

        $evolution = collect(range(0, $periode - 1))->map(function (int $i) use ($periode, $now, $factureParMois, $encaisseParMois, $moisCourts) {
            $mois = $now->copy()->subMonths($periode - 1 - $i);
            $cle = $mois->format('Y-m');

            return [
                'label' => $moisCourts[(int) $mois->format('n')].' '.$mois->format('y'),
                'facture' => round((float) ($factureParMois[$cle]?->total ?? 0), 2),
                'encaisse' => round((float) ($encaisseParMois[$cle] ?? 0), 2),
                'nb_factures' => (int) ($factureParMois[$cle]?->nb ?? 0),
            ];
        })->values();

        // Top clients par chiffre d'affaires facturé
        $topClients = Facture::query()
            ->selectRaw('client_id, SUM(montant_ttc) as ca, COUNT(*) as nb_factures')
            ->whereNotNull('client_id')
            ->groupBy('client_id')
            ->orderByDesc('ca')
            ->limit(5)
            ->with('client:id,nom')
            ->get();

        $caClientsTotal = (float) Facture::whereNotNull('client_id')->sum('montant_ttc');
        $caTopClients = (float) $topClients->sum('ca');

        $repartitionClients = $topClients->map(fn ($ligne) => [
            'label' => $ligne->client?->nom ?? 'Client supprimé',
            'ca' => round((float) $ligne->ca, 2),
        ]);

        if ($caClientsTotal > $caTopClients) {
            $repartitionClients->push([
                'label' => 'Autres',
                'ca' => round($caClientsTotal - $caTopClients, 2),
            ]);
        }

        // Top fournisseurs actifs par chiffre d'affaires facturé
        $topFournisseurs = Facture::query()
            ->selectRaw('fournisseur_id, SUM(montant_ttc) as ca, COUNT(*) as nb_factures')
            ->whereNotNull('fournisseur_id')
            ->whereHas('fournisseur', fn ($q) => $q->actif())
            ->groupBy('fournisseur_id')
            ->orderByDesc('ca')
            ->limit(5)
            ->with('fournisseur:id,nom')
            ->get();

        // Top consultants par chiffre d'affaires facturé (SUM des factures)
        $topConsultants = Consultant::query()
            ->withCount('factures')
            ->withSum('factures', 'montant_ttc')
            ->orderByDesc('factures_sum_montant_ttc')
            ->limit(5)
            ->get();

        $caMaxConsultants = max((int) $topConsultants->max('factures_sum_montant_ttc'), 1);

        $chartData = [
            'evolution' => [
                'labels' => $evolution->pluck('label')->all(),
                'facture' => $evolution->pluck('facture')->all(),
                'encaisse' => $evolution->pluck('encaisse')->all(),
                'nombre_factures' => $evolution->pluck('nb_factures')->all(),
            ],
            'clients' => [
                'labels' => $repartitionClients->pluck('label')->all(),
                'values' => $repartitionClients->pluck('ca')->all(),
            ],
            'fournisseurs' => [
                'labels' => $topFournisseurs->map(fn ($ligne) => $ligne->fournisseur?->nom ?? 'Fournisseur supprimé')->all(),
                'values' => $topFournisseurs->map(fn ($ligne) => round((float) $ligne->ca, 2))->all(),
            ],
        ];

        return view('missions.dashboard', compact(
            'stats',
            'periode',
            'evolution',
            'topClients',
            'topConsultants',
            'topFournisseurs',
            'repartitionClients',
            'caMaxConsultants',
            'chartData'
        ));
    }
}
