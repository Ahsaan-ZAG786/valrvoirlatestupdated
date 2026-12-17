<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Variant extends Model
{
    protected $fillable = [
        'product_id',
        'sku',
        'barcode',
        'title',
        'option_values',
        'position',
        'enabled',
        'cost_pence',
        'allow_backorder',
        'image_id',
        'colour',
        'size',
        'price_pence',
        'compare_pence',
        'stock',
        'low_stock_at',
        'track_stock',
    ];

    protected function casts(): array
    {
        return [
            'option_values' => 'array',
            'enabled' => 'boolean',
            'allow_backorder' => 'boolean',
            'track_stock' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function isAvailable(): bool
    {
        return !$this->track_stock || $this->stock > 0 || $this->allow_backorder;
    }
}
