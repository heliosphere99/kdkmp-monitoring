<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Product extends Model
{
    public const CATEGORIES = [
        'Sembako',
        'Makanan & Minuman',
        'Pupuk',
        'Gas LPG',
        'Kebutuhan Rumah Tangga',
        'Lainnya',
    ];

    public const SEGMENTS = [
        'agrinas_subsidi' => 'Agrinas Subsidi',
        'agrinas_non_subsidi' => 'Agrinas Non-Subsidi',
        'umkm' => 'UMKM',
    ];

    protected $fillable = [
        'sku',
        'barcode',
        'qr_payload',
        'nama',
        'sumber_barang',
        'supplier_id',
        'product_category_id',
        'kategori',
        'is_subsidi',
        'tanpa_kadaluarsa',
        'unit_id',
        'keterangan_kemasan',
        'isi_konversi',
        'satuan_kecil_info',
        'is_gas_lpg',
        'ukuran_gas',
        'is_pupuk_subsidi',
        'harga_beli',
        'harga_jual',
        'stok_gudang',
        'stok_jual',
        'stok_kritis',
        'photos',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_subsidi' => 'boolean',
            'tanpa_kadaluarsa' => 'boolean',
            'is_gas_lpg' => 'boolean',
            'is_pupuk_subsidi' => 'boolean',
            'is_active' => 'boolean',
            'photos' => 'array',
            'isi_konversi' => 'decimal:2',
            'harga_beli' => 'decimal:2',
            'harga_jual' => 'decimal:2',
            'stok_gudang' => 'decimal:2',
            'stok_jual' => 'decimal:2',
            'stok_kritis' => 'decimal:2',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    /**
     * Daftar nama kategori produk dinamis dari tabel product_categories
     * dengan fallback aman ke Product::CATEGORIES.
     *
     * @return array<int, string>
     */
    public static function categoryNames(bool $onlyActive = true): array
    {
        try {
            if (Schema::hasTable('product_categories')) {
                $query = ProductCategory::query()->ordered();
                if ($onlyActive) {
                    $query->active();
                }
                $names = $query->pluck('nama')->filter()->values()->all();

                if (! $onlyActive && Schema::hasColumn('products', 'kategori')) {
                    $used = self::query()
                        ->whereNotNull('kategori')
                        ->where('kategori', '!=', '')
                        ->distinct()
                        ->pluck('kategori')
                        ->all();
                    foreach ($used as $u) {
                        if (! collect($names)->contains(fn ($n) => strcasecmp((string) $n, (string) $u) === 0)) {
                            $names[] = (string) $u;
                        }
                    }
                }

                if (! empty($names)) {
                    return $names;
                }
            }
        } catch (Throwable) {
        }

        return self::CATEGORIES;
    }

    public static function resolveCategoryRecord(?string $name = null, ?int $categoryId = null): ?ProductCategory
    {
        try {
            if (! Schema::hasTable('product_categories')) {
                return null;
            }
            if ($categoryId) {
                $byId = ProductCategory::find($categoryId);
                if ($byId) {
                    return $byId;
                }
            }
            $clean = trim((string) $name);
            if ($clean !== '') {
                return ProductCategory::query()
                    ->whereRaw('LOWER(nama) = ?', [strtolower($clean)])
                    ->first();
            }
        } catch (Throwable) {
        }

        return null;
    }

    public function priceHistories(): HasMany
    {
        return $this->hasMany(ProductPriceHistory::class)->latest('created_at');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class);
    }

    public function rackItems(): HasMany
    {
        return $this->hasMany(RackItem::class)
            ->orderBy('rack_id')
            ->orderBy('side')
            ->orderBy('level_number')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        $photos = $this->photos ?? [];
        if (empty($photos)) {
            return null;
        }
        $first = $photos[0];
        $path = is_array($first) ? ($first['local_path'] ?? null) : $first;
        return $path ? asset($path) : null;
    }

    public function getPublicPhotoUrlAttribute(): ?string
    {
        $photos = $this->photos ?? [];
        if (empty($photos)) {
            return null;
        }
        $first = $photos[0];
        $localPath = is_array($first) ? ($first['local_path'] ?? null) : (is_string($first) ? $first : null);
        if ($localPath) {
            $clean = ltrim(str_replace('\\', '/', (string) $localPath), '/');
            if (is_file(public_path($clean))) {
                return asset($clean);
            }
        }

        $tgId = is_array($first) ? ($first['telegram_file_id'] ?? ($first['file_id'] ?? null)) : null;

        return $tgId ? route('portal.media', $tgId) : null;
    }

    public function getEkuivalenStokJualAttribute(): float
    {
        $konversi = (float) ($this->isi_konversi ?: 1);
        return (float) $this->stok_jual * $konversi;
    }

    public function getEkuivalenStokGudangAttribute(): float
    {
        $konversi = (float) ($this->isi_konversi ?: 1);
        return (float) $this->stok_gudang * $konversi;
    }

    public function scopeFilterSegment($query, ?string $segment)
    {
        if ($segment === 'agrinas_subsidi') {
            return $query->where('sumber_barang', 'AGRINAS')
                ->where(fn ($sub) => $sub->where('is_subsidi', true)->orWhere('is_pupuk_subsidi', true));
        }
        if ($segment === 'agrinas_non_subsidi') {
            return $query->where('sumber_barang', 'AGRINAS')
                ->where('is_subsidi', false)
                ->where('is_pupuk_subsidi', false);
        }
        if ($segment === 'umkm') {
            return $query->where('sumber_barang', 'UMKM');
        }

        return $query;
    }

    public function getIsSubsidizedAttribute(): bool
    {
        return (bool) ($this->is_subsidi || $this->is_pupuk_subsidi);
    }

    public function getSegmentKeyAttribute(): string
    {
        if ($this->sumber_barang === 'AGRINAS') {
            return ($this->is_subsidi || $this->is_pupuk_subsidi)
                ? 'agrinas_subsidi'
                : 'agrinas_non_subsidi';
        }

        return 'umkm';
    }

    public function getSegmentLabelAttribute(): string
    {
        return self::SEGMENTS[$this->segment_key] ?? 'UMKM';
    }

    public function getKategoriDisplayAttribute(): string
    {
        if ($this->relationLoaded('category') && $this->category) {
            return $this->category->nama;
        }
        if (! empty($this->kategori)) {
            return $this->kategori;
        }
        if ($this->is_gas_lpg) {
            return 'Gas LPG';
        }
        if ($this->is_pupuk_subsidi) {
            return 'Pupuk';
        }

        return 'Sembako';
    }
}
