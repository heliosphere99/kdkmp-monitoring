<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QcReturToSaleLog extends Model
{
    protected $table = 'qc_retur_to_sale_logs';

    protected $fillable = [
        'retur_id',
        'product_id',
        'stock_batch_id',
        'qty',
        'hpp_satuan',
        'harga_jual_pos',
        'alasan',
        'status',
        'created_by',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
            'hpp_satuan' => 'decimal:2',
            'harga_jual_pos' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    public function retur(): BelongsTo
    {
        return $this->belongsTo(ReturnItem::class, 'retur_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function stockBatch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'stock_batch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isActive(): bool
    {
        return $this->status === 'aktif';
    }
}
