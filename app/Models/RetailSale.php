<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RetailSale extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'invoice_number',
        'cashier_id',
        'customer_name',
        'payment_method',
        'subtotal',
        'total_amount',
        'paid_amount',
        'change_amount',
        'total_hpp',
        'status',
        'sold_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'total_hpp' => 'decimal:2',
            'sold_at' => 'datetime',
        ];
    }

    public function getPaymentMethodLabelAttribute(): string
    {
        return match ($this->payment_method) {
            'cash' => 'Tunai',
            'qris' => 'QRIS',
            'transfer' => 'Transfer Bank',
            default => strtoupper((string) $this->payment_method),
        };
    }

    public function getGrossProfitAttribute(): float
    {
        return round((float) $this->total_amount - (float) $this->total_hpp, 2);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RetailSaleItem::class, 'retail_sale_id');
    }
}
