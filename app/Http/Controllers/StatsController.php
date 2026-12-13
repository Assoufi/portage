<?php

// app/Http/Controllers/StatsController.php

namespace App\Http\Controllers;

use App\Mail\DemandeSuiviJours;
use App\Models\Client;
use App\Models\Consultant;
use App\Models\Fournisseur;
use App\Models\Mission;
use App\Support\EmailLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StatsController extends Controller
{
    /**
     * Affiche les missions non déclarées (missions en cours sans date de fin).
     */
    public function prestationsNonDeclarees(Request $request)
    {
        // Données pour les filtres : uniquement les consultants/clients/fournisseurs ayant des missions en cours
        $consultants = Consultant::whereHas('missions', fn ($q) => $q->enCours())->orderBy('nom')->get();
        $clients = Client::whereHas('missions', fn ($q) => $q->enCours())->orderBy('nom')->get();
        $fournisseurs = Fournisseur::whereHas('missions', fn ($q) => $q->enCours())->orderBy('nom')->get();

        $prestations = null;

        // Requête dédiée basée sur la date de calcul (dc)
        if ($request->filled('dc')) {
            $request->validate(['dc' => ['required', 'date']]);

            $dc = Carbon::parse($request->dc)->toDateString();

            $prestations = Mission::query()
                ->join('factures', 'factures.mission_id', '=', 'missions.id')
                ->join('consultants', 'consultants.id', '=', 'missions.consultant_id')
                ->join('clients', 'clients.id', '=', 'missions.client_id')
                ->join('fournisseurs', 'fournisseurs.id', '=', 'missions.fournisseur_id')
                ->whereDate('missions.date_debut','<=', $dc)
                ->where(function ($q) use ($dc) {
                    $q->whereNull('missions.date_fin')
                        ->orWhere('missions.date_fin', '>=', $dc);
                })
                ->where('factures.date_facture', '<', $dc)
                ->whereNull('missions.deleted_at')
                ->whereNull('factures.deleted_at')
                ->whereNull('consultants.deleted_at')
                ->whereNull('clients.deleted_at')
                ->whereNull('fournisseurs.deleted_at')
                ->select([
                    'consultants.nom as consultant_nom',
                    'consultants.email as consultant_email',
                    'clients.nom as client_nom',
                    'fournisseurs.nom as fournisseur_nom',
                ])
                ->distinct()
                ->orderBy('consultants.nom')
                ->get();

            return view('stats.prestations-non-declarees', compact('prestations', 'consultants', 'clients', 'fournisseurs'));
        }

        $query = Mission::with(['consultant', 'client', 'fournisseur'])->enCours();

        // Filtre par consultant
        if ($request->filled('consultant_id')) {
            $query->where('consultant_id', $request->consultant_id);
        }

        // Filtre par client
        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }

        // Filtre par fournisseur
        if ($request->filled('fournisseur_id')) {
            $query->where('fournisseur_id', $request->fournisseur_id);
        }

        // Recherche par nom/email
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('consultant', function ($cq) use ($search) {
                    $cq->where('nom', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })->orWhereHas('client', function ($clq) use ($search) {
                    $clq->where('nom', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            });
        }

        // Tri par date de début décroissante
        $query->orderBy('date_debut', 'desc');

        $missions = $query->paginate(15)->withQueryString();

        return view('stats.prestations-non-declarees', compact('missions', 'prestations', 'consultants', 'clients', 'fournisseurs'));
    }

    /**
     * Exporte les missions non déclarées en CSV (Excel).
     */
    public function exportPrestationsNonDeclarees(Request $request): StreamedResponse
    {
        $missions = Mission::with(['consultant', 'client', 'fournisseur'])
            ->enCours()
            ->when($request->filled('consultant_id'), fn ($q) => $q->where('consultant_id', $request->consultant_id))
            ->when($request->filled('client_id'), fn ($q) => $q->where('client_id', $request->client_id))
            ->when($request->filled('fournisseur_id'), fn ($q) => $q->where('fournisseur_id', $request->fournisseur_id))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->search;
                $q->where(function ($q2) use ($search) {
                    $q2->whereHas('consultant', function ($cq) use ($search) {
                        $cq->where('nom', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })->orWhereHas('client', function ($clq) use ($search) {
                        $clq->where('nom', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                });
            })
            ->orderBy('date_debut', 'desc')
            ->get();

        // En-têtes CSV
        $headers = ['Nom', 'Email', 'Client', 'Fournisseur', 'Date Début', 'Date Fin'];

        // Génération du contenu
        $callback = function () use ($headers, $missions) {
            $handle = fopen('php://output', 'w');

            // BOM UTF-8 pour Excel
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            // En-têtes
            fputcsv($handle, $headers, ';');

            // Données
            foreach ($missions as $mission) {
                fputcsv($handle, [
                    $mission->consultant->nom ?? '',
                    $mission->consultant->email ?? '',
                    $mission->client->nom ?? '',
                    $mission->fournisseur->nom ?? '',
                    $mission->date_debut?->format('d/m/Y') ?? '',
                    $mission->date_fin?->format('d/m/Y') ?? '',
                ], ';');
            }

            fclose($handle);
        };

        $filename = 'prestations_non_declarees_'.now()->format('Y-m-d_His').'.csv';

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    /**
     * Envoie un email à chaque consultant ayant des prestations non déclarées.
     */
    public function notifierPrestationsNonDeclarees(Request $request)
    {
        $missions = Mission::with(['consultant', 'client', 'fournisseur'])
            ->enCours()
            ->when($request->filled('consultant_id'), fn ($q) => $q->where('consultant_id', $request->consultant_id))
            ->when($request->filled('client_id'), fn ($q) => $q->where('client_id', $request->client_id))
            ->when($request->filled('fournisseur_id'), fn ($q) => $q->where('fournisseur_id', $request->fournisseur_id))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->search;
                $q->where(function ($q2) use ($search) {
                    $q2->whereHas('consultant', function ($cq) use ($search) {
                        $cq->where('nom', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })->orWhereHas('client', function ($clq) use ($search) {
                        $clq->where('nom', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                });
            })
            ->get();

        // Mois courant en français
        $mois = Carbon::now()->translatedFormat('F Y');

        // Grouper par consultant (dédupliquer)
        $consultants = $missions->pluck('consultant')->unique('id');

        $envoyes = 0;
        $echecs = [];

        foreach ($consultants as $consultant) {
            try {
                Mail::to($consultant->email)
                    ->send(new DemandeSuiviJours($consultant->nom, $mois));

                EmailLogger::succes(DemandeSuiviJours::class, [$consultant->email]);
                $envoyes++;
            } catch (\Throwable $e) {
                EmailLogger::echec(DemandeSuiviJours::class, [$consultant->email], $e);
                $echecs[] = $consultant->nom;
            }
        }

        $message = "{$envoyes} email(s) envoyé(s) avec succès.";

        if ($echecs !== []) {
            return redirect()
                ->route('stats.prestations-non-declarees', $request->query())
                ->with('success', $message)
                ->with('error', count($echecs).' email(s) non envoyé(s) : '.implode(', ', $echecs).'.');
        }

        return redirect()
            ->route('stats.prestations-non-declarees', $request->query())
            ->with('success', $message);
    }
}
