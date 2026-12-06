<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    protected $fillable = [
        'nama',
        'tipe',
        'is_locked',
        'nomor_rekening',
        'atas_nama',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_locked' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
