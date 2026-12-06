<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftReconciliation extends Model
{
    protected $fillable = [
        'tanggal',
        'shift_nama',
        'user_id',
        'status',
        'opened_at',
        'opened_by',
        'total_penjualan_sistem',
        'total_tunai_sistem',
        'total_non_tunai_sistem',
        'total_agrinas',
        'total_umkm',
        'total_hpp',
        'total_keuntungan',
        'rincian_pembayaran',
        'tunai_fisik_laci',
        'selisih',
        'catatan',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'total_penjualan_sistem' => 'decimal:2',
            'total_tunai_sistem' => 'decimal:2',
            'total_non_tunai_sistem' => 'decimal:2',
            'total_agrinas' => 'decimal:2',
            'total_umkm' => 'decimal:2',
            'total_hpp' => 'decimal:2',
            'total_keuntungan' => 'decimal:2',
            'rincian_pembayaran' => 'array',
            'tunai_fisik_laci' => 'decimal:2',
            'selisih' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function agrinasTransfers(): HasMany
    {
        return $this->hasMany(AgrinasTransfer::class);
    }
}
