<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GalleryPhoto extends Model
{
    protected $fillable = [
        'judul',
        'keterangan',
        'photo',
        'urutan',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'photo' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
