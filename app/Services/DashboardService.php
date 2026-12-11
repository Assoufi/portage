<?php

namespace App\Services;

use App\Models\Avoir;
use App\Models\Client;
use App\Models\Commande;
use App\Models\Consultant;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\Mission;
use App\Models\Paiement;
use App\Models\Repartition;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class DashboardService
{
    private const MOIS_COURTS = [
        1 => 'Jan',
        2 => 'Fév',
        3 => 'Mar',
        4 => 'Avr',
        5 => 'Mai',
        6 => 'Juin',
        7 => 'Juil',
        8 => 'Août',
        9 => 'Sept',
        10 => 'Oct',
        11 => 'Nov',
        12 => 'Déc',
    ];

    /**
     * Agrège l'ensemble des données du tableau de bord selon la période (0 = tout)
     * et un fournisseur optionnel.
     */
    public function getDashboardData(int $periode = 12, ?int $fournisseurId = null): array
    {
        $now = Carbon::now();
        $debutPeriode = $periode > 0
            ? $now->copy()->subMonths($periode - 1)->startOfMonth()
            : null;

        $evolutionMois = $periode > 0 ? $periode : 12;

        $stats = $this->getSummaryKpis($now, $debutPeriode, $fournisseurId);
        $evolution = $this->getMonthlyEvolution($now, $evolutionMois, $fournisseurId);
        $breakdowns = $this->getTopBreakdowns($debutPeriode, $fournisseurId);
        $alerts = $this->getActionAlerts($stats, $fournisseurId);

        $chartData = [
            'evolution' => [
                'labels' => $evolution->pluck('label')->all(),
                'facture' => $evolution->pluck('facture')->all(),
                'encaisse' => $evolution->pluck('encaisse')->all(),
                'reparti' => $evolution->pluck('reparti')->all(),
                'nombre_factures' => $evolution->pluck('nb_factures')->all(),
            ],
            'clients' => [
                'labels' => $breakdowns['repartitionClients']->pluck('label')->all(),
                'values' => $breakdowns['repartitionClients']->pluck('ca')->all(),
                'concentration_top3' => $breakdowns['concentrationTop3'],
            ],
            'fournisseurs' => [
                'labels' => $breakdowns['topFournisseurs']
                    ->map(fn ($ligne) => $ligne->fournisseur?->nom ?? 'Fournisseur supprimé')
                    ->all(),
                'values' => $breakdowns['topFournisseurs']
                    ->map(fn ($ligne) => round((float) $ligne->ca, 2))
                    ->all(),
            ],
        ];

        return [
            'stats' => $stats,
            'periode' => $periode,
            'evolutionMois' => $evolutionMois,
            'evolution' => $evolution,
            'topClients' => $breakdowns['topClients'],
            'topConsultants' => $breakdowns['topConsultants'],
            'topFournisseurs' => $breakdowns['topFournisseurs'],
            'repartitionClients' => $breakdowns['repartitionClients'],
            'caMaxConsultants' => $breakdowns['caMaxConsultants'],
            'caTotalConsultants' => $breakdowns['caTotalConsultants'],
            'concentrationTop3' => $breakdowns['concentrationTop3'],
            'alerts' => $alerts,
            'chartData' => $chartData,
        ];
    }

    private function getSummaryKpis(Carbon $now, ?Carbon $debutPeriode, ?int $fournisseurId): array
    {
        $debutMoisCourant = $now->copy()->startOfMonth();
        $finMoisCourant = $now->copy()->endOfMonth();
        $debutMoisPrecedent = $now->copy()->subMonthNoOverflow()->startOfMonth();
        $finMoisPrecedent = $now->copy()->subMonthNoOverflow()->endOfMonth();

        // Factures actives & avoirs actifs sur la période sélectionnée
        $facturePeriodeQuery = Facture::query()
            ->actif()
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->when($debutPeriode, fn ($q) => $q->where('date_facture', '>=', $debutPeriode));

        $avoirPeriodeQuery = Avoir::query()
            ->where('statut', true)
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->when($debutPeriode, fn ($q) => $q->where('date_avoir', '>=', $debutPeriode));

        $caFactureBrut = (float) (clone $facturePeriodeQuery)->sum('montant_ttc');
        $caFactureHtBrut = (float) (clone $facturePeriodeQuery)->sum('total_ht');
        $avoirsTtc = (float) (clone $avoirPeriodeQuery)->sum('montant_ttc');
        $avoirsHt = (float) (clone $avoirPeriodeQuery)->sum('total_ht');

        $caFactureNet = max(0.0, round($caFactureBrut - $avoirsTtc, 2));
        $caFactureHtNet = max(0.0, round($caFactureHtBrut - $avoirsHt, 2));

        // Encaissements & répartitions sur la période
        $paiementPeriodeQuery = Paiement::query()
            ->where('statut', true)
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->when($debutPeriode, fn ($q) => $q->where('date_paiement', '>=', $debutPeriode));

        $caEncaisse = (float) $paiementPeriodeQuery->sum('montant_recu');

        $totalReparti = (float) Repartition::query()
            ->whereHas('paiement', function ($q) use ($fournisseurId) {
                $q->where('statut', true)
                    ->when($fournisseurId, fn ($pq) => $pq->where('fournisseur_id', $fournisseurId));
            })
            ->when($debutPeriode, fn ($q) => $q->where('date_paiement', '>=', $debutPeriode))
            ->sum('montant');

        // Trésorerie cumulée restant à répartir aux consultants (solde temps réel)
        $encaisseCumule = (float) Paiement::query()
            ->where('statut', true)
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->sum('montant_recu');

        $repartiCumule = (float) Repartition::query()
            ->whereHas('paiement', function ($q) use ($fournisseurId) {
                $q->where('statut', true)
                    ->when($fournisseurId, fn ($pq) => $pq->where('fournisseur_id', $fournisseurId));
            })
            ->sum('montant');

        $resteARepartir = max(0.0, round($encaisseCumule - $repartiCumule, 2));

        // Comparaisons mois courant vs mois précédent (net d'avoirs pour la facturation)
        $caFactureMois = max(
            0.0,
            (float) Facture::query()
                ->actif()
                ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
                ->whereBetween('date_facture', [$debutMoisCourant, $finMoisCourant])
                ->sum('montant_ttc')
            - (float) Avoir::query()
                ->where('statut', true)
                ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
                ->whereBetween('date_avoir', [$debutMoisCourant, $finMoisCourant])
                ->sum('montant_ttc')
        );

        $caFactureMoisPrecedent = max(
            0.0,
            (float) Facture::query()
                ->actif()
                ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
                ->whereBetween('date_facture', [$debutMoisPrecedent, $finMoisPrecedent])
                ->sum('montant_ttc')
            - (float) Avoir::query()
                ->where('statut', true)
                ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
                ->whereBetween('date_avoir', [$debutMoisPrecedent, $finMoisPrecedent])
                ->sum('montant_ttc')
        );

        $caEncaisseMois = (float) Paiement::query()
            ->where('statut', true)
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->whereBetween('date_paiement', [$debutMoisCourant, $finMoisCourant])
            ->sum('montant_recu');

        $caEncaisseMoisPrecedent = (float) Paiement::query()
            ->where('statut', true)
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->whereBetween('date_paiement', [$debutMoisPrecedent, $finMoisPrecedent])
            ->sum('montant_recu');

        // Encours client & factures en retard (temps réel, net d'avoirs par facture)
        $aujourdhui = $now->copy()->startOfDay();
        $facturesNonReglees = Facture::query()
            ->actif()
            ->nonReglee()
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->withSum(['avoirs as avoirs_sum_montant_ttc' => fn ($q) => $q->where('statut', true)], 'montant_ttc')
            ->get(['id', 'montant_ttc', 'date_echeance']);

        $encoursClient = 0.0;
        $facturesEnRetardMontant = 0.0;
        $facturesEnRetardCount = 0;

        foreach ($facturesNonReglees as $facture) {
            $restant = max(0.0, (float) $facture->montant_ttc - (float) ($facture->avoirs_sum_montant_ttc ?? 0));
            if ($restant <= 0.01) {
                continue;
            }
            $encoursClient += $restant;
            if ($facture->date_echeance && $facture->date_echeance->lt($aujourdhui)) {
                $facturesEnRetardMontant += $restant;
                $facturesEnRetardCount++;
            }
        }

        // DSO : délai moyen réel entre date_facture et date_reglement (factures réglées)
        $dsoBrut = Facture::query()
            ->actif()
            ->reglee()
            ->whereNotNull('date_facture')
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->when($debutPeriode, fn ($q) => $q->where('date_facture', '>=', $debutPeriode))
            ->selectRaw('AVG(GREATEST(0, DATEDIFF(date_reglement, date_facture))) as dso')
            ->value('dso');
        $dsoJours = $dsoBrut !== null ? round((float) $dsoBrut, 0) : null;

        // Activité missions / consultants / pipeline
        $missionScope = fn () => Mission::query()
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId));

        $totalMissions = $missionScope()->count();
        $missionsEncours = $missionScope()->enCours()->count();
        $missionsTerminees = $missionScope()->terminees()->count();
        $missionsMois = $missionScope()->whereBetween('date_debut', [$debutMoisCourant, $finMoisCourant])->count();
        $missionsMoisPrecedent = $missionScope()->whereBetween('date_debut', [$debutMoisPrecedent, $finMoisPrecedent])->count();

        $consultantsActifs = Consultant::query()
            ->whereHas('missions', fn ($q) => $q->enCours()->when($fournisseurId, fn ($mq) => $mq->where('fournisseur_id', $fournisseurId)))
            ->count();

        $prestationsNonDeclarees = $missionScope()->enCours()->whereNull('date_fin')->count();

        $commandesActives = Commande::query()
            ->where('statut', 'ACTIF')
            ->when($fournisseurId, fn ($q) => $q->whereHas('mission', fn ($mq) => $mq->where('fournisseur_id', $fournisseurId)))
            ->count();

        $devisStats = Devis::query()
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->when($debutPeriode, fn ($q) => $q->where('date_devis', '>=', $debutPeriode))
            ->selectRaw('COUNT(*) as nb, COALESCE(SUM(quantite * prix_unitaire), 0) as total_ht')
            ->first();

        return [
            'ca_facture' => $caFactureNet,
            'ca_facture_brut' => round($caFactureBrut, 2),
            'ca_facture_ht' => $caFactureHtNet,
            'avoirs_ttc' => round($avoirsTtc, 2),
            'ca_encaisse' => round($caEncaisse, 2),
            'total_reparti' => round($totalReparti, 2),
            'reste_a_repartir' => $resteARepartir,
            'ca_facture_mois' => round($caFactureMois, 2),
            'ca_encaisse_mois' => round($caEncaisseMois, 2),
            'evolution_facture' => $this->pourcentageEvolution($caFactureMois, $caFactureMoisPrecedent),
            'evolution_encaisse' => $this->pourcentageEvolution($caEncaisseMois, $caEncaisseMoisPrecedent),
            'encours_client' => round($encoursClient, 2),
            'factures_en_retard_count' => $facturesEnRetardCount,
            'factures_en_retard_montant' => round($facturesEnRetardMontant, 2),
            'dso_jours' => $dsoJours,
            'taux_encaissement' => $caFactureNet > 0 ? round(($caEncaisse / $caFactureNet) * 100, 1) : 0.0,
            'taux_repartition' => $caEncaisse > 0 ? round(($totalReparti / $caEncaisse) * 100, 1) : 0.0,
            'total_missions' => $totalMissions,
            'missions_encours' => $missionsEncours,
            'missions_terminees' => $missionsTerminees,
            'missions_mois' => $missionsMois,
            'evolution_missions' => $this->pourcentageEvolution((float) $missionsMois, (float) $missionsMoisPrecedent),
            'consultants_actifs' => $consultantsActifs,
            'clients' => Client::count(),
            'fournisseurs' => Fournisseur::actif()->count(),
            'prestations_non_declarees' => $prestationsNonDeclarees,
            'commandes_actives' => $commandesActives,
            'devis_count' => (int) ($devisStats?->nb ?? 0),
            'devis_total_ht' => round((float) ($devisStats?->total_ht ?? 0), 2),
        ];
    }

    private function getMonthlyEvolution(Carbon $now, int $moisNombre, ?int $fournisseurId): Collection
    {
        $debutEvolution = $now->copy()->subMonths($moisNombre - 1)->startOfMonth();

        $factureParMois = Facture::query()
            ->actif()
            ->selectRaw("DATE_FORMAT(date_facture, '%Y-%m') as mois, SUM(montant_ttc) as total, COUNT(*) as nb")
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->where('date_facture', '>=', $debutEvolution)
            ->groupBy('mois')
            ->get()
            ->keyBy('mois');

        $avoirParMois = Avoir::query()
            ->where('statut', true)
            ->selectRaw("DATE_FORMAT(date_avoir, '%Y-%m') as mois, SUM(montant_ttc) as total")
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->where('date_avoir', '>=', $debutEvolution)
            ->groupBy('mois')
            ->pluck('total', 'mois');

        $encaisseParMois = Paiement::query()
            ->where('statut', true)
            ->selectRaw("DATE_FORMAT(date_paiement, '%Y-%m') as mois, SUM(montant_recu) as total")
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->where('date_paiement', '>=', $debutEvolution)
            ->groupBy('mois')
            ->pluck('total', 'mois');

        $repartiParMois = Repartition::query()
            ->whereHas('paiement', function ($q) use ($fournisseurId) {
                $q->where('statut', true)
                    ->when($fournisseurId, fn ($pq) => $pq->where('fournisseur_id', $fournisseurId));
            })
            ->selectRaw("DATE_FORMAT(date_paiement, '%Y-%m') as mois, SUM(montant) as total")
            ->where('date_paiement', '>=', $debutEvolution)
            ->groupBy('mois')
            ->pluck('total', 'mois');

        return collect(range(0, $moisNombre - 1))->map(function (int $i) use (
            $moisNombre,
            $now,
            $factureParMois,
            $avoirParMois,
            $encaisseParMois,
            $repartiParMois
        ) {
            $mois = $now->copy()->subMonths($moisNombre - 1 - $i);
            $cle = $mois->format('Y-m');
            $brut = (float) ($factureParMois[$cle]?->total ?? 0);
            $avoir = (float) ($avoirParMois[$cle] ?? 0);

            return [
                'label' => self::MOIS_COURTS[(int) $mois->format('n')].' '.$mois->format('y'),
                'facture' => max(0.0, round($brut - $avoir, 2)),
                'encaisse' => round((float) ($encaisseParMois[$cle] ?? 0), 2),
                'reparti' => round((float) ($repartiParMois[$cle] ?? 0), 2),
                'nb_factures' => (int) ($factureParMois[$cle]?->nb ?? 0),
            ];
        })->values();
    }

    private function getTopBreakdowns(?Carbon $debutPeriode, ?int $fournisseurId): array
    {
        $topClients = Facture::query()
            ->actif()
            ->selectRaw('client_id, SUM(montant_ttc) as ca, COUNT(*) as nb_factures')
            ->whereNotNull('client_id')
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->when($debutPeriode, fn ($q) => $q->where('date_facture', '>=', $debutPeriode))
            ->groupBy('client_id')
            ->orderByDesc('ca')
            ->limit(5)
            ->with('client:id,nom')
            ->get();

        $caClientsTotal = (float) Facture::query()
            ->actif()
            ->whereNotNull('client_id')
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->when($debutPeriode, fn ($q) => $q->where('date_facture', '>=', $debutPeriode))
            ->sum('montant_ttc');

        $caTopClients = (float) $topClients->sum('ca');
        $caTop3Clients = (float) $topClients->take(3)->sum('ca');
        $concentrationTop3 = $caClientsTotal > 0
            ? round(($caTop3Clients / $caClientsTotal) * 100, 1)
            : 0.0;

        $repartitionClients = $topClients->map(fn ($ligne) => [
            'client_id' => $ligne->client_id,
            'label' => $ligne->client?->nom ?? 'Client supprimé',
            'ca' => round((float) $ligne->ca, 2),
            'part' => $caClientsTotal > 0 ? round(((float) $ligne->ca / $caClientsTotal) * 100, 1) : 0.0,
        ]);

        if ($caClientsTotal > $caTopClients) {
            $autresCa = round($caClientsTotal - $caTopClients, 2);
            $repartitionClients->push([
                'client_id' => null,
                'label' => 'Autres',
                'ca' => $autresCa,
                'part' => $caClientsTotal > 0 ? round(($autresCa / $caClientsTotal) * 100, 1) : 0.0,
            ]);
        }

        $topFournisseurs = Facture::query()
            ->actif()
            ->selectRaw('fournisseur_id, SUM(montant_ttc) as ca, COUNT(*) as nb_factures')
            ->whereNotNull('fournisseur_id')
            ->whereHas('fournisseur', fn ($q) => $q->actif())
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->when($debutPeriode, fn ($q) => $q->where('date_facture', '>=', $debutPeriode))
            ->groupBy('fournisseur_id')
            ->orderByDesc('ca')
            ->limit(5)
            ->with('fournisseur:id,nom')
            ->get();

        $facturesConsultantFilter = fn ($q) => $q->actif()
            ->when($fournisseurId, fn ($fq) => $fq->where('fournisseur_id', $fournisseurId))
            ->when($debutPeriode, fn ($fq) => $fq->where('date_facture', '>=', $debutPeriode));

        $topConsultants = Consultant::query()
            ->whereHas('factures', $facturesConsultantFilter)
            ->withCount(['factures' => $facturesConsultantFilter])
            ->withSum(['factures' => $facturesConsultantFilter], 'montant_ttc')
            ->orderByDesc('factures_sum_montant_ttc')
            ->limit(5)
            ->get();

        $caMaxConsultants = max((int) $topConsultants->max('factures_sum_montant_ttc'), 1);
        $caTotalConsultants = (float) Facture::query()
            ->actif()
            ->whereNotNull('consultant_id')
            ->when($fournisseurId, fn ($q) => $q->where('fournisseur_id', $fournisseurId))
            ->when($debutPeriode, fn ($q) => $q->where('date_facture', '>=', $debutPeriode))
            ->sum('montant_ttc');

        return [
            'topClients' => $topClients,
            'topFournisseurs' => $topFournisseurs,
            'topConsultants' => $topConsultants,
            'repartitionClients' => $repartitionClients,
            'caMaxConsultants' => $caMaxConsultants,
            'caTotalConsultants' => round($caTotalConsultants, 2),
            'concentrationTop3' => $concentrationTop3,
        ];
    }

    private function getActionAlerts(array $stats, ?int $fournisseurId): array
    {
        $alerts = [];

        if ($stats['factures_en_retard_count'] > 0) {
            $alerts[] = [
                'type' => 'danger',
                'label' => $stats['factures_en_retard_count'].' facture(s) en retard d\'échéance',
                'detail' => number_format($stats['factures_en_retard_montant'], 0, ',', ' ').' MAD',
                'url' => route('factures.index', array_filter([
                    'statut' => 'en_retard',
                    'fournisseur_id' => $fournisseurId,
                ])),
                'cta' => 'Relancer',
            ];
        }

        if ($stats['reste_a_repartir'] > 0) {
            $alerts[] = [
                'type' => 'warning',
                'label' => 'Solde encaissé à répartir aux consultants',
                'detail' => number_format($stats['reste_a_repartir'], 0, ',', ' ').' MAD',
                'url' => route('repartitions.index'),
                'cta' => 'Répartir',
            ];
        }

        if ($stats['prestations_non_declarees'] > 0) {
            $alerts[] = [
                'type' => 'amber',
                'label' => $stats['prestations_non_declarees'].' prestation(s) en cours sans date de fin',
                'detail' => 'Suivi mensuel',
                'url' => route('stats.prestations-non-declarees', array_filter([
                    'fournisseur_id' => $fournisseurId,
                ])),
                'cta' => 'Vérifier',
            ];
        }

        return $alerts;
    }

    private function pourcentageEvolution(float $actuel, float $precedent): ?float
    {
        if ($precedent <= 0) {
            return $actuel > 0 ? 100.0 : null;
        }

        return round((($actuel - $precedent) / $precedent) * 100, 1);
    }
}
