<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Collection extends Model
{
    protected $fillable = [
        'handle',
        'title',
        'description',
        'image_id',
        'position',
        'status',
        'sort_mode',
        'rules',
        'seo_title',
        'seo_description',
    ];

    protected function casts(): array
    {
        return [
            'rules' => 'array',
        ];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'collection_product')
            ->withPivot('position');
    }
}
