<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DistributionStockAudit extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'quantity_change' => 'integer',
            'old_stock' => 'integer',
            'new_stock' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected $fillable = [
        'event_type',
        'item_sku',
        'item_name',
        'variant_sku',
        'old_size',
        'new_size',
        'quantity_change',
        'old_stock',
        'new_stock',
        'reference_type',
        'reference_id',
        'user_nim',
        'user_email',
        'user_name',
        'notes',
        'created_at',
    ];
}
