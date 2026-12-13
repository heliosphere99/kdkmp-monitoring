<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class StockMovement extends Model
{
    protected $fillable = [
        'product_id',
        'movement_type',
        'direction',
        'location',
        'qty',
        'qty_before_gudang',
        'qty_after_gudang',
        'qty_before_jual',
        'qty_after_jual',
        'reference_number',
        'description',
        'occurred_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
            'qty_before_gudang' => 'decimal:2',
            'qty_after_gudang' => 'decimal:2',
            'qty_before_jual' => 'decimal:2',
            'qty_after_jual' => 'decimal:2',
            'occurred_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function recordSafe(array $attributes): ?self
    {
        if (! Schema::hasTable('stock_movements')) {
            return null;
        }

        if (empty($attributes['occurred_at'])) {
            $attributes['occurred_at'] = now();
        }

        return self::create($attributes);
    }
}
