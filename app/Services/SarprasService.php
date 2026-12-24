<?php

namespace App\Services;

use App\Models\ExpenseCategory;
use App\Models\OperationalExpense;
use App\Models\SarprasAsset;
use App\Models\SarprasFuelLog;
use App\Models\SarprasHandover;
use App\Models\SarprasHandoverItem;
use App\Models\SarprasIncident;
use App\Models\UtilityAccount;
use App\Models\UtilityLog;
use App\Models\WaTemplate;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SarprasService
{
    public function __construct(
        private DynamicConfigService $configService,
        private StbPublicReportService $reportService,
        private QrService $qrService,
    ) {}

    public function fmtNum(float|int|string|null $val, int $decimals = 2): string
    {
        $num = (float) ($val ?? 0);
        if (abs($num) < 0.0001) {
            return '0';
        }

        return rtrim(rtrim(number_format($num, $decimals, ',', '.'), '0'), ',');
    }

    public function generateNextAssetCode(): string
    {
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $year = now($tz)->format('Y');
        $prefix = "SRP-{$year}-";
        $seq = SarprasAsset::where('kode_aset', 'like', $prefix.'%')->count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (SarprasAsset::where('kode_aset', $candidate)->exists());

        return $candidate;
    }

    public function generateNextIncidentCode(): string
    {
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $datePart = now($tz)->format('Ymd');
        $prefix = "KJD-{$datePart}-";
        $seq = SarprasIncident::where('kode_laporan', 'like', $prefix.'%')->count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (SarprasIncident::where('kode_laporan', $candidate)->exists());

        return $candidate;
    }

    public function generateNextHandoverNumber(?string $dateStr = null): string
    {
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $datePart = $dateStr && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)
            ? str_replace('-', '', $dateStr)
            : now($tz)->format('Ymd');
        $prefix = "BAST-SRP-{$datePart}-";
        $seq = SarprasHandover::where('nomor_dokumen', 'like', $prefix.'%')->count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (SarprasHandover::where('nomor_dokumen', $candidate)->exists());

        return $candidate;
    }

    /**
     * Sinkronisasi 2 arah Tab 3 (Utilitas) -> tabel operational_expenses (/operasional).
     */
    public function syncUtilityLogToExpense(UtilityLog $log, int $actorId, string $actorName): OperationalExpense
    {
        $log->loadMissing('account', 'creator');
        $account = $log->account;

        $category = ExpenseCategory::firstOrCreate(
            ['nama' => 'Listrik, Air & Internet'],
            ['is_active' => true]
        );

        $isVoucher = $log->sumber_biaya === 'voucher_bantuan';
        $sumberDana = $isVoucher ? 'voucher_bantuan' : 'kas_gerai';
        $nominal = $isVoucher
            ? 0.0
            : round((float) $log->nominal_bayar + (float) $log->biaya_admin, 2);

        $idPel = $account?->nomor_pelanggan_atau_meter ?: '-';
        $accName = $account?->nama_akun ?? 'Akun Utilitas';

        $typeTag = match ($account?->utility_type) {
            'listrik_prabayar', 'listrik_pascabayar' => 'PLN',
            'wifi_internet' => 'Wi-Fi',
            'air_pdam' => 'PDAM',
            'air_sumur_listrik' => 'Air Sumur',
            default => 'Utilitas',
        };

        if ($isVoucher) {
            $nilaiVoucherRp = rupiah((float) ($log->nominal_nilai_voucher ?? 0));
            $pemberi = $log->pemberi_voucher ?: 'Bantuan/Mitra';
            $detailBag = [];
            if ($log->jumlah_kwh !== null && (float) $log->jumlah_kwh > 0) {
                $detailBag[] = $this->fmtNum($log->jumlah_kwh).' kWh';
            }
            if ($log->kode_voucher_atau_paket) {
                $detailBag[] = $log->kode_voucher_atau_paket;
            }
            if ($log->periode_bulan) {
                $detailBag[] = 'Periode '.$log->periode_bulan;
            }
            $extraStr = $detailBag !== [] ? implode(' • ', $detailBag).' ' : '';
            $ket = "[Utilitas - Voucher/Bantuan] {$accName} (ID: {$idPel}) — Voucher {$nilaiVoucherRp} dari {$pemberi} | {$extraStr}(Kas Keluar: Rp 0)";
        } else {
            $parts = [];
            if ($account?->utility_type === 'listrik_prabayar') {
                $kwhStr = $log->jumlah_kwh !== null ? $this->fmtNum($log->jumlah_kwh).' kWh' : 'Token';
                $parts[] = "Beli Token {$kwhStr}";
            } elseif ($account?->utility_type === 'air_pdam') {
                $m3Str = $log->pemakaian_m3 !== null ? 'Pemakaian '.$this->fmtNum($log->pemakaian_m3).' m³' : 'Tagihan PDAM';
                $parts[] = ($log->periode_bulan ? "Periode {$log->periode_bulan} — " : '').$m3Str;
            } elseif ($account?->utility_type === 'wifi_internet') {
                $parts[] = ($log->kode_voucher_atau_paket ?: 'Tagihan Internet')
                    .($log->periode_bulan ? " (Periode {$log->periode_bulan})" : '');
            } else {
                $parts[] = 'Tagihan '.($log->periode_bulan ?: format_tanggal_id($log->tanggal_transaksi));
            }
            if ((float) $log->biaya_admin > 0) {
                $parts[] = '(Admin '.rupiah($log->biaya_admin).')';
            }
            $ket = "[Utilitas - {$typeTag}] {$accName} (ID: {$idPel}) — ".implode(' ', $parts);
        }

        if (trim((string) ($log->catatan ?? '')) !== '') {
            $ket .= ' | Ket: '.Str::limit(trim((string) $log->catatan), 180);
        }

        $expensePayload = [
            'tanggal' => $log->tanggal_transaksi,
            'expense_category_id' => $category->id,
            'sumber_dana' => $sumberDana,
            'nominal' => $nominal,
            'id_pelanggan' => $account?->nomor_pelanggan_atau_meter,
            'kode_voucher' => $log->kode_token ? $log->maskedToken() : ($log->kode_voucher_atau_paket ?: null),
            'reimburse_status' => null,
            'reimburse_at' => null,
            'keterangan' => $ket,
            'penanggung_jawab' => $log->creator?->name ?? $actorName,
            'photos' => array_values((array) ($log->photo_struk ?? [])),
            'reimburse_photos' => [],
            'auto_source' => 'utility_log',
            'auto_source_id' => $log->id,
        ];

        $expense = $log->expense_id ? OperationalExpense::find($log->expense_id) : null;
        if (! $expense) {
            $expense = OperationalExpense::where('auto_source', 'utility_log')
                ->where('auto_source_id', $log->id)
                ->first();
        }

        if ($expense) {
            $expense->update($expensePayload);
        } else {
            $expensePayload['created_by'] = $log->created_by ?: $actorId;
            $expense = OperationalExpense::create($expensePayload);
        }

        if ((int) $log->expense_id !== (int) $expense->id) {
            $log->forceFill(['expense_id' => $expense->id])->save();
        }

        return $expense;
    }

    /**
     * Sinkronisasi 2 arah Tab 4 (BBM) -> tabel operational_expenses (/operasional).
     */
    public function syncFuelLogToExpense(SarprasFuelLog $fuelLog, int $actorId): OperationalExpense
    {
        $fuelLog->loadMissing('asset');
        $asset = $fuelLog->asset;

        $category = ExpenseCategory::firstOrCreate(
            ['nama' => 'Transportasi & BBM'],
            ['is_active' => true]
        );

        $isVoucher = $fuelLog->sumber_biaya === 'voucher_bantuan';
        $sumberDana = $isVoucher ? 'voucher_bantuan' : 'kas_gerai';
        $nominal = $isVoucher ? 0.0 : round((float) $fuelLog->total_biaya, 2);

        $platSnapshot = trim((string) ($fuelLog->plat_nomor ?: ''));
        $assetPlatDisplay = $platSnapshot !== '' ? $platSnapshot : ($asset?->firstPlate() ?: ($asset?->nomor_seri_atau_plat ?: ''));
        $assetLabel = ($asset?->nama_aset ?? 'Kendaraan').($assetPlatDisplay !== '' ? " ({$assetPlatDisplay})" : '');
        $literFmt = $this->fmtNum($fuelLog->liter);
        $odoPart = $fuelLog->odometer_km ? ' | Odo: '.number_format((int) $fuelLog->odometer_km, 0, ',', '.').' km' : '';

        if ($isVoucher) {
            $nilaiVoucherRp = rupiah((float) ($fuelLog->nominal_nilai_voucher ?? 0));
            $pemberi = $fuelLog->pemberi_voucher ?: 'Bantuan/Mitra';
            $ket = "[BBM - Voucher/Bantuan] {$assetLabel} — {$fuelLog->jenis_bbm} {$literFmt} L | Voucher {$nilaiVoucherRp} dari {$pemberi} | Untuk: {$fuelLog->keperluan}{$odoPart} (Kas Keluar: Rp 0)";
        } else {
            $hargaPerLiterRp = rupiah((float) $fuelLog->harga_per_liter);
            $ket = "[BBM] {$assetLabel} — {$fuelLog->jenis_bbm} {$literFmt} L @ {$hargaPerLiterRp} | Untuk: {$fuelLog->keperluan}{$odoPart}";
        }

        $expensePayload = [
            'tanggal' => $fuelLog->tanggal_isi,
            'expense_category_id' => $category->id,
            'sumber_dana' => $sumberDana,
            'nominal' => $nominal,
            'id_pelanggan' => $assetPlatDisplay !== '' ? $assetPlatDisplay : $asset?->kode_aset,
            'kode_voucher' => $isVoucher ? ($fuelLog->pemberi_voucher ?: 'VOUCHER-BBM') : null,
            'reimburse_status' => null,
            'reimburse_at' => null,
            'keterangan' => $ket,
            'penanggung_jawab' => $fuelLog->petugas_nama,
            'photos' => array_values((array) ($fuelLog->photo_struk ?? [])),
            'reimburse_photos' => [],
            'auto_source' => 'fuel_log',
            'auto_source_id' => $fuelLog->id,
        ];

        $expense = $fuelLog->expense_id ? OperationalExpense::find($fuelLog->expense_id) : null;
        if (! $expense) {
            $expense = OperationalExpense::where('auto_source', 'fuel_log')
                ->where('auto_source_id', $fuelLog->id)
                ->first();
        }

        if ($expense) {
            $expense->update($expensePayload);
        } else {
            $expensePayload['created_by'] = $fuelLog->created_by ?: $actorId;
            $expense = OperationalExpense::create($expensePayload);
        }

        if ((int) $fuelLog->expense_id !== (int) $expense->id) {
            $fuelLog->forceFill(['expense_id' => $expense->id])->save();
        }

        return $expense;
    }

    public function deleteLinkedExpense(?int $expenseId, string $autoSource, int $autoSourceId): void
    {
        if ($expenseId) {
            OperationalExpense::where('id', $expenseId)->delete();
        }
        OperationalExpense::where('auto_source', $autoSource)
            ->where('auto_source_id', $autoSourceId)
            ->delete();
    }

    /**
     * Sinkronisasi otomatis kondisi aset ketika laporan kejadian ditambah/diubah (hanya bila asset_id terisi).
     */
    public function syncAssetConditionFromIncident(SarprasIncident $incident): void
    {
        if (! $incident->asset_id) {
            return;
        }

        $asset = SarprasAsset::find($incident->asset_id);
        if (! $asset) {
            return;
        }

        $targetCondition = match ($incident->status_penanganan) {
            'Dihapuskan' => 'Dihapuskan',
            'Selesai' => $incident->jenis_kejadian === 'Kehilangan / Kemalingan' ? 'Hilang' : 'Baik',
            'Dalam Penanganan / Perbaikan' => 'Dalam Perbaikan',
            default => match ($incident->jenis_kejadian) {
                'Kehilangan / Kemalingan' => 'Hilang',
                'Kerusakan Berat', 'Bencana Alam / Banjir' => 'Rusak Berat',
                'Servis Berkala' => 'Dalam Perbaikan',
                default => 'Rusak Ringan',
            },
        };

        if ($asset->kondisi_saat_ini !== $targetCondition) {
            $asset->forceFill(['kondisi_saat_ini' => $targetCondition])->save();
        }
    }

    /**
     * Ringkasan otomatis Tab 1 Aset SARPRAS sesuai filter aktif.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $assetQuery
     * @return array<string, int>
     */
    public function buildAssetSummary($assetQuery): array
    {
        $rows = (clone $assetQuery)->select(['id', 'qty', 'kondisi_saat_ini'])->get();
        $baik = $rows->where('kondisi_saat_ini', 'Baik')->count();
        $perluPerhatian = $rows->whereIn('kondisi_saat_ini', ['Rusak Ringan', 'Rusak Berat', 'Dalam Perbaikan', 'Hilang'])->count();

        return [
            'total_item' => $rows->count(),
            'total_qty' => (int) $rows->sum('qty'),
            'kondisi_baik' => $baik,
            'perlu_perhatian' => $perluPerhatian,
        ];
    }

    /**
     * Ringkasan otomatis Tab 2 Laporan Kejadian sesuai filter & rentang tanggal aktif.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $incidentQuery
     * @return array<string, int>
     */
    public function buildIncidentSummary($incidentQuery): array
    {
        $rows = (clone $incidentQuery)->select(['id', 'prioritas', 'status_penanganan'])->get();

        return [
            'total_laporan' => $rows->count(),
            'dalam_proses' => $rows->whereIn('status_penanganan', ['Dilaporkan', 'Diverifikasi', 'Dalam Penanganan / Perbaikan'])->count(),
            'darurat' => $rows->where('prioritas', 'darurat')->count(),
            'selesai' => $rows->where('status_penanganan', 'Selesai')->count(),
        ];
    }

    /**
     * Ringkasan otomatis Tab 3 Utilitas untuk rentang tanggal & filter aktif.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|null  $logQuery
     * @return array<string, mixed>
     */
    public function buildUtilitySummaryForRange(?string $startDate, ?string $endDate, string $tz, $logQuery = null): array
    {
        if ($logQuery !== null) {
            $logs = (clone $logQuery)->with('account')->get();
        } else {
            $q = UtilityLog::with('account');
            if ($startDate) {
                $q->where('tanggal_transaksi', '>=', Carbon::parse($startDate, $tz)->startOfDay()->toDateTimeString());
            }
            if ($endDate) {
                $q->where('tanggal_transaksi', '<=', Carbon::parse($endDate, $tz)->endOfDay()->toDateTimeString());
            }
            $logs = $q->get();
        }

        $kasTotal = 0.0;
        $voucherTotal = 0.0;
        $totalKwh = 0.0;
        $kasTokenOnly = 0.0;
        $kwhFromKasOnly = 0.0;

        foreach ($logs as $row) {
            if ($row->sumber_biaya === 'voucher_bantuan') {
                $voucherTotal += (float) ($row->nominal_nilai_voucher ?? 0);
            } else {
                $bayar = (float) $row->nominal_bayar + (float) $row->biaya_admin;
                $kasTotal += $bayar;
                if ($row->account?->utility_type === 'listrik_prabayar' && (float) ($row->jumlah_kwh ?? 0) > 0) {
                    $kasTokenOnly += $bayar;
                    $kwhFromKasOnly += (float) $row->jumlah_kwh;
                }
            }
            $totalKwh += (float) ($row->jumlah_kwh ?? 0);
        }

        $nowTz = now($tz);
        if ($startDate && $endDate) {
            $s = Carbon::parse($startDate, $tz)->startOfDay();
            $e = Carbon::parse($endDate, $tz)->startOfDay();
            if ($nowTz->between($s, $e->copy()->endOfDay())) {
                $elapsedDays = max(1, (int) $s->diffInDays($nowTz->copy()->startOfDay()) + 1);
            } else {
                $elapsedDays = max(1, (int) $s->diffInDays($e) + 1);
            }
        } else {
            $first = $logs->min('tanggal_transaksi');
            $last = $logs->max('tanggal_transaksi');
            $elapsedDays = ($first && $last)
                ? max(1, (int) Carbon::parse($first, $tz)->startOfDay()->diffInDays(Carbon::parse($last, $tz)->startOfDay()) + 1)
                : 1;
        }

        $hargaPerKwh = $kwhFromKasOnly > 0
            ? round($kasTokenOnly / $kwhFromKasOnly, 2)
            : ($totalKwh > 0 && $kasTotal > 0 ? round($kasTotal / $totalKwh, 2) : 0.0);

        return [
            'kas_bulan_ini' => $kasTotal,
            'voucher_bulan_ini' => $voucherTotal,
            'total_kwh' => $totalKwh,
            'harga_efektif_kwh' => $hargaPerKwh,
            'estimasi_kwh_per_hari' => $totalKwh > 0 ? round($totalKwh / $elapsedDays, 2) : 0.0,
            'logs_count' => $logs->count(),
            'accounts_count' => UtilityAccount::where('is_active', true)->count(),
        ];
    }

    /**
     * Ringkasan otomatis Tab 3 Utilitas untuk bulan terpilih (kompatibilitas).
     *
     * @return array<string, mixed>
     */
    public function buildUtilitySummary(string $monthYm, string $tz): array
    {
        $monthStart = Carbon::createFromFormat('Y-m', $monthYm, $tz)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        return $this->buildUtilitySummaryForRange($monthStart->toDateString(), $monthEnd->toDateString(), $tz);
    }

    /**
     * Ringkasan otomatis Tab 4 BBM Kendaraan sesuai rentang tanggal & filter aktif.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|null  $fuelQuery
     * @return array<string, mixed>
     */
    public function buildFuelSummaryForRange(?string $startDate, ?string $endDate, string $tz, ?int $vehicleAssetId = null, $fuelQuery = null, ?string $platNomor = null): array
    {
        if ($fuelQuery !== null) {
            $monthLogs = (clone $fuelQuery)->with('asset')->get();
        } else {
            $q = SarprasFuelLog::with('asset');
            if ($startDate) {
                $q->where('tanggal_isi', '>=', Carbon::parse($startDate, $tz)->startOfDay()->toDateTimeString());
            }
            if ($endDate) {
                $q->where('tanggal_isi', '<=', Carbon::parse($endDate, $tz)->endOfDay()->toDateTimeString());
            }
            if ($vehicleAssetId) {
                $q->where('asset_id', $vehicleAssetId);
            }
            if ($platNomor !== null && $platNomor !== '') {
                $q->where('plat_nomor', $platNomor);
            }
            $monthLogs = $q->get();
        }

        $totalLiter = (float) $monthLogs->sum('liter');
        $kasBiaya = (float) $monthLogs->where('sumber_biaya', 'kas_sendiri')->sum('total_biaya');
        $voucherNilai = (float) $monthLogs->where('sumber_biaya', 'voucher_bantuan')->sum('nominal_nilai_voucher');

        $odoQuery = SarprasFuelLog::with('asset')
            ->whereNotNull('odometer_km')
            ->orderBy('tanggal_isi')
            ->orderBy('id');
        if ($vehicleAssetId) {
            $odoQuery->where('asset_id', $vehicleAssetId);
        }
        if ($platNomor !== null && $platNomor !== '') {
            $odoQuery->where('plat_nomor', $platNomor);
        }

        $unitKey = static function (SarprasFuelLog $row): string {
            return $row->asset_id.'|'.trim((string) ($row->plat_nomor ?? ''));
        };

        $odoByUnit = $odoQuery->get()->groupBy($unitKey);

        $vehicleRecaps = [];
        $allOdoDeltaKm = 0;
        $allOdoLiter = 0.0;

        foreach ($monthLogs->groupBy($unitKey) as $uKey => $vLogs) {
            $first = $vLogs->first();
            $asset = $first?->asset;
            $platText = trim((string) ($first?->plat_nomor ?? '')) ?: ($asset?->firstPlate() ?: $asset?->kode_aset);
            $kmPerLiter = null;
            $vOdoRows = ($odoByUnit->get($uKey) ?? collect())->values();
            if ($vOdoRows->count() >= 2) {
                $deltaKm = 0;
                $literUsed = 0.0;
                for ($i = 1; $i < $vOdoRows->count(); $i++) {
                    $diff = (int) $vOdoRows[$i]->odometer_km - (int) $vOdoRows[$i - 1]->odometer_km;
                    if ($diff > 0) {
                        $deltaKm += $diff;
                        $literUsed += (float) $vOdoRows[$i]->liter;
                    }
                }
                if ($deltaKm > 0 && $literUsed > 0) {
                    $kmPerLiter = round($deltaKm / $literUsed, 2);
                    $allOdoDeltaKm += $deltaKm;
                    $allOdoLiter += $literUsed;
                }
            }

            $vehicleRecaps[] = [
                'unit_key' => $uKey,
                'asset_id' => $first?->asset_id,
                'nama_aset' => $asset?->nama_aset ?? '-',
                'plat' => $platText,
                'count' => $vLogs->count(),
                'total_liter' => (float) $vLogs->sum('liter'),
                'kas_biaya' => (float) $vLogs->where('sumber_biaya', 'kas_sendiri')->sum('total_biaya'),
                'km_per_liter' => $kmPerLiter,
            ];
        }

        if ($allOdoLiter <= 0) {
            foreach ($odoByUnit as $vOdoRows) {
                $rows = $vOdoRows->values();
                for ($i = 1; $i < $rows->count(); $i++) {
                    $diff = (int) $rows[$i]->odometer_km - (int) $rows[$i - 1]->odometer_km;
                    if ($diff > 0) {
                        $allOdoDeltaKm += $diff;
                        $allOdoLiter += (float) $rows[$i]->liter;
                    }
                }
            }
        }

        return [
            'total_liter' => $totalLiter,
            'kas_biaya' => $kasBiaya,
            'voucher_nilai' => $voucherNilai,
            'avg_harga_per_liter' => $totalLiter > 0 && $kasBiaya > 0 ? round($kasBiaya / $totalLiter, 2) : 0.0,
            'estimasi_km_per_liter' => ($allOdoDeltaKm > 0 && $allOdoLiter > 0) ? round($allOdoDeltaKm / $allOdoLiter, 2) : null,
            'logs_count' => $monthLogs->count(),
            'per_kendaraan' => collect($vehicleRecaps)->sortByDesc('total_liter')->values()->all(),
        ];
    }

    /**
     * Ringkasan otomatis Tab 4 BBM Kendaraan untuk bulan terpilih (kompatibilitas).
     *
     * @return array<string, mixed>
     */
    public function buildFuelSummary(string $monthYm, string $tz, ?int $vehicleAssetId = null): array
    {
        $monthStart = Carbon::createFromFormat('Y-m', $monthYm, $tz)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        return $this->buildFuelSummaryForRange($monthStart->toDateString(), $monthEnd->toDateString(), $tz, $vehicleAssetId);
    }

    /**
     * Update pengaturan Link Publik Kejadian SARPRAS.
     *
     * @param  array<string, mixed>  $validated
     */
    public function updateIncidentShareSettings(SarprasIncident $incident, array $validated, string $action = 'save'): SarprasIncident
    {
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
        }

        $currentToken = $incident->getShareToken();
        $shouldResetStats = $action === 'regenerate' || $currentToken === null;

        $payload = [
            'share_expires_at' => $expiresAt,
            'share_duration_days' => $durationDays,
            'share_show_notes' => (bool) ($validated['show_notes'] ?? false),
            'share_logo_mode' => in_array($validated['logo_mode'] ?? 'both', ['logo_1', 'logo_2', 'both'], true)
                ? (string) $validated['logo_mode']
                : 'both',
        ];

        if ($shouldResetStats) {
            do {
                $token = (string) Str::uuid();
            } while (SarprasIncident::where('share_token', $token)->exists());

            $payload['share_token'] = $token;
            $payload['share_views_count'] = 0;
            $payload['share_last_viewed_at'] = null;
        }

        $incident->forceFill($payload)->save();

        return $incident->fresh();
    }

    public function revokeIncidentShareLink(SarprasIncident $incident): SarprasIncident
    {
        $incident->forceFill([
            'share_token' => null,
            'share_expires_at' => null,
            'share_duration_days' => null,
        ])->save();

        return $incident->fresh();
    }

    /**
     * @return array<string, string>
     */
    public function buildIncidentWaVars(SarprasIncident $incident): array
    {
        $incident->loadMissing('asset', 'reporter', 'handler');
        $meta = $incident->shareMetadata();
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $geraiName = trim((string) $this->configService->get('gerai_name', 'KDKMP')) ?: 'KDKMP';
        $alamatGerai = kdkmp_alamat_lengkap() ?: trim((string) $this->configService->get('alamat_gerai', '-'));
        $teleponWa = trim((string) $this->configService->get('telepon_wa', '-')) ?: '-';

        $tglStr = format_tanggal_id($incident->tanggal_kejadian);
        $jamStr = $incident->tanggal_kejadian
            ? $incident->tanggal_kejadian->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
            : '-';

        $appName = trim((string) $this->configService->get('app_name', config('app.name', 'KDKMP Monitoring'))) ?: 'KDKMP Monitoring';

        return [
            '{NAMA_KDKMP}' => $geraiName,
            '{ALAMAT_KDKMP}' => $alamatGerai,
            '{TELEPON_WA}' => $teleponWa,
            '{TANGGAL}' => $tglStr,
            '{JAM_WIB}' => $jamStr,
            '{NO_LAPORAN}' => (string) $incident->kode_laporan,
            '{OBJEK_KEJADIAN}' => $incident->objectTitle(),
            '{JENIS_KEJADIAN}' => (string) $incident->jenis_kejadian,
            '{PRIORITAS}' => strtoupper((string) (SarprasIncident::PRIORITIES[$incident->prioritas] ?? $incident->prioritas)),
            '{STATUS_KEJADIAN}' => (string) $incident->status_penanganan,
            '{LINK_PUBLIK}' => (string) ($meta['url'] ?? '(Link publik belum diaktifkan)'),
            '{MASA_BERLAKU_LINK}' => (string) ($meta['expiry_sentence'] ?? 'Link belum aktif.'),
            '{NAMA_APLIKASI}' => $appName,
            '{VERSI_APLIKASI}' => 'v'.kdkmp_app_version(),
            '{APLIKASI_BRANDING}' => kdkmp_app_branding(),
        ];
    }

    public function buildIncidentWaMessage(SarprasIncident $incident): string
    {
        $vars = $this->buildIncidentWaVars($incident);

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('wa_templates')) {
                $tpl = WaTemplate::where('is_active', true)->where('kode', 'kejadian-link-publik')->first();
                if ($tpl && trim((string) $tpl->isi_template) !== '') {
                    return strtr((string) $tpl->isi_template, $vars);
                }
            }
        } catch (\Throwable) {
        }

        return implode("\n", [
            '*BERITA ACARA KEJADIAN / KERUSAKAN SARPRAS*',
            $vars['{NAMA_KDKMP}'],
            '',
            "No. Laporan: *{$vars['{NO_LAPORAN}']}*",
            "Waktu Kejadian: {$vars['{TANGGAL}']} ({$vars['{JAM_WIB}']})",
            "Objek / Lokasi: {$vars['{OBJEK_KEJADIAN}']}",
            "Jenis & Prioritas: {$vars['{JENIS_KEJADIAN}']} ({$vars['{PRIORITAS}']})",
            "Status: {$vars['{STATUS_KEJADIAN}']}",
            '',
            'Silakan buka Berita Acara & unduh PDF A4 / foto bukti melalui tautan resmi berikut:',
            $vars['{LINK_PUBLIK}'],
            '',
            '⏳ '.$vars['{MASA_BERLAKU_LINK}'],
            '— Dikirim melalui '.$vars['{APLIKASI_BRANDING}'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function incidentShareModalPayload(SarprasIncident $incident): array
    {
        $incident->loadMissing('asset');
        $meta = $incident->shareMetadata();
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');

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
            'stb_id' => $incident->id,
            'no_stb' => $incident->kode_laporan,
            'supplier' => $incident->objectTitle(),
            'supplier_wa' => '',
            'tanggal_terima' => format_tanggal_id($incident->tanggal_kejadian).' '.($incident->tanggal_kejadian?->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()),
            'save_url' => route('sarpras.kejadian.share.save', $incident),
            'revoke_url' => route('sarpras.kejadian.share.revoke', $incident),
            'preset_default' => $presetDefault,
            'custom_days_default' => $meta['duration_days'] ?: 3,
            'wa_text' => $meta['has_token'] ? $this->buildIncidentWaMessage($incident) : '',
            'wa_vars' => $meta['has_token'] ? $this->buildIncidentWaVars($incident) : [],
        ]);
    }

    /**
     * Susun payload laporan Berita Acara Kejadian (Internal Admin vs Publik — tanpa estimasi_kerugian & biaya_perbaikan di publik).
     *
     * @return array<string, mixed>
     */
    public function buildIncidentReport(SarprasIncident $incident, ?string $publicToken = null): array
    {
        $incident->loadMissing(['asset.category', 'reporter', 'handler']);
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $isPublic = $publicToken !== null;

        $logoMode = $isPublic ? (string) ($incident->share_logo_mode ?? 'both') : 'both';
        $shareLogos = $this->configService->resolveShareLogos($logoMode);
        $shareMeta = $isPublic ? $incident->shareMetadata() : null;

        $photosBefore = $this->formatIncidentPhotos((array) ($incident->photos_before ?? []), 'before', $publicToken, $incident);
        $photosAfter = $this->formatIncidentPhotos((array) ($incident->photos_after ?? []), 'after', $publicToken, $incident);

        $tanggalStr = format_tanggal_id($incident->tanggal_kejadian);
        $jamStr = $incident->tanggal_kejadian
            ? $incident->tanggal_kejadian->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
            : '-';

        $tanggalSelesaiStr = $incident->tanggal_selesai
            ? format_tanggal_id($incident->tanggal_selesai, true)
            : '-';

        $qrTarget = $isPublic
            ? route('public.incident.show', ['token' => $publicToken])
            : "KEJADIAN|{$incident->kode_laporan}|{$incident->objectTitle()}";

        return array_merge($this->configService->kopSuratWebData(), [
            'settings' => $this->configService->all(),
            'incident' => $incident,
            'isPublic' => $isPublic,
            'showNotes' => $isPublic ? (bool) $incident->share_show_notes : true,
            'showFinancialInternal' => ! $isPublic, // 100% dilarang tampil di publik & PDF publik
            'shareLogos' => $shareLogos,
            'shareMeta' => $shareMeta,
            'photosBefore' => $photosBefore,
            'photosAfter' => $photosAfter,
            'tanggalStr' => $tanggalStr,
            'jamStr' => $jamStr,
            'tanggalSelesaiStr' => $tanggalSelesaiStr,
            'scopeLabel' => SarprasIncident::SCOPES[$incident->cakupan_laporan] ?? $incident->cakupan_laporan,
            'priorityLabel' => SarprasIncident::PRIORITIES[$incident->prioritas] ?? $incident->prioritas,
            'impactLabel' => SarprasIncident::IMPACTS[$incident->dampak_operasional] ?? $incident->dampak_operasional,
            'qrUri' => $this->qrService->toDataUri($qrTarget, 4),
            'printedAt' => format_tanggal_id(now($tz), true),
            'appBranding' => kdkmp_app_branding(),
            'pdfUrl' => $isPublic
                ? route('public.incident.pdf', ['token' => $publicToken])
                : route('sarpras.kejadian.pdf', $incident),
            'publicUrl' => $isPublic
                ? route('public.incident.show', ['token' => $publicToken])
                : null,
        ]);
    }

    /**
     * @return array<int, array{key: string, name: string, view_url: string, download_url: string}>
     */
    private function formatIncidentPhotos(array $rawPhotos, string $group, ?string $publicToken, SarprasIncident $incident): array
    {
        $entries = [];
        foreach (array_values($rawPhotos) as $idx => $item) {
            if (! $this->photoEntryUsable($item)) {
                continue;
            }
            $photoKey = "{$group}-{$idx}";
            $origName = is_array($item)
                ? (string) ($item['original_name'] ?? "foto-{$group}-".($idx + 1).'.jpg')
                : basename((string) $item);

            if ($publicToken !== null) {
                $viewUrl = route('public.incident.photo', ['token' => $publicToken, 'photo' => $photoKey]);
                $downloadUrl = route('public.incident.photo', ['token' => $publicToken, 'photo' => $photoKey, 'download' => 1]);
            } else {
                $viewUrl = route('sarpras.kejadian.photo', ['incident' => $incident, 'photo' => $photoKey]);
                $downloadUrl = route('sarpras.kejadian.photo', ['incident' => $incident, 'photo' => $photoKey, 'download' => 1]);
            }

            $entries[] = [
                'key' => $photoKey,
                'name' => $origName,
                'view_url' => $viewUrl,
                'download_url' => $downloadUrl,
            ];
        }

        return $entries;
    }

    private function photoEntryUsable(mixed $item): bool
    {
        if (is_array($item)) {
            $local = ltrim(str_replace('\\', '/', trim((string) ($item['local_path'] ?? ''))), '/');
            if ($local !== '' && ! str_contains($local, '..') && str_starts_with($local, 'uploads/') && is_file(public_path($local))) {
                return true;
            }

            return trim((string) ($item['telegram_file_id'] ?? ($item['file_id'] ?? ''))) !== '';
        }

        if (is_string($item) && $item !== '') {
            $local = ltrim(str_replace('\\', '/', trim($item)), '/');

            return ! str_contains($local, '..') && str_starts_with($local, 'uploads/') && is_file(public_path($local));
        }

        return false;
    }

    public function resolveIncidentPhotoPayload(SarprasIncident $incident, string $photoKey): array
    {
        if (! preg_match('/^(before|after)-(\d+)$/', $photoKey, $m)) {
            abort(404, 'Foto bukti kejadian tidak ditemukan.');
        }

        $groupList = $m[1] === 'after'
            ? (array) ($incident->photos_after ?? [])
            : (array) ($incident->photos_before ?? []);

        return [$groupList, $m[2]];
    }

    // ==================== TAB 5: BERITA ACARA PENERIMAAN / PENGAMBILAN SARPRAS ====================

    /**
     * Ringkasan otomatis Tab 5 Berita Acara Serah Terima sesuai filter & rentang tanggal aktif.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $handoverQuery
     * @return array<string, int>
     */
    public function buildHandoverSummary($handoverQuery): array
    {
        $rows = (clone $handoverQuery)
            ->withSum('items as total_qty_sum', 'qty')
            ->select(['id', 'jenis_aktivitas', 'status_qc'])
            ->get();

        return [
            'total_dokumen' => $rows->count(),
            'penerimaan' => $rows->where('jenis_aktivitas', 'penerimaan')->count(),
            'pengambilan' => $rows->where('jenis_aktivitas', 'pengambilan')->count(),
            'belum_qc' => $rows->filter(fn ($r) => ($r->status_qc ?? 'belum_qc') === 'belum_qc')->count(),
            'sudah_qc' => $rows->filter(fn ($r) => ($r->status_qc ?? 'belum_qc') === 'sudah_qc')->count(),
            'total_unit' => (int) $rows->sum(fn ($r) => (int) ($r->total_qty_sum ?? 0)),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function updateHandoverShareSettings(SarprasHandover $handover, array $validated, string $action = 'save'): SarprasHandover
    {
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
        }

        $currentToken = $handover->getShareToken();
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
            } while (SarprasHandover::where('public_token', $token)->exists());

            $payload['public_token'] = $token;
            $payload['share_views_count'] = 0;
            $payload['share_last_viewed_at'] = null;
        }

        $handover->forceFill($payload)->save();

        return $handover->fresh();
    }

    public function revokeHandoverShareLink(SarprasHandover $handover): SarprasHandover
    {
        $handover->forceFill([
            'public_token' => null,
            'public_token_expires_at' => null,
            'share_duration_days' => null,
        ])->save();

        return $handover->fresh();
    }

    public function ensureHandoverPublicToken(SarprasHandover $handover, int $defaultDays = 3): SarprasHandover
    {
        if ($handover->getShareToken() !== null) {
            return $handover;
        }

        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        do {
            $token = (string) Str::uuid();
        } while (SarprasHandover::where('public_token', $token)->exists());

        $handover->forceFill([
            'public_token' => $token,
            'public_token_expires_at' => now($tz)->addDays($defaultDays),
            'share_duration_days' => $defaultDays,
            'share_show_notes' => true,
            'share_logo_mode' => 'both',
        ])->save();

        return $handover->fresh();
    }

    public function formatHandoverItemsWaList(SarprasHandover $handover): string
    {
        $handover->loadMissing('items');
        if ($handover->items->isEmpty()) {
            return '• (Tidak ada daftar barang)';
        }

        return $handover->items->map(function (SarprasHandoverItem $it) {
            $unit = $it->identitas_unit ? " [{$it->identitas_unit}]" : '';
            $kondisi = $it->conditionLabel();
            $catatan = $it->catatan_item ? " — {$it->catatan_item}" : '';

            return "• {$it->nama_aset_snapshot} ({$it->kode_aset_snapshot}){$unit} — Qty: {$it->qty} | {$kondisi}{$catatan}";
        })->implode("\n");
    }

    /**
     * @return array<string, string>
     */
    public function buildHandoverWaVars(SarprasHandover $handover): array
    {
        $handover->loadMissing('items');
        $meta = $handover->shareMetadata();
        $geraiName = trim((string) $this->configService->get('gerai_name', 'KDKMP')) ?: 'KDKMP';
        $alamatGerai = kdkmp_alamat_lengkap() ?: trim((string) $this->configService->get('alamat_gerai', '-'));
        $teleponWa = trim((string) $this->configService->get('telepon_wa', '-')) ?: '-';

        $tglStr = format_tanggal_id($handover->tanggal_serah_terima);
        $jamStr = trim((string) $handover->jam_wib).' '.kdkmp_tz_label();
        $appName = trim((string) $this->configService->get('app_name', config('app.name', 'KDKMP Monitoring'))) ?: 'KDKMP Monitoring';

        return [
            '{NAMA_KDKMP}' => $geraiName,
            '{ALAMAT_KDKMP}' => $alamatGerai,
            '{TELEPON_WA}' => $teleponWa,
            '{TANGGAL}' => $tglStr,
            '{JAM_WIB}' => $jamStr,
            '{NO_BAST}' => (string) $handover->nomor_dokumen,
            '{JENIS_AKTIVITAS}' => $handover->activityLabel(),
            '{STATUS_QC}' => $handover->qcSummarySentence(),
            '{NO_REFERENSI}' => (string) ($handover->nomor_referensi ?: '-'),
            '{PERUSAHAAN_PENGIRIM}' => (string) $handover->perusahaan_pengirim,
            '{NAMA_KURIR}' => (string) $handover->nama_kurir,
            '{WA_KURIR}' => (string) $handover->wa_kurir,
            '{NAMA_PENERIMA}' => (string) $handover->nama_penerima,
            '{WA_PENERIMA}' => (string) $handover->wa_penerima,
            '{DAFTAR_BARANG}' => $this->formatHandoverItemsWaList($handover),
            '{JUMLAH_FOTO}' => (string) count((array) ($handover->photos ?? [])),
            '{CATATAN}' => (string) ($handover->keterangan ?: '-'),
            '{LINK_PUBLIK}' => (string) ($meta['url'] ?? '(Link publik belum diaktifkan)'),
            '{MASA_BERLAKU_LINK}' => (string) ($meta['expiry_sentence'] ?? 'Link belum aktif.'),
            '{NAMA_APLIKASI}' => $appName,
            '{VERSI_APLIKASI}' => 'v'.kdkmp_app_version(),
            '{APLIKASI_BRANDING}' => kdkmp_app_branding(),
        ];
    }

    public function buildHandoverWaMessage(SarprasHandover $handover): string
    {
        $vars = $this->buildHandoverWaVars($handover);

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('wa_templates')) {
                $tpl = WaTemplate::where('is_active', true)->where('kode', 'penerimaan-sarpras-link-publik')->first();
                if ($tpl && trim((string) $tpl->isi_template) !== '') {
                    return strtr((string) $tpl->isi_template, $vars);
                }
            }
        } catch (\Throwable) {
        }

        return implode("\n", [
            '*BERITA ACARA SERAH TERIMA SARPRAS*',
            $vars['{NAMA_KDKMP}'],
            '',
            "No. Dokumen: *{$vars['{NO_BAST}']}*",
            "Jenis Aktivitas: {$vars['{JENIS_AKTIVITAS}']}",
            "Status QC: {$vars['{STATUS_QC}']}",
            "Tanggal / Jam: {$vars['{TANGGAL}']} ({$vars['{JAM_WIB}']})",
            "Pengirim / Vendor: {$vars['{PERUSAHAAN_PENGIRIM}']}",
            "Kurir: {$vars['{NAMA_KURIR}']}",
            "Penerima: {$vars['{NAMA_PENERIMA}']}",
            '',
            '*Daftar Barang:*',
            $vars['{DAFTAR_BARANG}'],
            '',
            "Lampiran Foto: {$vars['{JUMLAH_FOTO}']} foto",
            'Silakan buka Berita Acara & unduh PDF A4 melalui tautan resmi berikut:',
            $vars['{LINK_PUBLIK}'],
            '',
            '⏳ '.$vars['{MASA_BERLAKU_LINK}'],
            '— Dikirim melalui '.$vars['{APLIKASI_BRANDING}'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function handoverShareModalPayload(SarprasHandover $handover): array
    {
        $handover->loadMissing('items');
        $meta = $handover->shareMetadata();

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
            'stb_id' => $handover->id,
            'no_stb' => $handover->nomor_dokumen,
            'supplier' => $handover->perusahaan_pengirim.' ('.$handover->activityShortLabel().')',
            'supplier_wa' => SarprasHandover::formatWaLinkNumber($handover->wa_kurir),
            'tanggal_terima' => format_tanggal_id($handover->tanggal_serah_terima).' '.$handover->jam_wib.' '.kdkmp_tz_label(),
            'save_url' => route('sarpras.penerimaan.share.save', $handover),
            'revoke_url' => route('sarpras.penerimaan.share.revoke', $handover),
            'preset_default' => $presetDefault,
            'custom_days_default' => $meta['duration_days'] ?: 3,
            'wa_text' => $meta['has_token'] ? $this->buildHandoverWaMessage($handover) : '',
            'wa_vars' => $meta['has_token'] ? $this->buildHandoverWaVars($handover) : [],
        ]);
    }

    /**
     * Susun payload laporan Berita Acara Penerimaan / Pengambilan SARPRAS (Internal vs Publik — tanpa harga/nominal aset).
     *
     * @return array<string, mixed>
     */
    public function buildHandoverReport(SarprasHandover $handover, ?string $publicToken = null): array
    {
        $handover->loadMissing(['items.asset.category', 'creator']);
        $tz = (string) $this->configService->get('timezone', 'Asia/Jakarta');
        $isPublic = $publicToken !== null;

        $logoMode = $isPublic ? (string) ($handover->share_logo_mode ?? 'both') : 'both';
        $shareLogos = $this->configService->resolveShareLogos($logoMode);
        $shareMeta = $isPublic ? $handover->shareMetadata() : null;

        $photos = $this->formatHandoverPhotos((array) ($handover->photos ?? []), $publicToken, $handover);

        $tanggalCarbon = $handover->tanggal_serah_terima
            ? Carbon::parse($handover->tanggal_serah_terima->toDateString(), $tz)->locale('id')
            : null;
        $hariStr = $tanggalCarbon ? $tanggalCarbon->translatedFormat('l') : '-';
        $tanggalStr = $handover->tanggal_serah_terima ? format_tanggal_id($handover->tanggal_serah_terima) : '-';
        $jamStr = trim((string) $handover->jam_wib).' '.kdkmp_tz_label();

        $geraiName = trim((string) $this->configService->get('gerai_name', 'KDKMP')) ?: 'KDKMP';
        $geraiAlamat = kdkmp_alamat_lengkap() ?: trim((string) $this->configService->get('alamat_gerai', '-'));
        $geraiWa = trim((string) $this->configService->get('telepon_wa', '-')) ?: '-';

        $qrTarget = $isPublic
            ? route('public.sarpras-handover.show', ['token' => $publicToken])
            : "BAST-SRP|{$handover->nomor_dokumen}|{$handover->perusahaan_pengirim}";

        return array_merge($this->configService->kopSuratWebData(), [
            'settings' => $this->configService->all(),
            'handover' => $handover,
            'isPublic' => $isPublic,
            'showNotes' => $isPublic ? (bool) ($handover->share_show_notes ?? true) : true,
            'shareLogos' => $shareLogos,
            'shareMeta' => $shareMeta,
            'photos' => $photos,
            'hariStr' => $hariStr,
            'tanggalStr' => $tanggalStr,
            'jamStr' => $jamStr,
            'geraiName' => $geraiName,
            'geraiAlamat' => $geraiAlamat,
            'geraiWa' => $geraiWa,
            'activityLabel' => $handover->activityLabel(),
            'activityShortLabel' => $handover->activityShortLabel(),
            'isQcDone' => $handover->isQcDone(),
            'qcStatusLabel' => $handover->qcStatusLabel(),
            'qcSummarySentence' => $handover->qcSummarySentence(),
            'qcTanggalStr' => $handover->tanggal_qc
                ? format_tanggal_id($handover->tanggal_qc).', '.$handover->tanggal_qc->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label()
                : '-',
            'totalQty' => (int) $handover->items->sum('qty'),
            'qrUri' => $this->qrService->toDataUri($qrTarget, 4),
            'printedAt' => format_tanggal_id(now($tz), true),
            'appBranding' => kdkmp_app_branding(),
            'pdfUrl' => $isPublic
                ? route('public.sarpras-handover.pdf', ['token' => $publicToken])
                : route('sarpras.penerimaan.pdf', $handover),
            'publicUrl' => $isPublic
                ? route('public.sarpras-handover.show', ['token' => $publicToken])
                : null,
        ]);
    }

    /**
     * @return array<int, array{key: string, name: string, view_url: string, download_url: string}>
     */
    private function formatHandoverPhotos(array $rawPhotos, ?string $publicToken, SarprasHandover $handover): array
    {
        $entries = [];
        foreach (array_values($rawPhotos) as $idx => $item) {
            if (! $this->photoEntryUsable($item)) {
                continue;
            }
            $idxStr = (string) $idx;
            $origName = is_array($item)
                ? (string) ($item['original_name'] ?? 'foto-bast-'.($idx + 1).'.jpg')
                : basename((string) $item);

            if ($publicToken !== null) {
                $viewUrl = route('public.sarpras-handover.photo', ['token' => $publicToken, 'photo' => $idxStr]);
                $downloadUrl = route('public.sarpras-handover.photo', ['token' => $publicToken, 'photo' => $idxStr, 'download' => 1]);
            } else {
                $viewUrl = route('sarpras.penerimaan.photo', ['handover' => $handover, 'photo' => $idxStr]);
                $downloadUrl = route('sarpras.penerimaan.photo', ['handover' => $handover, 'photo' => $idxStr, 'download' => 1]);
            }

            $entries[] = [
                'key' => $idxStr,
                'name' => $origName,
                'view_url' => $viewUrl,
                'download_url' => $downloadUrl,
            ];
        }

        return $entries;
    }
}
