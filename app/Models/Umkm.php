<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Umkm extends Model
{
    public const LEGAL_STATUSES = [
        'punya' => 'Punya',
        'proses' => 'Proses',
        'belum' => 'Belum',
    ];

    public const VERIFICATION_STATUSES = [
        'pending' => 'Menunggu Verifikasi',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
    ];

    protected $fillable = [
        'customer_id',
        'business_name',
        'owner_name',
        'nik',
        'whatsapp',
        'classification_id',
        'partnership_type_id',
        'challenge_id',
        'main_products',
        'production_capacity',
        'established_year',
        'employees_count',
        'province_code',
        'province_name',
        'regency_code',
        'regency_name',
        'district_code',
        'district_name',
        'village_code',
        'village_name',
        'address_detail',
        'maps_url',
        'nib_status',
        'nib_number',
        'halal_status',
        'halal_number',
        'pirt_bpom_status',
        'pirt_bpom_number',
        'has_npwp',
        'photos',
        'total_photo_size',
        'is_active',
        'verification_status',
        'submitted_via_token',
        'verified_by',
        'verified_at',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'has_npwp' => 'boolean',
            'is_active' => 'boolean',
            'verified_at' => 'datetime',
            'photos' => 'array',
            'total_photo_size' => 'integer',
            'established_year' => 'integer',
            'employees_count' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function classification(): BelongsTo
    {
        return $this->belongsTo(UmkmClassification::class, 'classification_id');
    }

    public function partnershipType(): BelongsTo
    {
        return $this->belongsTo(UmkmPartnershipType::class, 'partnership_type_id');
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(UmkmChallenge::class, 'challenge_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function getVerificationLabelAttribute(): string
    {
        return self::VERIFICATION_STATUSES[$this->verification_status ?? 'approved'] ?? 'Disetujui';
    }

    public function supplier(): HasOne
    {
        return $this->hasOne(Supplier::class, 'umkm_id');
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class, 'umkm_id');
    }

    public function getFullRegionLabelAttribute(): string
    {
        $parts = array_filter([
            $this->village_name,
            $this->district_name ? 'Kec. '.$this->district_name : null,
            $this->regency_name,
            $this->province_name,
        ]);

        return ! empty($parts) ? implode(', ', $parts) : '-';
    }

    public function getShortRegionLabelAttribute(): string
    {
        $parts = array_filter([
            $this->village_name,
            $this->district_name ? 'Kec. '.$this->district_name : null,
        ]);

        return ! empty($parts) ? implode(', ', $parts) : ($this->regency_name ?: '-');
    }

    public function getWhatsappUrlAttribute(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) ($this->whatsapp ?? ''));
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (! str_starts_with($digits, '62')) {
            $digits = '62'.$digits;
        }

        return 'https://wa.me/'.$digits;
    }

    public function getNikMaskedAttribute(): string
    {
        $raw = preg_replace('/\D+/', '', (string) ($this->nik ?? ''));
        if ($raw === '') {
            return '-';
        }
        if (strlen($raw) >= 12) {
            return substr($raw, 0, 6).str_repeat('*', max(0, strlen($raw) - 10)).substr($raw, -4);
        }

        return $raw;
    }

    public function scopeApplyFilters($query, array $filters)
    {
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('business_name', 'like', "%{$q}%")
                    ->orWhere('owner_name', 'like', "%{$q}%")
                    ->orWhere('main_products', 'like', "%{$q}%")
                    ->orWhere('nik', 'like', "%{$q}%")
                    ->orWhere('whatsapp', 'like', "%{$q}%")
                    ->orWhere('village_name', 'like', "%{$q}%")
                    ->orWhere('address_detail', 'like', "%{$q}%");
            });
        }

        if (! empty($filters['classification_id'])) {
            $query->where('classification_id', (int) $filters['classification_id']);
        }

        if (! empty($filters['partnership_type_id'])) {
            $query->where('partnership_type_id', (int) $filters['partnership_type_id']);
        }

        $nibStatus = trim((string) ($filters['nib_status'] ?? ''));
        if ($nibStatus !== '' && in_array($nibStatus, array_keys(self::LEGAL_STATUSES), true)) {
            $query->where('nib_status', $nibStatus);
        }

        $halalStatus = trim((string) ($filters['halal_status'] ?? ''));
        if ($halalStatus !== '' && in_array($halalStatus, array_keys(self::LEGAL_STATUSES), true)) {
            $query->where('halal_status', $halalStatus);
        }

        $verificationStatus = trim((string) ($filters['verification_status'] ?? ''));
        if ($verificationStatus !== '' && in_array($verificationStatus, array_keys(self::VERIFICATION_STATUSES), true)) {
            $query->where('verification_status', $verificationStatus);
        }

        return $query;
    }
}
