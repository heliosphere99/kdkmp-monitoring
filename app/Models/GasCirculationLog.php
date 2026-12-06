<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GasCirculationLog extends Model
{
    protected $fillable = [
        'ukuran_gas',
        'tipe_aktivitas',
        'supplier_id',
        'qty_isi_delta',
        'qty_kosong_delta',
        'qty_rusak_delta',
        'catatan',
        'photos',
        'created_by',
        'tanggal',
    ];

    protected function casts(): array
    {
        return [
            'photos' => 'array',
            'tanggal' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
