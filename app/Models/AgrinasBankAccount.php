<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgrinasBankAccount extends Model
{
    protected $table = 'agrinas_bank_accounts';

    protected $fillable = [
        'nama_bank',
        'nomor_rekening',
        'atas_nama',
        'catatan',
        'is_active',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(AgrinasTransfer::class, 'agrinas_bank_account_id');
    }

    public function displayLabel(): string
    {
        return "{$this->nama_bank} — {$this->nomor_rekening} (a.n. {$this->atas_nama})";
    }
}
