<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LivraisonGenerationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'facture_ids' => [
                'required',
                'array',
                'min:1',
                'max:200',
            ],
            'facture_ids.*' => [
                'integer',
                'distinct',
                'exists:factures,id',
            ],
            'date_bl' => [
                'nullable',
                'date',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'facture_ids.required' => 'Sélectionnez au moins une facture.',
            'facture_ids.array' => 'La sélection des factures est invalide.',
            'facture_ids.min' => 'Sélectionnez au moins une facture.',
            'facture_ids.max' => 'Vous ne pouvez pas générer plus de 200 bons de livraison à la fois.',
            'facture_ids.*.integer' => 'Une facture sélectionnée est invalide.',
            'facture_ids.*.distinct' => 'Une facture est sélectionnée plusieurs fois.',
            'facture_ids.*.exists' => 'Une facture sélectionnée n\'existe pas.',
            'date_bl.date' => 'La date d\'application doit être une date valide.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'date_bl' => $this->date_bl !== null && $this->date_bl !== '' ? trim($this->date_bl) : null,
        ]);
    }
}
