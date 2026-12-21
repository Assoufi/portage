<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FactureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $facture = $this->route('facture');

        return [
            'fournisseur_id' => [
                'required',
                'exists:fournisseurs,id',
                Rule::exists('fournisseurs', 'id')->where('statut', true),
            ],
            'client_id' => [
                'required',
                'exists:clients,id',
                Rule::exists('clients', 'id')->where('statut', true),
            ],
            'consultant_id' => [
                'nullable',
                'exists:consultants,id',
                Rule::exists('consultants', 'id')->where('statut', true),
            ],
            'mission_id' => [
                'nullable',
                'exists:missions,id',
            ],
            'numero_facture' => [
                'required',
                'string',
                'max:50',
                Rule::unique('factures', 'numero_facture')
                    ->ignore($facture?->id)
                    ->where(fn ($query) => $query->where('fournisseur_id', $this->input('fournisseur_id'))),
            ],
            'numero_bcm' => [
                'nullable',
                'string',
                'max:50',
            ],
            'date_facture' => [
                'required',
                'date',
            ],
            'designation' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'quantite' => [
                'nullable',
                'integer',
                'min:1',
            ],
            'prix_unitaire' => [
                'nullable',
                'numeric',
                'min:0',
                'regex:/^\d+(\.\d{1,2})?$/',
            ],
            'total_ht' => [
                'nullable',
                'numeric',
                'min:0',
                'regex:/^\d+(\.\d{1,2})?$/',
            ],
            'taux_tva' => [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
            ],
            'montant_ttc' => [
                'required',
                'numeric',
                'min:0.01',
                'max:99999999.99',
                'regex:/^\d+(\.\d{1,2})?$/',
            ],
            'date_echeance' => [
                'nullable',
                'date',
                'after_or_equal:date_facture',
            ],
            'date_reception' => [
                'nullable',
                'date',
            ],
            'periode' => [
                'nullable',
                'date',
            ],
            'date_paiement' => [
                'nullable',
                'date',
            ],
            'mode_paiement' => [
                'nullable',
                'string',
                'max:50',
            ],
            'reference_paiement' => [
                'nullable',
                'string',
                'max:100',
            ],
            'date_reglement' => [
                'nullable',
                'date',
            ],
            'mode_reglement' => [
                'nullable',
                'string',
                'max:50',
            ],
            'reference_reglement' => [
                'nullable',
                'string',
                'max:100',
            ],
            'beneficiaire' => [
                'nullable',
                'string',
                'max:255',
            ],
            'remarques' => [
                'nullable',
                'string',
                'max:5000',
            ],
            'statut' => [
                'boolean',
            ],
            'details' => [
                'nullable',
                'array',
            ],
            'details.*.designation' => [
                'required',
                'string',
                'max:1000',
            ],
            'details.*.quantite' => [
                'required',
                'numeric',
                'min:0.001',
                'regex:/^\d+(\.\d{1,3})?$/',
            ],
            'details.*.prix_unitaire' => [
                'required',
                'numeric',
                'min:0',
                'regex:/^\d+(\.\d{1,2})?$/',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'fournisseur_id.required' => 'Le fournisseur est obligatoire.',
            'fournisseur_id.exists' => 'Le fournisseur sélectionné n\'existe pas ou est inactif.',
            'client_id.required' => 'Le client est obligatoire.',
            'client_id.exists' => 'Le client sélectionné n\'existe pas ou est inactif.',
            'numero_facture.required' => 'Le numéro de facture est obligatoire.',
            'numero_facture.unique' => 'Ce numéro de facture est déjà utilisé.',
            'numero_facture.max' => 'Le numéro de facture ne doit pas dépasser 50 caractères.',
            'date_facture.required' => 'La date de facture est obligatoire.',
            'date_facture.date' => 'La date de facture doit être une date valide.',
            'montant_ttc.required' => 'Le montant est obligatoire.',
            'montant_ttc.numeric' => 'Le montant doit être un nombre.',
            'montant_ttc.min' => 'Le montant doit être supérieur à 0.',
            'montant_ttc.max' => 'Le montant ne peut pas dépasser 99 999 999.99.',
            'date_echeance.after_or_equal' => 'La date d\'échéance doit être postérieure ou égale à la date de facture.',
            'remarques.max' => 'Les remarques ne doivent pas dépasser 5000 caractères.',
            'details.*.designation.required' => 'La désignation de chaque ligne est obligatoire.',
            'details.*.quantite.required' => 'La quantité de chaque ligne est obligatoire.',
            'details.*.quantite.min' => 'La quantité doit être supérieure ou égale à 0,001.',
            'details.*.quantite.regex' => 'La quantité doit comporter au maximum 3 décimales.',
            'details.*.prix_unitaire.required' => 'Le prix unitaire de chaque ligne est obligatoire.',
            'details.*.prix_unitaire.min' => 'Le prix unitaire doit être positif.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'montant_ttc' => floatval($this->montant_ttc),
            'total_ht' => $this->total_ht ? floatval($this->total_ht) : null,
            'prix_unitaire' => $this->prix_unitaire ? floatval($this->prix_unitaire) : null,
            'taux_tva' => $this->taux_tva ? floatval($this->taux_tva) : null,
            'quantite' => $this->quantite ? intval($this->quantite) : null,
        ]);
    }
}
