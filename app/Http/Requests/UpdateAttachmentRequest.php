<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAttachmentRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $rules = [
            'selectedCategory' => 'required|string',
            'attachmentType' => 'required|exists:attachment_types,id',
            'documentId' => 'required|exists:documents,uuid',

            // Le fichier est facultatif en modification.
            'attachment' => 'sometimes|nullable|file|max:10240',

            'source' => 'nullable|string',
        ];

        if ($this->selectedCategory == 'Payment') {
            $rules += [
                'attachment_number' => 'nullable|string',
                'comment' => 'required|string',
            ];
        } elseif ($this->selectedCategory == 'Engagment') {
            $rules += [
                'attachment_number' => 'nullable|string',
                'comment' => 'nullable|string',
            ];
        } else {
            $rules += [
                'attachment_number' => 'nullable|string',
                'comment' => 'nullable|string',
            ];
        }

        return $rules;
    }
}