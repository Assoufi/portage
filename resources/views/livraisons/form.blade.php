@php
    $numeroValue = old('numero_bl', $livraison->numero_bl ?? $numero ?? '');
    $dateValue = old('date_bl', $livraison->date_bl?->format('Y-m-d') ?? date('Y-m-d'));
    $statutValue = old('statut', $livraison->statut ?? true);
@endphp

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <div class="md:col-span-2">
        <label for="facture_id" class="block text-sm font-medium text-gray-700 mb-2">Facture *</label>
        <select name="facture_id" id="facture_id"
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 @error('facture_id') border-red-500 @enderror"
                required>
            <option value="">Sélectionner une facture...</option>
            @foreach($factures as $facture)
                <option value="{{ $facture->id }}" {{ old('facture_id', $livraison->facture_id) == $facture->id ? 'selected' : '' }}>
                    {{ $facture->numero_facture }} — {{ $facture->client?->nom ?? 'N/A' }}
                </option>
            @endforeach
        </select>
        <p class="text-xs text-gray-500 mt-1">
            Seules les factures sans bon de livraison sont proposées.
        </p>
        @error('facture_id')
            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="numero_bl" class="block text-sm font-medium text-gray-700 mb-2">N° Bon de Livraison *</label>
        <input type="text" name="numero_bl" id="numero_bl" maxlength="50"
               value="{{ $numeroValue }}"
               class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 @error('numero_bl') border-red-500 @enderror"
               required>
        @error('numero_bl')
            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="date_bl" class="block text-sm font-medium text-gray-700 mb-2">Date du BL *</label>
        <input type="date" name="date_bl" id="date_bl"
               value="{{ $dateValue }}"
               class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 @error('date_bl') border-red-500 @enderror"
               required>
        @error('date_bl')
            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="statut" class="block text-sm font-medium text-gray-700 mb-2">Statut</label>
        <select name="statut" id="statut"
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 @error('statut') border-red-500 @enderror">
            <option value="1" {{ $statutValue ? 'selected' : '' }}>Actif</option>
            <option value="0" {{ ! $statutValue ? 'selected' : '' }}>Inactif</option>
        </select>
        @error('statut')
            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
        @enderror
    </div>
</div>
