<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EntitlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $entitlementId = $this->route('entitlement')?->id;
        $generationId = $this->input('generation_id') ?: null;

        return [
            'generation_id' => [$this->isMethod('POST') ? 'required' : 'nullable', 'integer', 'exists:student_generations,id'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('entitlements')
                    ->where(function ($q) use ($generationId) {
                        $studentLevel = $this->input('student_level');
                        if ($studentLevel !== null && $studentLevel !== '') {
                            $q->where('student_level', $studentLevel);
                        } else {
                            $q->whereNull('student_level');
                        }
                        if ($generationId !== null) {
                            $q->where('generation_id', $generationId);
                        } else {
                            $q->whereNull('generation_id');
                        }
                    })
                    ->ignore($entitlementId),
            ],
            'student_level' => 'nullable|string|exists:student_levels,kode',
            'description' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|integer|exists:items,id',
            'items.*.quantity' => 'required|integer|min:1',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('generation_id') && $this->input('generation_id') === '') {
            $this->merge(['generation_id' => null]);
        }

        if ($this->has('items') && is_array($this->items)) {
            $seen = [];
            $filtered = [];
            foreach ($this->items as $item) {
                if (is_array($item) && isset($item['checked'], $item['item_id']) && $item['checked'] == '1') {
                    $itemId = (int) $item['item_id'];
                    if (in_array($itemId, $seen, true)) {
                        continue;
                    }
                    $seen[] = $itemId;
                    $filtered[] = [
                        'item_id' => $itemId,
                        'quantity' => (int) ($item['quantity'] ?? 1),
                    ];
                }
            }
            $this->merge([
                'items' => $filtered,
            ]);
        }
    }
}
