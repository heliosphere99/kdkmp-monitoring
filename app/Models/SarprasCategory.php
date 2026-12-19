<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SarprasCategory extends Model
{
    protected $fillable = [
        'nama',
        'is_vehicle',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_vehicle' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(SarprasAsset::class, 'category_id');
    }
}
