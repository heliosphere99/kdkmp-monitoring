<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalExpense extends Model
{
    public const SUMBER_DANA_LABELS = [
        'kas_gerai' => 'Kas / Dana Gerai',
        'voucher_agrinas' => 'Voucher / Token Agrinas',
        'voucher_bantuan' => 'Voucher / Bantuan',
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
        'auto_source',
        'auto_source_id',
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
            'auto_source_id' => 'integer',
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

    public function isAutoSynced(): bool
    {
        return ! empty($this->auto_source);
    }

    public function autoSourceBadge(): ?string
    {
        return match ($this->auto_source) {
            'utility_log' => 'Auto: Utilitas',
            'fuel_log' => 'Auto: BBM',
            default => null,
        };
    }

    public function autoSourceTab(): string
    {
        return $this->auto_source === 'fuel_log' ? 'bbm' : 'utilitas';
    }

    public function isZeroVoucher(): bool
    {
        return in_array($this->sumber_dana, ['voucher_agrinas', 'voucher_bantuan'], true)
            && (float) $this->nominal <= 0;
    }
}
