@extends('layouts.app')

@section('title', 'Factures non réglées')

@section('header')
    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Factures non réglées
    </h2>
@endsection

@section('content')
    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
        <div class="p-6">
            <form method="GET" action="{{ route('factures.non-reglees') }}" id="filtreFacturesNonRegleesForm" class="grid grid-cols-1 md:grid-cols-5 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="client_id">Client</label>
                    <select name="client_id" id="client_id"
                            class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                        <option value="">Tous les clients</option>
                        @foreach($clients as $client)
                            <option value="{{ $client->id }}" {{ (string) request('client_id') === (string) $client->id ? 'selected' : '' }}>
                                {{ $client->nom }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="consultant_id">Consultant</label>
                    <select name="consultant_id" id="consultant_id"
                            class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                        <option value="">Tous les consultants</option>
                        @foreach($consultants as $consultant)
                            <option value="{{ $consultant->id }}" {{ (string) request('consultant_id') === (string) $consultant->id ? 'selected' : '' }}>
                                {{ $consultant->nom }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="fournisseur_id">Fournisseur</label>
                    <select name="fournisseur_id" id="fournisseur_id"
                            class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                        <option value="">Tous les fournisseurs</option>
                        @foreach($fournisseurs as $fournisseur)
                            <option value="{{ $fournisseur->id }}" {{ (string) request('fournisseur_id') === (string) $fournisseur->id ? 'selected' : '' }}>
                                {{ $fournisseur->nom }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="date_debut">Date Début</label>
                    <input type="date" name="date_debut" id="date_debut" value="{{ request('date_debut') }}"
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="date_fin">Date Fin</label>
                    <input type="date" name="date_fin" id="date_fin" value="{{ request('date_fin') }}"
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                </div>

                <div class="md:col-span-5 flex items-end space-x-2">
                    <button type="submit" class="flex-1 bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                        Filtrer
                    </button>
                    <button type="button" id="notifierBtn"
                            class="flex-1 bg-indigo-500 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                        Notifier
                    </button>
                    @if(request()->anyFilled(['client_id', 'consultant_id', 'fournisseur_id', 'date_debut', 'date_fin']))
                        <a href="{{ route('factures.non-reglees') }}" class="flex-1 bg-red-500 hover:bg-red-700 text-white font-bold py-2 px-4 rounded-lg text-center transition duration-300">
                            Réinitialiser
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="mb-3 flex flex-wrap items-baseline gap-x-6 gap-y-1 text-sm text-gray-600">
        <span>{{ $factures->total() }} facture{{ $factures->total() > 1 ? 's' : '' }} non réglée{{ $factures->total() > 1 ? 's' : '' }}</span>
        <span>Total HT : <strong class="text-gray-900">{{ number_format($totalHt, 2, ',', ' ') }}</strong></span>
        <span>Total TTC : <strong class="text-gray-900">{{ number_format($totalTtc, 2, ',', ' ') }}</strong></span>
    </div>

    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            <input type="checkbox" id="selectAllFactures"
                                   class="rounded border-gray-300 text-blue-600 shadow-sm focus:ring-blue-500"
                                   title="Tout sélectionner">
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Client</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fournisseur</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Consultant</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">N° Facture</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date Facture</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Période</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Échéance</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Montant TTC</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($factures as $facture)
                        <tr class="hover:bg-gray-50 transition duration-150" data-facture-id="{{ $facture->id }}">
                            <td class="px-4 py-4 whitespace-nowrap text-center">
                                <input type="checkbox" name="facture_ids[]" value="{{ $facture->id }}"
                                       class="facture-checkbox rounded border-gray-300 text-blue-600 shadow-sm focus:ring-blue-500">
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                {{ $facture->client->nom ?? '—' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                {{ $facture->fournisseur->nom ?? '—' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                {{ $facture->consultant->nom ?? '—' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-mono font-medium text-gray-900">
                                {{ $facture->numero_facture }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                {{ $facture->date_facture_formatee }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                {{ $facture->periode?->format('m/Y') ?? '—' }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                {{ $facture->date_echeance_formatee }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium text-gray-900">
                                {{ $facture->montant_ttc_formate }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <div class="flex items-center justify-end">
                                    <a href="{{ route('factures.pdf', $facture) }}" target="_blank" rel="noopener"
                                       class="inline-flex items-center justify-center w-8 h-8 rounded-full bg-gray-100 text-gray-600 hover:bg-gray-200 hover:text-gray-800 transition duration-150"
                                       title="Télécharger le PDF">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z" />
                                        </svg>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-6 py-4 text-center text-gray-500">
                                Aucune facture non réglée trouvée.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="px-6 py-4 border-t border-gray-200">
            {{ $factures->withQueryString()->links() }}
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('filtreFacturesNonRegleesForm');
            if (!form) return;

            // Mise à jour dynamique : toute modification d'un critère relance la recherche.
            form.querySelectorAll('select, input[type="date"]').forEach(function (champ) {
                champ.addEventListener('change', function () {
                    form.requestSubmit();
                });
            });

            const notifierBtn = document.getElementById('notifierBtn');
            const selectAll = document.getElementById('selectAllFactures');
            const cases = () => Array.from(document.querySelectorAll('.facture-checkbox'));

            if (selectAll) {
                selectAll.addEventListener('change', function () {
                    cases().forEach(function (c) { c.checked = selectAll.checked; });
                });
            }

            if (notifierBtn) {
                notifierBtn.addEventListener('click', function () {
                    const ids = cases().filter(c => c.checked).map(c => c.value);

                    if (ids.length === 0) {
                        window.notify?.warning('Sélectionnez au moins une facture à notifier.');
                        return;
                    }

                    notifierBtn.disabled = true;
                    notifierBtn.classList.add('opacity-50', 'cursor-wait');

                    axios.post('{{ route('factures.notifier') }}', { facture_ids: ids })
                        .then(function ({ data }) {
                            const erreurs = data.erreurs ?? [];

                            if (data.envoyes > 0) {
                                window.notify?.success(data.message);
                            }
                            if (erreurs.length > 0) {
                                window.notify?.warning(erreurs.join(' '));
                            }
                            if (data.envoyes === 0 && erreurs.length === 0) {
                                window.notify?.warning('Aucun email envoyé.');
                            }

                            cases().forEach(function (c) { c.checked = false; });
                            if (selectAll) selectAll.checked = false;
                        })
                        .catch(function (err) {
                            const msg = err?.response?.data?.message
                                || (err?.response?.status === 422
                                    ? 'Sélection invalide.'
                                    : 'Erreur lors de l\'envoi des notifications.');
                            window.notify?.error(msg);
                        })
                        .finally(function () {
                            notifierBtn.disabled = false;
                            notifierBtn.classList.remove('opacity-50', 'cursor-wait');
                        });
                });
            }
        });
    </script>
@endpush
