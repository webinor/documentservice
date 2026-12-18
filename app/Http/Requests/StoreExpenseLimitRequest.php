<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseLimitRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'expense_category_id' => [
                'required',
                'integer',
                'exists:expense_categories,id',
            ],

            'employee_category_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'scope' => [
                'required',
                Rule::in([
                    'LOCAL',
                    'NATIONAL',
                    'INTERNATIONAL',
                ]),
            ],

            'amount' => [
                'required',
                'numeric',
                'min:0.01',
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