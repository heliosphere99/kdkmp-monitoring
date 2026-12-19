<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UtilityAccount extends Model
{
    public const TYPES = [
        'listrik_prabayar' => 'Listrik PLN Prabayar (Token)',
        'listrik_pascabayar' => 'Listrik PLN Pascabayar (Bulanan)',
        'wifi_internet' => 'Wi-Fi / Internet Gerai',
        'air_pdam' => 'Air PDAM',
        'air_sumur_listrik' => 'Air Sumur Bor / Pompa Listrik',
    ];

    protected $fillable = [
        'utility_type',
        'nama_akun',
        'nomor_pelanggan_atau_meter',
        'daya_atau_paket',
        'linked_utility_account_id',
        'is_active',
        'catatan',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function linkedElectricAccount(): BelongsTo
    {
        return $this->belongsTo(self::class, 'linked_utility_account_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(UtilityLog::class, 'utility_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
