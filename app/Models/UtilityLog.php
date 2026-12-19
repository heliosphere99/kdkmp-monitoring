<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UtilityLog extends Model
{
    protected $fillable = [
        'utility_account_id',
        'tanggal_transaksi',
        'periode_bulan',
        'sumber_biaya',
        'nominal_bayar',
        'biaya_admin',
        'nominal_nilai_voucher',
        'pemberi_voucher',
        'jumlah_kwh',
        'kode_token',
        'meter_sebelum',
        'meter_sesudah',
        'kode_voucher_atau_paket',
        'masa_aktif_sampai',
        'meter_m3_sebelum',
        'meter_m3_sesudah',
        'pemakaian_m3',
        'photo_struk',
        'catatan',
        'expense_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_transaksi' => 'datetime',
            'nominal_bayar' => 'decimal:2',
            'biaya_admin' => 'decimal:2',
            'nominal_nilai_voucher' => 'decimal:2',
            'jumlah_kwh' => 'decimal:2',
            'meter_sebelum' => 'decimal:2',
            'meter_sesudah' => 'decimal:2',
            'masa_aktif_sampai' => 'date',
            'meter_m3_sebelum' => 'decimal:2',
            'meter_m3_sesudah' => 'decimal:2',
            'pemakaian_m3' => 'decimal:2',
            'photo_struk' => 'array',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(UtilityAccount::class, 'utility_account_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(OperationalExpense::class, 'expense_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function maskedToken(): ?string
    {
        $raw = trim((string) ($this->kode_token ?? ''));
        if ($raw === '') {
            return null;
        }
        $clean = preg_replace('/\s+/', '', $raw) ?: $raw;
        $len = mb_strlen($clean);
        if ($len <= 4) {
            return str_repeat('X', $len);
        }

        return 'XXXX-XXXX-••••-'.mb_substr($clean, -4);
    }
}
