<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\PortalArticle;
use App\Models\PortalBanner;
use App\Models\PortalDownload;
use App\Models\PortalFaq;
use App\Models\PortalFeedback;
use App\Models\PortalInfographic;
use App\Models\PortalStructure;
use App\Models\PortalTestimonial;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreSchedule;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use App\Services\OperationalCalendarService;
use App\Services\SecuritySanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PublicPortalController extends Controller
{
    public function home(Request $request, DynamicConfigService $configService, OperationalCalendarService $calendarService)
    {
        $settings = $configService->all();
        $banners = PortalBanner::published()->orderBy('sort_order')->orderByDesc('id')->get();
        $showPublicStock = ($settings['portal_show_public_stock'] ?? '1') === '1';

        $hasCatTable = Schema::hasTable('product_categories');
        $availableStockFilter = fn ($q) => $q->where(function ($sub) {
            $sub->where('stok_jual', '>', 0)
                ->orWhere('stok_gudang', '>', 0);
        });
        $stockPreview = $showPublicStock
            ? Product::query()
                ->with($hasCatTable ? ['unit', 'category'] : ['unit'])
                ->where('is_active', true)
                ->tap($availableStockFilter)
                ->orderByDesc('stok_jual')
                ->orderBy('nama')
                ->limit(8)
                ->get()
            : collect();

        $infographics = PortalInfographic::published()->orderBy('sort_order')->orderByDesc('id')->limit(6)->get();
        $articles = PortalArticle::published()->orderByDesc('published_at')->orderByDesc('id')->limit(3)->get();
        $testimonials = PortalTestimonial::published()->orderBy('sort_order')->orderByDesc('id')->limit(6)->get();
        $faqs = PortalFaq::published()->orderBy('sort_order')->orderBy('id')->get();
        $upcomingAgendas = $calendarService->getUpcomingHomeAgendas(6);

        $captcha = $this->issueFeedbackCaptcha($request);
        $timeTrapToken = Crypt::encryptString((string) now()->timestamp);

        return view('portal.public.home', compact(
            'settings',
            'banners',
            'showPublicStock',
            'stockPreview',
            'infographics',
            'articles',
            'testimonials',
            'faqs',
            'upcomingAgendas',
            'captcha',
            'timeTrapToken'
        ));
    }

    public function about(DynamicConfigService $configService)
    {
        $settings = $configService->all();

        StoreSchedule::ensureDefaults();
        $schedules = StoreSchedule::orderBy('day_of_week')->get();

        $pengawas = ($settings['portal_show_pengawas'] ?? '1') === '1'
            ? PortalStructure::where('group_type', PortalStructure::GROUP_PENGAWAS)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        $pengurus = ($settings['portal_show_pengurus'] ?? '1') === '1'
            ? PortalStructure::where('group_type', PortalStructure::GROUP_PENGURUS)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        $hasEmpSortCol = Schema::hasColumn('employees', 'public_portal_sort_order');
        $karyawan = ($settings['portal_show_karyawan'] ?? '1') === '1'
            ? Employee::query()
                ->where('is_active', true)
                ->where('show_on_public_portal', true)
                ->when($hasEmpSortCol, fn ($q) => $q->orderByRaw('CASE WHEN public_portal_sort_order <= 0 THEN 999999 ELSE public_portal_sort_order END ASC'))
                ->orderBy('nama_lengkap')
                ->get(['id', 'nama_lengkap', 'jabatan', 'pas_foto'])
            : collect();

        $lat = (float) ($settings['gerai_lat'] ?: -6.915230);
        $lng = (float) ($settings['gerai_lng'] ?: 109.113410);
        $polygonGeoJson = trim((string) ($settings['gerai_polygon_geojson'] ?? ''));

        return view('portal.public.about', compact(
            'settings',
            'schedules',
            'pengawas',
            'pengurus',
            'karyawan',
            'lat',
            'lng',
            'polygonGeoJson'
        ));
    }

    public function stock(Request $request, DynamicConfigService $configService)
    {
        if ($configService->get('portal_show_public_stock', '1') !== '1') {
            return redirect()->route('home');
        }

        $settings = $configService->all();
        $q = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('kategori', ''));
        $subsidi = trim((string) $request->query('subsidi', ''));

        $hasCatTable = Schema::hasTable('product_categories');
        $availableStockFilter = fn ($q) => $q->where(function ($sub) {
            $sub->where('stok_jual', '>', 0)
                ->orWhere('stok_gudang', '>', 0);
        });
        $query = Product::query()
            ->with($hasCatTable ? ['unit', 'category'] : ['unit'])
            ->where('is_active', true)
            ->tap($availableStockFilter);

        if ($q !== '') {
            $query->where('nama', 'like', "%{$q}%");
        }
        if ($category !== '') {
            $query->where(function ($sub) use ($category, $hasCatTable) {
                $sub->where('kategori', $category);
                if ($hasCatTable) {
                    $sub->orWhereHas('category', fn ($cq) => $cq->where('nama', $category));
                }
            });
        }
        if ($subsidi === 'subsidi') {
            $query->where(fn ($sub) => $sub->where('is_subsidi', true)->orWhere('is_pupuk_subsidi', true));
        } elseif ($subsidi === 'non_subsidi') {
            $query->where('is_subsidi', false)->where('is_pupuk_subsidi', false);
        }

        $products = $query->orderBy('nama')->paginate(16)->withQueryString();

        $availableCategoriesFromProducts = Product::query()
            ->where('is_active', true)
            ->tap($availableStockFilter)
            ->when($hasCatTable, fn ($q) => $q->with('category:id,nama'))
            ->get(['id', 'kategori', 'product_category_id'])
            ->map(fn (Product $p) => $hasCatTable && $p->category ? $p->category->nama : $p->kategori)
            ->filter();
        $categories = $availableCategoriesFromProducts
            ->unique()
            ->sort()
            ->values();

        return view('portal.public.stock', compact('settings', 'products', 'categories', 'q', 'category', 'subsidi'));
    }

    public function articles(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $query = PortalArticle::published()->with('creator');

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('excerpt', 'like', "%{$q}%");
            });
        }

        $articles = $query->orderByDesc('published_at')->orderByDesc('id')->paginate(9)->withQueryString();

        return view('portal.public.articles', compact('articles', 'q'));
    }

    public function showArticle(Request $request, string $slug)
    {
        $article = PortalArticle::published()->with('creator')->where('slug', $slug)->firstOrFail();

        $sessKey = 'portal_art_viewed_'.$article->id;
        if (! $request->session()->has($sessKey)) {
            $article->increment('views_count');
            $request->session()->put($sessKey, true);
            $article->refresh();
        }

        $renderedContent = $this->normalizePortalMediaUrls((string) ($article->content ?? ''));
        $related = PortalArticle::published()
            ->where('id', '!=', $article->id)
            ->orderByDesc('published_at')
            ->limit(3)
            ->get();

        return view('portal.public.article-show', compact('article', 'renderedContent', 'related'));
    }

    public function infographics(Request $request)
    {
        $category = trim((string) $request->query('kategori', ''));
        $query = PortalInfographic::published();

        if (array_key_exists($category, PortalInfographic::CATEGORIES)) {
            $query->where('category', $category);
        }

        $items = $query->orderBy('sort_order')->orderByDesc('id')->paginate(12)->withQueryString();

        return view('portal.public.infographics', compact('items', 'category'));
    }

    public function downloads(Request $request)
    {
        $category = trim((string) $request->query('kategori', ''));
        $query = PortalDownload::published();

        if (array_key_exists($category, PortalDownload::CATEGORIES)) {
            $query->where('category', $category);
        }

        $items = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('portal.public.downloads', compact('items', 'category'));
    }

    public function storeFeedback(Request $request, DynamicConfigService $configService)
    {
        $ip = (string) ($request->ip() ?: '0.0.0.0');
        $key10m = 'portal_fb_10m:'.sha1($ip);
        $key24h = 'portal_fb_24h:'.sha1($ip);

        // Lapis 1: Rate Limiter sebelum menyentuh DB (maks. 2 / 10 menit dan 5 / hari per IP)
        if (RateLimiter::tooManyAttempts($key10m, 2) || RateLimiter::tooManyAttempts($key24h, 5)) {
            abort(429, 'Terlalu banyak kiriman kritik & saran dari jaringan Anda. Silakan coba lagi beberapa saat.');
        }

        // Lapis 2: Honeypot field tersembunyi (jika terisi oleh bot, tolak diam-diam tanpa simpan ke DB)
        if (trim((string) $request->input('hp_website_url', '')) !== '') {
            $this->issueFeedbackCaptcha($request);

            return redirect()->to(route('home').'#kritik-saran')
                ->with('feedback_success', 'Terima kasih, masukan Anda telah kami terima.');
        }

        // Lapis 3: Time-Trap Token terenkripsi (tolak pengiriman < 3 detik)
        $rawTrap = (string) $request->input('_pt_trap', '');
        try {
            $issuedAt = (int) Crypt::decryptString($rawTrap);
        } catch (Throwable) {
            $issuedAt = 0;
        }
        if ($issuedAt <= 0 || (now()->timestamp - $issuedAt) < 3) {
            $this->issueFeedbackCaptcha($request);

            return redirect()->to(route('home').'#kritik-saran')
                ->withInput($request->except('captcha_answer'))
                ->withErrors(['captcha_answer' => 'Pengiriman terlalu cepat atau token kadaluarsa. Silakan ulangi kembali.']);
        }

        // Lapis 4: Validasi Captcha Matematika Lokal Berbasis Session
        $expectedAnswer = $request->session()->get('portal_feedback_captcha.answer');
        $submittedCaptcha = trim((string) $request->input('captcha_answer', ''));
        if ($expectedAnswer === null || $submittedCaptcha === '' || ! is_numeric($submittedCaptcha) || (int) $submittedCaptcha !== (int) $expectedAnswer) {
            $this->issueFeedbackCaptcha($request);

            return redirect()->to(route('home').'#kritik-saran')
                ->withInput($request->except('captcha_answer'))
                ->withErrors(['captcha_answer' => 'Jawaban hitungan verifikasi tidak tepat. Silakan coba soal baru.']);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:160'],
            'category' => ['required', 'in:'.implode(',', PortalFeedback::CATEGORIES)],
            'message' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'name.required' => 'Nama pengirim wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'message.min' => 'Isi pesan minimal 10 karakter.',
            'message.max' => 'Isi pesan maksimal 1.000 karakter.',
        ]);

        // Hit limiter hanya setelah lolos validasi dasar
        RateLimiter::hit($key10m, 600);
        RateLimiter::hit($key24h, 86400);

        // Lapis 5: Sanitasi input & notifikasi Telegram opsional berjeda anti-flood
        $cleanName = trim(strip_tags($validated['name']));
        $cleanEmail = trim(strip_tags($validated['email']));
        $cleanMessage = trim(strip_tags($validated['message']));

        $feedback = PortalFeedback::create([
            'name' => $cleanName,
            'email' => $cleanEmail,
            'category' => $validated['category'],
            'message' => $cleanMessage,
            'ip_address' => $ip,
        ]);

        $this->issueFeedbackCaptcha($request);

        if ($configService->get('portal_feedback_notify_telegram', '0') === '1') {
            $this->sendThrottledFeedbackTelegram($configService, $feedback);
        }

        return redirect()->to(route('home').'#kritik-saran')
            ->with('feedback_success', 'Terima kasih! Masukan Anda telah tersimpan untuk ditindaklanjuti pengurus koperasi.');
    }

    /**
     * Proxy gambar Portal Publik dari Telegram Cloud dengan cache disk lokal aman (TTL 7 hari).
     * Pengunjung umum hanya dapat membuka file milik konten PUBLISHED (dan saat portal aktif).
     * Pengguna login dengan izin modul portal dapat melihat preview DRAFT.
     */
    public function media(Request $request, string $fileId, HybridMediaService $media, DynamicConfigService $configService)
    {
        abort_unless(preg_match('/^[A-Za-z0-9_-]+$/', $fileId) === 1, 404);

        $isAdminViewer = $request->user() && ($request->user()->isManager() || kdkmp_can('portal', 'can_view'));
        if (! $isAdminViewer && kdkmp_setting('enable_public_portal', '0') !== '1') {
            return redirect()->route('login');
        }

        $authorized = $this->isAuthorizedPortalMedia($fileId, (bool) $isAdminViewer);
        abort_unless($authorized, 404, 'Media portal tidak ditemukan atau belum dipublikasikan.');

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';
        $cacheDir = storage_path('app/portal_media_cache');
        $hashKey = sha1($fileId);
        $ttlSeconds = 7 * 86400;

        // 1. Sajikan dari cache disk lokal bila masih segar & tidak kosong (tanpa perlu storage:link)
        $cached = $this->findFreshPortalMediaCache($cacheDir, $hashKey, $ttlSeconds);
        if ($cached !== null) {
            return response()->file($cached['path'], [
                'Content-Type' => $cached['mime'],
                'Content-Disposition' => $disposition.'; filename="portal_'.$hashKey.'.'.$cached['ext'].'"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=86400',
                'X-Portal-Media-Cache' => 'HIT',
            ]);
        }

        // 2. Unduh dari Telegram Cloud (CURL_IPRESOLVE_V4, connectTimeout 10s, file_path cache 45m)
        try {
            $stream = $media->streamFileFromTelegram($fileId);
            $body = (string) ($stream['body'] ?? '');
            $httpStatus = (int) ($stream['status'] ?? 200);
            $remoteMime = strtolower(trim(explode(';', (string) ($stream['content_type'] ?? ''))[0]));

            if ($httpStatus !== 200 || $body === '') {
                throw new \RuntimeException("Respons Telegram tidak valid (HTTP {$httpStatus}, size ".strlen($body).').');
            }

            // Deteksi tipe gambar valid dari magic bytes agar respons HTML/JSON/error tidak pernah ter-cache
            $imgInfo = @getimagesizefromstring($body);
            $detectedMime = is_array($imgInfo) ? strtolower((string) ($imgInfo['mime'] ?? '')) : '';
            $allowedImageMimes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
            ];

            if (array_key_exists($detectedMime, $allowedImageMimes)) {
                $mime = $detectedMime;
                $ext = $allowedImageMimes[$detectedMime];
                $this->writePortalMediaCacheAtomic($cacheDir, $hashKey, $ext, $body);
            } else {
                // Tolak respons error HTML/JSON dari server remote
                $head = strtolower(ltrim(substr($body, 0, 64)));
                if (in_array($remoteMime, ['text/html', 'application/json', 'text/plain'], true)
                    || str_starts_with($head, '<!doctype')
                    || str_starts_with($head, '<html')
                    || str_starts_with($head, '{"ok":false')) {
                    throw new \RuntimeException('Konten media dari Telegram bukan gambar yang valid (mime: '.($remoteMime ?: 'unknown').').');
                }

                $ext = strtolower(pathinfo((string) $stream['file_path'], PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'png' => 'image/png',
                    'webp' => 'image/webp',
                    'gif' => 'image/gif',
                    default => 'image/jpeg',
                };
            }

            $filename = 'portal_'.(basename((string) $stream['file_path']) ?: ($hashKey.'.'.$ext));

            return response($body, 200, [
                'Content-Type' => $mime,
                'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=86400',
                'X-Portal-Media-Cache' => 'MISS',
            ]);
        } catch (Throwable $e) {
            $token = trim((string) $configService->get('telegram_bot_token', ''));
            $safeMsg = SecuritySanitizer::maskSensitive($e->getMessage(), $token !== '' ? [$token] : []);
            Log::warning('Gagal memuat media portal dari Telegram Cloud', [
                'file_id_hash' => $hashKey,
                'error' => $safeMsg,
            ]);

            abort(404, 'Media gagal dimuat dari Telegram Cloud.');
        }
    }

    /**
     * @return array{path: string, ext: string, mime: string}|null
     */
    private function findFreshPortalMediaCache(string $cacheDir, string $hashKey, int $ttlSeconds): ?array
    {
        if (! is_dir($cacheDir)) {
            return null;
        }

        $map = [
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
        ];

        $now = time();
        foreach ($map as $ext => $mime) {
            $path = $cacheDir.DIRECTORY_SEPARATOR.$hashKey.'.'.$ext;
            if (! is_file($path)) {
                continue;
            }
            $size = @filesize($path);
            $mtime = @filemtime($path);
            if ($size !== false && $size > 0 && $mtime !== false && ($now - $mtime) <= $ttlSeconds) {
                return ['path' => $path, 'ext' => $ext, 'mime' => $mime];
            }
        }

        return null;
    }

    private function writePortalMediaCacheAtomic(string $cacheDir, string $hashKey, string $ext, string $body): void
    {
        try {
            if (! is_dir($cacheDir)) {
                @mkdir($cacheDir, 0775, true);
                @chmod($cacheDir, 0775);
            }
            if (! is_dir($cacheDir) || ! is_writable($cacheDir)) {
                return;
            }

            $target = $cacheDir.DIRECTORY_SEPARATOR.$hashKey.'.'.$ext;
            $tmp = $target.'.tmp_'.bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, $body, LOCK_EX) === strlen($body)) {
                @chmod($tmp, 0664);
                @rename($tmp, $target);
            } else {
                @unlink($tmp);
            }
        } catch (Throwable) {
            // Jangan gagal menampilkan gambar hanya karena cache disk tidak writable
        }
    }

    /**
     * Proxy aman foto karyawan SDM (hanya pas_foto milik employee aktif yang show_on_public_portal = true).
     */
    public function employeePhoto(Request $request, Employee $employee, HybridMediaService $media)
    {
        $isAdminViewer = $request->user() && ($request->user()->isManager() || kdkmp_can('portal', 'can_view'));
        if (! $isAdminViewer) {
            if (kdkmp_setting('enable_public_portal', '0') !== '1') {
                return redirect()->route('login');
            }
            abort_unless($employee->is_active && $employee->show_on_public_portal, 404);
        }

        $pasFoto = is_array($employee->pas_foto) ? $employee->pas_foto : null;
        if (! $pasFoto) {
            abort(404);
        }

        $localPath = trim((string) ($pasFoto['local_path'] ?? ''));
        if ($localPath !== '' && is_file(public_path(ltrim($localPath, '/')))) {
            return response()->file(public_path(ltrim($localPath, '/')));
        }

        $tgId = trim((string) ($pasFoto['telegram_file_id'] ?? ($pasFoto['file_id'] ?? '')));
        abort_if($tgId === '', 404);

        try {
            $stream = $media->streamFileFromTelegram($tgId);
            $ext = strtolower(pathinfo($stream['file_path'], PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                default => 'image/jpeg',
            };

            return response($stream['body'], 200, [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="karyawan_'.$employee->id.'.'.$ext.'"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=3600',
            ]);
        } catch (Throwable) {
            abort(404);
        }
    }

    /**
     * Proxy dokumen Pusat Unduhan dari Telegram Cloud dengan cache disk lokal atomik (TTL 7 hari).
     */
    public function downloadDocument(Request $request, string $fileId, HybridMediaService $media, DynamicConfigService $configService)
    {
        abort_unless(preg_match('/^[A-Za-z0-9_-]+$/', $fileId) === 1, 404);

        $isAdminViewer = $request->user() && ($request->user()->isManager() || kdkmp_can('portal', 'can_view'));
        if (! $isAdminViewer && kdkmp_setting('enable_public_portal', '0') !== '1') {
            return redirect()->route('login');
        }

        $download = PortalDownload::query()
            ->where('source_type', 'telegram')
            ->where('file_id', $fileId)
            ->when(! $isAdminViewer, fn ($q) => $q->where('status', PortalDownload::STATUS_PUBLISHED))
            ->firstOrFail();

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($download->file_name ?: 'dokumen_kdkmp.pdf'))
            ?: 'dokumen_kdkmp.pdf';
        $ext = strtolower((string) pathinfo($safeName, PATHINFO_EXTENSION));
        if ($ext === '' || ! preg_match('/^[a-z0-9]{1,10}$/', $ext)) {
            $ext = 'bin';
        }
        $mime = $this->resolveDownloadMimeType($ext);

        $cacheDir = storage_path('app/portal_media_cache');
        $hashKey = sha1('dl:'.$fileId);
        $ttlSeconds = 7 * 86400;
        $cachePath = $cacheDir.DIRECTORY_SEPARATOR.$hashKey.'.'.$ext;

        // 1. Sajikan dari cache disk lokal bila masih segar & tidak kosong
        if (is_file($cachePath)) {
            $size = @filesize($cachePath);
            $mtime = @filemtime($cachePath);
            if ($size !== false && $size > 0 && $mtime !== false && (time() - $mtime) <= $ttlSeconds) {
                $download->increment('download_count');

                return response()->file($cachePath, [
                    'Content-Type' => $mime,
                    'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
                    'Content-Length' => (string) $size,
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, max-age=300',
                    'X-Portal-Media-Cache' => 'HIT',
                ]);
            }
        }

        // 2. Unduh langsung ke file sementara (sink) di storage/app/portal_media_cache/
        //    agar file > 2 MB tidak memakai php://temp dan tetap hemat RAM di XAMPP/cPanel.
        $tmpPath = null;
        $canWriteCache = false;
        try {
            if (! is_dir($cacheDir)) {
                @mkdir($cacheDir, 0775, true);
                @chmod($cacheDir, 0775);
            }
            $canWriteCache = is_dir($cacheDir) && is_writable($cacheDir);
            $tmpDir = $canWriteCache ? $cacheDir : rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR);
            $tmpPath = $tmpDir.DIRECTORY_SEPARATOR.$hashKey.'.tmp_'.bin2hex(random_bytes(4));

            $stream = $media->streamFileFromTelegramToPath($fileId, $tmpPath);
            $size = (int) ($stream['size'] ?? 0);
            $httpStatus = (int) ($stream['status'] ?? 200);
            $remoteMime = strtolower(trim(explode(';', (string) ($stream['content_type'] ?? ''))[0]));

            if ($httpStatus !== 200 || $size <= 0 || ! is_file($tmpPath)) {
                throw new \RuntimeException("Respons Telegram tidak valid (HTTP {$httpStatus}, size {$size}).");
            }

            // Cek 64 byte pertama agar respons error HTML/JSON tidak pernah ter-cache atau dikirim
            $fh = @fopen($tmpPath, 'rb');
            $headRaw = $fh ? (string) fread($fh, 64) : '';
            if ($fh) {
                fclose($fh);
            }
            $head = strtolower(ltrim($headRaw));
            if (in_array($remoteMime, ['text/html', 'application/json'], true)
                || str_starts_with($head, '<!doctype')
                || str_starts_with($head, '<html')
                || str_starts_with($head, '{"ok":false')) {
                throw new \RuntimeException('Konten dokumen dari Telegram tidak valid (mime: '.($remoteMime ?: 'unknown').').');
            }

            if ($ext === 'bin' && ! empty($stream['file_path'])) {
                $remoteExt = strtolower((string) pathinfo((string) $stream['file_path'], PATHINFO_EXTENSION));
                if ($remoteExt !== '' && preg_match('/^[a-z0-9]{1,10}$/', $remoteExt)) {
                    $ext = $remoteExt;
                    $mime = $this->resolveDownloadMimeType($ext);
                    $cachePath = $cacheDir.DIRECTORY_SEPARATOR.$hashKey.'.'.$ext;
                }
            }

            $download->increment('download_count');

            if ($canWriteCache) {
                @chmod($tmpPath, 0664);
                if (@rename($tmpPath, $cachePath)) {
                    $tmpPath = null;

                    return response()->file($cachePath, [
                        'Content-Type' => $mime,
                        'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
                        'Content-Length' => (string) $size,
                        'X-Content-Type-Options' => 'nosniff',
                        'Cache-Control' => 'private, max-age=300',
                        'X-Portal-Media-Cache' => 'MISS',
                    ]);
                }
            }

            $fallbackFile = $tmpPath;
            $tmpPath = null;

            return response()->download($fallbackFile, $safeName, [
                'Content-Type' => $mime,
                'Content-Length' => (string) $size,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=300',
                'X-Portal-Media-Cache' => 'BYPASS',
            ])->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            if ($tmpPath && is_file($tmpPath)) {
                @unlink($tmpPath);
            }
            $token = trim((string) $configService->get('telegram_bot_token', ''));
            $safeMsg = SecuritySanitizer::maskSensitive($e->getMessage(), $token !== '' ? [$token] : []);
            Log::warning('Gagal mengunduh dokumen portal dari Telegram Cloud', [
                'download_id' => $download->id,
                'file_name' => $safeName,
                'file_id_hash' => $hashKey,
                'error' => $safeMsg,
            ]);

            abort(404, 'Berkas gagal diunduh dari Telegram Cloud.');
        }
    }

    private function resolveDownloadMimeType(string $ext): string
    {
        return match (strtolower($ext)) {
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'zip' => 'application/zip',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'txt' => 'text/plain; charset=utf-8',
            default => 'application/octet-stream',
        };
    }

    private function isAuthorizedPortalMedia(string $fileId, bool $allowDraft): bool
    {
        if ($allowDraft && Cache::has('portal_art_tg_temp_media:'.$fileId)) {
            return true;
        }

        $statusFilter = $allowDraft ? null : 'published';

        $inArticle = PortalArticle::query()
            ->when($statusFilter, fn ($q) => $q->where('status', $statusFilter))
            ->where(function ($q) use ($fileId) {
                $q->where('thumbnail_file_id', $fileId)
                    ->orWhere('attachments', 'like', '%'.$fileId.'%')
                    ->orWhere('content', 'like', '%/portal/media/'.$fileId.'%');
            })
            ->exists();
        if ($inArticle) {
            return true;
        }

        $inInfographic = PortalInfographic::query()
            ->when($statusFilter, fn ($q) => $q->where('status', $statusFilter))
            ->where('file_id', $fileId)
            ->exists();
        if ($inInfographic) {
            return true;
        }

        $inTestimonial = PortalTestimonial::query()
            ->when($statusFilter, fn ($q) => $q->where('status', $statusFilter))
            ->where('photo_file_id', $fileId)
            ->exists();
        if ($inTestimonial) {
            return true;
        }

        $inProduct = Product::query()
            ->where('is_active', true)
            ->where('photos', 'like', '%'.$fileId.'%')
            ->exists();
        if ($inProduct) {
            return true;
        }

        return PortalStructure::query()
            ->when(! $allowDraft, fn ($q) => $q->where('is_active', true))
            ->where('photo_file_id', $fileId)
            ->exists();
    }

    private function normalizePortalMediaUrls(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $sample = (string) (parse_url(route('portal.media', ['fileId' => '__FID__']), PHP_URL_PATH) ?: '/portal/media/__FID__');

        return (string) preg_replace_callback(
            '#(?:https?://[^"\'\s<>]+)?(?:/[^"\'\s<>]*)?/portal/media/([A-Za-z0-9_-]+)#i',
            fn (array $m) => str_replace('__FID__', $m[1], $sample),
            $html
        );
    }

    /**
     * @return array{question: string, answer: int}
     */
    private function issueFeedbackCaptcha(Request $request): array
    {
        $a = random_int(2, 9);
        $b = random_int(1, 9);
        $usePlus = random_int(0, 1) === 1 || $a < $b;
        $question = $usePlus ? "Berapa {$a} + {$b} ?" : "Berapa {$a} - {$b} ?";
        $answer = $usePlus ? ($a + $b) : ($a - $b);

        $data = ['question' => $question, 'answer' => $answer];
        $request->session()->put('portal_feedback_captcha', $data);

        return $data;
    }

    private function sendThrottledFeedbackTelegram(DynamicConfigService $configService, PortalFeedback $feedback): void
    {
        $token = trim((string) $configService->get('telegram_bot_token', ''));
        $chatId = trim((string) $configService->get('telegram_chat_id', ''));
        if ($token === '' || $chatId === '') {
            return;
        }

        if (! Cache::add('portal_fb_tg_cooldown', 1, 60)) {
            return;
        }

        $text = "💬 KRITIK & SARAN PORTAL ({$feedback->category})\n"
            ."Dari: {$feedback->name} ({$feedback->email})\n"
            ."Waktu: ".now('Asia/Jakarta')->format('d/m/Y H:i')." WIB\n\n"
            .$feedback->message;

        try {
            Http::timeout(6)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $text,
            ]);
        } catch (Throwable) {
        }
    }
}
