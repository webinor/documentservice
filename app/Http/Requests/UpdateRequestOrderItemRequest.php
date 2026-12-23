<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRequestOrderItemRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'designation' => 'sometimes|nullable|string|max:255',

            'quantity' => 'sometimes|required|numeric|gt:0',

            'unit_price' => 'sometimes|required|numeric|min:0',

            'received_quantity' => 'sometimes|required|integer|min:0',

            'actual_unit_price' => 'sometimes|required|numeric|min:0',
        ];
    }
}