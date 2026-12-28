<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DynamicConfigService
{
    public const CACHE_KEY = 'kdkmp_app_settings_map';

    public static function defaults(): array
    {
        return [
            'app_name' => 'KDKMP Monitoring',
            'app_version' => '1.13.0',
            'agrinas_reconcile_channels' => 'tunai',
            'gerai_name' => 'KDKMP Desa Lawatan',
            'badan_hukum' => 'AHU-0000000.AH.01.26.TAHUN 2025',
            'alamat_gerai' => 'Jl. Raya Lawatan, RT 01 / RW 01',
            'gerai_provinsi_kode' => '33',
            'gerai_provinsi_nama' => 'Jawa Tengah',
            'gerai_kabupaten_kode' => '3328',
            'gerai_kabupaten_nama' => 'Kabupaten Tegal',
            'gerai_kecamatan_kode' => '332813',
            'gerai_kecamatan_nama' => 'Dukuhturi',
            'gerai_kelurahan_kode' => '3328132007',
            'gerai_kelurahan_nama' => 'Lawatan',
            'telepon_wa' => '081200000000',
            'kop_surat_header' => 'KOPERASI DESA/KELURAHAN MERAH PUTIH (KDKMP) DESA LAWATAN',
            'kop_surat_footer' => 'Dokumen resmi sistem monitoring operasional Gerai KDKMP Desa Lawatan.',
            'kop_layout_alignment' => 'center',
            'kop_border_style' => 'double',
            'kop_accent_color' => '#134E5E',
            'kop_show_badan_hukum' => '1',
            'kop_show_telepon' => '1',
            'kop_show_website' => '1',
            'kop_show_logo_kanan' => '1',
            'kop_logo_size' => '64',
            'kop_show_footer' => '1',
            'google_font' => 'Plus Jakarta Sans',
            'social_instagram' => '',
            'social_tiktok' => '',
            'social_facebook' => '',
            'social_youtube' => '',
            'social_whatsapp' => '',
            'social_website' => '',
            'timezone' => 'Asia/Jakarta',
            'age_reference_mode' => 'today',
            'age_cutoff_date' => '',
            'prefix_pegawai' => 'KDKMP-',
            'prefix_stb' => 'STB-',
            'prefix_retur' => 'RTR-',
            'prefix_penjualan' => 'INV-',
            'prefix_dokumen' => 'DOK-',
            'stok_kritis_default' => '5',
            'expired_threshold_days' => '30',
            'logo_utama' => '',
            'logo_kop_kiri' => '',
            'logo_kop_kanan' => '',
            'gerai_lat' => '-6.915230',
            'gerai_lng' => '109.113410',
            'gerai_radius_meter' => '150',
            'gerai_polygon_geojson' => '',
            'gerai_luas_m2' => '',
            'gerai_keliling_m' => '',
            'gerai_polygon_meta' => '',
            'jam_masuk_standar' => '08:00',
            'jam_pulang_standar' => '17:00',
            'jam_reset_absensi' => '04:00',
            'toleransi_terlambat_menit' => '30',
            'telegram_bot_token' => (string) env('TELEGRAM_BOT_TOKEN', ''),
            'telegram_chat_id' => (string) env('TELEGRAM_CHAT_ID', ''),
            'hosting_quota_mb' => '',
            'smtp_host' => '',
            'smtp_port' => '587',
            'smtp_encryption' => 'tls',
            'smtp_username' => '',
            'smtp_password' => '',
            'smtp_from_email' => 'noreply@kdkmp-lawatan.id',
            'smtp_from_name' => 'KDKMP Desa Lawatan',
            'maintenance_mode' => '0',
            'maintenance_message' => 'Sistem sedang dalam pemeliharaan berkala untuk peningkatan layanan gerai KDKMP.',
            'maintenance_bypass_token' => 'kdkmp-manajer-bypass',
            'agrinas_bank_name' => 'Bank BRI / Mandiri (PT. Agrinas Pangan Nusantara)',
            'agrinas_account_number' => '',
            'agrinas_account_name' => 'PT. Agrinas Pangan Nusantara',
            'enable_rack_module' => '1',
            'enable_public_portal' => '0',
            'portal_show_public_stock' => '1',
            'portal_tagline' => 'Melayani Warga & Mitra Koperasi dengan Transparan',
            'portal_history_html' => '',
            'portal_vision' => '',
            'portal_mission' => '',
            'portal_show_pengawas' => '1',
            'portal_show_pengurus' => '1',
            'portal_show_karyawan' => '1',
            'portal_feedback_notify_telegram' => '0',
            'gemini_api_key' => '',
            'gemini_model' => 'gemini-2.5-flash',
            'ai_enabled' => '0',
            'ai_quota_exhausted_until' => '',
            'ai_daily_request_count' => '0',
            'ai_daily_request_date' => '',
            'ai_daily_request_limit' => '1000',
            'gemini_models_cache' => '[]',
            'ai_usage_logs' => '{}',
            'turnstile_enabled' => '0',
            'turnstile_site_key' => '',
            'turnstile_secret_key' => '',
            'turnstile_theme' => 'auto',
            'login_rate_limit_enabled' => '1',
            'login_max_attempts_user' => '5',
            'login_max_attempts_ip' => '20',
            'login_decay_minutes' => '1',
        ];
    }

    public function all(): array
    {
        $defaults = self::defaults();

        try {
            if (! Schema::hasTable('app_settings')) {
                return $defaults;
            }

            $stored = Cache::remember(self::CACHE_KEY, 300, function () {
                return AppSetting::query()->pluck('value', 'key')->toArray();
            });

            return array_merge($defaults, $stored);
        } catch (Throwable) {
            return $defaults;
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        $val = $all[$key] ?? $default;

        return ($val === '' || $val === null) && $default !== null ? $default : $val;
    }

    public function set(string $key, mixed $value, string $type = 'text', string $group = 'general'): void
    {
        $storedValue = is_array($value) ? json_encode($value) : (string) ($value ?? '');

        AppSetting::updateOrCreate(
            ['key' => $key],
            ['value' => $storedValue, 'type' => $type, 'group' => $group]
        );

        Cache::forget(self::CACHE_KEY);
    }

    public function setMany(array $pairs, string $group = 'general'): void
    {
        foreach ($pairs as $key => $value) {
            $type = is_array($value) ? 'json' : 'text';
            $storedValue = is_array($value) ? json_encode($value) : (string) ($value ?? '');

            AppSetting::updateOrCreate(
                ['key' => $key],
                ['value' => $storedValue, 'type' => $type, 'group' => $group]
            );
        }

        Cache::forget(self::CACHE_KEY);
    }

    public function applyRuntimeConfig(): void
    {
        $settings = $this->all();

        $tz = $settings['timezone'] ?: 'Asia/Jakarta';
        if (in_array($tz, timezone_identifiers_list(), true)) {
            config(['app.timezone' => $tz]);
            @date_default_timezone_set($tz);
        }

        config([
            'app.name' => $settings['app_name'] ?: 'KDKMP Monitoring',
            'kdkmp' => $settings,
        ]);

        if (! empty($settings['smtp_host'])) {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => $settings['smtp_host'],
                'mail.mailers.smtp.port' => (int) ($settings['smtp_port'] ?: 587),
                'mail.mailers.smtp.encryption' => ($settings['smtp_encryption'] === 'none' || empty($settings['smtp_encryption'])) ? null : $settings['smtp_encryption'],
                'mail.mailers.smtp.username' => $settings['smtp_username'] ?: null,
                'mail.mailers.smtp.password' => $settings['smtp_password'] ?: null,
                'mail.from.address' => $settings['smtp_from_email'] ?: 'noreply@kdkmp.id',
                'mail.from.name' => $settings['smtp_from_name'] ?: $settings['gerai_name'],
            ]);
        }
    }

    public function timezoneLabel(): string
    {
        return match ($this->get('timezone', 'Asia/Jakarta')) {
            'Asia/Makassar' => 'WITA',
            'Asia/Jayapura' => 'WIT',
            default => 'WIB',
        };
    }

    public function assetFromSetting(string $key): ?string
    {
        $raw = $this->get($key);
        if (! $raw) {
            return null;
        }
        $decoded = json_decode((string) $raw, true);
        if (is_array($decoded) && ! empty($decoded['local_path'])) {
            return asset($decoded['local_path']);
        }
        if (is_string($raw) && file_exists(public_path($raw))) {
            return asset($raw);
        }
        return null;
    }

    public function localPathFromSetting(string $key): ?string
    {
        $raw = $this->get($key);
        if (! $raw) {
            return null;
        }
        $decoded = json_decode((string) $raw, true);
        if (is_array($decoded) && ! empty($decoded['local_path'])) {
            return $decoded['local_path'];
        }
        return is_string($raw) ? $raw : null;
    }

    public function kopSuratPdfData(HybridMediaService $media): array
    {
        $settings = $this->all();
        $logoKiriPath = $this->localPathFromSetting('logo_kop_kiri') ?: $this->localPathFromSetting('logo_utama');
        $logoKananPath = $this->localPathFromSetting('logo_kop_kanan');

        return [
            'identitas' => [
                'kop_header' => $settings['kop_surat_header'] ?? '',
                'gerai_name' => $settings['gerai_name'] ?? '',
                'badan_hukum' => $settings['badan_hukum'] ?? '',
                'alamat_lengkap' => kdkmp_alamat_lengkap() ?: ($settings['alamat_gerai'] ?? ''),
                'kabupaten_kota' => trim((string) ($settings['gerai_kabupaten_nama'] ?? '')) ?: (trim((string) ($settings['gerai_kecamatan_nama'] ?? '')) ?: 'Indonesia'),
                'telepon_wa' => $settings['telepon_wa'] ?? '',
                'website' => $settings['social_website'] ?? '',
                'email' => $settings['smtp_from_email'] ?? '',
                'kop_footer' => $settings['kop_surat_footer'] ?? '',
            ],
            'logos' => [
                'kiri_data_uri' => $media->toBase64DataUri($logoKiriPath),
                'kanan_data_uri' => $media->toBase64DataUri($logoKananPath),
            ],
            'layout' => [
                'alignment' => $settings['kop_layout_alignment'] ?? 'center',
                'border_style' => $settings['kop_border_style'] ?? 'double',
                'accent_color' => $settings['kop_accent_color'] ?? '#134E5E',
                'logo_size' => (int) ($settings['kop_logo_size'] ?? 60),
                'show_badan_hukum' => ($settings['kop_show_badan_hukum'] ?? '1') === '1',
                'show_telepon' => ($settings['kop_show_telepon'] ?? '1') === '1',
                'show_website' => ($settings['kop_show_website'] ?? '1') === '1',
                'show_logo_kanan' => ($settings['kop_show_logo_kanan'] ?? '1') === '1',
                'show_footer' => ($settings['kop_show_footer'] ?? '1') === '1',
            ],
        ];
    }

    public function kopSuratWebData(): array
    {
        $settings = $this->all();
        $logoKiriPath = $this->localPathFromSetting('logo_kop_kiri') ?: $this->localPathFromSetting('logo_utama');
        $logoKananPath = $this->localPathFromSetting('logo_kop_kanan');

        return [
            'identitas' => [
                'kop_header' => $settings['kop_surat_header'] ?? '',
                'gerai_name' => $settings['gerai_name'] ?? '',
                'badan_hukum' => $settings['badan_hukum'] ?? '',
                'alamat_lengkap' => kdkmp_alamat_lengkap() ?: ($settings['alamat_gerai'] ?? ''),
                'kabupaten_kota' => trim((string) ($settings['gerai_kabupaten_nama'] ?? '')) ?: (trim((string) ($settings['gerai_kecamatan_nama'] ?? '')) ?: 'Indonesia'),
                'telepon_wa' => $settings['telepon_wa'] ?? '',
                'website' => $settings['social_website'] ?? '',
                'email' => $settings['smtp_from_email'] ?? '',
                'kop_footer' => $settings['kop_surat_footer'] ?? '',
            ],
            'logos' => [
                'kiri_url' => $logoKiriPath ? asset($logoKiriPath) : null,
                'kanan_url' => $logoKananPath ? asset($logoKananPath) : null,
            ],
            'layout' => [
                'alignment' => $settings['kop_layout_alignment'] ?? 'center',
                'border_style' => $settings['kop_border_style'] ?? 'double',
                'accent_color' => $settings['kop_accent_color'] ?? '#134E5E',
                'logo_size' => (int) ($settings['kop_logo_size'] ?? 64),
                'show_badan_hukum' => ($settings['kop_show_badan_hukum'] ?? '1') === '1',
                'show_telepon' => ($settings['kop_show_telepon'] ?? '1') === '1',
                'show_website' => ($settings['kop_show_website'] ?? '1') === '1',
                'show_logo_kanan' => ($settings['kop_show_logo_kanan'] ?? '1') === '1',
                'show_footer' => ($settings['kop_show_footer'] ?? '1') === '1',
            ],
        ];
    }

    /**
     * Resolve logo kop untuk dokumen / link publik sesuai mode ('logo_1', 'logo_2', 'both').
     *
     * @return array{
     *   mode: string,
     *   logo_1_url: ?string,
     *   logo_2_url: ?string,
     *   show_logo_1: bool,
     *   show_logo_2: bool,
     *   has_any: bool
     * }
     */
    public function resolveShareLogos(string $mode = 'both'): array
    {
        $normalized = in_array($mode, ['logo_1', 'logo_2', 'both'], true) ? $mode : 'both';
        $logo1Path = $this->localPathFromSetting('logo_kop_kiri') ?: $this->localPathFromSetting('logo_utama');
        $logo2Path = $this->localPathFromSetting('logo_kop_kanan');

        $logo1Url = $logo1Path ? asset($logo1Path) : null;
        $logo2Url = $logo2Path ? asset($logo2Path) : null;

        $showLogo1 = in_array($normalized, ['logo_1', 'both'], true) && $logo1Url !== null;
        $showLogo2 = in_array($normalized, ['logo_2', 'both'], true) && $logo2Url !== null;

        return [
            'mode' => $normalized,
            'logo_1_url' => $logo1Url,
            'logo_2_url' => $logo2Url,
            'show_logo_1' => $showLogo1,
            'show_logo_2' => $showLogo2,
            'has_any' => $showLogo1 || $showLogo2,
        ];
    }

    /**
     * Daftar 20 Google Fonts & 12 Font Klasik/Sistem (total 32 font).
     *
     * @return array<int, array{name: string, type: string, category: string, style_hint: string, stack: string}>
     */
    public static function availableFonts(): array
    {
        return [
            // 20 Google Fonts
            ['name' => 'Plus Jakarta Sans', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Modern Sans-Serif (Default)', 'stack' => "'Plus Jakarta Sans'"],
            ['name' => 'Inter', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'UI Clean Sans-Serif', 'stack' => "'Inter'"],
            ['name' => 'Poppins', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Geometric Sans-Serif', 'stack' => "'Poppins'"],
            ['name' => 'Nunito', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Rounded Friendly Sans', 'stack' => "'Nunito'"],
            ['name' => 'Roboto', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Android / Neo-Grotesque', 'stack' => "'Roboto'"],
            ['name' => 'Open Sans', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Humanist Sans-Serif', 'stack' => "'Open Sans'"],
            ['name' => 'Lato', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Corporate Sans-Serif', 'stack' => "'Lato'"],
            ['name' => 'Montserrat', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Bold Display Sans', 'stack' => "'Montserrat'"],
            ['name' => 'DM Sans', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Minimalist Geometric', 'stack' => "'DM Sans'"],
            ['name' => 'Manrope', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Crisp Fintech Sans', 'stack' => "'Manrope'"],
            ['name' => 'Work Sans', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Editorial Sans-Serif', 'stack' => "'Work Sans'"],
            ['name' => 'Outfit', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Modern Rounded Sans', 'stack' => "'Outfit'"],
            ['name' => 'Rubik', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Soft Edge Sans-Serif', 'stack' => "'Rubik'"],
            ['name' => 'Source Sans 3', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Clean Dokumentasi', 'stack' => "'Source Sans 3'"],
            ['name' => 'IBM Plex Sans', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Technical Corporate', 'stack' => "'IBM Plex Sans'"],
            ['name' => 'Raleway', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Elegant Thin Sans', 'stack' => "'Raleway'"],
            ['name' => 'Ubuntu', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Distinctive Humanist', 'stack' => "'Ubuntu'"],
            ['name' => 'Quicksand', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Smooth Rounded', 'stack' => "'Quicksand'"],
            ['name' => 'Figtree', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Clean Dashboard UI', 'stack' => "'Figtree'"],
            ['name' => 'Merriweather', 'type' => 'google', 'category' => 'Google Font', 'style_hint' => 'Formal Serif Bacaan', 'stack' => "'Merriweather', Georgia, serif"],

            // 12 Font Klasik / Sistem (Offline & Surat Resmi)
            ['name' => 'Arial', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Klasik Sans-Serif Standar', 'stack' => "'Arial', Helvetica, sans-serif"],
            ['name' => 'Tahoma', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Klasik Rapi & Kompak', 'stack' => "'Tahoma', Geneva, sans-serif"],
            ['name' => 'Verdana', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Klasik Lebar & Mudah Dibaca', 'stack' => "'Verdana', Geneva, sans-serif"],
            ['name' => 'Times New Roman', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Resmi Surat Dinas (Serif)', 'stack' => "'Times New Roman', Times, serif"],
            ['name' => 'Georgia', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Serif Elegan Klasik', 'stack' => "'Georgia', Times, serif"],
            ['name' => 'Trebuchet MS', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Klasik Humanist Sans', 'stack' => "'Trebuchet MS', Helvetica, sans-serif"],
            ['name' => 'Segoe UI', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Sistem Windows / Office', 'stack' => "'Segoe UI', Tahoma, sans-serif"],
            ['name' => 'Calibri', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Standar Dokumen Office', 'stack' => "'Calibri', 'Carlito', sans-serif"],
            ['name' => 'Cambria', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Serif Resmi Office', 'stack' => "'Cambria', Georgia, serif"],
            ['name' => 'Garamond', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Serif Buku & Naskah', 'stack' => "'Garamond', 'Times New Roman', serif"],
            ['name' => 'Palatino Linotype', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Serif Klasik Laporan', 'stack' => "'Palatino Linotype', 'Book Antiqua', Palatino, serif"],
            ['name' => 'Courier New', 'type' => 'classic', 'category' => 'Font Klasik', 'style_hint' => 'Monospace Mesin Tik / Struk', 'stack' => "'Courier New', Courier, monospace"],
        ];
    }

    /**
     * Resolusi font terpilih untuk layout HTML & A4 print (hanya memuat Google Fonts API bila type === 'google').
     *
     * @return array{name: string, is_google: bool, stack: string, google_url: ?string}
     */
    public static function resolveFontConfig(?string $fontName = null): array
    {
        $selected = trim((string) ($fontName ?: kdkmp_setting('google_font', 'Plus Jakarta Sans')));
        $catalog = collect(self::availableFonts());
        $found = $catalog->firstWhere('name', $selected) ?? $catalog->first();

        $isGoogle = ($found['type'] ?? 'google') === 'google';
        $googleUrl = $isGoogle
            ? 'https://fonts.googleapis.com/css2?family='.urlencode($found['name']).':wght@400;500;600;700;800&display=swap'
            : null;

        return [
            'name' => $found['name'],
            'is_google' => $isGoogle,
            'stack' => $found['stack'],
            'google_url' => $googleUrl,
        ];
    }

    /**
     * Normalisasi nama desa/kelurahan atau kecamatan agar akurat dibandingkan antar penulisan KTP & Pengaturan.
     */
    public static function normalizeRegionName(?string $value): string
    {
        $str = mb_strtolower(trim((string) $value), 'UTF-8');
        if ($str === '' || $str === '-') {
            return '';
        }

        $str = preg_replace('/\b(desa|ds|kelurahan|kel|kecamatan|kec|kel\/desa)\b/iu', ' ', $str) ?? $str;
        $str = preg_replace('/[^a-z0-9\s]/iu', ' ', $str) ?? $str;
        $str = preg_replace('/\s+/', ' ', $str) ?? $str;

        return trim($str);
    }

    /**
     * Pengecekan silang wilayah KTP/KK terhadap Desa & Kecamatan koperasi di Pengaturan.
     * Mengembalikan rekomendasi asal_wilayah ('Warga Desa', 'Luar Desa', atau '' bila tidak bisa dipastikan).
     *
     * @return array{
     *   asal_wilayah: string,
     *   matched: ?bool,
     *   status_code: string,
     *   badge_message: string,
     *   short_badge: string,
     *   coop_desa: string,
     *   coop_kecamatan: string,
     *   ktp_desa: string,
     *   ktp_kecamatan: string
     * }
     */
    public function checkKtpWilayahDesa(?string $ktpKelDesa, ?string $ktpKecamatan = null): array
    {
        $coopDesaRaw = trim((string) $this->get('gerai_kelurahan_nama', ''));
        $coopKecRaw = trim((string) $this->get('gerai_kecamatan_nama', ''));
        $ktpDesaRaw = trim((string) $ktpKelDesa);
        $ktpKecRaw = trim((string) $ktpKecamatan);

        $coopDesaNorm = self::normalizeRegionName($coopDesaRaw);
        $coopKecNorm = self::normalizeRegionName($coopKecRaw);
        $ktpDesaNorm = self::normalizeRegionName($ktpDesaRaw);
        $ktpKecNorm = self::normalizeRegionName($ktpKecRaw);

        if ($ktpDesaNorm === '' || $coopDesaNorm === '') {
            return [
                'asal_wilayah' => '',
                'matched' => null,
                'status_code' => 'unknown',
                'badge_message' => '',
                'short_badge' => '',
                'coop_desa' => $coopDesaRaw,
                'coop_kecamatan' => $coopKecRaw,
                'ktp_desa' => $ktpDesaRaw,
                'ktp_kecamatan' => $ktpKecRaw,
            ];
        }

        $desaMatch = $ktpDesaNorm === $coopDesaNorm;
        $kecBothPresent = $coopKecNorm !== '' && $ktpKecNorm !== '';
        $kecMatch = ! $kecBothPresent || $ktpKecNorm === $coopKecNorm;

        $ktpDesaTitle = mb_convert_case(mb_strtolower($ktpDesaRaw, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
        $coopDesaTitle = mb_convert_case(mb_strtolower($coopDesaRaw, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
        $ktpKecTitle = $ktpKecRaw !== '' ? mb_convert_case(mb_strtolower($ktpKecRaw, 'UTF-8'), MB_CASE_TITLE, 'UTF-8') : '';

        if ($desaMatch && $kecMatch) {
            return [
                'asal_wilayah' => 'Warga Desa',
                'matched' => true,
                'status_code' => 'same_village',
                'badge_message' => '✅ Cocok dengan wilayah koperasi — otomatis dipilih sebagai Warga Desa',
                'short_badge' => "✅ Warga Desa {$coopDesaTitle}",
                'coop_desa' => $coopDesaRaw,
                'coop_kecamatan' => $coopKecRaw,
                'ktp_desa' => $ktpDesaRaw,
                'ktp_kecamatan' => $ktpKecRaw,
            ];
        }

        $ktpLocationLabel = ($desaMatch && $kecBothPresent && ! $kecMatch && $ktpKecTitle !== '')
            ? "{$ktpDesaTitle}, Kec. {$ktpKecTitle}"
            : $ktpDesaTitle;

        return [
            'asal_wilayah' => 'Luar Desa',
            'matched' => false,
            'status_code' => 'outside_village',
            'badge_message' => "ℹ️ Alamat KTP tercatat di luar desa koperasi ({$ktpLocationLabel}) — otomatis dipilih sebagai Luar Desa",
            'short_badge' => "ℹ️ Luar Desa — Alamat KTP: {$ktpLocationLabel}",
            'coop_desa' => $coopDesaRaw,
            'coop_kecamatan' => $coopKecRaw,
            'ktp_desa' => $ktpDesaRaw,
            'ktp_kecamatan' => $ktpKecRaw,
        ];
    }
}
