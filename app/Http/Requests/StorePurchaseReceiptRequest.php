<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reference' => [
                'nullable',
                'string',
                'max:255',
            ],

            'receipt' => [
                'nullable',
                'file',
                'mimes:pdf',
                'max:20480',
            ],
        ];
    }

        public function messages(): array
    {
        return [
            'reference.string' => 'La référence doit être une chaîne de caractères.',
            'reference.max' => 'La référence ne peut pas dépasser 255 caractères.',

            'receipt.file' => 'Le justificatif doit être un fichier valide.',
            'receipt.mimes' => 'Le justificatif doit obligatoirement être au format PDF.',
            'receipt.max' => 'Le justificatif ne doit pas dépasser 20 Mo.',
        ];
    }

    public function attributes(): array
    {
        return [
            'reference' => 'référence',
            'receipt' => 'justificatif',
        ];
    }
}