<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    public const EXTERNAL_APP_SOURCES = [
        'iPubers',
        'Subsidi Tepat Pertamina',
        'Merchant Apps LPG',
        'Transfer / QRIS',
        'Lainnya',
    ];

    protected $fillable = [
        'no_nota',
        'agrina_invoice_number',
        'tanggal_transaksi',
        'customer_id',
        'user_id',
        'payment_method_id',
        'tipe_pembayaran',
        'total_agrinas',
        'total_umkm',
        'total_grand',
        'uang_diterima',
        'kembalian',
        'has_pupuk_subsidi',
        'musim_tanam',
        'status_pengambilan_pupuk',
        'nama_pengambil',
        'foto_penyerahan_pupuk',
        'shift_reconciled',
        'shift_reconciliation_id',
        'catatan',
        'external_app_source',
        'external_ref_number',
        'proof_files',
        'total_proof_size',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_transaksi' => 'datetime',
            'total_agrinas' => 'decimal:2',
            'total_umkm' => 'decimal:2',
            'total_grand' => 'decimal:2',
            'uang_diterima' => 'decimal:2',
            'kembalian' => 'decimal:2',
            'has_pupuk_subsidi' => 'boolean',
            'shift_reconciled' => 'boolean',
            'foto_penyerahan_pupuk' => 'array',
            'proof_files' => 'array',
            'total_proof_size' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function shiftReconciliation(): BelongsTo
    {
        return $this->belongsTo(ShiftReconciliation::class);
    }
}
