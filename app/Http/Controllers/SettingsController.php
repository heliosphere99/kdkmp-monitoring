<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\CoopDocument;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeeDayOff;
use App\Models\GalleryPhoto;
use App\Models\ModulePermission;
use App\Models\Product;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\Stb;
use App\Models\StoreHoliday;
use App\Models\StoreSchedule;
use App\Models\User;
use App\Models\UserSession;
use App\Models\WaTemplate;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\JsonBackupRestoreService;
use App\Services\SessionMonitorService;
use App\Services\ShapefileParserService;
use App\Services\TurnstileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SettingsController extends Controller
{
    public function index(Request $request, DynamicConfigService $configService, SessionMonitorService $monitor, TurnstileService $turnstile)
    {
        $tab = $request->query('tab', 'identitas');
        if ($tab === 'keamanan' && ! $request->user()?->isManager()) {
            abort(403, 'Hanya Manajer yang dapat mengakses pengaturan keamanan & anti-bot.');
        }
        $settings = $configService->all();
        $turnstileStatus = $turnstile->statusSummary();

        $waTemplates = WaTemplate::orderBy('kategori')->orderBy('nama')->get();
        $galleryPhotos = GalleryPhoto::orderBy('urutan')->orderByDesc('id')->get();
        $modules = ModulePermission::MODULES;
        $roles = array_values(array_filter(User::JABATAN_LIST, fn ($r) => $r !== 'Manajer'));
        $rolePermissions = ModulePermission::where('scope_type', 'role')->get()->groupBy('scope_value');
        $employeesUsers = User::where('role_jabatan', '!=', 'Manajer')->orderBy('name')->get();
        $userPermissions = ModulePermission::where('scope_type', 'user')->get()->groupBy('scope_value');
        $onlineSessions = $monitor->getOnlineSessions(10);

        StoreSchedule::ensureDefaults();
        $storeSchedules = StoreSchedule::orderBy('day_of_week')->get();
        $storeHolidays = StoreHoliday::with('creator')->latest('tanggal_mulai')->get();
        $employeesList = Employee::with('user')->where('is_active', true)->orderBy('nama_lengkap')->get();
        $employeeDayOffs = EmployeeDayOff::with(['employee', 'user'])->latest('id')->get();

        return view('pengaturan.index', compact(
            'tab',
            'settings',
            'turnstileStatus',
            'waTemplates',
            'galleryPhotos',
            'modules',
            'roles',
            'rolePermissions',
            'employeesUsers',
            'userPermissions',
            'onlineSessions',
            'storeSchedules',
            'storeHolidays',
            'employeesList',
            'employeeDayOffs'
        ));
    }

    public function saveGeneral(Request $request, DynamicConfigService $configService)
    {
        $keys = $request->input('settings', []);
        $allowed = array_keys(DynamicConfigService::defaults());
        $filtered = array_intersect_key($keys, array_flip($allowed));

        // Versi aplikasi dikunci read-only: hanya boleh diperbarui otomatis oleh AppUpdaterService dari update.json
        unset($filtered['app_version']);

        // Pertahankan kredensial sensitif jika form dikirim kosong atau berisi placeholder masker
        foreach (['telegram_bot_token', 'smtp_password', 'turnstile_secret_key'] as $secretKey) {
            if (array_key_exists($secretKey, $filtered) && (\App\Services\SecuritySanitizer::isMaskedPlaceholder((string) $filtered[$secretKey]) || ($secretKey === 'turnstile_secret_key' && trim((string) $filtered[$secretKey]) === ''))) {
                unset($filtered[$secretKey]);
            }
        }

        if ($request->has('maintenance_toggle_present')) {
            $filtered['maintenance_mode'] = $request->boolean('settings.maintenance_mode') ? '1' : '0';
        }

        if ($request->has('rack_module_toggle_present')) {
            $filtered['enable_rack_module'] = $request->boolean('settings.enable_rack_module') ? '1' : '0';
        }

        if ($request->has('public_portal_toggle_present')) {
            $filtered['enable_public_portal'] = $request->boolean('settings.enable_public_portal') ? '1' : '0';
        }

        if ($request->has('portal_stock_toggle_present')) {
            $filtered['portal_show_public_stock'] = $request->boolean('settings.portal_show_public_stock') ? '1' : '0';
        }

        if ($request->has('portal_feedback_notify_present')) {
            $filtered['portal_feedback_notify_telegram'] = $request->boolean('settings.portal_feedback_notify_telegram') ? '1' : '0';
        }

        $configService->setMany($filtered, $request->input('group', 'general'));
        $configService->applyRuntimeConfig();

        return back()->with('success', 'Pengaturan berhasil disimpan dan diterapkan secara dinamis.');
    }

    public function saveTurnstile(Request $request, DynamicConfigService $configService, TurnstileService $turnstile)
    {
        $validated = $request->validate([
            'turnstile_site_key' => ['nullable', 'string', 'max:255'],
            'turnstile_secret_key' => ['nullable', 'string', 'max:255'],
            'turnstile_theme' => ['required', 'in:auto,light,dark'],
            'login_max_attempts_user' => ['required', 'integer', 'min:3', 'max:50'],
            'login_max_attempts_ip' => ['required', 'integer', 'min:5', 'max:100'],
            'login_decay_minutes' => ['required', 'integer', 'min:1', 'max:60'],
        ], [
            'login_max_attempts_user.min' => 'Batas gagal per Username + IP minimal 3 kali.',
            'login_max_attempts_user.max' => 'Batas gagal per Username + IP maksimal 50 kali.',
            'login_max_attempts_ip.min' => 'Batas gagal per IP minimal 5 kali.',
            'login_max_attempts_ip.max' => 'Batas gagal per IP maksimal 100 kali.',
            'login_decay_minutes.min' => 'Durasi blokir minimal 1 menit.',
            'login_decay_minutes.max' => 'Durasi blokir maksimal 60 menit.',
        ]);

        $enabled = $request->boolean('turnstile_enabled');
        $rateLimitEnabled = $request->boolean('login_rate_limit_enabled');
        $siteKey = trim((string) ($validated['turnstile_site_key'] ?? ''));
        $rawSecret = trim((string) ($validated['turnstile_secret_key'] ?? ''));

        $existingSecretInfo = $turnstile->getSecretKeyInfo();
        $willUpdateSecret = $rawSecret !== '' && ! \App\Services\SecuritySanitizer::isMaskedPlaceholder($rawSecret);
        $effectiveSecret = $willUpdateSecret ? $rawSecret : $existingSecretInfo['value'];
        $effectiveSite = $siteKey !== '' ? $siteKey : trim((string) env('TURNSTILE_SITE_KEY', ''));

        if ($enabled && ($effectiveSite === '' || $effectiveSecret === '')) {
            return back()
                ->withInput($request->except('turnstile_secret_key'))
                ->withErrors(['turnstile_enabled' => 'Tidak dapat mengaktifkan Cloudflare Turnstile apabila Site Key atau Secret Key masih kosong.']);
        }

        $configService->setMany([
            'turnstile_enabled' => $enabled ? '1' : '0',
            'turnstile_site_key' => $siteKey,
            'turnstile_theme' => $validated['turnstile_theme'],
            'login_rate_limit_enabled' => $rateLimitEnabled ? '1' : '0',
            'login_max_attempts_user' => (string) $validated['login_max_attempts_user'],
            'login_max_attempts_ip' => (string) $validated['login_max_attempts_ip'],
            'login_decay_minutes' => (string) $validated['login_decay_minutes'],
        ], 'security');

        if ($willUpdateSecret) {
            $turnstile->saveSecretKey($rawSecret);
        }

        return redirect()->route('pengaturan.index', ['tab' => 'keamanan'])
            ->with('success', 'Pengaturan keamanan & Cloudflare Turnstile berhasil disimpan.');
    }

    public function testTurnstile(Request $request, TurnstileService $turnstile)
    {
        $overrideSecret = trim((string) $request->input('turnstile_secret_key', ''));
        $result = $turnstile->testConnection($overrideSecret !== '' ? $overrideSecret : null);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function saveStoreSchedules(Request $request)
    {
        $daysInput = $request->input('days', []);
        StoreSchedule::ensureDefaults();

        foreach (StoreSchedule::DAYS as $dayNum => $dayName) {
            $row = $daysInput[$dayNum] ?? [];
            $isOpen = ! empty($row['is_open']);
            $openTime = preg_match('/^\d{2}:\d{2}$/', (string) ($row['open_time'] ?? '')) ? $row['open_time'] : '08:00';
            $closeTime = preg_match('/^\d{2}:\d{2}$/', (string) ($row['close_time'] ?? '')) ? $row['close_time'] : '17:00';

            StoreSchedule::updateOrCreate(
                ['day_of_week' => $dayNum],
                [
                    'day_name' => $dayName,
                    'is_open' => $isOpen,
                    'open_time' => $openTime,
                    'close_time' => $closeTime,
                    'notes' => trim((string) ($row['notes'] ?? '')) ?: null,
                ]
            );
        }

        return redirect()->route('pengaturan.index', ['tab' => 'jadwal'])
            ->with('success', 'Jadwal buka custom gerai KDKMP berhasil disimpan.');
    }

    public function storeHoliday(Request $request)
    {
        $data = $request->validate([
            'nama_libur' => 'required|string|max:160',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'disable_absensi' => 'nullable|boolean',
            'keterangan' => 'nullable|string|max:500',
        ]);

        StoreHoliday::create([
            'nama_libur' => $data['nama_libur'],
            'tanggal_mulai' => $data['tanggal_mulai'],
            'tanggal_selesai' => $data['tanggal_selesai'],
            'disable_absensi' => $request->has('disable_absensi') ? $request->boolean('disable_absensi') : true,
            'keterangan' => $data['keterangan'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('pengaturan.index', ['tab' => 'jadwal'])
            ->with('success', "Jadwal off resmi '{$data['nama_libur']}' berhasil ditambahkan.");
    }

    public function destroyHoliday(StoreHoliday $holiday)
    {
        $holiday->delete();

        return redirect()->route('pengaturan.index', ['tab' => 'jadwal'])
            ->with('success', 'Jadwal off resmi berhasil dihapus.');
    }

    public function storeEmployeeOff(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'tipe' => 'required|in:mingguan,tanggal',
            'hari_ke' => 'required_if:tipe,mingguan|nullable|integer|between:1,7',
            'tanggal_mulai' => 'required_if:tipe,tanggal|nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $employee = Employee::findOrFail($data['employee_id']);

        EmployeeDayOff::create([
            'employee_id' => $employee->id,
            'user_id' => $employee->user_id,
            'tipe' => $data['tipe'],
            'hari_ke' => $data['tipe'] === 'mingguan' ? (int) $data['hari_ke'] : null,
            'tanggal_mulai' => $data['tipe'] === 'tanggal' ? $data['tanggal_mulai'] : null,
            'tanggal_selesai' => $data['tipe'] === 'tanggal' ? ($data['tanggal_selesai'] ?: $data['tanggal_mulai']) : null,
            'keterangan' => $data['keterangan'] ?? null,
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('pengaturan.index', ['tab' => 'jadwal'])
            ->with('success', "Jadwal off untuk {$employee->nama_lengkap} berhasil ditambahkan.");
    }

    public function destroyEmployeeOff(EmployeeDayOff $dayOff)
    {
        $dayOff->delete();

        return redirect()->route('pengaturan.index', ['tab' => 'jadwal'])
            ->with('success', 'Jadwal off karyawan berhasil dihapus.');
    }

    public function parsePolygon(Request $request, ShapefileParserService $parser, DynamicConfigService $configService)
    {
        $request->validate([
            'polygon_files' => 'required|array|min:1',
            'polygon_files.*' => 'file|max:20480',
        ]);

        try {
            $parsed = $parser->parseUploadedFiles($request->file('polygon_files', []));

            if ($request->boolean('auto_save')) {
                $configService->setMany([
                    'gerai_lat' => (string) $parsed['centroid_lat'],
                    'gerai_lng' => (string) $parsed['centroid_lng'],
                    'gerai_polygon_geojson' => $parsed['geojson'],
                    'gerai_luas_m2' => (string) $parsed['luas_m2'],
                    'gerai_keliling_m' => (string) $parsed['keliling_m'],
                    'gerai_polygon_meta' => json_encode($parsed['meta'], JSON_UNESCAPED_UNICODE),
                ], 'peta');
                $configService->applyRuntimeConfig();
            }

            return response()->json([
                'ok' => true,
                'message' => 'Polygon OSS-RBA / Shapefile berhasil diekstrak!',
                'data' => $parsed,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function saveLogosAndGallery(Request $request, DynamicConfigService $configService, HybridMediaService $media)
    {
        foreach (['logo_utama', 'logo_kop_kiri', 'logo_kop_kanan'] as $slot) {
            if ($request->has($slot) || $request->boolean("{$slot}__submitted")) {
                $existingRaw = $configService->localPathFromSetting($slot);
                $submitted = $request->input($slot, []);
                if (empty($submitted)) {
                    $this->deleteLocalLogoFile($existingRaw);
                    $configService->set($slot, '', 'json', 'logos');
                    continue;
                }
                $processed = $media->processUploaderItems($existingRaw ? [['local_path' => $existingRaw]] : [], $submitted, 'logos', "Logo {$slot}", 1);
                if (! empty($processed[0])) {
                    if ($existingRaw && ($processed[0]['local_path'] ?? '') !== $existingRaw) {
                        $this->deleteLocalLogoFile($existingRaw);
                    }
                    $configService->set($slot, $processed[0], 'json', 'logos');
                }
            }
        }

        if ($request->filled('gallery_judul') && ! empty($request->input('gallery_photos'))) {
            $uploaded = $media->processUploaderItems([], $request->input('gallery_photos', []), 'galeri', $request->input('gallery_judul'), 5);
            foreach ($uploaded as $idx => $item) {
                GalleryPhoto::create([
                    'judul' => $request->input('gallery_judul').(count($uploaded) > 1 ? ' #'.($idx + 1) : ''),
                    'keterangan' => $request->input('gallery_keterangan'),
                    'photo' => $item,
                    'urutan' => GalleryPhoto::count() + 1,
                    'is_active' => true,
                ]);
            }
        }

        return redirect()->route('pengaturan.index', ['tab' => 'logo'])->with('success', 'Logo aplikasi dan galeri gerai berhasil diperbarui.');
    }

    public function destroyLogo(string $slot, DynamicConfigService $configService)
    {
        if (! in_array($slot, ['logo_utama', 'logo_kop_kiri', 'logo_kop_kanan'], true)) {
            abort(404);
        }

        $existingRaw = $configService->localPathFromSetting($slot);
        $this->deleteLocalLogoFile($existingRaw);
        $configService->set($slot, '', 'json', 'logos');

        return redirect()->route('pengaturan.index', ['tab' => 'logo'])->with('success', 'Logo pada slot '.str_replace('_', ' ', $slot).' berhasil dihapus.');
    }

    private function deleteLocalLogoFile(?string $relativePath): void
    {
        if (! $relativePath || ! str_starts_with($relativePath, 'uploads/logos/')) {
            return;
        }
        $absPath = public_path($relativePath);
        if (is_file($absPath)) {
            @unlink($absPath);
        }
    }

    public function destroyGallery(GalleryPhoto $galleryPhoto)
    {
        $galleryPhoto->delete();
        return back()->with('success', 'Foto galeri dihapus.');
    }

    public function storeWaTemplate(Request $request)
    {
        $data = $request->validate([
            'kode' => 'required|string|alpha_dash|max:60|unique:wa_templates,kode',
            'nama' => 'required|string|max:120',
            'kategori' => 'required|in:stb,qc,kejadian,penerimaan_sarpras,setoran_agrinas,penjualan,retur,umum',
            'isi_template' => 'required|string',
        ]);
        $template = WaTemplate::create(array_merge($data, ['is_active' => true]));

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Template WA baru ditambahkan.',
                'template' => $template,
                'templates' => WaTemplate::orderBy('kategori')->orderBy('nama')->get(),
            ]);
        }

        return redirect()->route('pengaturan.index', ['tab' => 'wa'])->with('success', 'Template WA baru ditambahkan.');
    }

    public function updateWaTemplate(Request $request, WaTemplate $waTemplate)
    {
        $data = $request->validate([
            'nama' => 'required|string|max:120',
            'kategori' => 'required|in:stb,qc,kejadian,penerimaan_sarpras,setoran_agrinas,penjualan,retur,umum',
            'isi_template' => 'required|string',
        ]);
        $waTemplate->update($data);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "Template {$waTemplate->nama} diperbarui.",
                'template' => $waTemplate->fresh(),
                'templates' => WaTemplate::orderBy('kategori')->orderBy('nama')->get(),
            ]);
        }

        return redirect()->route('pengaturan.index', ['tab' => 'wa'])->with('success', "Template {$waTemplate->nama} diperbarui.");
    }

    public function destroyWaTemplate(Request $request, WaTemplate $waTemplate)
    {
        $deletedId = $waTemplate->id;
        $nama = $waTemplate->nama;
        $waTemplate->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "Template {$nama} dihapus.",
                'deleted_id' => $deletedId,
                'templates' => WaTemplate::orderBy('kategori')->orderBy('nama')->get(),
            ]);
        }

        return back()->with('success', 'Template WA dihapus.');
    }

    public function savePermissions(Request $request)
    {
        if (! $request->user()->isManager()) {
            abort(403, 'Hanya Manajer yang dapat mengatur matriks hak akses.');
        }

        $scopeType = $request->input('scope_type', 'role');
        $matrix = $request->input('perms', []);

        foreach ($matrix as $scopeValue => $modules) {
            foreach (array_keys(ModulePermission::MODULES) as $modKey) {
                $row = $modules[$modKey] ?? [];
                ModulePermission::updateOrCreate(
                    [
                        'scope_type' => $scopeType,
                        'scope_value' => (string) $scopeValue,
                        'module_key' => $modKey,
                    ],
                    [
                        'can_view' => ! empty($row['can_view']),
                        'can_create' => ! empty($row['can_create']),
                        'can_edit' => ! empty($row['can_edit']),
                        'can_delete' => ! empty($row['can_delete']),
                        'can_export' => ! empty($row['can_export']),
                    ]
                );
            }
        }

        return redirect()->route('pengaturan.index', ['tab' => 'akses'])->with('success', 'Matriks hak akses berhasil disimpan.');
    }

    public function clearUserOverride(User $user)
    {
        if (! auth()->user()->isManager()) abort(403);
        ModulePermission::where('scope_type', 'user')->where('scope_value', (string) $user->id)->delete();
        return back()->with('success', "Override khusus untuk {$user->name} dikembalikan ke preset jabatan ({$user->role_jabatan}).");
    }

    public function testTelegram(Request $request, HybridMediaService $media)
    {
        $res = $media->testTelegramConnection($request->input('telegram_bot_token'), $request->input('telegram_chat_id'));
        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function testEmail(Request $request, DynamicConfigService $configService)
    {
        $request->validate(['test_email' => 'required|email']);
        $configService->applyRuntimeConfig();

        try {
            Mail::raw('Tes koneksi SMTP Email dari KDKMP Monitoring Desa Lawatan berhasil pada '.now()->format('d/m/Y H:i:s'), function ($msg) use ($request) {
                $msg->to($request->test_email)->subject('Tes Koneksi SMTP - KDKMP Monitoring');
            });
            return back()->with('success', "Email uji coba berhasil dikirim ke {$request->test_email}.");
        } catch (Throwable $e) {
            $secret = (string) $configService->get('smtp_password', '');
            return back()->with('error', 'Gagal mengirim email SMTP: '.\App\Services\SecuritySanitizer::friendlyError($e, 'Koneksi atau autentikasi server SMTP gagal.', [$secret]));
        }
    }

    public function downloadBackupJson(JsonBackupRestoreService $backup)
    {
        if (! auth()->user()->isManager()) abort(403);
        $json = $backup->exportDatabaseJson();
        $filename = 'kdkmp-backup-'.now()->format('Ymd-His').'.json';

        return response($json, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function restoreBackupJson(Request $request, JsonBackupRestoreService $backup)
    {
        if (! auth()->user()->isManager()) abort(403);
        $request->validate(['backup_file' => 'required|file|mimes:json,txt|max:51200']);

        try {
            $content = file_get_contents($request->file('backup_file')->getRealPath());
            $counts = $backup->restoreDatabaseJson($content);
            return back()->with('success', 'Restore database JSON berhasil! Total tabel dipulihkan: '.count($counts));
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal restore JSON: '.\App\Services\SecuritySanitizer::friendlyError($e, 'Format file backup JSON tidak valid atau gagal dipulihkan.'));
        }
    }

    public function downloadUploadsZip(JsonBackupRestoreService $backup)
    {
        if (! auth()->user()->isManager()) abort(403);
        $zipPath = $backup->createUploadsZipArchive();
        return response()->download($zipPath)->deleteFileAfterSend(true);
    }

    public function resyncFromTelegram(HybridMediaService $media)
    {
        if (! auth()->user()->isManager()) abort(403);
        $restored = 0;

        $checkItem = function ($item) use ($media, &$restored) {
            if (is_array($item) && ! empty($item['local_path']) && ! empty($item['telegram_file_id'])) {
                if (! file_exists(public_path($item['local_path']))) {
                    if ($media->restoreFromTelegram($item['telegram_file_id'], $item['local_path'])) {
                        $restored++;
                    }
                }
            }
        };

        Product::each(function ($p) use ($checkItem) {
            foreach ($p->photos ?? [] as $ph) $checkItem($ph);
        });
        Stb::each(function ($s) use ($checkItem) {
            foreach ($s->photos ?? [] as $ph) $checkItem($ph);
        });
        ReturnItem::each(function ($r) use ($checkItem) {
            foreach ($r->photos ?? [] as $ph) $checkItem($ph);
        });
        CoopDocument::each(function ($d) use ($checkItem) {
            if ($d->pdf_file) $checkItem($d->pdf_file);
            foreach ($d->photos ?? [] as $ph) $checkItem($ph);
        });
        Employee::each(function ($e) use ($checkItem) {
            if ($e->foto_ktp) $checkItem($e->foto_ktp);
            if ($e->pas_foto) $checkItem($e->pas_foto);
        });
        Customer::each(function ($c) use ($checkItem) {
            foreach ($c->dokumen_petani ?? [] as $ph) $checkItem($ph);
        });
        GalleryPhoto::each(function ($g) use ($checkItem) {
            if ($g->photo) $checkItem($g->photo);
        });

        return back()->with('success', "Sinkronisasi Telegram selesai. {$restored} file yang hilang berhasil dipulihkan.");
    }
}
