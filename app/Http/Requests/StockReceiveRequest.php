<?php

namespace App\Http\Requests;

use App\Models\ItemVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StockReceiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'vendor_id' => 'required|integer|exists:vendors,id',
            'receive_date' => 'required|date',
            'reference_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('stock_receives', 'reference_number')->ignore($this->route('stock_receive')),
            ],
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|integer|exists:items,id',
            'items.*.variant_id' => 'required|integer|exists:item_variants,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.hpp' => 'required|numeric|min:0',
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Minimal satu item harus ditambahkan.',
            'items.min' => 'Minimal satu item harus ditambahkan.',
            'items.*.item_id.required' => 'Item wajib dipilih.',
            'items.*.variant_id.required' => 'Varian ukuran wajib dipilih.',
            'items.*.quantity.required' => 'Jumlah barang wajib diisi.',
            'items.*.quantity.min' => 'Jumlah barang minimal 1.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $items = $this->input('items', []);
                if (! is_array($items) || $items === []) {
                    return;
                }

                $variantIds = array_values(array_unique(array_filter(array_map(
                    fn ($row) => is_array($row) && isset($row['variant_id']) ? (int) $row['variant_id'] : null,
                    $items
                ))));

                if ($variantIds === []) {
                    return;
                }

                $variantParents = ItemVariant::query()
                    ->whereIn('id', $variantIds)
                    ->pluck('item_id', 'id');

                foreach ($items as $idx => $row) {
                    if (! is_array($row) || empty($row['item_id']) || empty($row['variant_id'])) {
                        continue;
                    }

                    $expectedItemId = (int) $row['item_id'];
                    $variantId = (int) $row['variant_id'];
                    $actualItemId = $variantParents->get($variantId);

                    if ($actualItemId !== null && (int) $actualItemId !== $expectedItemId) {
                        $validator->errors()->add("items.{$idx}.variant_id", 'Varian ukuran tidak cocok dengan barang yang dipilih.');
                    }
                }
            },
        ];
    }
}
