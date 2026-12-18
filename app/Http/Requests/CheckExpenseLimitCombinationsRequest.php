<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckExpenseLimitCombinationsRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'expense_category_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'expense_category_ids.*' => [
                'required',
                'integer',
                'distinct',
                'exists:expense_categories,id',
            ],

            'employee_category_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'employee_category_ids.*' => [
                'required',
                'integer',
                'distinct',
                'min:1',
            ],

            'scopes' => [
                'required',
                'array',
                'min:1',
            ],

            'scopes.*' => [
                'required',
                'distinct',
                Rule::in([
                    'LOCAL',
                    'NATIONAL',
                    'INTERNATIONAL',
                ]),
            ],

            'valid_from' => [
                'required',
                'date',
            ],

            'valid_to' => [
                'nullable',
                'date',
                'after:valid_from',
            ],
        ];
    }
}