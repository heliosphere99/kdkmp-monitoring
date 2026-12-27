<?php

namespace App\Services;

use App\Models\AgrinasTransfer;
use App\Models\Sale;
use App\Models\User;
use App\Models\WaTemplate;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class AgrinasReconciliationService
{
    public const MAX_FILE_KB = 15360; // 15 MB

    public function __construct(
        private GeminiAiService $aiService,
        private HybridMediaService $mediaService,
        private DynamicConfigService $configService,
        private StbPublicReportService $reportService,
        private QrService $qrService,
    ) {}

    /**
     * Ambil daftar kanal setoran aktif dari DynamicConfigService / config/app.php.
     * Default: ['tunai'].
     *
     * @return array<int, string>
     */
    public function getEnabledChannels(): array
    {
        $raw = $this->configService->get('agrinas_reconcile_channels', config('app.agrinas_reconcile_channels', ['tunai']));
        if (is_string($raw)) {
            $list = array_map(fn ($v) => strtolower(trim($v)), explode(',', $raw));
        } elseif (is_array($raw)) {
            $list = array_map(fn ($v) => strtolower(trim((string) $v)), $raw);
        } else {
            $list = ['tunai'];
        }

        $allowed = ['tunai', 'qris', 'debit', 'split_bill'];
        $filtered = array_values(array_unique(array_filter($list, fn ($v) => in_array($v, $allowed, true))));

        return $filtered !== [] ? $filtered : ['tunai'];
    }

    /**
     * Hitung target setoran secara modular dari JSON Struk Close Shift.
     * WAJIB tidak pernah mengambil total_kas (sudah termasuk saldo_awal).
     *
     * @param  array<string, mixed>  $parsedShift
     * @param  array<int, string>  $enabledMethods
     */
    public function resolveDepositTarget(array $parsedShift, array $enabledMethods = ['tunai']): float
    {
        $methods = $enabledMethods !== [] ? $enabledMethods : ['tunai'];
        $fieldMap = [
            'tunai' => 'total_tunai',
            'qris' => 'total_qris',
            'debit' => 'total_debit',
            'split_bill' => 'split_bill',
        ];

        $total = 0.0;
        foreach ($methods as $method) {
            $key = $fieldMap[strtolower(trim($method))] ?? null;
            if ($key === null) {
                continue;
            }
            $total += $this->toNumber($parsedShift[$key] ?? 0);
        }

        return round($total, 2);
    }

    /**
     * Hitung penjualan Agrinas di database berdasarkan rentang shift_mulai..shift_akhir
     * atau fallback ke DATE(tanggal_transaksi) = $fallbackDate.
     *
     * @param  array<int, string>  $enabledMethods
     * @return array{amount: float, trx_count: int, mode: string, label: string, start: ?string, end: ?string}
     */
    public function computeDbSalesAmount(
        ?string $shiftStart,
        ?string $shiftEnd,
        ?string $fallbackDate,
        array $enabledMethods = ['tunai']
    ): array {
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $methods = array_map('strtolower', $enabledMethods !== [] ? $enabledMethods : ['tunai']);
        $includeNonTunai = count(array_intersect($methods, ['qris', 'debit', 'split_bill'])) > 0;
        $includeTunai = in_array('tunai', $methods, true);

        $query = Sale::query()->where('total_agrinas', '>', 0);

        if ($includeTunai && ! $includeNonTunai) {
            $query->where('tipe_pembayaran', 'tunai');
        } elseif (! $includeTunai && $includeNonTunai) {
            $query->where('tipe_pembayaran', 'non_tunai');
        }

        $parsedStart = $this->parseDateTimeSafe($shiftStart, $tz);
        $parsedEnd = $this->parseDateTimeSafe($shiftEnd, $tz);

        if ($parsedStart && $parsedEnd && $parsedEnd->greaterThanOrEqualTo($parsedStart)) {
            $query->whereBetween('tanggal_transaksi', [
                $parsedStart->copy()->format('Y-m-d H:i:s'),
                $parsedEnd->copy()->format('Y-m-d H:i:s'),
            ]);
            $mode = 'shift_range';
            $label = 'Rentang Shift '.$parsedStart->format('d/m/Y H:i').' — '.$parsedEnd->format('d/m/Y H:i').' '.kdkmp_tz_label();
            $startStr = $parsedStart->format('Y-m-d H:i');
            $endStr = $parsedEnd->format('Y-m-d H:i');
        } elseif ($fallbackDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fallbackDate)) {
            $query->whereDate('tanggal_transaksi', $fallbackDate);
            $mode = 'daily_date';
            $label = 'Penjualan Tanggal '.format_tanggal_id($fallbackDate);
            $startStr = $fallbackDate.' 00:00';
            $endStr = $fallbackDate.' 23:59';
        } else {
            return [
                'amount' => 0.0,
                'trx_count' => 0,
                'mode' => 'none',
                'label' => 'Acuan tanggal/shift belum tersedia',
                'start' => null,
                'end' => null,
            ];
        }

        $rows = $query->get(['id', 'total_agrinas']);

        return [
            'amount' => round((float) $rows->sum('total_agrinas'), 2),
            'trx_count' => $rows->count(),
            'mode' => $mode,
            'label' => $label,
            'start' => $startStr,
            'end' => $endStr,
        ];
    }

    /**
     * Ekstraksi & Rekonsiliasi 3-Arah (DB vs Struk Close Shift vs SS Bukti Transfer).
     * Tidak pernah melempar HTTP 500 — error AI dikembalikan dengan status 'error'.
     *
     * @param  array<int, string>|null  $enabledMethodsOverride
     * @return array<string, mixed>
     */
    public function verifyDocuments(
        UploadedFile $closeShiftFile,
        UploadedFile $transferFile,
        ?string $fallbackDate,
        User $actor,
        ?array $enabledMethodsOverride = null
    ): array {
        $enabledMethods = $enabledMethodsOverride ?? $this->getEnabledChannels();

        $promptShift = <<<'PROMPT'
Ekstrak data dari dokumen STRUK CLOSE SHIFT kasir berikut secara akurat.
Kembalikan HANYA JSON murni tanpa penjelasan tambahan dengan struktur tepat:
{
  "shift_nama": "kdkmp_...",
  "shift_mulai": "YYYY-MM-DD HH:mm",
  "shift_akhir": "YYYY-MM-DD HH:mm",
  "jumlah_transaksi": 0,
  "saldo_awal": 0,
  "total_omset": 0,
  "total_tunai": 0,
  "total_debit": 0,
  "split_bill": 0,
  "total_qris": 0,
  "total_kas": 0,
  "nominal_kas": 0,
  "selisih": 0
}
Aturan ketat:
- Semua nominal berupa angka murni (integer/float tanpa "Rp", titik pemisah ribuan, atau koma).
- JANGAN menyamakan total_tunai dengan total_kas apabila terdapat saldo_awal (total_kas = saldo_awal + total_tunai).
- Jika suatu field tidak tercantum, isi 0 untuk angka atau "" untuk teks.
PROMPT;

        $promptTransfer = <<<'PROMPT'
Ekstrak data dari dokumen / tangkapan layar (screenshot) BUKTI TRANSFER bank berikut secara akurat.
Kembalikan HANYA JSON murni tanpa penjelasan tambahan dengan struktur tepat:
{
  "nominal_transfer": 0,
  "bank_tujuan": "",
  "nomor_rekening_tujuan": "",
  "nama_penerima": "",
  "tanggal_jam_transfer": "YYYY-MM-DD HH:mm",
  "nomor_referensi": ""
}
Aturan ketat:
- nominal_transfer berupa angka murni tanpa "Rp", titik pemisah ribuan, atau teks.
- Jangan sertakan biaya admin bank jika terpisah dari nominal transfer utama.
- Jika field tidak tercantum, isi 0 untuk angka atau "" untuk teks.
PROMPT;

        try {
            $shiftRes = $this->aiService->analyzeDocumentsWithJsonPrompt([$closeShiftFile], $promptShift, $actor, ['maxOutputTokens' => 2048]);
            $transferRes = $this->aiService->analyzeDocumentsWithJsonPrompt([$transferFile], $promptTransfer, $actor, ['maxOutputTokens' => 2048]);

            $parsedShift = $this->normalizeShiftData((array) ($shiftRes['data'] ?? []));
            $parsedTransfer = $this->normalizeTransferData((array) ($transferRes['data'] ?? []));

            $closeShiftTarget = $this->resolveDepositTarget($parsedShift, $enabledMethods);
            $transferAmount = round((float) $parsedTransfer['nominal_transfer'], 2);

            $dbInfo = $this->computeDbSalesAmount(
                $parsedShift['shift_mulai'] ?: null,
                $parsedShift['shift_akhir'] ?: null,
                $fallbackDate,
                $enabledMethods
            );
            $dbAmount = round((float) $dbInfo['amount'], 2);

            $diffDbShift = round($dbAmount - $closeShiftTarget, 2);
            $diffShiftTransfer = round($closeShiftTarget - $transferAmount, 2);
            $diffDbTransfer = round($dbAmount - $transferAmount, 2);

            $isMatched = abs($diffDbShift) < 0.01 && abs($diffShiftTransfer) < 0.01 && abs($diffDbTransfer) < 0.01 && $transferAmount > 0;
            $status = $isMatched ? 'matched' : 'mismatch';

            $warnings = [];
            if (abs((float) $parsedShift['selisih']) >= 0.01) {
                $warnings[] = 'Terdapat selisih kas sebesar '.rupiah($parsedShift['selisih']).' pada Struk Close Shift. Harap periksa kembali fisik laci kasir.';
            }

            $mismatches = [];
            if (! $isMatched) {
                if (abs($diffDbShift) >= 0.01) {
                    $mismatches[] = 'Penjualan DB ('.rupiah($dbAmount).') ≠ Target Struk Close Shift ('.rupiah($closeShiftTarget).') [Selisih '.rupiah(abs($diffDbShift)).']';
                }
                if (abs($diffShiftTransfer) >= 0.01) {
                    $mismatches[] = 'Target Struk Close Shift ('.rupiah($closeShiftTarget).') ≠ Nominal Transfer ('.rupiah($transferAmount).') [Selisih '.rupiah(abs($diffShiftTransfer)).']';
                }
                if (abs($diffDbTransfer) >= 0.01 && abs($diffDbShift) < 0.01 && abs($diffShiftTransfer) < 0.01) {
                    $mismatches[] = 'Penjualan DB ('.rupiah($dbAmount).') ≠ Nominal Transfer ('.rupiah($transferAmount).')';
                }
                if ($transferAmount <= 0) {
                    $mismatches[] = 'Nominal transfer pada bukti transfer terbaca Rp 0 atau tidak ditemukan.';
                }
            }

            $summaryMessage = $isMatched
                ? 'COCOK — Penjualan DB, Target Struk Close Shift, dan Nominal Transfer sama persis ('.rupiah($transferAmount).'). Siap divalidasi & dikirim.'
                : 'TIDAK COCOK — '.implode(' | ', $mismatches);

            return [
                'ok' => true,
                'status' => $status,
                'message' => $summaryMessage,
                'enabled_channels' => $enabledMethods,
                'db_info' => $dbInfo,
                'amounts' => [
                    'db_amount' => $dbAmount,
                    'close_shift_amount' => $closeShiftTarget,
                    'transfer_amount' => $transferAmount,
                    'diff_db_shift' => $diffDbShift,
                    'diff_shift_transfer' => $diffShiftTransfer,
                    'diff_db_transfer' => $diffDbTransfer,
                ],
                'parsed_shift' => $parsedShift,
                'parsed_transfer' => $parsedTransfer,
                'warnings' => $warnings,
                'mismatches' => $mismatches,
                'models_used' => [
                    'shift' => $shiftRes['model'] ?? null,
                    'transfer' => $transferRes['model'] ?? null,
                ],
                'verified_at' => now()->toIso8601String(),
            ];
        } catch (Throwable $e) {
            $safeMsg = $this->aiService->sanitizeErrorMessage($e->getMessage());

            return [
                'ok' => false,
                'status' => 'error',
                'message' => 'Gagal menganalisis dokumen via AI: '.$safeMsg,
                'enabled_channels' => $enabledMethods,
                'db_info' => $this->computeDbSalesAmount(null, null, $fallbackDate, $enabledMethods),
                'amounts' => [
                    'db_amount' => null,
                    'close_shift_amount' => null,
                    'transfer_amount' => null,
                ],
                'parsed_shift' => null,
                'parsed_transfer' => null,
                'warnings' => [],
                'mismatches' => [],
                'verified_at' => now()->toIso8601String(),
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizeShiftData(array $raw): array
    {
        return [
            'shift_nama' => trim((string) ($raw['shift_nama'] ?? '')),
            'shift_mulai' => trim((string) ($raw['shift_mulai'] ?? '')),
            'shift_akhir' => trim((string) ($raw['shift_akhir'] ?? '')),
            'jumlah_transaksi' => (int) round($this->toNumber($raw['jumlah_transaksi'] ?? 0)),
            'saldo_awal' => round($this->toNumber($raw['saldo_awal'] ?? 0), 2),
            'total_omset' => round($this->toNumber($raw['total_omset'] ?? 0), 2),
            'total_tunai' => round($this->toNumber($raw['total_tunai'] ?? 0), 2),
            'total_debit' => round($this->toNumber($raw['total_debit'] ?? 0), 2),
            'split_bill' => round($this->toNumber($raw['split_bill'] ?? 0), 2),
            'total_qris' => round($this->toNumber($raw['total_qris'] ?? 0), 2),
            'total_kas' => round($this->toNumber($raw['total_kas'] ?? 0), 2),
            'nominal_kas' => round($this->toNumber($raw['nominal_kas'] ?? 0), 2),
            'selisih' => round($this->toNumber($raw['selisih'] ?? 0), 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizeTransferData(array $raw): array
    {
        return [
            'nominal_transfer' => round($this->toNumber($raw['nominal_transfer'] ?? 0), 2),
            'bank_tujuan' => trim((string) ($raw['bank_tujuan'] ?? '')),
            'nomor_rekening_tujuan' => trim((string) ($raw['nomor_rekening_tujuan'] ?? '')),
            'nama_penerima' => trim((string) ($raw['nama_penerima'] ?? '')),
            'tanggal_jam_transfer' => trim((string) ($raw['tanggal_jam_transfer'] ?? '')),
            'nomor_referensi' => trim((string) ($raw['nomor_referensi'] ?? '')),
        ];
    }

    private function toNumber(mixed $val): float
    {
        if (is_int($val) || is_float($val)) {
            return (float) $val;
        }
        $str = trim((string) $val);
        if ($str === '') {
            return 0.0;
        }
        $negative = str_starts_with($str, '-');
        $cleaned = preg_replace('/[^0-9.,]/', '', $str) ?: '0';
        if (str_contains($cleaned, '.') && str_contains($cleaned, ',')) {
            $cleaned = str_replace('.', '', $cleaned);
            $cleaned = str_replace(',', '.', $cleaned);
        } elseif (substr_count($cleaned, '.') > 1 || preg_match('/^\d{1,3}\.\d{3}$/', $cleaned)) {
            $cleaned = str_replace('.', '', $cleaned);
        } elseif (str_contains($cleaned, ',')) {
            $cleaned = str_replace(',', '.', $cleaned);
        }

        $num = (float) $cleaned;

        return $negative ? -$num : $num;
    }

    private function parseDateTimeSafe(?string $raw, string $tz): ?Carbon
    {
        $clean = trim((string) $raw);
        if ($clean === '') {
            return null;
        }
        try {
            return Carbon::parse($clean, $tz);
        } catch (Throwable) {
            return null;
        }
    }

    public function generateNextNomorSetoran(?string $dateStr = null): string
    {
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $datePart = $dateStr && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)
            ? str_replace('-', '', $dateStr)
            : now($tz)->format('Ymd');
        $prefix = "STR-AGR-{$datePart}-";
        $seq = AgrinasTransfer::where('nomor_setoran', 'like', $prefix.'%')->count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (AgrinasTransfer::where('nomor_setoran', $candidate)->exists());

        return $candidate;
    }

    /**
     * Baca metadata file upload SEBELUM dipindahkan/dikompresi/dikirim ke HybridMediaService
     * agar tidak melempar InvalidArgumentException ketika file temp (/tmp/php...) sudah berpindah.
     *
     * @return array{original_name: string, extension: string, mime_type: string, file_size: int}
     */
    private function extractUploadedFileMeta(UploadedFile $file): array
    {
        $originalName = (string) ($file->getClientOriginalName() ?: 'lampiran');
        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: pathinfo($originalName, PATHINFO_EXTENSION) ?: 'bin'));

        $mime = '';
        try {
            $mime = strtolower(trim((string) ($file->getMimeType() ?: '')));
        } catch (Throwable) {
            $mime = '';
        }
        if ($mime === '') {
            try {
                $mime = strtolower(trim((string) ($file->getClientMimeType() ?: '')));
            } catch (Throwable) {
                $mime = '';
            }
        }
        if ($mime === '') {
            $mime = match ($ext) {
                'pdf' => 'application/pdf',
                'png' => 'image/png',
                'webp' => 'image/webp',
                'jpg', 'jpeg' => 'image/jpeg',
                default => 'application/octet-stream',
            };
        }

        $size = 0;
        try {
            $size = max(0, (int) ($file->getSize() ?: 0));
        } catch (Throwable) {
            $size = 0;
        }

        return [
            'original_name' => $originalName,
            'extension' => $ext,
            'mime_type' => $mime,
            'file_size' => $size,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function storeMainDocument(UploadedFile $file, string $docType, string $captionPrefix): array
    {
        $fileInfo = $this->extractUploadedFileMeta($file);
        $meta = $this->mediaService->storeUploadedFile($file, 'setoran-agrinas', $captionPrefix, true);

        return array_merge($meta, [
            'doc_type' => $docType,
            'original_name' => $meta['original_name'] ?: $fileInfo['original_name'],
            'file_size' => (int) (($meta['file_size'] ?? 0) ?: $fileInfo['file_size']),
            'mime_type' => $fileInfo['mime_type'],
            'extension' => $fileInfo['extension'],
            'uploaded_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Simpan lampiran pelengkap bebas (tanpa batas 5 file).
     *
     * @param  array<int, UploadedFile>  $files
     * @return array<int, array<string, mixed>>
     */
    public function storeExtraAttachments(array $files, string $captionPrefix): array
    {
        $out = [];
        foreach (array_values($files) as $idx => $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $fileInfo = $this->extractUploadedFileMeta($file);
            $meta = $this->mediaService->storeUploadedFile($file, 'setoran-agrinas-extra', $captionPrefix.' (Lampiran #'.($idx + 1).')', true);
            $out[] = array_merge($meta, [
                'doc_type' => 'lampiran_pelengkap',
                'original_name' => $meta['original_name'] ?: $fileInfo['original_name'],
                'file_size' => (int) (($meta['file_size'] ?? 0) ?: $fileInfo['file_size']),
                'mime_type' => $fileInfo['mime_type'],
                'extension' => $fileInfo['extension'],
                'uploaded_at' => now()->toIso8601String(),
            ]);
        }

        return $out;
    }

    public function getPhpUploadLimitsInfo(): array
    {
        $uploadMax = (string) ini_get('upload_max_filesize');
        $postMax = (string) ini_get('post_max_size');

        return [
            'upload_max_filesize' => $uploadMax,
            'post_max_size' => $postMax,
            'max_bytes_label' => 'Maks. 15 MB per file (Batas server PHP: upload '.$uploadMax.', post '.$postMax.')',
        ];
    }

    public function ensurePublicToken(AgrinasTransfer $transfer, int $defaultDays = 7): AgrinasTransfer
    {
        if ($transfer->getShareToken() !== null) {
            return $transfer;
        }

        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        do {
            $token = (string) Str::uuid();
        } while (AgrinasTransfer::where('public_token', $token)->exists());

        $transfer->forceFill([
            'public_token' => $token,
            'public_token_expires_at' => now($tz)->addDays($defaultDays),
            'share_duration_days' => $defaultDays,
            'share_show_notes' => true,
            'share_logo_mode' => 'both',
        ])->save();

        return $transfer->fresh();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function updateShareSettings(AgrinasTransfer $transfer, array $validated, string $action = 'save'): AgrinasTransfer
    {
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $preset = (string) ($validated['expiry_preset'] ?? '7');
        $expiresAt = null;
        $durationDays = null;

        if (in_array($preset, ['1', '3', '7', '30'], true)) {
            $durationDays = (int) $preset;
            $expiresAt = now($tz)->addDays($durationDays);
        } elseif ($preset === 'custom_days') {
            $durationDays = max(1, min(3650, (int) ($validated['custom_days'] ?? 7)));
            $expiresAt = now($tz)->addDays($durationDays);
        } elseif ($preset === 'custom_date') {
            $expiresAt = Carbon::parse((string) $validated['custom_expires_at'], $tz);
            $durationDays = null;
        }

        $currentToken = $transfer->getShareToken();
        $shouldResetStats = $action === 'regenerate' || $currentToken === null;

        $payload = [
            'public_token_expires_at' => $expiresAt,
            'share_duration_days' => $durationDays,
            'share_show_notes' => (bool) ($validated['show_notes'] ?? true),
            'share_logo_mode' => in_array($validated['logo_mode'] ?? 'both', ['logo_1', 'logo_2', 'both'], true)
                ? (string) $validated['logo_mode']
                : 'both',
        ];

        if ($shouldResetStats) {
            do {
                $token = (string) Str::uuid();
            } while (AgrinasTransfer::where('public_token', $token)->exists());

            $payload['public_token'] = $token;
            $payload['share_views_count'] = 0;
            $payload['share_last_viewed_at'] = null;
        }

        $transfer->forceFill($payload)->save();

        return $transfer->fresh();
    }

    public function revokeShareLink(AgrinasTransfer $transfer): AgrinasTransfer
    {
        $transfer->forceFill([
            'public_token' => null,
            'public_token_expires_at' => null,
            'share_duration_days' => null,
        ])->save();

        return $transfer->fresh();
    }

    /**
     * @return array<string, string>
     */
    public function buildWaVars(AgrinasTransfer $transfer): array
    {
        $transfer->loadMissing(['shiftReconciliation', 'creator', 'validator']);
        $meta = $transfer->shareMetadata();
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $geraiName = trim((string) $this->configService->get('gerai_name', 'KDKMP')) ?: 'KDKMP';
        $alamatGerai = kdkmp_alamat_lengkap() ?: trim((string) $this->configService->get('alamat_gerai', '-'));
        $teleponWa = trim((string) $this->configService->get('telepon_wa', '-')) ?: '-';

        $shiftInfo = $this->resolveShiftInfoLabel($transfer);
        $bankInfo = $transfer->displayBankName().' — '.$transfer->displayAccountNumber().' (a.n. '.$transfer->displayAccountHolder().')';
        $tglTransferStr = $transfer->tanggal_transfer
            ? format_tanggal_id($transfer->tanggal_transfer).' '.$transfer->tanggal_transfer->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
            : '-';

        $appName = trim((string) $this->configService->get('app_name', config('app.name', 'KDKMP Monitoring'))) ?: 'KDKMP Monitoring';

        return [
            '{NAMA_KDKMP}' => $geraiName,
            '{ALAMAT_KDKMP}' => $alamatGerai,
            '{TELEPON_WA}' => $teleponWa,
            '{NOMOR_SETORAN}' => $transfer->displayNomorSetoran(),
            '{TANGGAL_SETORAN}' => $tglTransferStr,
            '{SHIFT_INFO}' => $shiftInfo,
            '{BANK_TUJUAN}' => $bankInfo,
            '{NOMINAL_PENJUALAN}' => rupiah($transfer->nominal),
            '{STATUS_REKONSILIASI_AI}' => $transfer->aiStatusLabel(),
            '{JUMLAH_LAMPIRAN}' => $transfer->totalAttachmentCount().' file',
            '{LINK_PUBLIK}' => (string) ($meta['url'] ?? '(Link publik belum diaktifkan)'),
            '{MASA_BERLAKU_LINK}' => (string) ($meta['expiry_sentence'] ?? 'Link belum aktif.'),
            '{NAMA_APLIKASI}' => $appName,
            '{VERSI_APLIKASI}' => 'v'.kdkmp_app_version(),
            '{APLIKASI_BRANDING}' => kdkmp_app_branding(),
        ];
    }

    public function buildWaMessage(AgrinasTransfer $transfer): string
    {
        $vars = $this->buildWaVars($transfer);

        try {
            if (Schema::hasTable('wa_templates')) {
                $tpl = WaTemplate::where('is_active', true)->where('kode', 'setoran-agrinas-link-publik')->first();
                if ($tpl && trim((string) $tpl->isi_template) !== '') {
                    return strtr((string) $tpl->isi_template, $vars);
                }
            }
        } catch (Throwable) {
        }

        return implode("\n", [
            '*BUKTI SETORAN PENJUALAN AGRINAS*',
            $vars['{NAMA_KDKMP}'],
            '',
            "No. Setoran: *{$vars['{NOMOR_SETORAN}']}*",
            "Tanggal Setoran: {$vars['{TANGGAL_SETORAN}']}",
            "Acuan Shift / Hari: {$vars['{SHIFT_INFO}']}",
            "Rekening Tujuan: {$vars['{BANK_TUJUAN}']}",
            "Nominal Penjualan: *{$vars['{NOMINAL_PENJUALAN}']}*",
            "Status Rekonsiliasi AI: {$vars['{STATUS_REKONSILIASI_AI}']}",
            "Lampiran Dokumen: {$vars['{JUMLAH_LAMPIRAN}']}",
            '',
            'Silakan buka bukti lengkap melalui tautan resmi berikut:',
            $vars['{LINK_PUBLIK}'],
            '',
            '⏳ '.$vars['{MASA_BERLAKU_LINK}'],
            '— Dikirim melalui '.$vars['{APLIKASI_BRANDING}'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function shareModalPayload(AgrinasTransfer $transfer): array
    {
        $meta = $transfer->shareMetadata();
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');

        $presetDefault = '7';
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
            'stb_id' => $transfer->id,
            'no_stb' => $transfer->displayNomorSetoran(),
            'supplier' => $transfer->displayBankName().' • '.rupiah($transfer->nominal),
            'supplier_wa' => '',
            'tanggal_terima' => $transfer->tanggal_transfer
                ? format_tanggal_id($transfer->tanggal_transfer).' '.$transfer->tanggal_transfer->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
                : '-',
            'save_url' => route('penjualan.agrinas.share.save', $transfer),
            'revoke_url' => route('penjualan.agrinas.share.revoke', $transfer),
            'preset_default' => $presetDefault,
            'custom_days_default' => $meta['duration_days'] ?: 7,
            'wa_text' => $meta['has_token'] ? $this->buildWaMessage($transfer) : '',
            'wa_vars' => $meta['has_token'] ? $this->buildWaVars($transfer) : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildReport(AgrinasTransfer $transfer, ?string $publicToken = null): array
    {
        $transfer->loadMissing(['creator', 'verifier', 'validator', 'shiftReconciliation', 'bankAccount']);
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $isPublic = $publicToken !== null;

        $logoMode = $isPublic ? (string) ($transfer->share_logo_mode ?? 'both') : 'both';
        $shareLogos = $this->configService->resolveShareLogos($logoMode);
        $shareMeta = $isPublic ? $transfer->shareMetadata() : null;

        $docs = $this->formatDocumentLinks($transfer, $publicToken);
        $shiftInfo = $this->resolveShiftInfoLabel($transfer);

        $geraiName = trim((string) $this->configService->get('gerai_name', 'KDKMP')) ?: 'KDKMP';
        $geraiAlamat = kdkmp_alamat_lengkap() ?: trim((string) $this->configService->get('alamat_gerai', '-'));
        $geraiWa = trim((string) $this->configService->get('telepon_wa', '-')) ?: '-';

        $qrTarget = $isPublic
            ? route('public.agrinas-deposit.show', ['token' => $publicToken])
            : 'SETORAN-AGRINAS|'.$transfer->displayNomorSetoran().'|'.$transfer->nominal;

        return array_merge($this->configService->kopSuratWebData(), [
            'settings' => $this->configService->all(),
            'transfer' => $transfer,
            'isPublic' => $isPublic,
            'showNotes' => $isPublic ? (bool) ($transfer->share_show_notes ?? true) : true,
            'shareLogos' => $shareLogos,
            'shareMeta' => $shareMeta,
            'docs' => $docs,
            'shiftInfo' => $shiftInfo,
            'geraiName' => $geraiName,
            'geraiAlamat' => $geraiAlamat,
            'geraiWa' => $geraiWa,
            'aiRaw' => (array) ($transfer->ai_raw_result ?? []),
            'qrUri' => $this->qrService->toDataUri($qrTarget, 4),
            'printedAt' => format_tanggal_id(now($tz), true),
            'appBranding' => kdkmp_app_branding(),
            'tanggalTransferStr' => $transfer->tanggal_transfer
                ? format_tanggal_id($transfer->tanggal_transfer).' '.$transfer->tanggal_transfer->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
                : '-',
            'pdfUrl' => $isPublic
                ? route('public.agrinas-deposit.pdf', ['token' => $publicToken])
                : route('penjualan.agrinas.deposit.pdf', $transfer),
            'publicUrl' => $isPublic
                ? route('public.agrinas-deposit.show', ['token' => $publicToken])
                : null,
        ]);
    }

    /**
     * @return array{struk: ?array, bukti: ?array, extras: array<int, array>, legacy: array<int, array>}
     */
    public function formatDocumentLinks(AgrinasTransfer $transfer, ?string $publicToken): array
    {
        $makeEntry = function (mixed $item, string $key, string $defaultName) use ($transfer, $publicToken): ?array {
            if (! is_array($item)) {
                if (is_string($item) && trim($item) !== '') {
                    $item = ['local_path' => $item, 'original_name' => basename($item)];
                } else {
                    return null;
                }
            }
            $local = ltrim(str_replace('\\', '/', trim((string) ($item['local_path'] ?? ''))), '/');
            $tgId = trim((string) ($item['telegram_file_id'] ?? ($item['file_id'] ?? '')));
            if (($local === '' || ! is_file(public_path($local))) && $tgId === '') {
                return null;
            }
            $origName = (string) ($item['original_name'] ?? $defaultName);
            $ext = strtolower((string) ($item['extension'] ?? pathinfo($origName, PATHINFO_EXTENSION)));
            $isPdf = $ext === 'pdf' || strtolower((string) ($item['mime_type'] ?? '')) === 'application/pdf';

            if ($publicToken !== null) {
                $viewUrl = route('public.agrinas-deposit.file', ['token' => $publicToken, 'docKey' => $key]);
                $downloadUrl = route('public.agrinas-deposit.file', ['token' => $publicToken, 'docKey' => $key, 'download' => 1]);
            } else {
                $viewUrl = route('penjualan.agrinas.file', ['transfer' => $transfer, 'docKey' => $key]);
                $downloadUrl = route('penjualan.agrinas.file', ['transfer' => $transfer, 'docKey' => $key, 'download' => 1]);
            }

            return [
                'key' => $key,
                'name' => $origName,
                'is_pdf' => $isPdf,
                'file_size' => (int) ($item['file_size'] ?? 0),
                'view_url' => $viewUrl,
                'download_url' => $downloadUrl,
            ];
        };

        $extras = [];
        foreach (array_values((array) ($transfer->extra_attachments ?? [])) as $i => $ex) {
            $e = $makeEntry($ex, 'extra-'.$i, 'lampiran-'.($i + 1));
            if ($e !== null) {
                $extras[] = $e;
            }
        }

        $legacy = [];
        foreach (array_values((array) ($transfer->photos ?? [])) as $i => $ph) {
            $e = $makeEntry($ph, 'legacy-'.$i, 'resi-'.($i + 1).'.jpg');
            if ($e !== null) {
                $legacy[] = $e;
            }
        }

        return [
            'struk' => $makeEntry($transfer->struk_close_shift_doc, 'struk', 'struk-close-shift'),
            'bukti' => $makeEntry($transfer->bukti_transfer_doc, 'bukti', 'bukti-transfer'),
            'extras' => $extras,
            'legacy' => $legacy,
        ];
    }

    public function streamDocument(AgrinasTransfer $transfer, string $docKey, bool $asDownload): Response|BinaryFileResponse
    {
        $item = null;
        if ($docKey === 'struk') {
            $item = $transfer->struk_close_shift_doc;
        } elseif ($docKey === 'bukti') {
            $item = $transfer->bukti_transfer_doc;
        } elseif (preg_match('/^extra-(\d+)$/', $docKey, $m)) {
            $list = array_values((array) ($transfer->extra_attachments ?? []));
            $item = $list[(int) $m[1]] ?? null;
        } elseif (preg_match('/^legacy-(\d+)$/', $docKey, $m)) {
            $list = array_values((array) ($transfer->photos ?? []));
            $item = $list[(int) $m[1]] ?? null;
        }

        if (! $item) {
            abort(404, 'Dokumen setoran tidak ditemukan.');
        }

        $arr = is_array($item) ? $item : ['local_path' => (string) $item, 'original_name' => basename((string) $item)];
        $localRel = ltrim(str_replace('\\', '/', trim((string) ($arr['local_path'] ?? ''))), '/');
        $rawName = (string) ($arr['original_name'] ?? 'dokumen-setoran');
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $rawName) ?: 'dokumen-setoran';
        $disposition = $asDownload ? 'attachment' : 'inline';

        $detectMime = static function (string $filename): string {
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION) ?: 'jpg');

            return match ($ext) {
                'pdf' => 'application/pdf',
                'png' => 'image/png',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                default => 'image/jpeg',
            };
        };

        if ($localRel !== '' && ! str_contains($localRel, '..') && str_starts_with($localRel, 'uploads/')) {
            $abs = public_path($localRel);
            if (is_file($abs) && is_readable($abs)) {
                $mime = $detectMime($abs);
                $headers = [
                    'Content-Type' => $mime,
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, no-store, max-age=0',
                ];
                if ($asDownload) {
                    return response()->download($abs, $safeName, $headers);
                }

                return response()->file($abs, array_merge($headers, [
                    'Content-Disposition' => 'inline; filename="'.$safeName.'"',
                ]));
            }
        }

        $tgId = trim((string) ($arr['telegram_file_id'] ?? ($arr['file_id'] ?? '')));
        if ($tgId !== '') {
            try {
                $stream = $this->mediaService->streamFileFromTelegram($tgId);
                $mime = $detectMime($stream['file_path'] ?: $safeName);

                return response($stream['body'], 200, [
                    'Content-Type' => $mime,
                    'Content-Disposition' => $disposition.'; filename="'.$safeName.'"',
                    'Content-Length' => (string) $stream['size'],
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, no-store, max-age=0',
                ]);
            } catch (Throwable) {
                abort(404, 'Berkas tidak tersedia di Telegram Cloud.');
            }
        }

        abort(404, 'Dokumen setoran tidak tersedia.');
    }

    private function resolveShiftInfoLabel(AgrinasTransfer $transfer): string
    {
        $shift = $transfer->ai_raw_result['parsed_shift'] ?? null;
        if (is_array($shift) && (! empty($shift['shift_nama']) || ! empty($shift['shift_mulai']))) {
            $name = trim((string) ($shift['shift_nama'] ?? ''));
            $mulai = trim((string) ($shift['shift_mulai'] ?? ''));
            $akhir = trim((string) ($shift['shift_akhir'] ?? ''));

            return trim(($name !== '' ? $name.' ' : '').($mulai !== '' ? "({$mulai}".($akhir !== '' ? " s/d {$akhir}" : '').')' : ''));
        }

        if ($transfer->tanggal_shift) {
            return 'Penjualan Tanggal '.format_tanggal_id($transfer->tanggal_shift);
        }

        if ($transfer->shiftReconciliation) {
            return format_tanggal_id($transfer->shiftReconciliation->tanggal).' — '.$transfer->shiftReconciliation->shift_nama;
        }

        return 'Setoran Umum';
    }
}
