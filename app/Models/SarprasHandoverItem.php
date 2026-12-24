<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SarprasHandoverItem extends Model
{
    public const CONDITIONS = [
        'belum_qc' => 'Belum di-QC',
        'baik' => 'Baik',
        'rusak_ringan' => 'Rusak Ringan',
        'rusak_berat' => 'Rusak Berat',
        'kurang_tidak_lengkap' => 'Kurang / Tidak Lengkap',
    ];

    protected $fillable = [
        'handover_id',
        'asset_id',
        'kode_aset_snapshot',
        'nama_aset_snapshot',
        'identitas_unit',
        'qty',
        'kondisi',
        'catatan_item',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
        ];
    }

    public function handover(): BelongsTo
    {
        return $this->belongsTo(SarprasHandover::class, 'handover_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(SarprasAsset::class, 'asset_id');
    }

    public function conditionLabel(): string
    {
        return self::CONDITIONS[$this->kondisi] ?? ucfirst((string) $this->kondisi);
    }
}
