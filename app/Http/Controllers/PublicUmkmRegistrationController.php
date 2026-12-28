<?php

namespace App\Http\Controllers;

use App\Models\Umkm;
use App\Models\UmkmChallenge;
use App\Models\UmkmClassification;
use App\Models\UmkmInviteLink;
use App\Models\UmkmPartnershipType;
use App\Services\HybridMediaService;
use App\Services\SecuritySanitizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PublicUmkmRegistrationController extends Controller
{
    private function resolveUsableLinkOrGone(string $token): UmkmInviteLink|Response
    {
        $clean = trim($token);
        if ($clean === '') {
            return $this->goneResponse(
                'Link Tidak Valid',
                'Tautan pendaftaran UMKM tidak valid atau tidak ditemukan. Silakan minta tautan terbaru kepada pengelola KDKMP.'
            );
        }

        $link = UmkmInviteLink::where('token', $clean)->first();
        if (! $link) {
            return $this->goneResponse(
                'Link Tidak Ditemukan',
                'Tautan pendaftaran UMKM tidak ditemukan. Pastikan Anda membuka tautan lengkap dari pengelola KDKMP.'
            );
        }

        if (! $link->is_active || $link->revoked_at !== null) {
            return $this->goneResponse(
                'Link Telah Dinonaktifkan',
                'Tautan pendaftaran UMKM ini telah dicabut atau dinonaktifkan oleh pengelola KDKMP.'
            );
        }

        if ($link->isExpired()) {
            $tz = $this->timezone();
            $expStr = $link->expires_at?->copy()->timezone($tz)->format('d M Y, H:i').' '.$this->tzLabel($tz);

            return $this->goneResponse(
                'Masa Aktif Link Berakhir',
                "Tautan pendaftaran UMKM ini telah kedaluwarsa pada {$expStr}. Silakan hubungi pengelola KDKMP untuk meminta tautan baru."
            );
        }

        if ($link->isQuotaFull()) {
            return $this->goneResponse(
                'Kuota Pendaftar Penuh',
                "Kuota pendaftaran untuk tautan ini sudah penuh ({$link->submissions_count} / {$link->max_submissions} pendaftar). Terima kasih atas partisipasi Anda."
            );
        }

        return $link;
    }

    private function goneResponse(string $heading, string $reason): Response
    {
        return response()->view('public-share.umkm-gone', [
            'heading' => $heading,
            'reason' => $reason,
            'geraiName' => kdkmp_setting('gerai_name', 'KDKMP'),
            'appName' => kdkmp_setting('app_name', 'KDKMP Monitoring'),
            'logoUrl' => kdkmp_logo('logo_utama'),
        ], 410);
    }

    private function timezone(): string
    {
        return trim((string) kdkmp_setting('timezone', 'Asia/Jakarta')) ?: 'Asia/Jakarta';
    }

    private function tzLabel(string $tz): string
    {
        return match ($tz) {
            'Asia/Jakarta' => 'WIB',
            'Asia/Makassar' => 'WITA',
            'Asia/Jayapura' => 'WIT',
            default => $tz,
        };
    }

    private function buildLinkInfo(UmkmInviteLink $link): array
    {
        $tz = $this->timezone();
        $tzLabel = $this->tzLabel($tz);
        $expiresText = null;
        $remainingText = null;

        if ($link->expires_at) {
            $now = Carbon::now($tz);
            $exp = $link->expires_at->copy()->timezone($tz);
            $bulan = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
            $expiresText = $exp->day.' '.($bulan[$exp->month] ?? $exp->format('M')).' '.$exp->year.', '.$exp->format('H:i').' '.$tzLabel;

            $diffMinutes = max(0, (int) $now->diffInMinutes($exp, false));
            $days = intdiv($diffMinutes, 1440);
            $hours = intdiv($diffMinutes % 1440, 60);
            $mins = $diffMinutes % 60;
            if ($days > 0) {
                $remainingText = "tersisa {$days} hari {$hours} jam";
            } elseif ($hours > 0) {
                $remainingText = "tersisa {$hours} jam {$mins} menit";
            } else {
                $remainingText = "tersisa {$mins} menit";
            }
        }

        $max = $link->max_submissions ? (int) $link->max_submissions : null;
        $used = (int) $link->submissions_count;
        $remainingQuota = $max !== null ? max(0, $max - $used) : null;
        $quotaPct = ($max !== null && $max > 0) ? min(100, (int) round(($used / $max) * 100)) : 0;

        return [
            'expires_text' => $expiresText,
            'remaining_text' => $remainingText,
            'used' => $used,
            'max' => $max,
            'remaining_quota' => $remainingQuota,
            'quota_pct' => $quotaPct,
        ];
    }

    public function show(string $token)
    {
        $resolved = $this->resolveUsableLinkOrGone($token);
        if ($resolved instanceof Response) {
            return $resolved;
        }

        $link = $resolved;
        $classifications = UmkmClassification::where('is_active', true)->orderBy('name')->get();
        $partnershipTypes = UmkmPartnershipType::where('is_active', true)->orderBy('name')->get();
        $challenges = UmkmChallenge::where('is_active', true)->orderBy('name')->get();

        $defaultRegion = [
            'province_name' => (string) kdkmp_setting('gerai_provinsi_nama', ''),
            'regency_name' => (string) kdkmp_setting('gerai_kabupaten_nama', ''),
            'district_name' => (string) kdkmp_setting('gerai_kecamatan_nama', ''),
            'village_name' => (string) kdkmp_setting('gerai_kelurahan_nama', ''),
        ];

        return view('public-share.umkm-register', [
            'link' => $link,
            'linkInfo' => $this->buildLinkInfo($link),
            'classifications' => $classifications,
            'partnershipTypes' => $partnershipTypes,
            'challenges' => $challenges,
            'defaultRegion' => $defaultRegion,
            'geraiName' => kdkmp_setting('gerai_name', 'KDKMP'),
            'appName' => kdkmp_setting('app_name', 'KDKMP Monitoring'),
            'logoUrl' => kdkmp_logo('logo_utama'),
        ]);
    }

    public function store(Request $request, string $token, HybridMediaService $media)
    {
        $resolved = $this->resolveUsableLinkOrGone($token);
        if ($resolved instanceof Response) {
            return $resolved;
        }

        $link = $resolved;

        // Honeypot ringan anti-bot (tanpa Turnstile / library eksternal)
        if (trim((string) $request->input('website_url_hp', '')) !== '') {
            return redirect()
                ->route('umkm.public.form', ['token' => $link->token])
                ->with('success', 'Terima kasih, data pendaftaran UMKM Anda telah kami terima dan menunggu verifikasi.');
        }

        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:180'],
            'owner_name' => ['required', 'string', 'max:160'],
            'nik' => ['nullable', 'regex:/^\d{16}$/'],
            'whatsapp' => ['required', 'string', 'max:20'],
            'classification_id' => ['required', Rule::exists('umkm_classifications', 'id')->where('is_active', true)],
            'partnership_type_id' => ['nullable', Rule::exists('umkm_partnership_types', 'id')->where('is_active', true)],
            'challenge_id' => ['nullable', Rule::exists('umkm_challenges', 'id')->where('is_active', true)],
            'main_products' => ['required', 'string', 'max:2000'],
            'production_capacity' => ['nullable', 'string', 'max:160'],
            'established_year' => ['nullable', 'integer', 'min:1945', 'max:'.((int) date('Y') + 1)],
            'employees_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'province_name' => ['nullable', 'string', 'max:120'],
            'regency_name' => ['nullable', 'string', 'max:120'],
            'district_name' => ['nullable', 'string', 'max:120'],
            'village_name' => ['nullable', 'string', 'max:120'],
            'address_detail' => ['required', 'string', 'max:1000'],
            'rt' => ['nullable', 'string', 'max:5'],
            'rw' => ['nullable', 'string', 'max:5'],
            'maps_url' => ['nullable', 'url', 'max:500'],
            'nib_status' => ['required', 'in:punya,proses,belum'],
            'nib_number' => ['nullable', 'string', 'max:60'],
            'halal_status' => ['required', 'in:punya,proses,belum'],
            'halal_number' => ['nullable', 'string', 'max:60'],
            'pirt_bpom_status' => ['required', 'in:punya,proses,belum'],
            'pirt_bpom_number' => ['nullable', 'string', 'max:60'],
            'has_npwp' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
        ], [
            'business_name.required' => 'Nama usaha / merk wajib diisi.',
            'owner_name.required' => 'Nama lengkap pemilik usaha wajib diisi.',
            'nik.regex' => 'NIK harus terdiri dari tepat 16 digit angka.',
            'whatsapp.required' => 'Nomor WhatsApp aktif wajib diisi.',
            'classification_id.required' => 'Pilih kategori / sektor usaha terlebih dahulu.',
            'main_products.required' => 'Daftar produk utama wajib diisi.',
            'address_detail.required' => 'Detail alamat usaha wajib diisi.',
            'maps_url.url' => 'Tautan Google Maps harus diawali http:// atau https://.',
            'photos.max' => 'Maksimal 5 foto bukti yang diperbolehkan.',
            'photos.*.image' => 'Lampiran harus berupa file gambar yang valid.',
            'photos.*.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'photos.*.max' => 'Ukuran setiap foto maksimal 1 MB (1024 KB).',
        ]);

        $address = trim((string) $validated['address_detail']);
        $rt = trim((string) ($validated['rt'] ?? ''));
        $rw = trim((string) ($validated['rw'] ?? ''));
        if ($rt !== '' || $rw !== '') {
            $rtPad = $rt !== '' ? str_pad(preg_replace('/\D+/', '', $rt) ?: $rt, 3, '0', STR_PAD_LEFT) : '-';
            $rwPad = $rw !== '' ? str_pad(preg_replace('/\D+/', '', $rw) ?: $rw, 3, '0', STR_PAD_LEFT) : '-';
            if (! str_contains(strtoupper($address), 'RT ')) {
                $address .= " (RT {$rtPad} / RW {$rwPad})";
            }
        }

        $uploadedFiles = $request->file('photos', []);
        if (! is_array($uploadedFiles)) {
            $uploadedFiles = $uploadedFiles ? [$uploadedFiles] : [];
        }
        $uploadedFiles = array_values(array_filter($uploadedFiles, fn ($f) => $f instanceof UploadedFile));
        $tempPaths = array_filter(array_map(fn (UploadedFile $f) => $f->getRealPath() ?: null, $uploadedFiles));

        // 1. Simpan data pendaftaran UMKM terlebih dahulu agar kegagalan SSL/timeout Telegram
        //    tidak pernah menggagalkan penyimpanan data utama ke database.
        $umkm = DB::transaction(function () use ($link, $validated, $address) {
            $freshLink = UmkmInviteLink::where('id', $link->id)->lockForUpdate()->first();
            if (! $freshLink || ! $freshLink->isUsable()) {
                return null;
            }

            $record = Umkm::create([
                'business_name' => trim((string) $validated['business_name']),
                'owner_name' => trim((string) $validated['owner_name']),
                'nik' => ! empty($validated['nik']) ? trim((string) $validated['nik']) : null,
                'whatsapp' => trim((string) $validated['whatsapp']),
                'classification_id' => (int) $validated['classification_id'],
                'partnership_type_id' => ! empty($validated['partnership_type_id']) ? (int) $validated['partnership_type_id'] : null,
                'challenge_id' => ! empty($validated['challenge_id']) ? (int) $validated['challenge_id'] : null,
                'main_products' => trim((string) $validated['main_products']),
                'production_capacity' => ! empty($validated['production_capacity']) ? trim((string) $validated['production_capacity']) : null,
                'established_year' => ! empty($validated['established_year']) ? (int) $validated['established_year'] : null,
                'employees_count' => ! empty($validated['employees_count']) ? (int) $validated['employees_count'] : 1,
                'province_name' => ! empty($validated['province_name']) ? trim((string) $validated['province_name']) : null,
                'regency_name' => ! empty($validated['regency_name']) ? trim((string) $validated['regency_name']) : null,
                'district_name' => ! empty($validated['district_name']) ? trim((string) $validated['district_name']) : null,
                'village_name' => ! empty($validated['village_name']) ? trim((string) $validated['village_name']) : null,
                'address_detail' => $address,
                'maps_url' => ! empty($validated['maps_url']) ? trim((string) $validated['maps_url']) : null,
                'nib_status' => $validated['nib_status'],
                'nib_number' => ! empty($validated['nib_number']) ? trim((string) $validated['nib_number']) : null,
                'halal_status' => $validated['halal_status'],
                'halal_number' => ! empty($validated['halal_number']) ? trim((string) $validated['halal_number']) : null,
                'pirt_bpom_status' => $validated['pirt_bpom_status'],
                'pirt_bpom_number' => ! empty($validated['pirt_bpom_number']) ? trim((string) $validated['pirt_bpom_number']) : null,
                'has_npwp' => (bool) ($validated['has_npwp'] ?? false),
                'photos' => [],
                'total_photo_size' => 0,
                'is_active' => false,
                'verification_status' => 'pending',
                'submitted_via_token' => $freshLink->token,
                'notes' => ! empty($validated['notes']) ? trim((string) $validated['notes']) : null,
                'created_by' => null,
            ]);

            $freshLink->increment('submissions_count');

            return $record;
        });

        if (! $umkm) {
            foreach ($tempPaths as $tmp) {
                if (is_string($tmp) && is_file($tmp)) {
                    @unlink($tmp);
                }
            }

            return $this->goneResponse(
                'Kuota Pendaftar Penuh',
                'Maaf, tautan pendaftaran ini baru saja kedaluwarsa, dicabut, atau mencapai batas maksimal pendaftar.'
            );
        }

        // 2. Unggah foto satu per satu secara aman (try/catch per foto)
        $photosPayload = [];
        $totalPhotoSize = 0;
        $failedPhotosCount = 0;

        try {
            if (! empty($uploadedFiles)) {
                $clsName = UmkmClassification::where('id', (int) $validated['classification_id'])->value('name') ?? '-';
                $regionLabel = implode(', ', array_filter([
                    $validated['village_name'] ?? null,
                    $validated['district_name'] ?? null,
                ])) ?: ($validated['regency_name'] ?? 'Desa');
                $caption = sprintf(
                    'PENDAFTARAN MANDIRI UMKM • %s • Pemilik: %s • %s • Sektor: %s',
                    $umkm->business_name,
                    $umkm->owner_name,
                    $regionLabel,
                    $clsName
                );

                foreach ($uploadedFiles as $singleFile) {
                    try {
                        $res = $media->processUmkmPhotoUploads($photosPayload, [$singleFile], $caption, 5);
                        $photosPayload = (array) ($res['photos'] ?? $photosPayload);
                        $totalPhotoSize = (int) ($res['total_size'] ?? $totalPhotoSize);
                    } catch (Throwable $pe) {
                        $failedPhotosCount++;
                        $safeErr = SecuritySanitizer::maskSensitive($pe->getMessage());
                        \Illuminate\Support\Facades\Log::warning('Foto pendaftaran mandiri UMKM gagal diunggah ke Telegram', [
                            'umkm_id' => $umkm->id,
                            'error' => $safeErr,
                        ]);
                    }
                }

                $updateFields = [
                    'photos' => $photosPayload,
                    'total_photo_size' => $totalPhotoSize,
                ];
                if ($failedPhotosCount > 0) {
                    $warnNote = "[Lampiran Foto] {$failedPhotosCount} foto mengalami kendala koneksi Telegram saat pendaftaran mandiri dan perlu diverifikasi petugas.";
                    $existingNote = trim((string) ($umkm->notes ?? ''));
                    $updateFields['notes'] = $existingNote !== '' ? $existingNote."\n".$warnNote : $warnNote;
                }
                $umkm->update($updateFields);
            }
        } finally {
            foreach ($tempPaths as $tmp) {
                if (is_string($tmp) && is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        $redirect = redirect()
            ->route('umkm.public.form', ['token' => $link->token])
            ->with('submitted_business_name', $umkm->business_name);

        if ($failedPhotosCount > 0) {
            return $redirect
                ->with('success', 'Data pendaftaran UMKM berhasil disimpan dan sedang menunggu verifikasi pengelola KDKMP.')
                ->with('warning', "Pendaftaran berhasil disimpan, namun {$failedPhotosCount} foto mengalami kendala koneksi Telegram dan perlu diverifikasi petugas.");
        }

        return $redirect
            ->with('success', 'Data Anda telah diterima dan sedang menunggu verifikasi pengelola KDKMP.');
    }
}
