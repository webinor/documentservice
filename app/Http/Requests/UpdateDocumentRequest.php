<?php

namespace App\Http\Requests;

use App\Models\Misc\Document;
use App\Services\Document\DocumentValidationRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $document = Document::where(
            'uuid',
            $this->route('document_uuid')
                ?: $this->route('document')
        )->firstOrFail();

        $rules = DocumentValidationRules::for(
            $document->document_type->slug,
            $this
        );

        $rules['attachments'] = 'sometimes|array';
        $rules['attachments.*'] = 'file|max:10240';

        $rules['attachments_to_delete'] = 'sometimes|array';

        $rules['attachments_to_delete.*'] = [
            'integer',
            Rule::exists('attachments', 'id')->where(
                function ($query) use ($document) {
                    $query->where(
                        'document_id',
                        $document->id
                    );
                }
            ),
        ];

        return $rules;
    }

    public function messages()
    {
        return [
            'attachments.array' =>
                'Les nouvelles pièces jointes doivent être transmises sous forme de liste.',

            'attachments.*.file' =>
                'Chaque pièce jointe doit être un fichier valide.',

            'attachments.*.max' =>
                'Chaque pièce jointe ne doit pas dépasser 10 Mo.',

            'attachments_to_delete.array' =>
                'La liste des pièces jointes à supprimer est invalide.',

            'attachments_to_delete.*.integer' =>
                'Un identifiant de pièce jointe est invalide.',

            'attachments_to_delete.*.exists' =>
                'Une pièce jointe à supprimer est introuvable ou ne correspond pas à ce document.',
        ];
    }
}