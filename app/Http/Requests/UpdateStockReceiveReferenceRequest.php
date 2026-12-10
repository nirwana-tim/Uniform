<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStockReceiveReferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $stockReceive = $this->route('stockReceive') ?? $this->route('stock_receive');

        return [
            'reference_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('stock_receives', 'reference_number')->ignore($stockReceive?->id),
            ],
        ];
    }
}
