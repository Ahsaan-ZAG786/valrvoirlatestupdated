<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'handle',
        'title',
        'description',
        'status',
        'product_type',
        'vendor',
        'video_url',
        'tags',
        'seo_title',
        'seo_description',
        'weight_grams',
        'width_mm',
        'height_mm',
        'depth_mm',
        'physical',
        'weight_unit',
        'dimension_unit',
        'options',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'options' => 'array',
            'physical' => 'boolean',
        ];
    }

    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class)->orderBy('position');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Collection::class, 'collection_product')
            ->withPivot('position');
    }
}
