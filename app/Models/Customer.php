<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    public const RT_RW_REGEX = '/^(?!000)\d{3}$/';

    protected $fillable = [
        'nama_lengkap',
        'asal_wilayah',
        'rt',
        'rw',
        'no_whatsapp',
        'nik_encrypted',
        'nik_hash',
        'nik_masked',
        'kk_encrypted',
        'kk_hash',
        'kk_masked',
        'alamat_singkat',
        'is_anggota_koperasi',
        'tanggal_bergabung',
        'nomor_anggota',
        'is_petani_erdkk',
        'nama_poktan',
        'no_reg_erdkk',
        'luas_lahan_ha',
        'kuota_pupuk_kg',
        'dokumen_petani',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_anggota_koperasi' => 'boolean',
            'is_petani_erdkk' => 'boolean',
            'is_active' => 'boolean',
            'tanggal_bergabung' => 'date',
            'luas_lahan_ha' => 'decimal:2',
            'kuota_pupuk_kg' => 'decimal:2',
            'dokumen_petani' => 'array',
        ];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /**
     * Normalisasi nomor RT/RW menjadi tepat 3 digit standar KTP/Dukcapil (001–999).
     */
    public static function normalizeRtRw(?string $raw): ?string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }

        if (! preg_match('/^\d{1,3}$/', $trimmed)) {
            return null;
        }

        $num = (int) $trimmed;
        if ($num < 1 || $num > 999) {
            return null;
        }

        return str_pad((string) $num, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Cek apakah nilai RT/RW valid dalam format ketat 3 digit Dukcapil (001–999).
     */
    public static function isValidStrictRtRw(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        return (bool) preg_match(self::RT_RW_REGEX, $value);
    }

    /**
     * Ekstrak pasangan RT/RW (dinormalisasi ke 3 digit Dukcapil) dari teks alamat dan kembalikan alamat bersihnya.
     *
     * @return array{0: ?string, 1: ?string, 2: string}
     */
    public static function extractRtRwFromText(?string $alamat): array
    {
        $alamatStr = trim((string) $alamat);
        if ($alamatStr === '') {
            return [null, null, ''];
        }

        $rt = null;
        $rw = null;
        $clean = $alamatStr;

        if (preg_match('/,?\s*(?:RT\s*([0-9]{1,3}|-)\s*[\/\-]\s*RW\s*([0-9]{1,3}|-)|RT\.?\s*([0-9]{1,3})\s*\/\s*([0-9]{1,3}))/i', $alamatStr, $m)) {
            $rawRt = $m[1] !== '' ? $m[1] : ($m[3] ?? '');
            $rawRw = $m[2] !== '' ? $m[2] : ($m[4] ?? '');
            $rt = $rawRt !== '-' ? self::normalizeRtRw($rawRt) : null;
            $rw = $rawRw !== '-' ? self::normalizeRtRw($rawRw) : null;
            $clean = trim(str_replace($m[0], '', $alamatStr), " ,\t");
        }

        return [$rt, $rw, $clean];
    }

    /**
     * Format standar KTP & Dukcapil: RT 001/RW 005.
     */
    public static function formatRtRwLabel(?string $rt, ?string $rw): string
    {
        $rtNorm = self::normalizeRtRw($rt);
        $rwNorm = self::normalizeRtRw($rw);

        if ($rtNorm !== null && $rwNorm !== null) {
            return "RT {$rtNorm}/RW {$rwNorm}";
        }
        if ($rtNorm !== null) {
            return "RT {$rtNorm}";
        }
        if ($rwNorm !== null) {
            return "RW {$rwNorm}";
        }

        return '-';
    }

    public function getRtRwLabelAttribute(): string
    {
        return self::formatRtRwLabel($this->rt, $this->rw);
    }

    public function getFullAlamatWithRtRwAttribute(): string
    {
        $rtRw = $this->rt_rw_label;
        $base = trim((string) ($this->alamat_singkat ?? ''));

        if ($base === '' && $rtRw === '-') {
            return '-';
        }
        if ($rtRw === '-') {
            return $base;
        }
        if ($base === '') {
            return $rtRw;
        }
        if (preg_match('/\bRT\s*\d/i', $base)) {
            return $base;
        }

        return "{$rtRw}, {$base}";
    }
}
