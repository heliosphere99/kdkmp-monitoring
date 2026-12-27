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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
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
     * Proxy gambar Portal Publik dari Telegram Cloud.
     * Pengunjung umum hanya dapat membuka file milik konten PUBLISHED (dan saat portal aktif).
     * Pengguna login dengan izin modul portal dapat melihat preview DRAFT.
     */
    public function media(Request $request, string $fileId, HybridMediaService $media)
    {
        abort_unless(preg_match('/^[A-Za-z0-9_-]+$/', $fileId) === 1, 404);

        $isAdminViewer = $request->user() && ($request->user()->isManager() || kdkmp_can('portal', 'can_view'));
        if (! $isAdminViewer && kdkmp_setting('enable_public_portal', '0') !== '1') {
            return redirect()->route('login');
        }

        $authorized = $this->isAuthorizedPortalMedia($fileId, (bool) $isAdminViewer);
        abort_unless($authorized, 404, 'Media portal tidak ditemukan atau belum dipublikasikan.');

        try {
            $stream = $media->streamFileFromTelegram($fileId);
            $ext = strtolower(pathinfo($stream['file_path'], PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                default => 'image/jpeg',
            };

            $disposition = $request->boolean('download') ? 'attachment' : 'inline';

            return response($stream['body'], 200, [
                'Content-Type' => $mime,
                'Content-Disposition' => $disposition.'; filename="portal_'.basename($stream['file_path']).'"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=3600',
            ]);
        } catch (Throwable $e) {
            abort(404, 'Media gagal dimuat dari Telegram Cloud: '.$e->getMessage());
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
     * Proxy dokumen Pusat Unduhan dari Telegram Cloud dengan nama file asli.
     */
    public function downloadDocument(Request $request, string $fileId, HybridMediaService $media)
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

        try {
            $stream = $media->streamFileFromTelegram($fileId);
            $download->increment('download_count');

            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($download->file_name ?: basename($stream['file_path'])))
                ?: 'dokumen_kdkmp.pdf';

            return response($stream['body'], 200, [
                'Content-Type' => 'application/octet-stream',
                'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
                'Content-Length' => (string) $stream['size'],
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=300',
            ]);
        } catch (Throwable $e) {
            abort(404, 'Berkas gagal diunduh dari Telegram Cloud: '.$e->getMessage());
        }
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
