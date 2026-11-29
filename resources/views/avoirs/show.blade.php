@extends('layouts.app')

@section('title', 'Avoir '.$avoir->numero_avoir)

@section('header')
    <div class="flex justify-between items-center">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Avoir {{ $avoir->numero_avoir }}
        </h2>
        <div class="space-x-2">
            <a href="{{ route('avoirs.pdf', ['avoir' => $avoir, 'signe' => 1]) }}" target="_blank"
               class="bg-gray-600 hover:bg-gray-800 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                Imprimer signé
            </a>
            <a href="{{ route('avoirs.pdf', ['avoir' => $avoir, 'signe' => 0]) }}" target="_blank"
               class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                Imprimer non signé
            </a>
            <a href="{{ route('avoirs.edit', $avoir) . (request()->getQueryString() ? '?' . request()->getQueryString() : '') }}"
               class="bg-yellow-500 hover:bg-yellow-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                Modifier
            </a>
            <a href="{{ route('avoirs.index') . (request()->getQueryString() ? '?' . request()->getQueryString() : '') }}"
               class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                Retour
            </a>
        </div>
    </div>
@endsection

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Informations de l'avoir</h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-gray-600">Numéro d'avoir</p>
                            <p class="font-mono font-medium">{{ $avoir->numero_avoir }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Statut</p>
                            {!! $avoir->statut_badge !!}
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Date de l'avoir</p>
                            <p class="font-medium">{{ $avoir->date_avoir_formatee }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Type</p>
                            <p class="font-medium">{{ $avoir->type_label }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Client</p>
                            <p class="font-medium">{{ $avoir->client?->nom ?? '—' }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Fournisseur</p>
                            <p class="font-medium">{{ $avoir->fournisseur?->nom ?? '—' }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Consultant</p>
                            <p class="font-medium">{{ $avoir->consultant?->nom ?? '—' }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Mission</p>
                            <p class="font-medium">{{ $avoir->mission?->titre ?? '—' }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Facture d'origine</p>
                            @if($avoir->facture)
                                <a href="{{ route('factures.show', $avoir->facture) }}"
                                   class="font-semibold text-indigo-600 hover:text-indigo-800">
                                    {{ $avoir->facture->numero_facture }}
                                </a>
                            @else
                                <p class="font-medium text-gray-400">—</p>
                            @endif
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Date de création</p>
                            <p class="font-medium">{{ $avoir->created_at->format('d/m/Y H:i') }}</p>
                        </div>

                        @if($avoir->motif)
                        <div class="md:col-span-2">
                            <p class="text-sm text-gray-600">Motif</p>
                            <p class="text-sm">{{ $avoir->motif }}</p>
                        </div>
                        @endif

                        @if($avoir->remarques)
                        <div class="md:col-span-2">
                            <p class="text-sm text-gray-600">Remarques</p>
                            <p class="text-sm whitespace-pre-line">{{ $avoir->remarques }}</p>
                        </div>
                        @endif
                    </div>
                </div>
            </div>

            @if($avoir->details->count() > 0)
            <div class="mt-6 bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Détails de l'avoir</h3>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Désignation</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Quantité</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Prix unitaire HT</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total HT</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">TVA ({{ $avoir->taux_tva }}%)</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Montant TTC</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach($avoir->details as $detail)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3">
                                            <div class="text-sm font-medium">{{ $detail->designation }}</div>
                                        </td>
                                        <td class="px-4 py-3 text-right text-sm">{{ $detail->quantite }}</td>
                                        <td class="px-4 py-3 text-right text-sm">{{ $detail->prix_unitaire_formate }}</td>
                                        <td class="px-4 py-3 text-right text-sm">{{ $detail->montant_ht_formate }}</td>
                                        <td class="px-4 py-3 text-right text-sm">{{ number_format($detail->montant_ht * ($avoir->taux_tva ?? 20) / 100, 2, ',', ' ') }}</td>
                                        <td class="px-4 py-3 text-right text-sm font-medium">{{ number_format($detail->montant_ht * (1 + ($avoir->taux_tva ?? 20) / 100), 2, ',', ' ') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-gray-50">
                                <tr>
                                    <td colspan="3" class="px-4 py-3 text-right text-sm font-semibold text-gray-700">Total HT</td>
                                    <td class="px-4 py-3 text-right text-sm font-bold text-gray-900">{{ $avoir->total_ht_formate }}</td>
                                    <td class="px-4 py-3 text-right text-sm font-bold text-gray-900">{{ number_format(max(0, ($avoir->montant_ttc ?? 0) - ($avoir->total_ht ?? 0)), 2, ',', ' ') }}</td>
                                    <td class="px-4 py-3 text-right text-sm font-bold text-gray-900">{{ $avoir->montant_ttc_formate }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
            @endif
        </div>

        <div>
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Détails financiers</h3>

                    <div class="space-y-3">
                        @if($avoir->total_ht)
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Total HT:</span>
                            <span class="font-medium">{{ $avoir->total_ht_formate }}</span>
                        </div>

                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">TVA ({{ $avoir->taux_tva }}%):</span>
                            <span class="font-medium">{{ number_format(max(0, ($avoir->montant_ttc ?? 0) - ($avoir->total_ht ?? 0)), 2, ',', ' ') }}</span>
                        </div>

                        <div class="border-t pt-2"></div>
                        @endif

                        <div class="flex justify-between items-center">
                            <span class="text-gray-600 font-semibold">Montant TTC:</span>
                            <span class="font-bold text-xl">{{ $avoir->montant_ttc_formate }}</span>
                        </div>

                        <div class="pt-4">
                            <form method="POST" action="{{ route('avoirs.destroy', $avoir) }}"
                                  onsubmit="return confirm('Supprimer cet avoir ?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                                    Supprimer l'avoir
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
