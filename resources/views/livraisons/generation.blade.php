@extends('layouts.app')

@section('title', 'Création groupée de bons de livraison')

@section('header')
    <div class="flex justify-between items-center">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Création groupée de bons de livraison
            </h2>
            <p class="text-sm text-gray-500 mt-1">
                Sélectionnez les factures puis générez un bon de livraison pour chacune.
            </p>
        </div>
        <a href="{{ route('livraisons.index') }}"
           class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
            Retour aux bons de livraison
        </a>
    </div>
@endsection

@section('content')
    @if($rapport)
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6 border-l-4 border-blue-500">
            <div class="p-6">
                <h3 class="font-semibold text-gray-800 mb-3">Rapport de génération</h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                    <div class="bg-green-50 rounded-lg p-4">
                        <p class="text-sm text-green-700">Bons créés</p>
                        <p class="text-2xl font-bold text-green-800">{{ $rapport['crees'] }}</p>
                    </div>
                    <div class="bg-yellow-50 rounded-lg p-4">
                        <p class="text-sm text-yellow-700">Ignorés (BL existant)</p>
                        <p class="text-2xl font-bold text-yellow-800">{{ $rapport['ignores_existants'] }}</p>
                    </div>
                    <div class="bg-red-50 rounded-lg p-4">
                        <p class="text-sm text-red-700">Erreurs</p>
                        <p class="text-2xl font-bold text-red-800">{{ count($rapport['erreurs']) }}</p>
                    </div>
                </div>

                @if(count($rapport['erreurs']) > 0)
                    <div class="bg-red-50 border border-red-200 rounded-md p-4">
                        <p class="text-sm font-medium text-red-800 mb-2">Détail des erreurs</p>
                        <ul class="text-sm text-red-700 list-disc list-inside space-y-1">
                            @foreach($rapport['erreurs'] as $erreur)
                                <li>
                                    Facture {{ $erreur['numero_facture'] ?? $erreur['facture_id'] }} :
                                    {{ $erreur['message'] }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if($rapport['crees'] > 0)
                    <a href="{{ route('livraisons.index') }}" class="inline-block mt-4 text-sm text-blue-600 hover:text-blue-900">
                        Voir les bons de livraison créés
                    </a>
                @endif
            </div>
        </div>
    @endif

    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
        <div class="p-6">
            <form method="GET" action="{{ route('livraisons.generation') }}" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Client</label>
                    <select name="client_id" class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                        <option value="">Tous</option>
                        @foreach($clients as $client)
                            <option value="{{ $client->id }}" {{ request('client_id') == $client->id ? 'selected' : '' }}>
                                {{ $client->nom }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Fournisseur</label>
                    <select name="fournisseur_id" class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                        <option value="">Tous</option>
                        @foreach($fournisseurs as $fournisseur)
                            <option value="{{ $fournisseur->id }}" {{ request('fournisseur_id') == $fournisseur->id ? 'selected' : '' }}>
                                {{ $fournisseur->nom }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Période</label>
                    <input type="month" name="periode" value="{{ request('periode') }}"
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Bon de livraison</label>
                    <select name="livraison" class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                        <option value="">Toutes les factures</option>
                        <option value="sans_bl" {{ request('livraison') === 'sans_bl' ? 'selected' : '' }}>Sans bon de livraison</option>
                        <option value="avec_bl" {{ request('livraison') === 'avec_bl' ? 'selected' : '' }}>Avec bon de livraison</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Date début</label>
                    <input type="date" name="date_debut" value="{{ request('date_debut') }}"
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Date fin</label>
                    <input type="date" name="date_fin" value="{{ request('date_fin') }}"
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Recherche</label>
                    <input type="text" name="recherche" value="{{ request('recherche') }}" placeholder="N° facture, client, fournisseur..."
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                </div>

                <div class="flex items-end space-x-2">
                    <button type="submit" class="flex-1 bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                        Filtrer
                    </button>
                    @if(request()->anyFilled(['client_id', 'fournisseur_id', 'periode', 'livraison', 'date_debut', 'date_fin', 'recherche']))
                        <a href="{{ route('livraisons.generation') }}" class="flex-1 bg-red-500 hover:bg-red-700 text-white font-bold py-2 px-4 rounded-lg text-center transition duration-300">
                            Réinitialiser
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <form method="POST" action="{{ route('livraisons.generation.store') }}" id="generationForm">
        @csrf

        @error('facture_ids')
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">{{ $message }}</div>
        @enderror
        @error('facture_ids.*')
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">{{ $message }}</div>
        @enderror
        @error('date_bl')
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">{{ $message }}</div>
        @enderror

        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-4 border-b border-gray-200 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div class="flex items-center gap-4">
                    <label class="inline-flex items-center gap-2 text-sm font-medium text-gray-700">
                        <input type="checkbox" id="selectAll"
                               class="rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                        Tout sélectionner
                    </label>
                    <span class="text-sm text-gray-500">
                        <span id="selectionCount">0</span> facture(s) sélectionnée(s)
                    </span>
                </div>

                <div class="flex items-end gap-2">
                    <div>
                        <label for="dateBl" class="block text-xs font-medium text-gray-700 mb-1">
                            Date du BL (optionnel)
                        </label>
                        <input type="date" name="date_bl" id="dateBl" value="{{ old('date_bl') }}"
                               title="Laisser vide pour reprendre la date de chaque facture"
                               class="rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200">
                    </div>
                    <button type="submit" id="genererBtn" disabled
                            class="bg-teal-600 hover:bg-teal-800 disabled:opacity-50 disabled:cursor-not-allowed text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                        Générer les BL
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-12"></th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">N° Facture</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Client</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fournisseur</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date facture</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Montant TTC</th>
                            <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Bon de livraison</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @forelse($factures as $facture)
                            @php($dejaLivree = (bool) $facture->livraisons_exists)
                            <tr class="{{ $dejaLivree ? 'bg-gray-50' : 'hover:bg-gray-50' }} transition duration-150">
                                <td class="px-4 py-4 whitespace-nowrap text-center">
                                    <input type="checkbox" name="facture_ids[]" value="{{ $facture->id }}"
                                           class="facture-checkbox rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200"
                                           @disabled($dejaLivree)>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-mono font-medium text-gray-900">
                                    {{ $facture->numero_facture }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    {{ $facture->client?->nom ?? '—' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    {{ $facture->fournisseur?->nom ?? '—' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    {{ $facture->date_facture?->format('d/m/Y') ?? '—' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium text-gray-900">
                                    {{ number_format($facture->montant_ttc ?? 0, 2, ',', ' ') }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center">
                                    @if($dejaLivree)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                            BL existant
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                            À générer
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-4 text-center text-gray-500">
                                    Aucune facture ne correspond aux filtres.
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
    </form>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('generationForm');
            const selectAll = document.getElementById('selectAll');
            const countEl = document.getElementById('selectionCount');
            const genererBtn = document.getElementById('genererBtn');

            const checkboxes = () => Array.from(form.querySelectorAll('.facture-checkbox:not(:disabled)'));

            function updateState() {
                const boxes = checkboxes();
                const selected = boxes.filter((box) => box.checked).length;

                countEl.textContent = selected;
                genererBtn.disabled = selected === 0;

                if (selectAll) {
                    selectAll.checked = boxes.length > 0 && selected === boxes.length;
                    selectAll.indeterminate = selected > 0 && selected < boxes.length;
                }
            }

            if (selectAll) {
                selectAll.addEventListener('change', function () {
                    checkboxes().forEach((box) => { box.checked = selectAll.checked; });
                    updateState();
                });
            }

            checkboxes().forEach((box) => box.addEventListener('change', updateState));

            form.addEventListener('submit', function (event) {
                const selected = checkboxes().filter((box) => box.checked).length;

                if (selected === 0) {
                    event.preventDefault();

                    return;
                }

                if (!window.confirm('Générer ' + selected + ' bon(s) de livraison ? Les factures déjà livrées seront ignorées.')) {
                    event.preventDefault();

                    return;
                }

                genererBtn.disabled = true;
                genererBtn.textContent = 'Génération...';
            });

            updateState();
        });
    </script>
@endpush
