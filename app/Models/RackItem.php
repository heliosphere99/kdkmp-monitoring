<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RackItem extends Model
{
    protected $fillable = [
        'rack_id',
        'product_id',
        'side',
        'level_number',
        'sort_order',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'level_number' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function rack(): BelongsTo
    {
        return $this->belongsTo(Rack::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
