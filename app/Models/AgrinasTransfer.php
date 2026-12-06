<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgrinasTransfer extends Model
{
    protected $fillable = [
        'shift_reconciliation_id',
        'tanggal_shift',
        'tanggal_transfer',
        'nominal',
        'bank_tujuan',
        'nomor_rekening',
        'nomor_referensi',
        'catatan',
        'photos',
        'created_by',
        'status_verifikasi',
        'verified_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_shift' => 'date',
            'tanggal_transfer' => 'datetime',
            'nominal' => 'decimal:2',
            'photos' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function shiftReconciliation(): BelongsTo
    {
        return $this->belongsTo(ShiftReconciliation::class);
    }
}
