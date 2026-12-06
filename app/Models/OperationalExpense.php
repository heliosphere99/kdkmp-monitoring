<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalExpense extends Model
{
    public const SUMBER_DANA_LABELS = [
        'kas_gerai' => 'Kas / Dana Gerai',
        'voucher_agrinas' => 'Voucher / Token Agrinas',
        'dana_pribadi' => 'Pembayaran Sementara (Pribadi)',
    ];

    protected $fillable = [
        'tanggal',
        'expense_category_id',
        'sumber_dana',
        'nominal',
        'id_pelanggan',
        'kode_voucher',
        'reimburse_status',
        'reimburse_at',
        'keterangan',
        'penanggung_jawab',
        'photos',
        'reimburse_photos',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'datetime',
            'nominal' => 'decimal:2',
            'reimburse_at' => 'datetime',
            'photos' => 'array',
            'reimburse_photos' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
