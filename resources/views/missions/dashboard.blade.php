{{-- resources/views/missions/dashboard.blade.php --}}
@extends('layouts.app')

@section('title', 'Dashboard')

@section('header')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-gray-900">Tableau de bord</h2>
            <p class="mt-1 text-sm text-gray-500">Vue d'ensemble de l'activité portage salarial.</p>
        </div>

        <nav class="inline-flex rounded-lg bg-white p-1 shadow-sm ring-1 ring-gray-200" aria-label="Période d'analyse">
            @foreach ([3 => '3 mois', 6 => '6 mois', 12 => '12 mois'] as $valeur => $libelle)
                <a href="{{ route('dashboard', ['periode' => $valeur]) }}"
                   @if ((int) $periode === $valeur) aria-current="page" @endif
                   class="rounded-md px-3 py-1.5 text-sm font-medium transition
                       {{ (int) $periode === $valeur ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100' }}">
                    {{ $libelle }}
                </a>
            @endforeach
        </nav>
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
            || array_sum(array_map('floatval', $chartData['evolution']['encaisse'])) > 0;
    @endphp

    {{-- Indicateurs principaux --}}
    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="relative overflow-hidden rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <div class="absolute inset-x-0 top-0 h-1 bg-indigo-500"></div>
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-500">CA facturé (TTC)</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-gray-900 tabular-nums">
                        {{ number_format($stats['ca_facture'], 0, ',', ' ') }}
                        <span class="text-sm font-semibold text-gray-400">MAD</span>
                    </p>
                </div>
                <span class="rounded-lg bg-indigo-50 p-2.5 text-indigo-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </span>
            </div>
            <div class="mt-4 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    {!! $deltaChip($stats['evolution_facture']) !!}
                    <span class="text-xs text-gray-500">ce mois-ci</span>
                </div>
                @if ($sparkFacture)
                    <svg class="h-8 w-24 text-indigo-500" viewBox="0 0 100 30" preserveAspectRatio="none" role="img" aria-label="Tendance du CA facturé">
                        <polyline points="{{ implode(' ', $sparkFacture) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                @endif
            </div>
        </div>

        <div class="relative overflow-hidden rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <div class="absolute inset-x-0 top-0 h-1 bg-teal-500"></div>
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-500">CA encaissé</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-gray-900 tabular-nums">
                        {{ number_format($stats['ca_encaisse'], 0, ',', ' ') }}
                        <span class="text-sm font-semibold text-gray-400">MAD</span>
                    </p>
                </div>
                <span class="rounded-lg bg-teal-50 p-2.5 text-teal-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                    </svg>
                </span>
            </div>
            <div class="mt-4 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    {!! $deltaChip($stats['evolution_encaisse']) !!}
                    <span class="text-xs text-gray-500">ce mois-ci</span>
                </div>
                @if ($sparkEncaisse)
                    <svg class="h-8 w-24 text-teal-500" viewBox="0 0 100 30" preserveAspectRatio="none" role="img" aria-label="Tendance du CA encaissé">
                        <polyline points="{{ implode(' ', $sparkEncaisse) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                @endif
            </div>
        </div>

        <div class="relative overflow-hidden rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <div class="absolute inset-x-0 top-0 h-1 bg-blue-500"></div>
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-500">Missions actives</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-gray-900 tabular-nums">
                        {{ number_format($stats['missions_encours'], 0, ',', ' ') }}
                    </p>
                </div>
                <span class="rounded-lg bg-blue-50 p-2.5 text-blue-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                    </svg>
                </span>
            </div>
            <div class="mt-4 flex items-center gap-2">
                {!! $deltaChip($stats['evolution_missions']) !!}
                <span class="text-xs text-gray-500">{{ $stats['missions_mois'] }} démarrée(s) ce mois</span>
            </div>
        </div>

        <div class="relative overflow-hidden rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <div class="absolute inset-x-0 top-0 h-1 bg-violet-500"></div>
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-500">Taux d'encaissement</p>
                    <p class="mt-2 text-2xl font-bold tracking-tight text-gray-900 tabular-nums">
                        {{ number_format($stats['taux_encaissement'], 1, ',', ' ') }}
                        <span class="text-sm font-semibold text-gray-400">%</span>
                    </p>
                </div>
                <span class="rounded-lg bg-violet-50 p-2.5 text-violet-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z" />
                    </svg>
                </span>
            </div>
            <div class="mt-4">
                <div class="h-2 w-full overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-violet-500" style="width: {{ min(100, max(0, $stats['taux_encaissement'])) }}%"></div>
                </div>
                <p class="mt-2 text-xs text-gray-500">{{ number_format($stats['ca_encaisse'], 0, ',', ' ') }} sur {{ number_format($stats['ca_facture'], 0, ',', ' ') }} MAD facturés</p>
            </div>
        </div>
    </div>

    {{-- Compteurs secondaires --}}
    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Clients</p>
            <p class="mt-1 text-xl font-bold text-gray-900 tabular-nums">{{ number_format($stats['clients'], 0, ',', ' ') }}</p>
        </div>
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Fournisseurs</p>
            <p class="mt-1 text-xl font-bold text-gray-900 tabular-nums">{{ number_format($stats['fournisseurs'], 0, ',', ' ') }}</p>
        </div>
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Consultants actifs</p>
            <p class="mt-1 text-xl font-bold text-gray-900 tabular-nums">{{ number_format($stats['consultants_actifs'], 0, ',', ' ') }}</p>
        </div>
        <a href="{{ route('stats.prestations-non-declarees') }}"
           class="group rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 transition hover:ring-amber-300">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Prestations non déclarées</p>
            <p class="mt-1 flex items-center gap-2 text-xl font-bold text-amber-600 tabular-nums">
                {{ number_format($stats['prestations_non_declarees'], 0, ',', ' ') }}
                <svg class="h-4 w-4 opacity-0 transition group-hover:opacity-100" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </p>
        </a>
    </div>

    {{-- Évolution et répartition clients --}}
    <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200 lg:col-span-2">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">Évolution du CA et du nombre de factures</h3>
                    <p class="text-xs text-gray-500">CA facturé, encaissé et nombre de factures sur les {{ $periode }} derniers mois</p>
                </div>
            </div>

            @if ($aDesRevenus)
                <div class="h-72">
                    <canvas id="chart-evolution" role="img"
                            aria-label="Graphique comparant le chiffre d'affaires facturé, encaissé et le nombre de factures sur les {{ $periode }} derniers mois"></canvas>
                </div>
            @else
                <div class="flex h-72 items-center justify-center rounded-lg bg-gray-50 text-sm text-gray-500">
                    Aucune facture ni paiement sur cette période.
                </div>
            @endif
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <h3 class="text-base font-semibold text-gray-900">CA par client</h3>
            <p class="text-xs text-gray-500">Répartition des 5 principaux clients</p>

            @if ($aDesClients)
                <div class="mx-auto mt-4 h-56 max-w-xs">
                    <canvas id="chart-clients" role="img"
                            aria-label="Diagramme en anneau de la répartition du chiffre d'affaires par client"></canvas>
                </div>
                <ul class="mt-4 space-y-2">
                    @foreach ($topClients as $client)
                        <li class="flex items-center justify-between text-sm">
                            <span class="truncate text-gray-700">{{ $client->client?->nom ?? 'Client supprimé' }}</span>
                            <span class="ml-2 shrink-0 font-semibold text-gray-900 tabular-nums">{{ number_format((float) $client->ca, 0, ',', ' ') }} MAD</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="mt-4 flex h-56 items-center justify-center rounded-lg bg-gray-50 text-sm text-gray-500">
                    Aucune facture client.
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
                    Aucune facture fournisseur.
                </div>
            @endif
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <h3 class="text-base font-semibold text-gray-900">Top consultants</h3>
            <p class="text-xs text-gray-500">Classement par chiffre d'affaires facturé</p>

            @if ($topConsultants->isNotEmpty())
                <ul class="mt-5 space-y-4">
                    @foreach ($topConsultants as $consultant)
                        @php
                            $caConsultant = (float) $consultant->factures_sum_montant_ttc;
                            $largeur = $caMaxConsultants > 0 ? ($caConsultant / $caMaxConsultants) * 100 : 0;
                        @endphp
                        <li>
                            <div class="flex items-center justify-between text-sm">
                                <span class="font-medium text-gray-800">{{ $consultant->nom }}</span>
                                <span class="font-semibold text-gray-900 tabular-nums">{{ number_format($caConsultant, 0, ',', ' ') }} MAD</span>
                            </div>
                            <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-gray-100">
                                <div class="h-full rounded-full bg-blue-500" style="width: {{ round($largeur) }}%"></div>
                            </div>
                            <p class="mt-1 text-xs text-gray-500 tabular-nums">{{ $consultant->factures_count }} facture(s)</p>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="mt-4 flex h-64 items-center justify-center rounded-lg bg-gray-50 text-sm text-gray-500">
                    Aucun consultant avec des factures.
                </div>
            @endif
        </div>
    </div>

    {{-- Données chiffrées (accessibilité / impression) --}}
    <details class="mt-6 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
        <summary class="cursor-pointer text-sm font-semibold text-gray-700">Voir les données chiffrées</summary>
        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full text-sm">
                <caption class="sr-only">Évolution mensuelle du chiffre d'affaires facturé et encaissé</caption>
                <thead>
                    <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500">
                        <th scope="col" class="py-2 pr-4">Période</th>
                        <th scope="col" class="py-2 pr-4 text-right">CA facturé</th>
                        <th scope="col" class="py-2 pr-4 text-right">CA encaissé</th>
                        <th scope="col" class="py-2 text-right">Nb factures</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($evolution as $ligne)
                        <tr class="border-b border-gray-100">
                            <th scope="row" class="py-2 pr-4 text-left font-medium text-gray-700">{{ $ligne['label'] }}</th>
                            <td class="py-2 pr-4 text-right tabular-nums">{{ number_format($ligne['facture'], 0, ',', ' ') }} MAD</td>
                            <td class="py-2 pr-4 text-right tabular-nums">{{ number_format($ligne['encaisse'], 0, ',', ' ') }} MAD</td>
                            <td class="py-2 text-right tabular-nums">{{ number_format($ligne['nb_factures'], 0, ',', ' ') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-3 text-center text-gray-500">Aucune donnée.</td>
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
