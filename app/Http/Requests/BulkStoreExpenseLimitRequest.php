<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkStoreExpenseLimitRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'limits' => [
                'required',
                'array',
                'min:1',
            ],

            'limits.*.expense_category_id' => [
                'required',
                'integer',
                'exists:expense_categories,id',
            ],

            'limits.*.employee_category_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'limits.*.scope' => [
                'required',
                Rule::in([
                    'LOCAL',
                    'NATIONAL',
                    'INTERNATIONAL',
                ]),
            ],

            'limits.*.amount' => [
                'required',
                'numeric',
                'min:0.01',
            ],

            'limits.*.valid_from' => [
                'required',
                'date',
            ],

            'limits.*.valid_to' => [
                'nullable',
                'date',
                'after:limits.*.valid_from',
                
            ],
        ];
    }
}