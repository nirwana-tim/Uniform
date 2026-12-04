<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DistributionItem extends Model
{
    protected $fillable = [
        'transaction_id',
        'item_id',
        'variant_id',
        'expected_size',
        'actual_size',
        'quantity',
        'hpp',
        'unit_price',
        'selling_price_at_distribution',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'hpp' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'selling_price_at_distribution' => 'decimal:2',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(DistributionTransaction::class, 'transaction_id')->withTrashed();
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'variant_id');
    }
}
