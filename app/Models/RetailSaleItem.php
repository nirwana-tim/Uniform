<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RetailSaleItem extends Model
{
    protected $fillable = [
        'retail_sale_id',
        'item_id',
        'variant_id',
        'item_name_snapshot',
        'sku_snapshot',
        'size_snapshot',
        'quantity',
        'selling_price',
        'hpp',
        'line_total',
        'line_hpp',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'selling_price' => 'decimal:2',
            'hpp' => 'decimal:2',
            'line_total' => 'decimal:2',
            'line_hpp' => 'decimal:2',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(RetailSale::class, 'retail_sale_id')->withTrashed();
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
