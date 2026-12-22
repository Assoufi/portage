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

            $prestations = $this->requetePrestationsParDateCalcul($dc, $request)->get();

            return view('stats.prestations-non-declarees', compact('prestations', 'consultants', 'clients', 'fournisseurs'));
        }

        // Tri par date de début décroissante
        $missions = $this->requeteMissionsFiltrees($request)
            ->orderBy('date_debut', 'desc')
            ->paginate(15)
            ->withQueryString();

        return view('stats.prestations-non-declarees', compact('missions', 'prestations', 'consultants', 'clients', 'fournisseurs'));
    }

    /**
     * Détecte les missions en cours à la date de calcul qui n'ont aucune
     * facture déclarée après cette date.
     */
    public function missionsTerminees(Request $request)
    {
        $clients = Client::whereHas('missions', fn ($q) => $q->enCours())
            ->orderBy('nom')
            ->get(['id', 'nom']);
        $fournisseurs = Fournisseur::actif()
            ->orderBy('nom')
            ->get(['id', 'nom']);

        $missions = null;
        $dateCalcul = null;

        if ($request->filled('date_calcul')) {
            $validated = $request->validate([
                'date_calcul' => ['required', 'date'],
                'client_id' => ['nullable', 'integer', 'exists:clients,id'],
                'fournisseur_id' => ['nullable', 'integer', 'exists:fournisseurs,id'],
            ]);

            $dateCalcul = Carbon::parse($validated['date_calcul'])->toDateString();

            $missions = Mission::query()
                ->with(['consultant:id,nom', 'client:id,nom', 'fournisseur:id,nom'])
                ->where(function ($q) use ($dateCalcul) {
                    $q->whereNull('date_debut')->orWhereDate('date_debut', '<=', $dateCalcul);
                })
                ->where(function ($q) use ($dateCalcul) {
                    $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', $dateCalcul);
                })
                ->whereDoesntHave('factures', fn ($q) => $q->whereDate('date_facture', '>', $dateCalcul))
                ->when($request->filled('client_id'), fn ($q) => $q->where('client_id', $request->integer('client_id')))
                ->when($request->filled('fournisseur_id'), fn ($q) => $q->where('fournisseur_id', $request->integer('fournisseur_id')))
                ->orderBy('date_debut', 'desc')
                ->paginate(15)
                ->withQueryString();
        }

        return view('stats.missions-terminees', compact('missions', 'clients', 'fournisseurs', 'dateCalcul'));
    }

    /**
     * Exporte les missions non déclarées en CSV (Excel).
     */
    public function exportPrestationsNonDeclarees(Request $request): StreamedResponse
    {
        $missions = null;
        $prestations = null;

        if ($request->filled('dc')) {
            $request->validate(['dc' => ['required', 'date']]);

            $dc = Carbon::parse($request->dc)->toDateString();
            $prestations = $this->requetePrestationsParDateCalcul($dc, $request)->get();
        } else {
            $missions = $this->requeteMissionsFiltrees($request)
                ->orderBy('date_debut', 'desc')
                ->get();
        }

        // En-têtes CSV
        $headers = $prestations !== null
            ? ['Nom', 'Email', 'Client', 'Fournisseur']
            : ['Nom', 'Email', 'Client', 'Fournisseur', 'Date Début', 'Date Fin'];

        // Génération du contenu
        $callback = function () use ($headers, $missions, $prestations) {
            $handle = fopen('php://output', 'w');

            // BOM UTF-8 pour Excel
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            // En-têtes
            fputcsv($handle, $headers, ';');

            // Données
            if ($prestations !== null) {
                foreach ($prestations as $prestation) {
                    fputcsv($handle, [
                        $prestation->consultant_nom ?? '',
                        $prestation->consultant_email ?? '',
                        $prestation->client_nom ?? '',
                        $prestation->fournisseur_nom ?? '',
                    ], ';');
                }
            } else {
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
        // Utiliser la même requête que la liste affichée après « Filtrer »
        if ($request->filled('dc')) {
            $request->validate(['dc' => ['required', 'date']]);

            $dc = Carbon::parse($request->dc)->toDateString();

            $destinataires = $this->requetePrestationsParDateCalcul($dc, $request)
                ->get()
                ->map(fn ($row) => [
                    'nom' => $row->consultant_nom,
                    'email' => $row->consultant_email,
                ]);
        } else {
            $destinataires = $this->requeteMissionsFiltrees($request)
                ->get()
                ->pluck('consultant')
                ->filter()
                ->map(fn ($consultant) => [
                    'nom' => $consultant->nom,
                    'email' => $consultant->email,
                ]);
        }

        // Éliminer les emails dupliqués (insensible à la casse) et les emails vides
        $destinataires = $destinataires
            ->filter(fn ($destinataire) => filled($destinataire['email']))
            ->unique(fn ($destinataire) => mb_strtolower(trim($destinataire['email'])))
            ->values();

        // Mois courant en français
        $mois = Carbon::now()->translatedFormat('F Y');

        $envoyes = 0;
        $echecs = [];

        foreach ($destinataires as $destinataire) {
            try {
                Mail::to($destinataire['email'])
                    ->send(new DemandeSuiviJours($destinataire['nom'], $mois));

                EmailLogger::succes(DemandeSuiviJours::class, [$destinataire['email']]);
                $envoyes++;
            } catch (\Throwable $e) {
                EmailLogger::echec(DemandeSuiviJours::class, [$destinataire['email']], $e);
                $echecs[] = $destinataire['nom'];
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

    /**
     * Requête utilisée par « Filtrer » avec une date de calcul (dc).
     */
    private function requetePrestationsParDateCalcul(string $dc, ?Request $request = null)
    {
        return Mission::query()
            ->join('factures', 'factures.mission_id', '=', 'missions.id')
            ->join('consultants', 'consultants.id', '=', 'missions.consultant_id')
            ->join('clients', 'clients.id', '=', 'missions.client_id')
            ->join('fournisseurs', 'fournisseurs.id', '=', 'missions.fournisseur_id')
            ->whereDate('missions.date_debut', '<=', $dc)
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
            ->when($request?->filled('consultant_id'), fn ($q) => $q->where('missions.consultant_id', $request->consultant_id))
            ->when($request?->filled('client_id'), fn ($q) => $q->where('missions.client_id', $request->client_id))
            ->when($request?->filled('fournisseur_id'), fn ($q) => $q->where('missions.fournisseur_id', $request->fournisseur_id))
            ->when($request?->filled('search'), function ($q) use ($request) {
                $search = $request->search;
                $q->where(function ($q2) use ($search) {
                    $q2->where('consultants.nom', 'like', "%{$search}%")
                        ->orWhere('consultants.email', 'like', "%{$search}%")
                        ->orWhere('clients.nom', 'like', "%{$search}%")
                        ->orWhere('clients.email', 'like', "%{$search}%");
                });
            })
            ->select([
                'consultants.nom as consultant_nom',
                'consultants.email as consultant_email',
                'clients.nom as client_nom',
                'fournisseurs.nom as fournisseur_nom',
            ])
            ->distinct()
            ->orderBy('consultants.nom');
    }

    /**
     * Requête des missions en cours avec les filtres de la page.
     */
    private function requeteMissionsFiltrees(Request $request)
    {
        return Mission::with(['consultant', 'client', 'fournisseur'])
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
            });
    }
}
