<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReturnItem extends Model
{
    protected $table = 'returns';

    protected $fillable = [
        'no_retur',
        'stb_id',
        'supplier_id',
        'product_id',
        'qty',
        'qty_dialihkan_jual',
        'alasan',
        'sumber_retur',
        'status',
        'jenis_penyelesaian',
        'tanggal_retur',
        'tanggal_selesai',
        'photos',
        'created_by',
        'resolved_by',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
            'qty_dialihkan_jual' => 'decimal:2',
            'tanggal_retur' => 'datetime',
            'tanggal_selesai' => 'datetime',
            'photos' => 'array',
        ];
    }

    public function stb(): BelongsTo
    {
        return $this->belongsTo(Stb::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function reallocationLogs(): HasMany
    {
        return $this->hasMany(QcReturToSaleLog::class, 'retur_id')->latest('id');
    }

    public function sisaRetur(): float
    {
        return max(0.0, round((float) $this->qty - (float) ($this->qty_dialihkan_jual ?? 0), 2));
    }

    public function canBeReallocated(): bool
    {
        return ! in_array($this->status, ['selesai', 'dialihkan_penuh'], true) && $this->sisaRetur() > 0.0001;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'dialihkan_penuh' => 'Dialihkan ke Stok Jual / Selesai',
            'dialihkan_sebagian' => 'Dialihkan Sebagian',
            'diproses' => 'Diproses',
            'selesai' => 'Selesai',
            default => 'Menunggu Penjemputan',
        };
    }
}
