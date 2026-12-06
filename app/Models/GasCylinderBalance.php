<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GasCylinderBalance extends Model
{
    protected $fillable = [
        'ukuran_gas',
        'product_id',
        'isi_layak_jual',
        'kosong_layak_tukar',
        'tabung_rusak',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getTotalAsetAttribute(): int
    {
        return (int) $this->isi_layak_jual + (int) $this->kosong_layak_tukar + (int) $this->tabung_rusak;
    }
}
