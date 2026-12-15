<?php

namespace App\Http\Controllers;

use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use Illuminate\Http\Request;

class KopSuratController extends Controller
{
    public function index(DynamicConfigService $configService)
    {
        $kopData = $this->resolveAutoKopData($configService);

        return view('kop-surat.index', $kopData);
    }

    public function saveSettings(Request $request, DynamicConfigService $configService)
    {
        $validated = $request->validate([
            'kop_layout_alignment' => 'required|in:center,left',
            'kop_border_style' => 'required|in:double,solid,modern',
            'kop_accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'kop_logo_size' => 'required|integer|min:40|max:110',
        ]);

        $payload = [
            'kop_layout_alignment' => $validated['kop_layout_alignment'],
            'kop_border_style' => $validated['kop_border_style'],
            'kop_accent_color' => strtoupper($validated['kop_accent_color']),
            'kop_logo_size' => (string) $validated['kop_logo_size'],
            'kop_show_badan_hukum' => $request->boolean('kop_show_badan_hukum') ? '1' : '0',
            'kop_show_telepon' => $request->boolean('kop_show_telepon') ? '1' : '0',
            'kop_show_website' => $request->boolean('kop_show_website') ? '1' : '0',
            'kop_show_logo_kanan' => $request->boolean('kop_show_logo_kanan') ? '1' : '0',
            'kop_show_footer' => $request->boolean('kop_show_footer') ? '1' : '0',
        ];

        $configService->setMany($payload, 'kop_surat');
        $configService->applyRuntimeConfig();

        return back()->with('success', 'Pengaturan tampilan Kop Surat otomatis berhasil disimpan.');
    }

    public function previewPdf(Request $request, DynamicConfigService $configService, HybridMediaService $media)
    {
        $kopData = $this->resolveAutoKopData($configService, $media);

        $letter = [
            'nomor_surat' => $request->input('nomor_surat', '001/KDKMP-LWT/' . now()->format('m/Y')),
            'tanggal_surat' => $request->input('tanggal_surat', format_tanggal_id_lengkap(now((string) $configService->get('timezone', 'Asia/Jakarta')))),
            'perihal' => $request->input('perihal', 'Pemberitahuan Resmi Operasional Gerai'),
            'kepada' => $request->input('kepada', 'Yth. Bapak/Ibu Anggota & Mitra KDKMP'),
            'isi_surat' => $request->input(
                'isi_surat',
                "Dengan hormat,\n\nSehubungan dengan penyelenggaraan kegiatan operasional dan pelayanan koperasi, bersama surat ini kami sampaikan informasi resmi yang menggunakan Kop Surat otomatis dari data Master Identitas & Logo Gerai.\n\nDemikian surat ini kami sampaikan. Atas perhatian dan kerja sama yang baik, kami ucapkan terima kasih."
            ),
            'jabatan_ttd' => $request->input('jabatan_ttd', auth()->user()->role_jabatan ?? 'Manajer'),
            'nama_ttd' => $request->input('nama_ttd', auth()->user()->name ?? 'Pengurus KDKMP'),
        ];

        $layout = [
            'alignment' => $request->input('kop_layout_alignment', $kopData['kopConfig']['alignment']),
            'border_style' => $request->input('kop_border_style', $kopData['kopConfig']['border_style']),
            'accent_color' => $request->input('kop_accent_color', $kopData['kopConfig']['accent_color']),
            'logo_size' => (int) $request->input('kop_logo_size', $kopData['kopConfig']['logo_size']),
            'show_badan_hukum' => $request->has('kop_show_badan_hukum')
                ? $request->boolean('kop_show_badan_hukum')
                : $kopData['kopConfig']['show_badan_hukum'],
            'show_telepon' => $request->has('kop_show_telepon')
                ? $request->boolean('kop_show_telepon')
                : $kopData['kopConfig']['show_telepon'],
            'show_website' => $request->has('kop_show_website')
                ? $request->boolean('kop_show_website')
                : $kopData['kopConfig']['show_website'],
            'show_logo_kanan' => $request->has('kop_show_logo_kanan')
                ? $request->boolean('kop_show_logo_kanan')
                : $kopData['kopConfig']['show_logo_kanan'],
            'show_footer' => $request->has('kop_show_footer')
                ? $request->boolean('kop_show_footer')
                : $kopData['kopConfig']['show_footer'],
        ];

        return view('kop-surat.pdf', array_merge($kopData, [
            'letter' => $letter,
            'layout' => $layout,
        ]));
    }

    private function resolveAutoKopData(DynamicConfigService $configService, ?HybridMediaService $media = null): array
    {
        $settings = $configService->all();

        $logoUtamaPath = $configService->localPathFromSetting('logo_utama');
        $logoKopKiriPath = $configService->localPathFromSetting('logo_kop_kiri');
        $logoKopKananPath = $configService->localPathFromSetting('logo_kop_kanan');

        $effectiveKiriPath = $logoKopKiriPath ?: $logoUtamaPath;
        $kiriSourceLabel = $logoKopKiriPath
            ? 'Slot Logo Kiri Kop (tab=logo)'
            : ($logoUtamaPath ? 'Fallback Otomatis Logo Utama (tab=logo)' : 'Belum Diunggah');

        $alamatLengkap = kdkmp_alamat_lengkap() ?: ($settings['alamat_gerai'] ?? '');

        return [
            'settings' => $settings,
            'identitas' => [
                'kop_header' => $settings['kop_surat_header'] ?? '',
                'gerai_name' => $settings['gerai_name'] ?? '',
                'badan_hukum' => $settings['badan_hukum'] ?? '',
                'alamat_lengkap' => $alamatLengkap,
                'telepon_wa' => $settings['telepon_wa'] ?? '',
                'website' => $settings['social_website'] ?? '',
                'email' => $settings['smtp_from_email'] ?? '',
                'kop_footer' => $settings['kop_surat_footer'] ?? '',
            ],
            'logos' => [
                'utama_url' => $logoUtamaPath ? asset($logoUtamaPath) : null,
                'kiri_url' => $effectiveKiriPath ? asset($effectiveKiriPath) : null,
                'kanan_url' => $logoKopKananPath ? asset($logoKopKananPath) : null,
                'kiri_source' => $kiriSourceLabel,
                'has_kiri_dedicated' => (bool) $logoKopKiriPath,
                'has_kanan' => (bool) $logoKopKananPath,
                'kiri_data_uri' => $media ? $media->toBase64DataUri($effectiveKiriPath) : null,
                'kanan_data_uri' => $media ? $media->toBase64DataUri($logoKopKananPath) : null,
            ],
            'kopConfig' => [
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
}
