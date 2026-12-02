<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LivraisonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $livraison = $this->route('livraison');

        return [
            'facture_id' => [
                'required',
                'integer',
                Rule::exists('factures', 'id')->whereNull('deleted_at'),
                Rule::unique('livraisons', 'facture_id')->ignore($livraison?->id),
            ],
            'numero_bl' => [
                'required',
                'string',
                'max:50',
                Rule::unique('livraisons', 'numero_bl')->ignore($livraison?->id),
            ],
            'date_bl' => [
                'required',
                'date',
            ],
            'statut' => [
                'boolean',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'facture_id.required' => 'La facture est obligatoire.',
            'facture_id.integer' => 'La facture sélectionnée est invalide.',
            'facture_id.exists' => 'La facture sélectionnée n\'existe pas.',
            'facture_id.unique' => 'Un bon de livraison existe déjà pour cette facture.',

            'numero_bl.required' => 'Le numéro du bon de livraison est obligatoire.',
            'numero_bl.unique' => 'Ce numéro de bon de livraison est déjà utilisé.',
            'numero_bl.max' => 'Le numéro du bon de livraison ne doit pas dépasser 50 caractères.',

            'date_bl.required' => 'La date du bon de livraison est obligatoire.',
            'date_bl.date' => 'La date du bon de livraison doit être une date valide.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'numero_bl' => $this->numero_bl ? trim($this->numero_bl) : null,
            'statut' => $this->has('statut') ? $this->boolean('statut') : true,
        ]);
    }
}
