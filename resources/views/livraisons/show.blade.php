@extends('layouts.app')

@section('title', 'Bon de Livraison '.$livraison->numero_bl)

@section('header')
    <div class="flex justify-between items-center">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Bon de Livraison {{ $livraison->numero_bl }}
        </h2>
        <div class="flex space-x-2">
            <a href="{{ route('livraisons.pdf', $livraison) }}" target="_blank" rel="noopener"
               class="bg-gray-600 hover:bg-gray-800 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                Imprimer le PDF
            </a>
            <a href="{{ route('livraisons.edit', $livraison) . (request()->getQueryString() ? '?' . request()->getQueryString() : '') }}"
               class="bg-yellow-500 hover:bg-yellow-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                Modifier
            </a>
            <a href="{{ route('livraisons.index') . (request()->getQueryString() ? '?' . request()->getQueryString() : '') }}"
               class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                Retour
            </a>
        </div>
    </div>
@endsection

@section('content')
    @php($facture = $livraison->facture)
    @php($client = $facture?->client)
    @php($devise = $client?->devise ?? 'MAD')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Informations du bon de livraison</h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-gray-600">Numéro BL</p>
                            <p class="font-mono font-medium">{{ $livraison->numero_bl }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Statut</p>
                            {!! $livraison->statut_badge !!}
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Date du BL</p>
                            <p class="font-medium">{{ $livraison->date_bl_formatee }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Facture liée</p>
                            <p class="font-mono font-medium">{{ $facture?->numero_facture ?? '—' }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Fournisseur</p>
                            <p class="font-medium">{{ $facture?->fournisseur?->nom ?? '—' }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Date de facture</p>
                            <p class="font-medium">{{ $facture?->date_facture_formatee ?? '—' }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-6 bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Client</h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-gray-600">Nom</p>
                            <p class="font-medium">{{ $client?->nom ?? '—' }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Adresse</p>
                            <p class="font-medium">{{ $client?->adresse ?? '—' }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">Type d'identification</p>
                            <p class="font-medium">{{ $client?->type_identification ?? '—' }}</p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-600">N° d'identification</p>
                            <p class="font-medium">{{ $client?->num_identification ?? '—' }}</p>
                        </div>
                    </div>
                </div>
            </div>

            @if($facture && $facture->details->count() > 0)
                <div class="mt-6 bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">Détails de la facture</h3>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Désignation</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Quantité</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Prix unitaire HT</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total HT</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">TVA</th>
                                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Montant TTC</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    @foreach($facture->details as $detail)
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-3 text-sm font-medium">{{ $detail->designation }}</td>
                                            <td class="px-4 py-3 text-right text-sm">{{ $detail->quantite }}</td>
                                            <td class="px-4 py-3 text-right text-sm">{{ $detail->prix_unitaire_formate }}</td>
                                            <td class="px-4 py-3 text-right text-sm">{{ $detail->montant_ht_formate }}</td>
                                            <td class="px-4 py-3 text-right text-sm">{{ $detail->montant_tva_formate }}</td>
                                            <td class="px-4 py-3 text-right text-sm font-medium">{{ $detail->montant_ttc_formate }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="bg-gray-50">
                                    <tr>
                                        <td colspan="3" class="px-4 py-3 text-right text-sm font-semibold text-gray-700">Total HT</td>
                                        <td class="px-4 py-3 text-right text-sm font-bold text-gray-900">{{ $facture->total_ht_formate }}</td>
                                        <td class="px-4 py-3 text-right text-sm font-bold text-gray-900">{{ number_format($facture->details->sum('montant_tva'), 2, ',', ' ') }}</td>
                                        <td class="px-4 py-3 text-right text-sm font-bold text-gray-900">{{ $facture->montant_ttc_formate }}</td>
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
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Total HT:</span>
                            <span class="font-medium">{{ $facture?->total_ht_formate ?? '0,00' }}</span>
                        </div>

                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">TVA ({{ $facture?->taux_tva ?? 20 }}%):</span>
                            <span class="font-medium">{{ number_format(($facture?->montant_ttc ?? 0) - ($facture?->total_ht ?? 0), 2, ',', ' ') }}</span>
                        </div>

                        <div class="border-t pt-2"></div>

                        <div class="flex justify-between items-center">
                            <span class="text-gray-600 font-semibold">Montant TTC:</span>
                            <span class="font-bold text-xl">{{ $facture?->montant_ttc_formate ?? '0,00' }}</span>
                        </div>

                        <p class="text-xs text-gray-500">Devise : {{ $devise }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
