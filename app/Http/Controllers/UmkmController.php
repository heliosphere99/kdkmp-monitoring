<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Supplier;
use App\Models\Umkm;
use App\Models\UmkmChallenge;
use App\Models\UmkmClassification;
use App\Models\UmkmInviteLink;
use App\Models\UmkmPartnershipType;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\SecurityCryptoService;
use App\Services\UmkmExcelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

class UmkmController extends Controller
{
    public function index(Request $request, SecurityCryptoService $crypto)
    {
        $tab = $request->query('tab', 'data');
        if (! in_array($tab, ['data', 'referensi'], true)) {
            $tab = 'data';
        }

        $perPage = in_array((int) $request->query('per_page', 12), [12, 25, 50, 100], true)
            ? (int) $request->query('per_page', 12)
            : 12;

        $classifications = UmkmClassification::withCount('umkms')->orderBy('name')->get();
        $partnershipTypes = UmkmPartnershipType::withCount('umkms')->orderBy('name')->get();
        $challenges = UmkmChallenge::withCount('umkms')->orderBy('name')->get();

        $activeClassifications = $classifications->where('is_active', true)->values();
        $activePartnerships = $partnershipTypes->where('is_active', true)->values();
        $activeChallenges = $challenges->where('is_active', true)->values();

        $filters = $request->only(['q', 'classification_id', 'partnership_type_id', 'nib_status', 'halal_status', 'verification_status']);

        $umkms = Umkm::query()
            ->with(['classification', 'partnershipType', 'challenge', 'customer', 'creator', 'verifier', 'supplier'])
            ->applyFilters($filters)
            ->orderByRaw("CASE WHEN verification_status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $pendingCount = Umkm::where('verification_status', 'pending')->count();
        $inviteLinks = UmkmInviteLink::with('creator')->latest('id')->limit(20)->get();

        $stats = [
            'total' => Umkm::where('verification_status', '!=', 'rejected')->count(),
            'pending' => $pendingCount,
            'nib_punya' => Umkm::where('verification_status', 'approved')->where('nib_status', 'punya')->count(),
            'halal_punya' => Umkm::where('verification_status', 'approved')->where('halal_status', 'punya')->count(),
            'mitra_aktif' => Umkm::where('verification_status', 'approved')
                ->whereNotNull('partnership_type_id')
                ->whereHas('partnershipType', fn ($q) => $q->where('name', 'not like', '%Belum Bermitra%'))
                ->count(),
        ];

        $customersQuickPick = [];
        if (kdkmp_can('umkm', 'can_create') || kdkmp_can('umkm', 'can_edit')) {
            $customersQuickPick = Customer::query()
                ->where('is_active', true)
                ->orderBy('nama_lengkap')
                ->get()
                ->map(fn (Customer $c) => [
                    'id' => $c->id,
                    'code' => (string) $c->id,
                    'name' => $c->nama_lengkap,
                    'subtitle' => implode(' • ', array_filter([
                        $c->nik_masked && $c->nik_masked !== '-' ? $c->nik_masked : null,
                        $c->asal_wilayah ?: null,
                        $c->rt_rw_label !== '-' ? $c->rt_rw_label : null,
                    ])),
                    'nama' => $c->nama_lengkap,
                    'nik' => $c->nik_encrypted ? ($crypto->decrypt($c->nik_encrypted) ?? '') : '',
                    'nik_masked' => $c->nik_masked ?: '-',
                    'whatsapp' => $c->no_whatsapp ?: '',
                    'alamat' => $c->full_alamat_with_rt_rw !== '-' ? $c->full_alamat_with_rt_rw : '',
                    'wilayah_asal' => $c->asal_wilayah ?: '',
                ])
                ->values()
                ->all();
        }

        return view('umkm.index', compact(
            'tab',
            'umkms',
            'stats',
            'filters',
            'classifications',
            'partnershipTypes',
            'challenges',
            'activeClassifications',
            'activePartnerships',
            'activeChallenges',
            'customersQuickPick',
            'perPage',
            'pendingCount',
            'inviteLinks'
        ));
    }

    public function store(Request $request, HybridMediaService $media)
    {
        $validated = $this->validateUmkm($request);
        $attrs = $this->extractUmkmAttributes($validated, $request->user()->id);
        $attrs['photos'] = [];
        $attrs['total_photo_size'] = 0;

        // Simpan data UMKM terlebih dahulu agar kendala SSL/timeout Telegram tidak menghilangkan data utama
        $umkm = Umkm::create($attrs);

        $uploadedPhotos = $this->collectUploadedPhotos($request);
        $photosPayload = [];
        $totalPhotoSize = 0;
        $failedPhotosCount = 0;

        if (! empty($uploadedPhotos)) {
            $caption = $this->buildTelegramCaption($attrs);
            foreach ($uploadedPhotos as $singleFile) {
                try {
                    $res = $media->processUmkmPhotoUploads($photosPayload, [$singleFile], $caption, 5);
                    $photosPayload = (array) ($res['photos'] ?? $photosPayload);
                    $totalPhotoSize = (int) ($res['total_size'] ?? $totalPhotoSize);
                } catch (Throwable $pe) {
                    $failedPhotosCount++;
                    \Illuminate\Support\Facades\Log::warning('Foto UMKM gagal diunggah ke Telegram saat tambah data', [
                        'umkm_id' => $umkm->id,
                        'error' => \App\Services\SecuritySanitizer::maskSensitive($pe->getMessage()),
                    ]);
                }
            }

            $updateFields = [
                'photos' => $photosPayload,
                'total_photo_size' => $totalPhotoSize,
            ];
            if ($failedPhotosCount > 0) {
                $warnNote = "[Lampiran Foto] {$failedPhotosCount} foto mengalami kendala koneksi Telegram saat disimpan dan perlu diunggah ulang/diverifikasi.";
                $existingNote = trim((string) ($umkm->notes ?? ''));
                $updateFields['notes'] = $existingNote !== '' ? $existingNote."\n".$warnNote : $warnNote;
            }
            $umkm->update($updateFields);
        }

        ActivityLogger::log(
            'TAMBAH_UMKM',
            'Data UMKM Desa',
            "Menambahkan data UMKM {$umkm->business_name} (Pemilik: {$umkm->owner_name})",
            $request->user()
        );

        $redirect = redirect()->route('umkm.index')
            ->with('success', "Data UMKM \"{$umkm->business_name}\" berhasil disimpan.");

        if ($failedPhotosCount > 0) {
            return $redirect->with('warning', "Data UMKM tersimpan, namun {$failedPhotosCount} foto mengalami kendala koneksi Telegram. Silakan periksa atau unggah ulang melalui menu Edit.");
        }

        return $redirect;
    }

    public function update(Request $request, Umkm $umkm, HybridMediaService $media)
    {
        $validated = $this->validateUmkm($request);
        $attrs = $this->extractUmkmAttributes($validated, null);

        $existingPhotos = array_values(array_filter((array) ($umkm->photos ?? []), fn ($p) => is_array($p) && ! empty($p['file_id'])));
        $removeIds = array_values(array_filter((array) $request->input('remove_photo_ids', [])));
        if (! empty($removeIds)) {
            $kept = [];
            foreach ($existingPhotos as $photo) {
                $pid = (string) ($photo['id'] ?? $photo['file_id'] ?? '');
                if (in_array($pid, $removeIds, true)) {
                    $media->deleteTelegramMessage($photo['chat_id'] ?? null, isset($photo['message_id']) ? (int) $photo['message_id'] : null);
                } else {
                    $kept[] = $photo;
                }
            }
            $existingPhotos = $kept;
        }

        $uploadedPhotos = $this->collectUploadedPhotos($request);
        $caption = $this->buildTelegramCaption($attrs);
        $res = $media->processUmkmPhotoUploads($existingPhotos, $uploadedPhotos, $caption, 5);
        $attrs['photos'] = $res['photos'];
        $attrs['total_photo_size'] = $res['total_size'];

        $umkm->update($attrs);

        ActivityLogger::log(
            'EDIT_UMKM',
            'Data UMKM Desa',
            "Memperbarui data UMKM {$umkm->business_name} (Pemilik: {$umkm->owner_name})",
            $request->user()
        );

        return redirect()->route('umkm.index')->with('success', "Data UMKM \"{$umkm->business_name}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, Umkm $umkm, HybridMediaService $media)
    {
        foreach ((array) ($umkm->photos ?? []) as $photo) {
            if (is_array($photo) && ! empty($photo['message_id'])) {
                $media->deleteTelegramMessage($photo['chat_id'] ?? null, (int) $photo['message_id']);
            }
        }

        $name = $umkm->business_name;
        $owner = $umkm->owner_name;
        $umkm->delete();

        ActivityLogger::log(
            'HAPUS_UMKM',
            'Data UMKM Desa',
            "Menghapus data UMKM {$name} (Pemilik: {$owner})",
            $request->user()
        );

        return redirect()->route('umkm.index')->with('success', "Data UMKM \"{$name}\" berhasil dihapus.");
    }

    public function syncToSupplier(Request $request, Umkm $umkm)
    {
        $existing = Supplier::where('umkm_id', $umkm->id)->first();
        if ($existing) {
            return redirect()->route('master.index', ['tab' => 'penyalur', 'q' => $existing->kode])
                ->with('success', "UMKM \"{$umkm->business_name}\" sudah terdaftar di Master Penyalur ({$existing->kode}).");
        }

        $baseKode = 'UMKM-'.str_pad((string) $umkm->id, 3, '0', STR_PAD_LEFT);
        $kode = $baseKode;
        $seq = 1;
        while (Supplier::where('kode', $kode)->exists()) {
            $kode = $baseKode.'-'.$seq++;
        }

        $fullAlamat = implode(', ', array_filter([
            $umkm->address_detail,
            $umkm->full_region_label !== '-' ? $umkm->full_region_label : null,
        ]));

        $supplier = Supplier::create([
            'umkm_id' => $umkm->id,
            'kode' => $kode,
            'nama' => $umkm->business_name,
            'kategori' => 'UMKM',
            'pic_nama' => $umkm->owner_name,
            'no_whatsapp' => $umkm->whatsapp,
            'alamat' => $fullAlamat ?: null,
            'catatan' => 'Sinkron otomatis dari Data UMKM Desa #'.$umkm->id,
            'is_active' => true,
        ]);

        ActivityLogger::log(
            'SYNC_UMKM_PENYALUR',
            'Data UMKM Desa',
            "Mendaftarkan UMKM {$umkm->business_name} sebagai Master Penyalur ({$supplier->kode})",
            $request->user()
        );

        return redirect()->route('umkm.index')
            ->with('success', "UMKM \"{$umkm->business_name}\" berhasil ditautkan ke Master Penyalur ({$supplier->kode}).");
    }

    public function destroyPhoto(Request $request, Umkm $umkm, string $photoId, HybridMediaService $media)
    {
        $photos = array_values(array_filter((array) ($umkm->photos ?? []), fn ($p) => is_array($p) && ! empty($p['file_id'])));
        $remaining = [];
        $deleted = false;

        foreach ($photos as $photo) {
            $pid = (string) ($photo['id'] ?? $photo['file_id'] ?? '');
            if ($pid === $photoId) {
                $media->deleteTelegramMessage($photo['chat_id'] ?? null, isset($photo['message_id']) ? (int) $photo['message_id'] : null);
                $deleted = true;
            } else {
                $remaining[] = $photo;
            }
        }

        abort_unless($deleted, 404, 'Foto tidak ditemukan.');

        $totalSize = (int) array_sum(array_map(fn ($f) => (int) ($f['file_size'] ?? 0), $remaining));
        $umkm->update([
            'photos' => $remaining,
            'total_photo_size' => $totalSize,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'photos' => $remaining,
                'total_photo_size' => $totalSize,
                'message' => 'Foto UMKM berhasil dihapus dari profil dan Telegram Cloud.',
            ]);
        }

        return back()->with('success', 'Foto UMKM berhasil dihapus.');
    }

    public function photo(string $fileId, HybridMediaService $media)
    {
        $exists = Umkm::query()->whereNotNull('photos')->get(['id', 'photos'])->contains(function (Umkm $u) use ($fileId) {
            foreach ((array) ($u->photos ?? []) as $p) {
                if (is_array($p) && ($p['file_id'] ?? '') === $fileId) {
                    return true;
                }
            }

            return false;
        });

        abort_unless($exists, 404, 'Foto UMKM tidak ditemukan.');

        try {
            $stream = $media->streamFileFromTelegram($fileId);
            $ext = strtolower(pathinfo($stream['file_path'], PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                default => 'image/jpeg',
            };

            return response($stream['body'], 200, [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="umkm_'.basename($stream['file_path']).'"',
                'Cache-Control' => 'private, max-age=3600',
            ]);
        } catch (Throwable $e) {
            abort(404, 'Foto gagal dimuat dari Telegram Cloud: '.$e->getMessage());
        }
    }

    public function exportExcel(Request $request, UmkmExcelService $excel)
    {
        $spreadsheet = $excel->buildExportSpreadsheet($request);
        $tempPath = $excel->writeSpreadsheetToTempFile($spreadsheet, 'export_umkm_desa');
        $downloadName = 'Data_UMKM_Desa_'.now('Asia/Jakarta')->format('Ymd_His').'.xlsx';

        return response()->download(
            $tempPath,
            $downloadName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    public function templateExcel(UmkmExcelService $excel)
    {
        $spreadsheet = $excel->buildTemplateSpreadsheet();
        $tempPath = $excel->writeSpreadsheetToTempFile($spreadsheet, 'template_umkm_desa');

        return response()->download(
            $tempPath,
            'template_import_umkm.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    public function previewImport(Request $request, UmkmExcelService $excel)
    {
        $validated = $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:5120',
            'mode' => 'required|in:insert_only,upsert',
        ], [
            'file.required' => 'Silakan pilih file Excel (.xlsx) terlebih dahulu.',
            'file.mimes' => 'Format file harus .xlsx atau .xls.',
            'file.max' => 'Ukuran maksimal file import adalah 5 MB.',
        ]);

        try {
            $preview = $excel->parseAndValidateUpload($validated['file'], $validated['mode']);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Gagal membaca file Excel: '.$e->getMessage(),
            ], 422);
        }

        $token = Str::uuid()->toString();
        $preview['user_id'] = $request->user()->id;
        $preview['created_at'] = now()->toIso8601String();

        $previewDir = storage_path('app/temp_exports');
        File::ensureDirectoryExists($previewDir);
        File::put($previewDir."/umkm_preview_{$token}.json", json_encode($preview, JSON_UNESCAPED_UNICODE));

        return response()->json([
            'ok' => true,
            'token' => $token,
            'mode' => $preview['mode'],
            'filename' => $preview['filename'],
            'summary' => $preview['summary'],
            'rows' => $preview['rows'],
        ]);
    }

    public function commitImport(Request $request, UmkmExcelService $excel)
    {
        $validated = $request->validate([
            'token' => 'required|uuid',
            'skip_errors' => 'nullable|boolean',
        ]);

        $previewPath = storage_path("app/temp_exports/umkm_preview_{$validated['token']}.json");
        if (! File::exists($previewPath)) {
            return response()->json([
                'ok' => false,
                'message' => 'Sesi preview import sudah kedaluwarsa. Silakan unggah ulang file Excel Anda.',
            ], 422);
        }

        $preview = json_decode((string) File::get($previewPath), true);
        if (! is_array($preview) || (int) ($preview['user_id'] ?? 0) !== (int) $request->user()->id) {
            return response()->json([
                'ok' => false,
                'message' => 'Token sesi preview tidak valid untuk akun Anda.',
            ], 403);
        }

        try {
            $result = $excel->commitPreview($preview, (bool) ($validated['skip_errors'] ?? true), $request->user());
            File::delete($previewPath);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'result' => $result,
            'log_url' => route('umkm.import.log', ['filename' => $result['log_filename']]),
            'message' => "Import selesai: {$result['inserted']} baru, {$result['updated']} diperbarui, {$result['skipped']} dilewati.",
        ]);
    }

    public function downloadImportLog(string $filename)
    {
        abort_unless(preg_match('/^[A-Za-z0-9_.-]+\.txt$/', $filename) === 1, 404);
        $path = storage_path('app/import_logs/'.$filename);
        abort_unless(File::exists($path), 404, 'File log import tidak ditemukan.');

        return response()->download($path, $filename, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function exportPdf(Request $request, DynamicConfigService $configService)
    {
        $filters = $request->only(['q', 'classification_id', 'partnership_type_id', 'nib_status', 'halal_status']);
        $umkms = Umkm::query()
            ->with(['classification', 'partnershipType', 'challenge'])
            ->applyFilters($filters)
            ->orderBy('business_name')
            ->get();

        $kopData = $configService->kopSuratWebData();
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);
        $printedAt = format_tanggal_id($nowTz, true);
        $printedDateOnly = format_tanggal_id_lengkap($nowTz);
        $printedBy = $request->user()->name;
        $kabupatenKota = $kopData['identitas']['kabupaten_kota'] ?? (trim((string) $configService->get('gerai_kabupaten_nama', '')) ?: 'Indonesia');
        $managerName = User::where('role_jabatan', 'Manajer')->where('is_active', true)->orderBy('id')->value('name') ?: 'Manajer KDKMP';

        $summary = [
            'total' => $umkms->count(),
            'nib_punya' => $umkms->where('nib_status', 'punya')->count(),
            'halal_punya' => $umkms->where('halal_status', 'punya')->count(),
            'pirt_punya' => $umkms->where('pirt_bpom_status', 'punya')->count(),
            'npwp' => $umkms->where('has_npwp', true)->count(),
        ];

        return view('umkm.pdf', array_merge($kopData, compact(
            'umkms',
            'filters',
            'summary',
            'printedAt',
            'printedDateOnly',
            'printedBy',
            'kabupatenKota',
            'managerName'
        )));
    }

    public function storeReference(Request $request, string $type)
    {
        $modelClass = $this->resolveReferenceModel($type);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama referensi wajib diisi.',
        ]);

        $exists = $modelClass::query()->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))])->exists();
        if ($exists) {
            return redirect()->route('umkm.index', ['tab' => 'referensi'])->with('error', "Nama referensi \"{$data['name']}\" sudah ada.");
        }

        $modelClass::create([
            'name' => trim($data['name']),
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'is_active' => $request->has('is_active') ? (bool) $request->boolean('is_active') : true,
        ]);

        return redirect()->route('umkm.index', ['tab' => 'referensi'])->with('success', 'Referensi UMKM berhasil ditambahkan.');
    }

    public function updateReference(Request $request, string $type, int $id)
    {
        $modelClass = $this->resolveReferenceModel($type);
        $record = $modelClass::findOrFail($id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $duplicate = $modelClass::query()
            ->where('id', '!=', $record->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))])
            ->exists();
        if ($duplicate) {
            return redirect()->route('umkm.index', ['tab' => 'referensi'])->with('error', "Nama referensi \"{$data['name']}\" sudah digunakan.");
        }

        $record->update([
            'name' => trim($data['name']),
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'is_active' => (bool) $request->boolean('is_active'),
        ]);

        return redirect()->route('umkm.index', ['tab' => 'referensi'])->with('success', "Referensi \"{$record->name}\" berhasil diperbarui.");
    }

    public function destroyReference(string $type, int $id)
    {
        $modelClass = $this->resolveReferenceModel($type);
        $record = $modelClass::findOrFail($id);

        if ($record->umkms()->exists()) {
            $count = $record->umkms()->count();

            return redirect()->route('umkm.index', ['tab' => 'referensi'])
                ->with('error', "Referensi \"{$record->name}\" tidak dapat dihapus karena masih digunakan oleh {$count} data UMKM. Nonaktifkan saja bila tidak ingin dipakai lagi.");
        }

        $name = $record->name;
        $record->delete();

        return redirect()->route('umkm.index', ['tab' => 'referensi'])->with('success', "Referensi \"{$name}\" berhasil dihapus.");
    }

    private function resolveReferenceModel(string $type): string
    {
        return match ($type) {
            'classifications' => UmkmClassification::class,
            'partnership_types' => UmkmPartnershipType::class,
            'challenges' => UmkmChallenge::class,
            default => abort(404, 'Tipe referensi UMKM tidak dikenal.'),
        };
    }

    private function validateUmkm(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'business_name' => ['required', 'string', 'max:180'],
            'owner_name' => ['required', 'string', 'max:160'],
            'nik' => ['nullable', 'regex:/^\d{16}$/'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'classification_id' => ['required', 'exists:umkm_classifications,id'],
            'partnership_type_id' => ['nullable', 'exists:umkm_partnership_types,id'],
            'challenge_id' => ['nullable', 'exists:umkm_challenges,id'],
            'main_products' => ['required', 'string', 'max:2000'],
            'production_capacity' => ['nullable', 'string', 'max:160'],
            'established_year' => ['nullable', 'integer', 'min:1945', 'max:'.((int) date('Y') + 1)],
            'employees_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'province_code' => ['nullable', 'string', 'max:20'],
            'province_name' => ['nullable', 'string', 'max:120'],
            'regency_code' => ['nullable', 'string', 'max:20'],
            'regency_name' => ['nullable', 'string', 'max:120'],
            'district_code' => ['nullable', 'string', 'max:20'],
            'district_name' => ['nullable', 'string', 'max:120'],
            'village_code' => ['nullable', 'string', 'max:20'],
            'village_name' => ['nullable', 'string', 'max:120'],
            'address_detail' => ['required', 'string', 'max:1000'],
            'maps_url' => ['nullable', 'url', 'max:500'],
            'nib_status' => ['required', 'in:punya,proses,belum'],
            'nib_number' => ['nullable', 'string', 'max:60'],
            'halal_status' => ['required', 'in:punya,proses,belum'],
            'halal_number' => ['nullable', 'string', 'max:60'],
            'pirt_bpom_status' => ['required', 'in:punya,proses,belum'],
            'pirt_bpom_number' => ['nullable', 'string', 'max:60'],
            'has_npwp' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'business_name.required' => 'Nama usaha / brand wajib diisi.',
            'owner_name.required' => 'Nama lengkap pemilik usaha wajib diisi.',
            'nik.regex' => 'NIK pemilik harus terdiri dari tepat 16 digit angka.',
            'classification_id.required' => 'Klasifikasi / sektor usaha wajib dipilih.',
            'main_products.required' => 'Daftar produk utama wajib diisi.',
            'address_detail.required' => 'Detail alamat usaha wajib diisi.',
            'maps_url.url' => 'Format tautan Google Maps tidak valid (awali dengan https://...).',
            'photos.max' => 'Maksimal 5 foto yang diperbolehkan per UMKM.',
            'photos.*.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
        ]);
    }

    private function extractUmkmAttributes(array $validated, ?int $createdBy): array
    {
        $attrs = [
            'customer_id' => ! empty($validated['customer_id']) ? (int) $validated['customer_id'] : null,
            'business_name' => trim($validated['business_name']),
            'owner_name' => trim($validated['owner_name']),
            'nik' => ! empty($validated['nik']) ? trim($validated['nik']) : null,
            'whatsapp' => ! empty($validated['whatsapp']) ? trim($validated['whatsapp']) : null,
            'classification_id' => (int) $validated['classification_id'],
            'partnership_type_id' => ! empty($validated['partnership_type_id']) ? (int) $validated['partnership_type_id'] : null,
            'challenge_id' => ! empty($validated['challenge_id']) ? (int) $validated['challenge_id'] : null,
            'main_products' => trim($validated['main_products']),
            'production_capacity' => trim((string) ($validated['production_capacity'] ?? '')) ?: null,
            'established_year' => ! empty($validated['established_year']) ? (int) $validated['established_year'] : null,
            'employees_count' => ! empty($validated['employees_count']) ? (int) $validated['employees_count'] : 1,
            'province_code' => trim((string) ($validated['province_code'] ?? '')) ?: null,
            'province_name' => trim((string) ($validated['province_name'] ?? '')) ?: null,
            'regency_code' => trim((string) ($validated['regency_code'] ?? '')) ?: null,
            'regency_name' => trim((string) ($validated['regency_name'] ?? '')) ?: null,
            'district_code' => trim((string) ($validated['district_code'] ?? '')) ?: null,
            'district_name' => trim((string) ($validated['district_name'] ?? '')) ?: null,
            'village_code' => trim((string) ($validated['village_code'] ?? '')) ?: null,
            'village_name' => trim((string) ($validated['village_name'] ?? '')) ?: null,
            'address_detail' => trim($validated['address_detail']),
            'maps_url' => trim((string) ($validated['maps_url'] ?? '')) ?: null,
            'nib_status' => $validated['nib_status'],
            'nib_number' => trim((string) ($validated['nib_number'] ?? '')) ?: null,
            'halal_status' => $validated['halal_status'],
            'halal_number' => trim((string) ($validated['halal_number'] ?? '')) ?: null,
            'pirt_bpom_status' => $validated['pirt_bpom_status'],
            'pirt_bpom_number' => trim((string) ($validated['pirt_bpom_number'] ?? '')) ?: null,
            'has_npwp' => (bool) ($validated['has_npwp'] ?? false),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
        ];

        if ($createdBy !== null) {
            $attrs['created_by'] = $createdBy;
        }

        return $attrs;
    }

    private function collectUploadedPhotos(Request $request): array
    {
        $files = $request->file('photos', []);
        if (! is_array($files)) {
            return $files ? [$files] : [];
        }

        return array_values(array_filter($files));
    }

    private function buildTelegramCaption(array $attrs): string
    {
        $clsName = UmkmClassification::where('id', $attrs['classification_id'] ?? 0)->value('name') ?? '-';
        $region = implode(', ', array_filter([
            $attrs['village_name'] ?? null,
            $attrs['district_name'] ?? null,
        ])) ?: ($attrs['regency_name'] ?? 'Desa');

        return sprintf(
            'DATA UMKM DESA • %s • Pemilik: %s • %s • Sektor: %s',
            $attrs['business_name'],
            $attrs['owner_name'],
            $region,
            $clsName
        );
    }

    public function blangkoPdf(DynamicConfigService $configService)
    {
        $kopData = $configService->kopSuratWebData();
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);
        $classifications = UmkmClassification::where('is_active', true)->orderBy('name')->get();
        $kabupatenKota = $kopData['identitas']['kabupaten_kota'] ?? (trim((string) $configService->get('gerai_kabupaten_nama', '')) ?: 'Indonesia');

        return view('umkm.blangko-pdf', [
            'identitas' => $kopData['identitas'] ?? [],
            'logos' => $kopData['logos'] ?? [],
            'layout' => $kopData['layout'] ?? [],
            'classifications' => $classifications,
            'kabupatenKota' => $kabupatenKota,
            'printedDateOnly' => format_tanggal_id_lengkap($nowTz),
            'printedAt' => format_tanggal_id($nowTz, true),
        ]);
    }

    public function cetakPdf(Umkm $umkm, DynamicConfigService $configService)
    {
        $umkm->load(['classification', 'partnershipType', 'challenge', 'verifier', 'creator', 'supplier']);

        $kopData = $configService->kopSuratWebData();
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);

        $photos = collect((array) ($umkm->photos ?? []))
            ->filter(fn ($p) => is_array($p) && ! empty($p['file_id']))
            ->take(5)
            ->values()
            ->map(fn ($p, $idx) => [
                'no' => $idx + 1,
                'url' => route('umkm.foto', ['fileId' => $p['file_id']]),
                'original_name' => (string) ($p['original_name'] ?? ('Foto '.($idx + 1))),
                'size_kb' => (int) round(((int) ($p['file_size'] ?? 0)) / 1024),
            ])
            ->all();

        $signerName = $umkm->verifier?->name
            ?? $umkm->creator?->name
            ?? User::where('role_jabatan', 'Manajer')->where('is_active', true)->orderBy('id')->value('name')
            ?? 'Manajer / Petugas KDKMP';

        return view('umkm.cetak-pdf', [
            'umkm' => $umkm,
            'photos' => $photos,
            'identitas' => $kopData['identitas'] ?? [],
            'logos' => $kopData['logos'] ?? [],
            'layout' => $kopData['layout'] ?? [],
            'signerName' => $signerName,
            'printedAt' => format_tanggal_id($nowTz, true),
            'printedPlaceDate' => kdkmp_tempat_tanggal_cetak($nowTz),
        ]);
    }

    public function storeInviteLink(Request $request)
    {
        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'duration_days' => ['required', 'integer', 'in:3,7,14'],
            'max_submissions' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ], [
            'duration_days.in' => 'Masa aktif link harus 3, 7, atau 14 hari.',
            'max_submissions.min' => 'Batas kiriman minimal 1.',
        ]);

        $days = (int) $validated['duration_days'];
        $link = UmkmInviteLink::create([
            'token' => Str::random(32),
            'label' => ! empty($validated['label']) ? trim((string) $validated['label']) : null,
            'duration_days' => $days,
            'expires_at' => now()->addDays($days),
            'max_submissions' => ! empty($validated['max_submissions']) ? (int) $validated['max_submissions'] : null,
            'submissions_count' => 0,
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);

        ActivityLogger::log('BUAT_LINK_UMKM', 'UMKM', "Membuat link pendaftaran publik UMKM ({$days} hari)".($link->label ? " — {$link->label}" : ''), $request->user(), $request);

        return redirect()
            ->route('umkm.index', ['tab' => 'data'])
            ->with('success', "Link pendaftaran UMKM berhasil dibuat (aktif {$days} hari).")
            ->with('created_umkm_link', $link->public_url)
            ->with('open_invite_modal', true);
    }

    public function revokeInviteLink(Request $request, UmkmInviteLink $link)
    {
        $link->update([
            'is_active' => false,
            'revoked_at' => now(),
        ]);

        ActivityLogger::log('CABUT_LINK_UMKM', 'UMKM', 'Menonaktifkan link pendaftaran publik UMKM'.($link->label ? " — {$link->label}" : ''), $request->user(), $request);

        return redirect()
            ->route('umkm.index', ['tab' => 'data'])
            ->with('success', 'Link pendaftaran publik UMKM berhasil dinonaktifkan.')
            ->with('open_invite_modal', true);
    }

    public function verifySubmission(Request $request, Umkm $umkm)
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
        ]);

        $decision = $validated['decision'];
        $umkm->update([
            'verification_status' => $decision,
            'is_active' => $decision === 'approved',
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        $label = $decision === 'approved' ? 'disetujui' : 'ditolak';
        ActivityLogger::log('VERIFIKASI_UMKM', 'UMKM', "Pendaftaran UMKM {$umkm->business_name} {$label}", $request->user(), $request);

        return redirect()
            ->route('umkm.index', ['tab' => 'data'])
            ->with('success', "Pendaftaran UMKM \"{$umkm->business_name}\" berhasil {$label}.");
    }
}
