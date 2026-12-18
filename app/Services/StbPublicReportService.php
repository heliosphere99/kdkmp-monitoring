<?php

namespace App\Services;

use App\Models\Stb;
use App\Models\StbItem;
use App\Models\WaTemplate;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class StbPublicReportService
{
    public function __construct(
        private DynamicConfigService $configService,
        private HybridMediaService $mediaService,
        private QrService $qrService,
    ) {}

    public function fmtQty(float|int|string|null $val): string
    {
        $num = (float) ($val ?? 0);
        if (abs($num) < 0.0001) {
            return '0';
        }

        return rtrim(rtrim(number_format($num, 2, ',', '.'), '0'), ',');
    }

    /**
     * Terapkan pengaturan masa berlaku, catatan, logo, dan generate/perbarui token link publik.
     *
     * @param  array<string, mixed>  $validated
     */
    public function updateShareSettings(Stb $stb, string $type, array $validated, string $action = 'save'): Stb
    {
        $prefix = $stb->sharePrefix($type);
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');

        $preset = (string) ($validated['expiry_preset'] ?? '3');
        $expiresAt = null;
        $durationDays = null;

        if (in_array($preset, ['1', '3', '7', '30'], true)) {
            $durationDays = (int) $preset;
            $expiresAt = now($tz)->addDays($durationDays);
        } elseif ($preset === 'custom_days') {
            $durationDays = max(1, min(3650, (int) ($validated['custom_days'] ?? 3)));
            $expiresAt = now($tz)->addDays($durationDays);
        } elseif ($preset === 'custom_date') {
            $expiresAt = Carbon::parse((string) $validated['custom_expires_at'], $tz);
            $durationDays = null;
        } elseif ($preset === 'unlimited') {
            $expiresAt = null;
            $durationDays = null;
        }

        $currentToken = $stb->getShareToken($type);
        $shouldResetStats = $action === 'regenerate' || $currentToken === null;

        $payload = [
            $prefix.'expires_at' => $expiresAt,
            $prefix.'duration_days' => $durationDays,
            $prefix.'show_notes' => (bool) ($validated['show_notes'] ?? false),
            $prefix.'logo_mode' => in_array($validated['logo_mode'] ?? 'both', ['logo_1', 'logo_2', 'both'], true)
                ? (string) $validated['logo_mode']
                : 'both',
        ];

        if ($shouldResetStats) {
            $payload[$prefix.'token'] = $this->generateUniqueToken($prefix.'token');
            $payload[$prefix.'views_count'] = 0;
            $payload[$prefix.'last_viewed_at'] = null;
        }

        $stb->forceFill($payload)->save();

        return $stb->fresh();
    }

    public function revokeShareLink(Stb $stb, string $type): Stb
    {
        $prefix = $stb->sharePrefix($type);
        $stb->forceFill([
            $prefix.'token' => null,
            $prefix.'expires_at' => null,
            $prefix.'duration_days' => null,
        ])->save();

        return $stb->fresh();
    }

    private function generateUniqueToken(string $column): string
    {
        do {
            $token = (string) Str::uuid();
        } while (Stb::where($column, $token)->exists());

        return $token;
    }

    /**
     * Susun peta variabel template WhatsApp lengkap untuk STB maupun Hasil QC (termasuk Link Publik & Branding).
     *
     * @return array<string, string>
     */
    public function buildWaTemplateVars(Stb $stb, string $type): array
    {
        $stb->loadMissing(['supplier', 'receiver', 'items.product.unit', 'inspections.inspector']);
        $meta = $stb->shareMetadata($type);
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $geraiName = trim((string) $this->configService->get('gerai_name', 'KDKMP')) ?: 'KDKMP';
        $alamatGerai = kdkmp_alamat_lengkap() ?: trim((string) $this->configService->get('alamat_gerai', '-'));
        $teleponWa = trim((string) $this->configService->get('telepon_wa', '-')) ?: '-';

        $tanggalStr = format_tanggal_id($stb->tanggal_terima);
        $jamStr = $stb->tanggal_terima
            ? $stb->tanggal_terima->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
            : '-';

        $inspection = $stb->inspections->sortByDesc('inspected_at')->first();
        $qcAt = $inspection?->inspected_at;
        $tanggalQcStr = $qcAt
            ? format_tanggal_id($qcAt).', '.$qcAt->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
            : '-';

        $daftarBarang = $stb->items->map(function (StbItem $it) use ($type) {
            $unitName = $it->product?->unit?->nama ?? '';
            if ($type === 'qc') {
                return "• {$it->product?->nama}: Baik {$this->fmtQty($it->qty_baik)} | Rusak {$this->fmtQty($it->qty_rusak)} {$unitName}";
            }
            $gas = $it->kondisi_gas ? " [{$it->kondisi_gas}]" : '';

            return "• {$it->product?->nama}: {$this->fmtQty($it->qty_diterima)} {$unitName}{$gas}";
        })->implode("\n") ?: '-';

        $totalQty = (float) $stb->items->sum('qty_diterima');
        $totalBaik = (float) $stb->items->sum('qty_baik');
        $totalRusak = (float) $stb->items->sum('qty_rusak');
        $totalNilaiStb = (float) $stb->items->sum(fn (StbItem $it) => (float) $it->qty_diterima * (float) ($it->harga_beli_satuan ?? 0));

        $appName = trim((string) $this->configService->get('app_name', config('app.name', 'KDKMP Monitoring'))) ?: 'KDKMP Monitoring';
        $appVersion = 'v'.kdkmp_app_version();

        return [
            '{NAMA_KDKMP}' => $geraiName,
            '{ALAMAT_KDKMP}' => $alamatGerai,
            '{TELEPON_WA}' => $teleponWa,
            '{NO_STB}' => (string) ($stb->no_stb ?: '-'),
            '{NO_DO}' => (string) ($stb->no_do ?: '-'),
            '{NO_PO}' => (string) ($stb->no_po ?: '-'),
            '{TANGGAL}' => $tanggalStr,
            '{JAM_WIB}' => $jamStr,
            '{PERIODE}' => $tanggalStr,
            '{PENYALUR}' => (string) ($stb->supplier?->nama ?? '-'),
            '{PENERIMA}' => (string) ($stb->receiver?->name ?? '-'),
            '{JUMLAH_ITEM}' => $stb->items->count().' Jenis',
            '{TOTAL_QTY}' => $this->fmtQty($totalQty),
            '{TOTAL_NILAI_STB}' => rupiah($totalNilaiStb),
            '{DAFTAR_BARANG}' => $daftarBarang,
            '{JUMLAH_FOTO}' => (string) count($type === 'qc' ? (array) ($inspection?->photos ?? []) : (array) ($stb->photos ?? [])),
            '{CATATAN}' => $type === 'qc' ? ((string) ($inspection?->catatan ?: '-')) : ((string) ($stb->catatan ?: '-')),
            '{TANGGAL_QC}' => $tanggalQcStr,
            '{PETUGAS_QC}' => (string) ($inspection?->inspector?->name ?? '-'),
            '{TOTAL_BAIK}' => $this->fmtQty($totalBaik),
            '{TOTAL_RUSAK}' => $this->fmtQty($totalRusak),
            '{LINK_PUBLIK}' => (string) ($meta['url'] ?? '(Link publik belum diaktifkan)'),
            '{MASA_BERLAKU_LINK}' => (string) ($meta['expiry_sentence'] ?? 'Link belum aktif.'),
            '{NAMA_APLIKASI}' => $appName,
            '{VERSI_APLIKASI}' => $appVersion,
            '{APLIKASI_BRANDING}' => kdkmp_app_branding(),
        ];
    }

    /**
     * Format pesan WhatsApp otomatis lengkap dengan link, masa berlaku, & branding aplikasi
     * (menghormati custom template di /pengaturan?tab=wa bila tersedia).
     */
    public function buildWaMessage(Stb $stb, string $type): string
    {
        $vars = $this->buildWaTemplateVars($stb, $type);
        $preferredKode = $type === 'qc' ? 'qc-link-publik' : 'stb-link-publik';

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('wa_templates')) {
                $tpl = WaTemplate::where('is_active', true)->where('kode', $preferredKode)->first();
                if ($tpl && trim((string) $tpl->isi_template) !== '') {
                    return strtr((string) $tpl->isi_template, $vars);
                }
            }
        } catch (Throwable) {
        }

        $jenisLabel = $type === 'qc'
            ? 'Laporan Hasil QC Droping'
            : 'Laporan Penerimaan Barang (STB)';

        $lines = [
            "*{$jenisLabel}*",
            $vars['{NAMA_KDKMP}'],
            '',
            "No. STB: *{$vars['{NO_STB}']}*",
            "Tanggal Terima: {$vars['{TANGGAL}']}, {$vars['{JAM_WIB}']}",
            "Penyalur: {$vars['{PENYALUR}']}",
        ];

        if ($type === 'qc' && $vars['{TANGGAL_QC}'] !== '-') {
            $lines[] = "Tanggal QC: {$vars['{TANGGAL_QC}']}";
        }

        $lines[] = '';
        $lines[] = 'Silakan buka & unduh PDF A4 / foto bukti melalui tautan resmi berikut:';
        $lines[] = $vars['{LINK_PUBLIK}'];
        $lines[] = '';
        $lines[] = '⏳ '.$vars['{MASA_BERLAKU_LINK}'];
        $lines[] = '— Dikirim melalui '.$vars['{APLIKASI_BRANDING}'];

        return implode("\n", $lines);
    }

    /**
     * Payload siap pakai untuk Modal "Bagikan Link" di /stb dan /qc-gudang.
     *
     * @return array<string, mixed>
     */
    public function adminModalPayload(Stb $stb, string $type): array
    {
        $stb->loadMissing('supplier');
        $meta = $stb->shareMetadata($type);
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');

        $saveUrl = $type === 'qc'
            ? route('qc.share.save', $stb)
            : route('stb.share.save', $stb);
        $revokeUrl = $type === 'qc'
            ? route('qc.share.revoke', $stb)
            : route('stb.share.revoke', $stb);

        $presetDefault = '3';
        if ($meta['has_token']) {
            if ($meta['is_unlimited']) {
                $presetDefault = 'unlimited';
            } elseif (in_array((string) $meta['duration_days'], ['1', '3', '7', '30'], true)) {
                $presetDefault = (string) $meta['duration_days'];
            } elseif (! empty($meta['duration_days'])) {
                $presetDefault = 'custom_days';
            } else {
                $presetDefault = 'custom_date';
            }
        }

        return array_merge($meta, [
            'stb_id' => $stb->id,
            'no_stb' => $stb->no_stb,
            'supplier' => $stb->supplier?->nama ?? '-',
            'supplier_wa' => (string) ($stb->supplier?->no_whatsapp ?? ''),
            'tanggal_terima' => format_tanggal_id($stb->tanggal_terima).' '.($stb->tanggal_terima?->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()),
            'save_url' => $saveUrl,
            'revoke_url' => $revokeUrl,
            'preset_default' => $presetDefault,
            'custom_days_default' => $meta['duration_days'] ?: 3,
            'wa_text' => $meta['has_token'] ? $this->buildWaMessage($stb, $type) : '',
            'wa_vars' => $meta['has_token'] ? $this->buildWaTemplateVars($stb, $type) : [],
        ]);
    }

    /**
     * Siapkan data lengkap Halaman Publik & PDF A4 Penerimaan STB (tanpa membocorkan QC rusak / stok internal).
     *
     * @return array<string, mixed>
     */
    public function buildStbPublicReport(Stb $stb, string $token): array
    {
        $stb->loadMissing(['supplier', 'receiver', 'items.product.unit']);

        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $rawMeta = $this->configService->get("stb_item_meta_{$stb->id}");
        $itemMetaMap = is_string($rawMeta) ? (json_decode($rawMeta, true) ?: []) : (is_array($rawMeta) ? $rawMeta : []);

        $formattedItems = $stb->items->map(function (StbItem $item) use ($itemMetaMap, $stb) {
            $meta = $itemMetaMap[(string) $item->id] ?? null;
            $product = $item->product;
            $posUnit = $product?->unit?->nama ?? '-';

            if (! is_array($meta) && $stb->catatan && $product) {
                foreach (explode("\n", (string) $stb->catatan) as $line) {
                    if (str_contains($line, $product->nama) && str_contains($line, 'Konversi:')) {
                        $meta = [
                            'keterangan' => trim((string) preg_replace('/^.*Konversi:/u', 'Konversi:', $line)),
                        ];
                        break;
                    }
                }
            }

            $qtyAtas = ! empty($meta['qty_atas']) && (float) $meta['qty_atas'] > 0
                ? (float) $meta['qty_atas']
                : (float) $item->qty_diterima;
            $satuanAtas = ! empty($meta['satuan_atas'])
                ? (string) $meta['satuan_atas']
                : $posUnit;

            $spesifikasi = trim((string) ($meta['spesifikasi'] ?? ($product?->keterangan_kemasan ?: ($product?->ukuran_gas ?: ''))));
            if ($spesifikasi === '') {
                $spesifikasi = $product?->kategori ?: '-';
            }

            // Hanya kondisi penerimaan resmi (bukan hasil QC rusak)
            $kondisi = $item->kondisi_gas
                ? (string) $item->kondisi_gas
                : (trim((string) ($meta['kondisi'] ?? '')) ?: 'Baik');

            $ketParts = [];
            if (! empty($meta['keterangan'])) {
                $ketParts[] = $meta['keterangan'];
            } elseif (! empty($meta['qty_atas']) && (float) $meta['qty_atas'] > 0) {
                $ketParts[] = "Total POS: {$this->fmtQty($item->qty_diterima)} {$posUnit}";
            }
            if ($item->kode_batch) {
                $ketParts[] = "Batch: {$item->kode_batch}";
            }
            if ($item->expired_date) {
                $ketParts[] = 'Exp: '.$item->expired_date->format('d/m/Y');
            }

            return [
                'nama' => $product?->nama ?? '-',
                'sku' => $product?->sku ?? '-',
                'spesifikasi' => $spesifikasi,
                'jumlah' => $this->fmtQty($qtyAtas),
                'satuan' => $satuanAtas,
                'pos_qty_info' => (! empty($meta['qty_atas']) && (float) $meta['qty_atas'] > 0)
                    ? "{$this->fmtQty($item->qty_diterima)} {$posUnit}"
                    : null,
                'kondisi' => $kondisi,
                'keterangan' => ! empty($ketParts) ? implode(' • ', $ketParts) : '-',
            ];
        })->values();

        $photos = $this->formatPhotoEntries((array) ($stb->photos ?? []), 'stb', $token, $stb);
        $logoMode = (string) ($stb->share_logo_mode ?? 'both');
        $shareLogos = $this->configService->resolveShareLogos($logoMode);
        $shareMeta = $stb->shareMetadata('stb');

        $tanggalStr = format_tanggal_id($stb->tanggal_terima);
        $jamStr = $stb->tanggal_terima
            ? $stb->tanggal_terima->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
            : '-';

        return array_merge($this->configService->kopSuratWebData(), [
            'settings' => $this->configService->all(),
            'stb' => $stb,
            'formattedItems' => $formattedItems,
            'tanggalStr' => $tanggalStr,
            'jamStr' => $jamStr,
            'photos' => $photos,
            'shareLogos' => $shareLogos,
            'shareMeta' => $shareMeta,
            'showNotes' => (bool) $stb->share_show_notes,
            'qrUri' => $this->qrService->toDataUri(route('public.stb.show', ['token' => $token]), 4),
            'printedAt' => format_tanggal_id(now($tz), true),
            'appBranding' => kdkmp_app_branding(),
            'pdfUrl' => route('public.stb.pdf', ['token' => $token]),
            'publicUrl' => route('public.stb.show', ['token' => $token]),
        ]);
    }

    /**
     * Siapkan data lengkap Halaman Publik & PDF A4 Hasil QC (dapat dipakai rute publik token maupun preview PDF admin).
     *
     * @return array<string, mixed>
     */
    public function buildQcReport(Stb $stb, ?string $publicToken = null): array
    {
        $stb->loadMissing(['supplier', 'receiver', 'items.product.unit', 'inspections.inspector', 'returnItems']);

        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $inspection = $stb->inspections->sortByDesc('inspected_at')->first();
        $returnReasonsByProduct = $stb->returnItems
            ->where('sumber_retur', 'qc_droping')
            ->groupBy('product_id')
            ->map(function ($rows) {
                return $rows->pluck('alasan')
                    ->map(fn ($v) => trim((string) $v))
                    ->filter()
                    ->unique()
                    ->implode('; ');
            });

        $totalDiterima = 0.0;
        $totalBaik = 0.0;
        $totalRusak = 0.0;

        $qcItems = $stb->items->map(function (StbItem $item) use (&$totalDiterima, &$totalBaik, &$totalRusak, $returnReasonsByProduct) {
            $product = $item->product;
            $diterima = (float) $item->qty_diterima;
            $baik = (float) $item->qty_baik;
            $rusak = (float) $item->qty_rusak;

            $totalDiterima += $diterima;
            $totalBaik += $baik;
            $totalRusak += $rusak;

            $alasan = $rusak > 0
                ? ($returnReasonsByProduct->get($item->product_id) ?: '-')
                : '-';

            $expStr = ($product?->tanpa_kadaluarsa ?? false)
                ? 'Tanpa Kedaluwarsa'
                : ($item->expired_date ? $item->expired_date->format('d/m/Y') : '-');

            return [
                'nama' => $product?->nama ?? '-',
                'sku' => $product?->sku ?? '-',
                'unit' => $product?->unit?->nama ?? '-',
                'kondisi_gas' => $item->kondisi_gas ?: null,
                'qty_diterima' => $diterima,
                'qty_baik' => $baik,
                'qty_rusak' => $rusak,
                'qty_diterima_fmt' => $this->fmtQty($diterima),
                'qty_baik_fmt' => $this->fmtQty($baik),
                'qty_rusak_fmt' => $this->fmtQty($rusak),
                'kode_batch' => $item->kode_batch ?: '-',
                'expired_date' => $expStr,
                'alasan_rusak' => $alasan,
            ];
        })->values();

        // Khusus foto QC (qc_inspections.photos) saja (Konfirmasi C)
        $rawQcPhotos = (array) ($inspection?->photos ?? []);
        $photos = $this->formatPhotoEntries($rawQcPhotos, 'qc', $publicToken, $stb);

        $logoMode = $publicToken !== null
            ? (string) ($stb->qc_share_logo_mode ?? 'both')
            : 'both';
        $shareLogos = $this->configService->resolveShareLogos($logoMode);
        $shareMeta = $publicToken !== null ? $stb->shareMetadata('qc') : null;

        $tanggalTerimaStr = format_tanggal_id($stb->tanggal_terima);
        $jamTerimaStr = $stb->tanggal_terima
            ? $stb->tanggal_terima->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
            : '-';

        $qcAt = $inspection?->inspected_at;
        $tanggalQcStr = $qcAt ? format_tanggal_id($qcAt) : '-';
        $jamQcStr = $qcAt ? $qcAt->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label() : '-';

        $qrTarget = $publicToken !== null
            ? route('public.qc.show', ['token' => $publicToken])
            : "QC|{$stb->no_stb}|DO:{$stb->no_do}";

        return array_merge($this->configService->kopSuratWebData(), [
            'settings' => $this->configService->all(),
            'stb' => $stb,
            'inspection' => $inspection,
            'qcItems' => $qcItems,
            'totals' => [
                'items_count' => $qcItems->count(),
                'diterima_fmt' => $this->fmtQty($totalDiterima),
                'baik_fmt' => $this->fmtQty($totalBaik),
                'rusak_fmt' => $this->fmtQty($totalRusak),
                'baik_raw' => $totalBaik,
                'rusak_raw' => $totalRusak,
            ],
            'tanggalTerimaStr' => $tanggalTerimaStr,
            'jamTerimaStr' => $jamTerimaStr,
            'tanggalQcStr' => $tanggalQcStr,
            'jamQcStr' => $jamQcStr,
            'photos' => $photos,
            'shareLogos' => $shareLogos,
            'shareMeta' => $shareMeta,
            'showNotes' => $publicToken !== null ? (bool) $stb->qc_share_show_notes : true,
            'isPublic' => $publicToken !== null,
            'qrUri' => $this->qrService->toDataUri($qrTarget, 4),
            'printedAt' => format_tanggal_id(now($tz), true),
            'appBranding' => kdkmp_app_branding(),
            'pdfUrl' => $publicToken !== null
                ? route('public.qc.pdf', ['token' => $publicToken])
                : route('qc.report.pdf', $stb),
            'publicUrl' => $publicToken !== null
                ? route('public.qc.show', ['token' => $publicToken])
                : null,
        ]);
    }

    /**
     * Susun daftar entri foto aman dengan URL proxy & download satuan.
     *
     * @return array<int, array{index: int, name: string, view_url: string, download_url: string}>
     */
    public function formatPhotoEntries(array $rawPhotos, string $type, ?string $publicToken, Stb $stb): array
    {
        $entries = [];
        foreach (array_values($rawPhotos) as $idx => $item) {
            if (! $this->photoEntryExists($item)) {
                continue;
            }

            $origName = is_array($item)
                ? (string) ($item['original_name'] ?? "foto-{$type}-".($idx + 1).'.jpg')
                : basename((string) $item);

            if ($publicToken !== null) {
                $viewUrl = $type === 'qc'
                    ? route('public.qc.photo', ['token' => $publicToken, 'photo' => (string) $idx])
                    : route('public.stb.photo', ['token' => $publicToken, 'photo' => (string) $idx]);
                $downloadUrl = $type === 'qc'
                    ? route('public.qc.photo', ['token' => $publicToken, 'photo' => (string) $idx, 'download' => 1])
                    : route('public.stb.photo', ['token' => $publicToken, 'photo' => (string) $idx, 'download' => 1]);
            } else {
                $viewUrl = route('qc.report.photo', ['stb' => $stb, 'photo' => (string) $idx]);
                $downloadUrl = route('qc.report.photo', ['stb' => $stb, 'photo' => (string) $idx, 'download' => 1]);
            }

            $entries[] = [
                'index' => $idx,
                'name' => $origName,
                'view_url' => $viewUrl,
                'download_url' => $downloadUrl,
            ];
        }

        return $entries;
    }

    private function photoEntryExists(mixed $item): bool
    {
        if (is_array($item)) {
            $local = $this->sanitizeLocalUploadPath($item['local_path'] ?? null);
            if ($local !== null && is_file(public_path($local))) {
                return true;
            }
            $tgId = trim((string) ($item['telegram_file_id'] ?? ($item['file_id'] ?? '')));

            return $tgId !== '';
        }

        if (is_string($item) && $item !== '') {
            $local = $this->sanitizeLocalUploadPath($item);

            return $local !== null && is_file(public_path($local));
        }

        return false;
    }

    private function sanitizeLocalUploadPath(?string $rawPath): ?string
    {
        if ($rawPath === null) {
            return null;
        }

        $clean = ltrim(str_replace('\\', '/', trim($rawPath)), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return null;
        }

        if (! str_starts_with($clean, 'uploads/')) {
            return null;
        }

        return $clean;
    }

    /**
     * Stream atau paksa unduh 1 foto bukti (dari lokal terlebih dahulu, fallback ke Telegram Cloud).
     */
    public function streamPhotoByIndex(array $rawPhotos, string $photoIndex, bool $asDownload): Response|BinaryFileResponse
    {
        if (! ctype_digit($photoIndex)) {
            abort(404, 'Foto bukti tidak ditemukan.');
        }

        $idx = (int) $photoIndex;
        $list = array_values($rawPhotos);
        if (! array_key_exists($idx, $list)) {
            abort(404, 'Foto bukti tidak ditemukan.');
        }

        $item = $list[$idx];
        $localRel = is_array($item) ? $this->sanitizeLocalUploadPath($item['local_path'] ?? null) : $this->sanitizeLocalUploadPath((string) $item);
        $rawName = is_array($item)
            ? (string) ($item['original_name'] ?? 'bukti-foto-'.($idx + 1).'.jpg')
            : basename((string) $item);
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $rawName) ?: ('bukti-foto-'.($idx + 1).'.jpg');
        $disposition = $asDownload ? 'attachment' : 'inline';

        if ($localRel !== null) {
            $absPath = public_path($localRel);
            if (is_file($absPath) && is_readable($absPath)) {
                $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION) ?: 'jpg');
                $mime = match ($ext) {
                    'png' => 'image/png',
                    'webp' => 'image/webp',
                    'gif' => 'image/gif',
                    default => 'image/jpeg',
                };
                if (! str_contains($safeName, '.')) {
                    $safeName .= '.'.$ext;
                }

                $headers = [
                    'Content-Type' => $mime,
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, no-store, max-age=0',
                ];

                if ($asDownload) {
                    return response()->download($absPath, $safeName, $headers);
                }

                return response()->file($absPath, array_merge($headers, [
                    'Content-Disposition' => 'inline; filename="'.$safeName.'"',
                ]));
            }
        }

        $tgId = is_array($item) ? trim((string) ($item['telegram_file_id'] ?? ($item['file_id'] ?? ''))) : '';
        if ($tgId !== '') {
            try {
                $stream = $this->mediaService->streamFileFromTelegram($tgId);
                $ext = strtolower(pathinfo($stream['file_path'], PATHINFO_EXTENSION) ?: 'jpg');
                $mime = match ($ext) {
                    'png' => 'image/png',
                    'webp' => 'image/webp',
                    'gif' => 'image/gif',
                    default => 'image/jpeg',
                };
                if (! str_contains($safeName, '.')) {
                    $safeName .= '.'.$ext;
                }

                return response($stream['body'], 200, [
                    'Content-Type' => $mime,
                    'Content-Disposition' => $disposition.'; filename="'.$safeName.'"',
                    'Content-Length' => (string) $stream['size'],
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, no-store, max-age=0',
                ]);
            } catch (Throwable) {
                abort(404, 'Berkas foto bukti tidak tersedia.');
            }
        }

        abort(404, 'Foto bukti tidak ditemukan.');
    }

    public function shouldCountView(\Illuminate\Http\Request $request, string $type, string $token): bool
    {
        $ua = (string) $request->userAgent();
        if ($ua === '' || preg_match('/(bot|crawl|spider|slurp|facebookexternalhit|whatsapp|telegrambot|twitterbot|linkedinbot|discordbot|slackbot|preview|curl|wget|python-requests|go-http-client|headless)/i', $ua)) {
            return false;
        }

        $sessionKey = "kdkmp_public_view_{$type}_{$token}";
        $lastTs = $request->session()->get($sessionKey);
        $nowTs = now()->getTimestamp();

        if (is_int($lastTs) && ($nowTs - $lastTs) < 900) {
            return false;
        }

        $request->session()->put($sessionKey, $nowTs);

        return true;
    }
}
