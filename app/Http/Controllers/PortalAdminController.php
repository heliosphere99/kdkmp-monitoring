<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\PortalBanner;
use App\Models\PortalDownload;
use App\Models\PortalFaq;
use App\Models\PortalFeedback;
use App\Models\PortalInfographic;
use App\Models\PortalStructure;
use App\Models\PortalTestimonial;
use App\Services\ActivityLogger;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PortalAdminController extends Controller
{
    public function togglePublicStock(Request $request, DynamicConfigService $configService)
    {
        $current = $configService->get('portal_show_public_stock', '1') === '1';
        $next = $current ? '0' : '1';
        $configService->set('portal_show_public_stock', $next, 'text', 'portal');
        $configService->applyRuntimeConfig();

        ActivityLogger::log(
            'TOGGLE_STOK_PUBLIK',
            'Portal & Beranda',
            'Mengubah status tampil Katalog Stok Publik (/stok) menjadi '.($next === '1' ? 'AKTIF' : 'NONAKTIF'),
            $request->user(),
            $request
        );

        return back()->with(
            'success',
            $next === '1'
                ? 'Katalog Stok Publik (/stok) sekarang DITAMPILKAN di halaman depan.'
                : 'Katalog Stok Publik (/stok) sekarang DISEMBUNYIKAN dari halaman depan.'
        );
    }

    // =========================================================================
    // 1. BANNER BERANDA (Disimpan di Disk Hosting: public/uploads/banners/)
    // =========================================================================

    public function banners()
    {
        $banners = PortalBanner::query()->with('creator')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        return view('portal.admin.banners', compact('banners'));
    }

    public function storeBanner(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:300'],
            'link_url' => ['nullable', 'url', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', 'in:draft,published'],
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'image.required' => 'Gambar banner wajib dipilih (rekomendasi 1440 x 480 px).',
            'image.image' => 'Berkas harus berupa gambar JPG, PNG, atau WEBP.',
        ]);

        $imagePath = $this->storeCompressedBannerFile($request->file('image'), $media);

        $banner = PortalBanner::create([
            'title' => trim((string) ($data['title'] ?? '')) ?: null,
            'subtitle' => trim((string) ($data['subtitle'] ?? '')) ?: null,
            'link_url' => trim((string) ($data['link_url'] ?? '')) ?: null,
            'image_path' => $imagePath,
            'sort_order' => (int) ($data['sort_order'] ?? (PortalBanner::count() + 1)),
            'status' => $data['status'],
            'created_by' => $request->user()?->id,
        ]);

        ActivityLogger::log('TAMBAH_PORTAL_BANNER', 'Portal & Beranda', "Menambahkan Banner Beranda #{$banner->id}", $request->user(), $request);

        return redirect()->route('portal.banners.index')->with('success', 'Banner beranda berhasil disimpan.');
    }

    public function updateBanner(Request $request, PortalBanner $banner, HybridMediaService $media)
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:300'],
            'link_url' => ['nullable', 'url', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', 'in:draft,published'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $imagePath = $banner->image_path;
        if ($request->hasFile('image')) {
            $newPath = $this->storeCompressedBannerFile($request->file('image'), $media);
            $this->deleteLocalBannerFile($banner->image_path);
            $imagePath = $newPath;
        }

        $banner->update([
            'title' => trim((string) ($data['title'] ?? '')) ?: null,
            'subtitle' => trim((string) ($data['subtitle'] ?? '')) ?: null,
            'link_url' => trim((string) ($data['link_url'] ?? '')) ?: null,
            'image_path' => $imagePath,
            'sort_order' => (int) ($data['sort_order'] ?? $banner->sort_order),
            'status' => $data['status'],
        ]);

        return redirect()->route('portal.banners.index')->with('success', 'Banner beranda berhasil diperbarui.');
    }

    public function toggleBannerStatus(PortalBanner $banner)
    {
        $next = $banner->isPublished() ? PortalBanner::STATUS_DRAFT : PortalBanner::STATUS_PUBLISHED;
        $banner->update(['status' => $next]);

        return back()->with('success', 'Status banner diubah ke '.strtoupper($next).'.');
    }

    public function destroyBanner(Request $request, PortalBanner $banner)
    {
        $this->deleteLocalBannerFile($banner->image_path);
        $banner->delete();

        ActivityLogger::log('HAPUS_PORTAL_BANNER', 'Portal & Beranda', "Menghapus Banner Beranda #{$banner->id}", $request->user(), $request);

        return redirect()->route('portal.banners.index')->with('success', 'Banner beranda dan file gambarnya berhasil dihapus.');
    }

    private function storeCompressedBannerFile($uploadedFile, HybridMediaService $media): string
    {
        $rawBinary = @file_get_contents($uploadedFile->getRealPath());
        if ($rawBinary === false || $rawBinary === '') {
            throw new RuntimeException('Gagal membaca file gambar banner.');
        }

        $compressed = strlen($rawBinary) > 1048576
            ? $media->compressImageToMaxBytes($rawBinary, 1048576, 1600)
            : $rawBinary;

        $dir = public_path('uploads/banners');
        if (! is_dir($dir)) {
            @mkdir($dir, 0777, true);
            @chmod($dir, 0777);
        }

        $ext = strtolower($uploadedFile->getClientOriginalExtension() ?: 'jpg');
        if (strlen($rawBinary) > 1048576 || ! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }
        $filename = 'banner_'.now('Asia/Jakarta')->format('Ymd_His').'_'.Str::random(6).'.'.$ext;
        $target = $dir.DIRECTORY_SEPARATOR.$filename;
        if (@file_put_contents($target, $compressed) === false) {
            throw new RuntimeException('Gagal menyimpan file banner ke folder public/uploads/banners/. Periksa izin tulis folder.');
        }

        return 'uploads/banners/'.$filename;
    }

    private function deleteLocalBannerFile(?string $relativePath): void
    {
        $clean = ltrim(str_replace('\\', '/', (string) $relativePath), '/');
        if ($clean === '' || ! str_starts_with($clean, 'uploads/banners/')) {
            return;
        }
        $abs = public_path($clean);
        if (is_file($abs)) {
            @unlink($abs);
        }
    }

    // =========================================================================
    // 2. INFOGRAFIS & PROMO (Telegram Cloud <= 1 MB)
    // =========================================================================

    public function infographics(Request $request)
    {
        $category = trim((string) $request->query('category', ''));
        $query = PortalInfographic::query()->with('creator');
        if (array_key_exists($category, PortalInfographic::CATEGORIES)) {
            $query->where('category', $category);
        }

        $items = $query->orderBy('sort_order')->orderByDesc('id')->paginate(12)->withQueryString();

        return view('portal.admin.infographics', compact('items', 'category'));
    }

    public function storeInfographic(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'in:'.implode(',', array_keys(PortalInfographic::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', 'in:draft,published'],
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $tg = $this->uploadCompressedPhotoToTelegram(
            $request->file('image'),
            $media,
            "INFOGRAFIS PORTAL KDKMP • {$data['title']} • ".now('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
            1600
        );

        PortalInfographic::create([
            'title' => trim($data['title']),
            'category' => $data['category'],
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'file_id' => $tg['file_id'],
            'message_id' => $tg['message_id'],
            'chat_id' => $tg['chat_id'],
            'file_size' => $tg['file_size'],
            'sort_order' => (int) ($data['sort_order'] ?? (PortalInfographic::count() + 1)),
            'status' => $data['status'],
            'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('portal.infographics.index')->with('success', 'Infografis / Promo berhasil diunggah ke Telegram Cloud.');
    }

    public function updateInfographic(Request $request, PortalInfographic $infographic, HybridMediaService $media)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'in:'.implode(',', array_keys(PortalInfographic::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', 'in:draft,published'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $payload = [
            'title' => trim($data['title']),
            'category' => $data['category'],
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'sort_order' => (int) ($data['sort_order'] ?? $infographic->sort_order),
            'status' => $data['status'],
        ];

        if ($request->hasFile('image')) {
            $tg = $this->uploadCompressedPhotoToTelegram(
                $request->file('image'),
                $media,
                "INFOGRAFIS PORTAL KDKMP (REVISI) • {$payload['title']}",
                1600
            );
            $media->deleteTelegramMessage($infographic->chat_id, $infographic->message_id ? (int) $infographic->message_id : null);
            $payload['file_id'] = $tg['file_id'];
            $payload['message_id'] = $tg['message_id'];
            $payload['chat_id'] = $tg['chat_id'];
            $payload['file_size'] = $tg['file_size'];
        }

        $infographic->update($payload);

        return redirect()->route('portal.infographics.index')->with('success', 'Infografis / Promo berhasil diperbarui.');
    }

    public function toggleInfographicStatus(PortalInfographic $infographic)
    {
        $next = $infographic->isPublished() ? PortalInfographic::STATUS_DRAFT : PortalInfographic::STATUS_PUBLISHED;
        $infographic->update(['status' => $next]);

        return back()->with('success', 'Status infografis diubah ke '.strtoupper($next).'.');
    }

    public function destroyInfographic(PortalInfographic $infographic, HybridMediaService $media)
    {
        $media->deleteTelegramMessage($infographic->chat_id, $infographic->message_id ? (int) $infographic->message_id : null);
        $infographic->delete();

        return redirect()->route('portal.infographics.index')->with('success', 'Infografis berhasil dihapus dari daftar dan Telegram Cloud.');
    }

    // =========================================================================
    // 3. PUSAT UNDUHAN / DOWNLOAD (Telegram Cloud sendDocument max 10 MB / External URL)
    // =========================================================================

    public function downloads()
    {
        $items = PortalDownload::query()->with('creator')->latest('id')->paginate(15);

        return view('portal.admin.downloads', compact('items'));
    }

    public function storeDownload(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'in:'.implode(',', array_keys(PortalDownload::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:2000'],
            'source_type' => ['required', 'in:telegram,external_url'],
            'file' => ['required_if:source_type,telegram', 'nullable', 'file', 'max:10240'],
            'external_url' => ['required_if:source_type,external_url', 'nullable', 'url', 'max:500'],
            'status' => ['required', 'in:draft,published'],
        ], [
            'file.required_if' => 'File berkas wajib dipilih untuk sumber Telegram Cloud (maks. 10 MB).',
            'external_url.required_if' => 'Tautan URL eksternal (Google Drive / lainnya) wajib diisi.',
        ]);

        $payload = [
            'title' => trim($data['title']),
            'category' => $data['category'],
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'source_type' => $data['source_type'],
            'status' => $data['status'],
            'created_by' => $request->user()?->id,
        ];

        if ($data['source_type'] === 'telegram' && $request->hasFile('file')) {
            $file = $request->file('file');
            $raw = $file->get() ?: @file_get_contents($file->getPathname());
            if ($raw === false || $raw === '') {
                return back()->withInput()->withErrors(['file' => 'Gagal membaca berkas yang diunggah.']);
            }
            $origName = preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName() ?: 'dokumen_kdkmp.pdf');
            try {
                $tg = $media->uploadBinaryToTelegram(
                    $raw,
                    $origName,
                    "UNDUHAN PORTAL KDKMP • {$payload['title']} • ".now('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
                    true
                );
            } catch (Throwable $e) {
                return back()->withInput()->withErrors(['file' => $e->getMessage()]);
            }

            $payload['file_id'] = $tg['file_id'];
            $payload['message_id'] = $tg['message_id'];
            $payload['chat_id'] = $tg['chat_id'];
            $payload['file_name'] = $origName;
            $payload['file_size'] = $tg['file_size'];
            $payload['external_url'] = null;
        } else {
            $payload['external_url'] = trim((string) $data['external_url']);
        }

        PortalDownload::create($payload);

        return redirect()->route('portal.downloads.index')->with('success', 'Dokumen pusat unduhan berhasil ditambahkan.');
    }

    public function updateDownload(Request $request, PortalDownload $download, HybridMediaService $media)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'in:'.implode(',', array_keys(PortalDownload::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:2000'],
            'source_type' => ['required', 'in:telegram,external_url'],
            'file' => ['nullable', 'file', 'max:10240'],
            'external_url' => ['required_if:source_type,external_url', 'nullable', 'url', 'max:500'],
            'status' => ['required', 'in:draft,published'],
        ]);

        if ($data['source_type'] === 'telegram' && ! $request->hasFile('file') && ! $download->file_id) {
            return back()->withErrors(['file' => 'File berkas Telegram Cloud wajib diunggah.']);
        }

        $payload = [
            'title' => trim($data['title']),
            'category' => $data['category'],
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'source_type' => $data['source_type'],
            'status' => $data['status'],
        ];

        if ($data['source_type'] === 'telegram') {
            $payload['external_url'] = null;
            if ($request->hasFile('file')) {
                $file = $request->file('file');
                $raw = $file->get() ?: @file_get_contents($file->getPathname());
                if ($raw === false || $raw === '') {
                    return back()->withInput()->withErrors(['file' => 'Gagal membaca berkas yang diunggah.']);
                }
                $origName = preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName() ?: 'dokumen_kdkmp.pdf');
                try {
                    $tg = $media->uploadBinaryToTelegram($raw, $origName, "UNDUHAN PORTAL KDKMP (REVISI) • {$payload['title']}", true);
                } catch (Throwable $e) {
                    return back()->withInput()->withErrors(['file' => $e->getMessage()]);
                }
                if ($download->message_id) {
                    $media->deleteTelegramMessage($download->chat_id, (int) $download->message_id);
                }
                $payload['file_id'] = $tg['file_id'];
                $payload['message_id'] = $tg['message_id'];
                $payload['chat_id'] = $tg['chat_id'];
                $payload['file_name'] = $origName;
                $payload['file_size'] = $tg['file_size'];
            }
        } else {
            if ($download->source_type === 'telegram' && $download->message_id) {
                $media->deleteTelegramMessage($download->chat_id, (int) $download->message_id);
            }
            $payload['external_url'] = trim((string) $data['external_url']);
            $payload['file_id'] = null;
            $payload['message_id'] = null;
            $payload['chat_id'] = null;
            $payload['file_name'] = null;
            $payload['file_size'] = 0;
        }

        $download->update($payload);

        return redirect()->route('portal.downloads.index')->with('success', 'Dokumen unduhan berhasil diperbarui.');
    }

    public function toggleDownloadStatus(PortalDownload $download)
    {
        $next = $download->isPublished() ? PortalDownload::STATUS_DRAFT : PortalDownload::STATUS_PUBLISHED;
        $download->update(['status' => $next]);

        return back()->with('success', 'Status dokumen diubah ke '.strtoupper($next).'.');
    }

    public function destroyDownload(PortalDownload $download, HybridMediaService $media)
    {
        if ($download->source_type === 'telegram' && $download->message_id) {
            $media->deleteTelegramMessage($download->chat_id, (int) $download->message_id);
        }
        $download->delete();

        return redirect()->route('portal.downloads.index')->with('success', 'Dokumen pusat unduhan berhasil dihapus.');
    }

    // =========================================================================
    // 4. TESTIMONI WARGA & MITRA (Telegram Cloud opsional <= 1 MB)
    // =========================================================================

    public function testimonials()
    {
        $items = PortalTestimonial::query()->with('creator')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(15);

        return view('portal.admin.testimonials', compact('items'));
    }

    public function storeTestimonial(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'role_label' => ['required', 'string', 'max:120'],
            'quote' => ['required', 'string', 'max:300'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', 'in:draft,published'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $tg = null;
        if ($request->hasFile('photo')) {
            $tg = $this->uploadCompressedPhotoToTelegram(
                $request->file('photo'),
                $media,
                "TESTIMONI PORTAL KDKMP • {$data['name']}",
                800
            );
        }

        PortalTestimonial::create([
            'name' => trim($data['name']),
            'role_label' => trim($data['role_label']),
            'quote' => trim($data['quote']),
            'rating' => (int) $data['rating'],
            'photo_file_id' => $tg['file_id'] ?? null,
            'photo_message_id' => $tg['message_id'] ?? null,
            'photo_chat_id' => $tg['chat_id'] ?? null,
            'photo_size' => (int) ($tg['file_size'] ?? 0),
            'sort_order' => (int) ($data['sort_order'] ?? (PortalTestimonial::count() + 1)),
            'status' => $data['status'],
            'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('portal.testimonials.index')->with('success', 'Testimoni warga/mitra berhasil ditambahkan.');
    }

    public function updateTestimonial(Request $request, PortalTestimonial $testimonial, HybridMediaService $media)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'role_label' => ['required', 'string', 'max:120'],
            'quote' => ['required', 'string', 'max:300'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', 'in:draft,published'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $payload = [
            'name' => trim($data['name']),
            'role_label' => trim($data['role_label']),
            'quote' => trim($data['quote']),
            'rating' => (int) $data['rating'],
            'sort_order' => (int) ($data['sort_order'] ?? $testimonial->sort_order),
            'status' => $data['status'],
        ];

        if ($request->hasFile('photo')) {
            $tg = $this->uploadCompressedPhotoToTelegram(
                $request->file('photo'),
                $media,
                "TESTIMONI PORTAL KDKMP (REVISI) • {$payload['name']}",
                800
            );
            if ($testimonial->photo_message_id) {
                $media->deleteTelegramMessage($testimonial->photo_chat_id, (int) $testimonial->photo_message_id);
            }
            $payload['photo_file_id'] = $tg['file_id'];
            $payload['photo_message_id'] = $tg['message_id'];
            $payload['photo_chat_id'] = $tg['chat_id'];
            $payload['photo_size'] = $tg['file_size'];
        }

        $testimonial->update($payload);

        return redirect()->route('portal.testimonials.index')->with('success', 'Testimoni berhasil diperbarui.');
    }

    public function toggleTestimonialStatus(PortalTestimonial $testimonial)
    {
        $next = $testimonial->isPublished() ? PortalTestimonial::STATUS_DRAFT : PortalTestimonial::STATUS_PUBLISHED;
        $testimonial->update(['status' => $next]);

        return back()->with('success', 'Status testimoni diubah ke '.strtoupper($next).'.');
    }

    public function destroyTestimonial(PortalTestimonial $testimonial, HybridMediaService $media)
    {
        if ($testimonial->photo_message_id) {
            $media->deleteTelegramMessage($testimonial->photo_chat_id, (int) $testimonial->photo_message_id);
        }
        $testimonial->delete();

        return redirect()->route('portal.testimonials.index')->with('success', 'Testimoni berhasil dihapus.');
    }

    // =========================================================================
    // 5. PROFIL, TENTANG & STRUKTUR KOPERASI (Pengawas, Pengurus, Karyawan SDM)
    // =========================================================================

    public function aboutAndStructure(DynamicConfigService $configService)
    {
        $settings = $configService->all();
        $structures = PortalStructure::query()
            ->orderBy('group_type')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $hasSortOrderCol = Schema::hasColumn('employees', 'public_portal_sort_order');
        $empQuery = Employee::query()->where('is_active', true);
        if ($hasSortOrderCol) {
            $empQuery->orderByRaw('CASE WHEN public_portal_sort_order <= 0 THEN 999999 ELSE public_portal_sort_order END ASC');
        }
        $employees = $empQuery
            ->orderBy('nama_lengkap')
            ->get($hasSortOrderCol
                ? ['id', 'no_pegawai', 'nama_lengkap', 'jabatan', 'pas_foto', 'show_on_public_portal', 'public_portal_sort_order']
                : ['id', 'no_pegawai', 'nama_lengkap', 'jabatan', 'pas_foto', 'show_on_public_portal']);

        return view('portal.admin.about-structure', compact('settings', 'structures', 'employees'));
    }

    public function saveAboutProfile(Request $request, DynamicConfigService $configService)
    {
        $data = $request->validate([
            'portal_tagline' => ['nullable', 'string', 'max:250'],
            'portal_history_html' => ['nullable', 'string', 'max:500000'],
            'portal_vision' => ['nullable', 'string', 'max:5000'],
            'portal_mission' => ['nullable', 'string', 'max:10000'],
        ]);

        $cleanHistory = trim((string) ($data['portal_history_html'] ?? ''));
        if ($cleanHistory !== '') {
            $cleanHistory = (string) preg_replace('#<(script|iframe|object|embed|style)\b[^>]*>.*?</\1>#is', '', $cleanHistory);
            $cleanHistory = (string) preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $cleanHistory);
        }

        $pairs = [
            'portal_tagline' => trim((string) ($data['portal_tagline'] ?? '')),
            'portal_history_html' => $cleanHistory,
            'portal_vision' => trim((string) ($data['portal_vision'] ?? '')),
            'portal_mission' => trim((string) ($data['portal_mission'] ?? '')),
            'portal_show_pengawas' => $request->boolean('portal_show_pengawas') ? '1' : '0',
            'portal_show_pengurus' => $request->boolean('portal_show_pengurus') ? '1' : '0',
            'portal_show_karyawan' => $request->boolean('portal_show_karyawan') ? '1' : '0',
        ];

        $configService->setMany($pairs, 'portal');
        $configService->applyRuntimeConfig();

        return redirect()->route('portal.about.index')->with('success', 'Profil koperasi, visi misi & pengaturan tampilan struktur publik berhasil disimpan.');
    }

    public function toggleEmployeePortalVisibility(Employee $employee)
    {
        $employee->update([
            'show_on_public_portal' => ! $employee->show_on_public_portal,
        ]);

        $stateLabel = $employee->show_on_public_portal ? 'ditampilkan' : 'disembunyikan';

        return back()->with('success', "Pegawai {$employee->nama_lengkap} sekarang {$stateLabel} di halaman publik /tentang.");
    }

    public function saveEmployeePortalOrder(Request $request)
    {
        $data = $request->validate([
            'orders' => ['required', 'array'],
            'orders.*' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        if (! Schema::hasColumn('employees', 'public_portal_sort_order')) {
            return back()->with('warning', 'Kolom urutan publik belum dimigrasi. Jalankan php artisan migrate terlebih dahulu.');
        }

        foreach ($data['orders'] as $empId => $orderVal) {
            Employee::where('id', (int) $empId)->update([
                'public_portal_sort_order' => max(0, (int) ($orderVal ?? 0)),
            ]);
        }

        ActivityLogger::log('ATUR_URUTAN_KARYAWAN_PUBLIK', 'Portal & Beranda', 'Memperbarui urutan tampil Kelompok Karyawan pada halaman publik /tentang', $request->user(), $request);

        return redirect()->route('portal.about.index')->with('success', 'Urutan tampil kelompok karyawan di halaman publik /tentang berhasil disimpan.');
    }

    public function storeStructure(Request $request, HybridMediaService $media)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'position' => ['required', 'string', 'max:160'],
            'group_type' => ['required', 'in:pengawas,pengurus'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $tg = null;
        if ($request->hasFile('photo')) {
            $tg = $this->uploadCompressedPhotoToTelegram(
                $request->file('photo'),
                $media,
                "STRUKTUR KDKMP ({$data['group_type']}) • {$data['name']}",
                800
            );
        }

        PortalStructure::create([
            'name' => trim($data['name']),
            'position' => trim($data['position']),
            'group_type' => $data['group_type'],
            'sort_order' => (int) ($data['sort_order'] ?? (PortalStructure::where('group_type', $data['group_type'])->count() + 1)),
            'photo_file_id' => $tg['file_id'] ?? null,
            'photo_message_id' => $tg['message_id'] ?? null,
            'photo_chat_id' => $tg['chat_id'] ?? null,
            'photo_size' => (int) ($tg['file_size'] ?? 0),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('portal.about.index')->with('success', 'Anggota struktur koperasi berhasil ditambahkan.');
    }

    public function updateStructure(Request $request, PortalStructure $structure, HybridMediaService $media)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'position' => ['required', 'string', 'max:160'],
            'group_type' => ['required', 'in:pengawas,pengurus'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $payload = [
            'name' => trim($data['name']),
            'position' => trim($data['position']),
            'group_type' => $data['group_type'],
            'sort_order' => (int) ($data['sort_order'] ?? $structure->sort_order),
            'is_active' => $request->boolean('is_active', true),
        ];

        if ($request->hasFile('photo')) {
            $tg = $this->uploadCompressedPhotoToTelegram(
                $request->file('photo'),
                $media,
                "STRUKTUR KDKMP (REVISI) • {$payload['name']}",
                800
            );
            if ($structure->photo_message_id) {
                $media->deleteTelegramMessage($structure->photo_chat_id, (int) $structure->photo_message_id);
            }
            $payload['photo_file_id'] = $tg['file_id'];
            $payload['photo_message_id'] = $tg['message_id'];
            $payload['photo_chat_id'] = $tg['chat_id'];
            $payload['photo_size'] = $tg['file_size'];
        }

        $structure->update($payload);

        return redirect()->route('portal.about.index')->with('success', 'Data struktur koperasi berhasil diperbarui.');
    }

    public function destroyStructure(PortalStructure $structure, HybridMediaService $media)
    {
        if ($structure->photo_message_id) {
            $media->deleteTelegramMessage($structure->photo_chat_id, (int) $structure->photo_message_id);
        }
        $structure->delete();

        return redirect()->route('portal.about.index')->with('success', 'Anggota struktur koperasi berhasil dihapus.');
    }

    // =========================================================================
    // 6. KELOLA FAQ
    // =========================================================================

    public function faqs()
    {
        $faqs = PortalFaq::query()->with('creator')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        return view('portal.admin.faqs', compact('faqs'));
    }

    public function storeFaq(Request $request)
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:300'],
            'answer' => ['required', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', 'in:draft,published'],
        ]);

        PortalFaq::create([
            'question' => trim($data['question']),
            'answer' => trim($data['answer']),
            'sort_order' => (int) ($data['sort_order'] ?? (PortalFaq::count() + 1)),
            'status' => $data['status'],
            'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('portal.faqs.index')->with('success', 'FAQ baru berhasil ditambahkan.');
    }

    public function updateFaq(Request $request, PortalFaq $faq)
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:300'],
            'answer' => ['required', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', 'in:draft,published'],
        ]);

        $faq->update([
            'question' => trim($data['question']),
            'answer' => trim($data['answer']),
            'sort_order' => (int) ($data['sort_order'] ?? $faq->sort_order),
            'status' => $data['status'],
        ]);

        return redirect()->route('portal.faqs.index')->with('success', 'FAQ berhasil diperbarui.');
    }

    public function toggleFaqStatus(PortalFaq $faq)
    {
        $next = $faq->isPublished() ? PortalFaq::STATUS_DRAFT : PortalFaq::STATUS_PUBLISHED;
        $faq->update(['status' => $next]);

        return back()->with('success', 'Status FAQ diubah ke '.strtoupper($next).'.');
    }

    public function destroyFaq(PortalFaq $faq)
    {
        $faq->delete();

        return redirect()->route('portal.faqs.index')->with('success', 'FAQ berhasil dihapus.');
    }

    // =========================================================================
    // 7. KRITIK & SARAN MASUK (Kotak Masuk Admin)
    // =========================================================================

    public function feedbacks(Request $request)
    {
        $category = trim((string) $request->query('category', ''));
        $unreadOnly = $request->query('unread') === '1';

        $query = PortalFeedback::query()->with('reader');
        if (in_array($category, PortalFeedback::CATEGORIES, true)) {
            $query->where('category', $category);
        }
        if ($unreadOnly) {
            $query->where('is_read', false);
        }

        $feedbacks = $query->latest('id')->paginate(15)->withQueryString();
        $unreadCount = PortalFeedback::where('is_read', false)->count();

        return view('portal.admin.feedbacks', compact('feedbacks', 'category', 'unreadOnly', 'unreadCount'));
    }

    public function markFeedbackRead(Request $request, PortalFeedback $feedback)
    {
        $feedback->update([
            'is_read' => true,
            'read_at' => $feedback->read_at ?: now(),
            'read_by' => $request->user()?->id,
            'admin_notes' => $request->filled('admin_notes') ? trim((string) $request->input('admin_notes')) : $feedback->admin_notes,
        ]);

        return back()->with('success', 'Kritik & saran ditandai sudah dibaca.');
    }

    public function destroyFeedback(PortalFeedback $feedback)
    {
        $feedback->delete();

        return redirect()->route('portal.feedbacks.index')->with('success', 'Pesan kritik & saran berhasil dihapus.');
    }

    /**
     * Helper kompres foto <= 1 MB via PHP GD dan unggah langsung ke Telegram Cloud.
     *
     * @return array{file_id: string, message_id: ?int, file_size: int, chat_id: string}
     */
    private function uploadCompressedPhotoToTelegram($uploadedFile, HybridMediaService $media, string $caption, int $maxWidth = 1280): array
    {
        try {
            $raw = @file_get_contents($uploadedFile->getRealPath());
            if ($raw === false || $raw === '') {
                throw new RuntimeException('Gagal membaca berkas foto yang diunggah.');
            }

            $compressed = $media->compressImageToMaxBytes($raw, 1048576, $maxWidth);
            $filename = 'portal_'.now('Asia/Jakarta')->format('Ymd_His').'_'.Str::random(6).'.jpg';

            return $media->uploadBinaryPhotoToTelegram($compressed, $filename, $caption);
        } catch (ValidationException $ve) {
            throw $ve;
        } catch (Throwable $e) {
            throw ValidationException::withMessages([
                'photo' => $e->getMessage(),
                'image' => $e->getMessage(),
            ]);
        }
    }
}
