<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoopDocument extends Model
{
    public const CATEGORIES = [
        'Legalitas & Akta',
        'SK & Kepegawaian',
        'Kontrak / PKS Mitra',
        'Berita Acara & Notulen',
        'Perizinan & Pajak',
        'Lainnya',
    ];

    protected $fillable = [
        'kode_dokumen',
        'judul',
        'kategori',
        'nomor_dokumen',
        'tanggal_terbit',
        'tanggal_berlaku_sampai',
        'keterangan',
        'file_type',
        'pdf_file',
        'photos',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_terbit' => 'date',
            'tanggal_berlaku_sampai' => 'date',
            'pdf_file' => 'array',
            'photos' => 'array',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
