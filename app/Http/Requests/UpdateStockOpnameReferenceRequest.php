<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStockOpnameReferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $stockOpname = $this->route('stockOpname') ?? $this->route('stock_opname');

        return [
            'reference_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('stock_opnames', 'reference_number')->ignore($stockOpname?->id),
            ],
        ];
    }
}
