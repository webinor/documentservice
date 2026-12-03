<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMissionAllowanceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
        'allowances' => 'required|array|min:1',
        'allowances.*.allowance_type_id' => 'required|integer|distinct',
        'allowances.*.quantity' => 'required|integer|min:0',
    ];
    }
}
