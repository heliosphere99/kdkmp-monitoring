<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StbItem extends Model
{
    protected $fillable = [
        'stb_id',
        'product_id',
        'qty_diterima',
        'harga_beli_satuan',
        'expired_date',
        'kode_batch',
        'kondisi_gas',
        'qty_baik',
        'qty_rusak',
        'qc_checked',
    ];

    protected function casts(): array
    {
        return [
            'expired_date' => 'date',
            'qty_diterima' => 'decimal:2',
            'harga_beli_satuan' => 'decimal:2',
            'qty_baik' => 'decimal:2',
            'qty_rusak' => 'decimal:2',
            'qc_checked' => 'boolean',
        ];
    }

    public function stb(): BelongsTo
    {
        return $this->belongsTo(Stb::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
