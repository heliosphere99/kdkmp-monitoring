<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnItem extends Model
{
    protected $table = 'returns';

    protected $fillable = [
        'no_retur',
        'stb_id',
        'supplier_id',
        'product_id',
        'qty',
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
}
