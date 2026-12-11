{{-- resources/views/missions/dashboard.blade.php --}}
@extends('layouts.app')

@section('title', 'Dashboard')

@section('header')
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-gray-900">Tableau de bord</h2>
            <p class="mt-1 text-sm text-gray-500">
                Pilotage financier et opérationnel —
                @if ((int) $periode === 0)
                    historique complet
                @else
                    {{ $periode }} derniers mois
                @endif
                @if ($fournisseurId)
                    · {{ $fournisseursList->firstWhere('id', $fournisseurId)?->nom }}
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            {{-- Filtre fournisseur --}}
            <form method="GET" action="{{ route('dashboard') }}" class="flex items-center">
                <input type="hidden" name="periode" value="{{ $periode }}">
                <label for="dashboard-fournisseur" class="sr-only">Filtrer par fournisseur</label>
                <select id="dashboard-fournisseur"
                        name="fournisseur_id"
                        onchange="this.form.submit()"
                        class="rounded-lg border-gray-200 bg-white py-1.5 pl-3 pr-8 text-sm font-medium text-gray-700 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Tous les fournisseurs</option>
                    @foreach ($fournisseursList as $fournisseur)
                        <option value="{{ $fournisseur->id }}" @selected((int) $fournisseurId === (int) $fournisseur->id)>
                            {{ $fournisseur->nom }}
                        </option>
                    @endforeach
                </select>
            </form>

            {{-- Sélecteur de période --}}
            <nav class="inline-flex rounded-lg bg-white p-1 shadow-sm ring-1 ring-gray-200" aria-label="Période d'analyse">
                @foreach ([3 => '3 mois', 6 => '6 mois', 12 => '12 mois', 0 => 'Tout'] as $valeur => $libelle)
                    <a href="{{ route('dashboard', array_filter(['periode' => $valeur, 'fournisseur_id' => $fournisseurId], fn ($v) => $v !== null && $v !== '')) }}"
                       @if ((int) $periode === $valeur) aria-current="page" @endif
                       class="rounded-md px-3 py-1.5 text-sm font-medium transition
                           {{ (int) $periode === $valeur ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100' }}">
                        {{ $libelle }}
                    </a>
                @endforeach
            </nav>

            {{-- Actions rapides --}}
            <div class="flex items-center gap-1.5">
                <a href="{{ route('factures.create') }}"
                   class="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-indigo-700">
                    + Facture
                </a>
                <a href="{{ route('paiements.create') }}"
                   class="inline-flex items-center gap-1 rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 shadow-sm ring-1 ring-gray-200 transition hover:bg-gray-50">
                    + Paiement
                </a>
                <a href="{{ route('missions.create') }}"
                   class="inline-flex items-center gap-1 rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 shadow-sm ring-1 ring-gray-200 transition hover:bg-gray-50">
                    + Mission
                </a>
            </div>
        </div>
    </div>
@endsection

@section('content')
    @php
        $deltaChip = function (?float $valeur): string {
            if ($valeur === null) {
                return '<span class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-500">—</span>';
            }
            $positif = $valeur >= 0;
            $classes = $positif ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700';
            $fleche = $positif ? '▲' : '▼';
            $signe = $positif ? '+' : '';

            return '<span class="inline-flex items-center gap-1 rounded-full '.$classes.' px-2 py-0.5 text-xs font-semibold">'
                .$fleche.' '.$signe.number_format($valeur, 1, ',', ' ').'%</span>';
        };

        $sparkline = function (array $valeurs): array {
            $nombre = count($valeurs);
            $max = $nombre > 0 ? max($valeurs) : 0;
            if ($nombre < 2 || $max <= 0) {
                return [];
            }

            return collect($valeurs)->map(function ($valeur, $index) use ($nombre, $max) {
                $x = round(($index / ($nombre - 1)) * 100, 2);
                $y = round(30 - (((float) $valeur / $max) * 26), 2);

                return $x.','.$y;
            })->all();
        };

        $sparkFacture = $sparkline(array_map('floatval', $chartData['evolution']['facture']));
        $sparkEncaisse = $sparkline(array_map('floatval', $chartData['evolution']['encaisse']));

        $aDesClients = array_sum(array_map('floatval', $chartData['clients']['values'])) > 0;
        $aDesFournisseurs = array_sum(array_map('floatval', $chartData['fournisseurs']['values'])) > 0;
        $aDesRevenus = array_sum(array_map('floatval', $chartData['evolution']['facture'])) > 0
            || array_sum(array_map('floatval', $chartData['evolution']['encaisse'])) > 0
            || array_sum(array_map('floatval', $chartData['evolution']['reparti'] ?? [])) > 0
            || array_sum(array_map('intval', $chartData['evolution']['nombre_factures'])) > 0;

        $clientColors = ['#4f46e5', '#0d9488', '#f59e0b', '#ec4899', '#8b5cf6', '#94a3b8'];
    @endphp

    {{-- Bandeau d'alertes opérationnelles --}}
    @if (! empty($alerts))
        <div class="mb-6 grid grid-cols-1 gap-3 md:grid-cols-3" role="region" aria-label="Points d'attention">
            @foreach ($alerts as $alert)
                @php
                    $alertStyle = match ($alert['type']) {
                        'danger' => 'border-rose-200 bg-rose-50/70 text-rose-900',
                        'warning' => 'border-amber-200 bg-amber-50/70 text-amber-900',
                        default => 'border-yellow-200 bg-yellow-50/70 text-yellow-900',
                    };
                    $ctaStyle = match ($alert['type']) {
                        'danger' => 'bg-rose-600 hover:bg-rose-700 text-white',
                        'warning' => 'bg-amber-600 hover:bg-amber-700 text-white',
                        default => 'bg-yellow-600 hover:bg-yellow-700 text-white',
                    };
                @endphp
                <a href="{{ $alert['url'] }}"
                   class="flex items-center justify-between gap-3 rounded-xl border px-4 py-3 transition hover:shadow-sm {{ $alertStyle }}">
                    <div class="min-w-0">
                        <p class="truncate text-xs font-semibold">{{ $alert['label'] }}</p>
                        <p class="mt-0.5 text-sm font-bold tabular-nums">{{ $alert['detail'] }}</p>
                    </div>
                    <span class="shrink-0 rounded-lg px-2.5 py-1 text-xs font-semibold transition {{ $ctaStyle }}">
                        {{ $alert['cta'] }} →
                    </span>
                </a>
            @endforeach
        </div>
    @endif

    {{-- Indicateurs financiers principaux --}}
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {{-- CA facturé net --}}
        <a href="{{ route('factures.index', array_filter(['fournisseur_id' => $fournisseurId])) }}"
           class="group relative block overflow-hidden rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200 transition hover:ring-indigo-300">
            <div class="absolute inset-x-0 top-0 h-1 bg-indigo-500"></div>
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-500">CA facturé net (TTC)</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-gray-900 tabular-nums">
                        {{ number_format($stats['ca_facture'], 0, ',', ' ') }}
                        <span class="text-sm font-semibold text-gray-400">MAD</span>
                    </p>
                    <p class="mt-1 text-xs text-gray-500 tabular-nums">
                        Ce mois : <span class="font-semibold text-gray-700">{{ number_format($stats['ca_facture_mois'], 0, ',', ' ') }} MAD</span>
                        @if ($stats['avoirs_ttc'] > 0)
                            · Avoirs : -{{ number_format($stats['avoirs_ttc'], 0, ',', ' ') }}
                        @endif
                    </p>
                </div>
                <span class="rounded-lg bg-indigo-50 p-2.5 text-indigo-600 transition group-hover:bg-indigo-100">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </span>
            </div>
            <div class="mt-3 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    {!! $deltaChip($stats['evolution_facture']) !!}
                    <span class="text-xs text-gray-500">vs mois préc.</span>
                </div>
                @if ($sparkFacture)
                    <svg class="h-7 w-20 text-indigo-500" viewBox="0 0 100 30" preserveAspectRatio="none" role="img" aria-label="Tendance du CA facturé">
                        <polyline points="{{ implode(' ', $sparkFacture) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                @endif
            </div>
        </a>

        {{-- CA encaissé & réparti --}}
        <a href="{{ route('paiements.index') }}"
           class="group relative block overflow-hidden rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200 transition hover:ring-teal-300">
            <div class="absolute inset-x-0 top-0 h-1 bg-teal-500"></div>
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-500">CA encaissé</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-gray-900 tabular-nums">
                        {{ number_format($stats['ca_encaisse'], 0, ',', ' ') }}
                        <span class="text-sm font-semibold text-gray-400">MAD</span>
                    </p>
                    <p class="mt-1 text-xs text-gray-500 tabular-nums">
                        Ce mois : <span class="font-semibold text-gray-700">{{ number_format($stats['ca_encaisse_mois'], 0, ',', ' ') }} MAD</span>
                        · Réparti : {{ number_format($stats['taux_repartition'], 0, ',', ' ') }}%
                    </p>
                </div>
                <span class="rounded-lg bg-teal-50 p-2.5 text-teal-600 transition group-hover:bg-teal-100">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                    </svg>
                </span>
            </div>
            <div class="mt-3 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    {!! $deltaChip($stats['evolution_encaisse']) !!}
                    <span class="text-xs text-gray-500">vs mois préc.</span>
                </div>
                @if ($sparkEncaisse)
                    <svg class="h-7 w-20 text-teal-500" viewBox="0 0 100 30" preserveAspectRatio="none" role="img" aria-label="Tendance du CA encaissé">
                        <polyline points="{{ implode(' ', $sparkEncaisse) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                @endif
            </div>
        </a>

        {{-- Encours client & Factures en retard --}}
        <a href="{{ route('factures.index', array_filter(['statut' => $stats['factures_en_retard_count'] > 0 ? 'en_retard' : 'en_attente', 'fournisseur_id' => $fournisseurId])) }}"
           class="group relative block overflow-hidden rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200 transition hover:ring-rose-300">
            <div class="absolute inset-x-0 top-0 h-1 {{ $stats['factures_en_retard_count'] > 0 ? 'bg-rose-500' : 'bg-emerald-500' }}"></div>
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-500">Encours client (non réglé)</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-gray-900 tabular-nums">
                        {{ number_format($stats['encours_client'], 0, ',', ' ') }}
                        <span class="text-sm font-semibold text-gray-400">MAD</span>
                    </p>
                    <p class="mt-1 text-xs text-gray-500 tabular-nums">
                        DSO moyen :
                        <span class="font-semibold {{ ($stats['dso_jours'] ?? 0) > 30 ? 'text-rose-600' : 'text-gray-700' }}">
                            {{ $stats['dso_jours'] !== null ? number_format($stats['dso_jours'], 0, ',', ' ').' j' : '—' }}
                        </span>
                        <span class="text-gray-400">(cible 30 j)</span>
                    </p>
                </div>
                <span class="rounded-lg {{ $stats['factures_en_retard_count'] > 0 ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600' }} p-2.5">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </span>
            </div>
            <div class="mt-3 flex items-center gap-2">
                @if ($stats['factures_en_retard_count'] > 0)
                    <span class="inline-flex items-center rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-700 tabular-nums">
                        {{ $stats['factures_en_retard_count'] }} en retard ({{ number_format($stats['factures_en_retard_montant'], 0, ',', ' ') }} MAD)
                    </span>
                @else
                    <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">
                        Aucune échéance dépassée
                    </span>
                @endif
            </div>
        </a>

        {{-- Taux d'encaissement & Reste à répartir --}}
        <a href="{{ route('repartitions.index') }}"
           class="group relative block overflow-hidden rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200 transition hover:ring-amber-300">
            <div class="absolute inset-x-0 top-0 h-1 bg-slate-700"></div>
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-500">Taux d'encaissement</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-gray-900 tabular-nums">
                        {{ number_format($stats['taux_encaissement'], 1, ',', ' ') }}
                        <span class="text-sm font-semibold text-gray-400">%</span>
                    </p>
                    <p class="mt-1 text-xs text-gray-500 tabular-nums">
                        À répartir :
                        <span class="font-semibold {{ $stats['reste_a_repartir'] > 0 ? 'text-amber-600' : 'text-emerald-600' }}">
                            {{ number_format($stats['reste_a_repartir'], 0, ',', ' ') }} MAD
                        </span>
                    </p>
                </div>
                <span class="rounded-lg bg-slate-100 p-2.5 text-slate-700 transition group-hover:bg-slate-200">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z" />
                    </svg>
                </span>
            </div>
            <div class="mt-3">
                <div class="h-2 w-full overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-slate-700" style="width: {{ min(100, max(0, $stats['taux_encaissement'])) }}%"></div>
                </div>
                <p class="mt-1.5 text-xs text-gray-500 tabular-nums">
                    {{ number_format($stats['ca_encaisse'], 0, ',', ' ') }} / {{ number_format($stats['ca_facture'], 0, ',', ' ') }} MAD (HT : {{ number_format($stats['ca_facture_ht'], 0, ',', ' ') }})
                </p>
            </div>
        </a>
    </div>

    {{-- Compteurs opérationnels cliquables --}}
    <div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
        <a href="{{ route('missions.index', array_filter(['statut' => 'encours', 'fournisseur_id' => $fournisseurId])) }}"
           class="group rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 transition hover:ring-blue-300">
            <div class="flex items-center justify-between">
                <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Missions actives</p>
                {!! $deltaChip($stats['evolution_missions']) !!}
            </div>
            <p class="mt-1.5 text-xl font-bold text-gray-900 tabular-nums">{{ number_format($stats['missions_encours'], 0, ',', ' ') }}</p>
            <p class="mt-0.5 text-xs text-gray-500">{{ $stats['missions_mois'] }} démarrée(s) ce mois</p>
        </a>

        <a href="{{ route('consultants.index') }}"
           class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 transition hover:ring-indigo-300">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Consultants actifs</p>
            <p class="mt-1.5 text-xl font-bold text-gray-900 tabular-nums">{{ number_format($stats['consultants_actifs'], 0, ',', ' ') }}</p>
            <p class="mt-0.5 text-xs text-gray-500">En mission en cours</p>
        </a>

        <a href="{{ route('clients.index') }}"
           class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 transition hover:ring-indigo-300">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Clients & Fournisseurs</p>
            <p class="mt-1.5 text-xl font-bold text-gray-900 tabular-nums">
                {{ number_format($stats['clients'], 0, ',', ' ') }}
                <span class="text-sm font-normal text-gray-400">/ {{ number_format($stats['fournisseurs'], 0, ',', ' ') }}</span>
            </p>
            <p class="mt-0.5 text-xs text-gray-500">{{ number_format($stats['fournisseurs'], 0, ',', ' ') }} fournisseur(s) actif(s)</p>
        </a>

        <a href="{{ route('commandes.index') }}"
           class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 transition hover:ring-indigo-300">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Pipeline commercial</p>
            <p class="mt-1.5 text-xl font-bold text-gray-900 tabular-nums">
                {{ number_format($stats['commandes_actives'], 0, ',', ' ') }}
                <span class="text-xs font-medium text-gray-500">cmd.</span>
            </p>
            <p class="mt-0.5 text-xs text-gray-500 tabular-nums">
                {{ number_format($stats['devis_count'], 0, ',', ' ') }} devis ({{ number_format($stats['devis_total_ht'], 0, ',', ' ') }} MAD HT)
            </p>
        </a>

        <a href="{{ route('stats.prestations-non-declarees', array_filter(['fournisseur_id' => $fournisseurId])) }}"
           class="group col-span-2 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 transition hover:ring-amber-300 sm:col-span-1">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Prestations non déclarées</p>
            <p class="mt-1.5 flex items-center gap-2 text-xl font-bold {{ $stats['prestations_non_declarees'] > 0 ? 'text-amber-600' : 'text-emerald-600' }} tabular-nums">
                {{ number_format($stats['prestations_non_declarees'], 0, ',', ' ') }}
                <svg class="h-4 w-4 opacity-0 transition group-hover:opacity-100" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </p>
            <p class="mt-0.5 text-xs text-gray-500">Missions sans date de fin</p>
        </a>
    </div>

    {{-- Évolution et répartition clients --}}
    <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200 lg:col-span-2">
            <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">Évolution mensuelle</h3>
                    <p class="text-xs text-gray-500">
                        CA facturé net, encaissements et répartitions sur les {{ $evolutionMois }} derniers mois
                    </p>
                </div>

                @if ($aDesRevenus)
                    <div class="inline-flex rounded-lg bg-gray-100 p-0.5" role="group" aria-label="Mode d'affichage du graphique">
                        <button type="button"
                                data-evolution-mode="montants"
                                aria-pressed="true"
                                class="rounded-md bg-indigo-600 px-2.5 py-1 text-xs font-medium text-white shadow-sm transition">
                            Montants (MAD)
                        </button>
                        <button type="button"
                                data-evolution-mode="volume"
                                aria-pressed="false"
                                class="rounded-md px-2.5 py-1 text-xs font-medium text-gray-600 transition hover:bg-gray-100">
                            Nb factures
                        </button>
                    </div>
                @endif
            </div>

            @if ($aDesRevenus)
                <div class="h-72">
                    <canvas id="chart-evolution" role="img"
                            aria-label="Graphique comparant le chiffre d'affaires facturé net, encaissé, réparti et le nombre de factures"></canvas>
                </div>
            @else
                <div class="flex h-72 items-center justify-center rounded-lg bg-gray-50 text-sm text-gray-500">
                    Aucune facture ni paiement sur cette période.
                </div>
            @endif
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">CA par client</h3>
                    <p class="text-xs text-gray-500">Top 5 clients et part de concentration</p>
                </div>
                @if ($aDesClients)
                    <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-semibold text-indigo-700 tabular-nums">
                        Top 3 : {{ number_format($concentrationTop3, 1, ',', ' ') }}%
                    </span>
                @endif
            </div>

            @if ($aDesClients)
                <div class="mx-auto mt-4 h-48 max-w-[220px]">
                    <canvas id="chart-clients" role="img"
                            aria-label="Diagramme en anneau de la répartition du chiffre d'affaires par client"></canvas>
                </div>
                <ul class="mt-4 space-y-2">
                    @foreach ($repartitionClients as $index => $item)
                        @php $color = $clientColors[$index] ?? '#94a3b8'; @endphp
                        <li class="flex items-center justify-between gap-2 text-sm">
                            <div class="flex min-w-0 items-center gap-2">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $color }}"></span>
                                @if (! empty($item['client_id']))
                                    <a href="{{ route('factures.index', array_filter(['client_id' => $item['client_id'], 'fournisseur_id' => $fournisseurId])) }}"
                                       class="truncate text-gray-700 hover:text-indigo-600 hover:underline">
                                        {{ $item['label'] }}
                                    </a>
                                @else
                                    <span class="truncate text-gray-500">{{ $item['label'] }}</span>
                                @endif
                            </div>
                            <span class="shrink-0 font-semibold text-gray-900 tabular-nums">
                                {{ number_format((float) $item['ca'], 0, ',', ' ') }} MAD
                                <span class="ml-1 text-xs font-normal text-gray-400">({{ number_format((float) $item['part'], 1, ',', ' ') }}%)</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="mt-4 flex h-56 items-center justify-center rounded-lg bg-gray-50 text-sm text-gray-500">
                    Aucune facture client sur cette période.
                </div>
            @endif
        </div>
    </div>

    {{-- Fournisseurs et consultants --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <h3 class="text-base font-semibold text-gray-900">CA par fournisseur</h3>
            <p class="text-xs text-gray-500">Top 5 des fournisseurs actifs par chiffre d'affaires facturé</p>

            @if ($aDesFournisseurs)
                <div class="mt-4 h-72">
                    <canvas id="chart-fournisseurs" role="img"
                            aria-label="Graphique en barres du chiffre d'affaires par fournisseur"></canvas>
                </div>
            @else
                <div class="mt-4 flex h-72 items-center justify-center rounded-lg bg-gray-50 text-sm text-gray-500">
                    Aucune facture fournisseur sur cette période.
                </div>
            @endif
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">Top consultants</h3>
                    <p class="text-xs text-gray-500">Classement par chiffre d'affaires facturé</p>
                </div>
                <a href="{{ route('consultants.index') }}" class="text-xs font-medium text-indigo-600 hover:underline">
                    Voir tous →
                </a>
            </div>

            @if ($topConsultants->isNotEmpty())
                <ul class="mt-5 space-y-4">
                    @foreach ($topConsultants as $consultant)
                        @php
                            $caConsultant = (float) $consultant->factures_sum_montant_ttc;
                            $largeur = $caMaxConsultants > 0 ? ($caConsultant / $caMaxConsultants) * 100 : 0;
                            $partConsultant = $caTotalConsultants > 0 ? ($caConsultant / $caTotalConsultants) * 100 : 0;
                        @endphp
                        <li>
                            <div class="flex items-center justify-between text-sm">
                                <a href="{{ route('consultants.show', $consultant) }}"
                                   class="font-medium text-gray-800 hover:text-indigo-600 hover:underline">
                                    {{ $consultant->nom }}
                                </a>
                                <span class="font-semibold text-gray-900 tabular-nums">
                                    {{ number_format($caConsultant, 0, ',', ' ') }} MAD
                                    <span class="ml-1 text-xs font-normal text-gray-400">({{ number_format($partConsultant, 1, ',', ' ') }}%)</span>
                                </span>
                            </div>
                            <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-gray-100">
                                <div class="h-full rounded-full bg-indigo-500" style="width: {{ round($largeur) }}%"></div>
                            </div>
                            <p class="mt-1 text-xs text-gray-500 tabular-nums">{{ $consultant->factures_count }} facture(s)</p>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="mt-4 flex h-64 items-center justify-center rounded-lg bg-gray-50 text-sm text-gray-500">
                    Aucun consultant facturé sur cette période.
                </div>
            @endif
        </div>
    </div>

    {{-- Données chiffrées (accessibilité / export CSV) --}}
    <details class="mt-6 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
        <summary class="flex cursor-pointer items-center justify-between text-sm font-semibold text-gray-700">
            <span>Voir les données chiffrées mensuelles</span>
            <span class="text-xs font-normal text-gray-500">{{ $evolutionMois }} mois</span>
        </summary>
        <div class="mt-4 flex justify-end">
            <button type="button"
                    id="dashboard-export-csv"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-gray-100 px-3 py-1.5 text-xs font-semibold text-gray-700 transition hover:bg-gray-200">
                Exporter CSV
            </button>
        </div>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-sm">
                <caption class="sr-only">Évolution mensuelle du chiffre d'affaires facturé net, encaissé et réparti</caption>
                <thead>
                    <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500">
                        <th scope="col" class="py-2 pr-4">Période</th>
                        <th scope="col" class="py-2 pr-4 text-right">CA facturé net</th>
                        <th scope="col" class="py-2 pr-4 text-right">CA encaissé</th>
                        <th scope="col" class="py-2 pr-4 text-right">Réparti</th>
                        <th scope="col" class="py-2 text-right">Nb factures</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($evolution as $ligne)
                        <tr class="border-b border-gray-100">
                            <th scope="row" class="py-2 pr-4 text-left font-medium text-gray-700">{{ $ligne['label'] }}</th>
                            <td class="py-2 pr-4 text-right tabular-nums">{{ number_format($ligne['facture'], 0, ',', ' ') }} MAD</td>
                            <td class="py-2 pr-4 text-right tabular-nums">{{ number_format($ligne['encaisse'], 0, ',', ' ') }} MAD</td>
                            <td class="py-2 pr-4 text-right tabular-nums">{{ number_format($ligne['reparti'], 0, ',', ' ') }} MAD</td>
                            <td class="py-2 text-right tabular-nums">{{ number_format($ligne['nb_factures'], 0, ',', ' ') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-3 text-center text-gray-500">Aucune donnée.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </details>

    @push('scripts')
        <script type="application/json" id="dashboard-chart-data">@json($chartData)</script>
        @vite('resources/js/dashboard.js')
    @endpush
@endsection
