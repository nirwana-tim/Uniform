<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RetailSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', 'string', 'in:cash,qris,transfer'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.variant_id' => ['required', 'integer', 'exists:item_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Keranjang belanja masih kosong. Tambahkan minimal 1 barang.',
            'items.min' => 'Keranjang belanja masih kosong. Tambahkan minimal 1 barang.',
            'payment_method.in' => 'Metode pembayaran harus Tunai, QRIS, atau Transfer Bank.',
        ];
    }
}
