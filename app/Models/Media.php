<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Media extends Model
{
    protected $table = 'media';

    protected $fillable = [
        'kind',
        'provider',
        'public_id',
        'url',
        'mime_type',
        'bytes',
        'width',
        'height',
        'alt',
    ];
}
