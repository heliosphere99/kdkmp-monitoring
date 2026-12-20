<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalExpense extends Model
{
    public const SUMBER_DANA_LABELS = [
        'kas_gerai' => 'Kas / Dana Gerai',
        'voucher_agrinas' => 'Voucher / Token Agrinas',
        'voucher_bantuan' => 'Voucher / Bantuan',
        'dana_pribadi' => 'Pembayaran Sementara (Pribadi)',
    ];

    protected $fillable = [
        'tanggal',
        'expense_category_id',
        'sumber_dana',
        'nominal',
        'id_pelanggan',
        'kode_voucher',
        'reimburse_status',
        'reimburse_at',
        'keterangan',
        'penanggung_jawab',
        'photos',
        'reimburse_photos',
        'auto_source',
        'auto_source_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'datetime',
            'nominal' => 'decimal:2',
            'reimburse_at' => 'datetime',
            'photos' => 'array',
            'reimburse_photos' => 'array',
            'auto_source_id' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isAutoSynced(): bool
    {
        return ! empty($this->auto_source);
    }

    public function autoSourceBadge(): ?string
    {
        return match ($this->auto_source) {
            'utility_log' => 'Auto: Utilitas',
            'fuel_log' => 'Auto: BBM',
            default => null,
        };
    }

    public function autoSourceTab(): string
    {
        return $this->auto_source === 'fuel_log' ? 'bbm' : 'utilitas';
    }

    public function isZeroVoucher(): bool
    {
        return in_array($this->sumber_dana, ['voucher_agrinas', 'voucher_bantuan'], true)
            && (float) $this->nominal <= 0;
    }

    public function sourceLabel(): string
    {
        return $this->autoSourceBadge() ?? 'Manual';
    }

    public function proofNumber(): string
    {
        $datePart = $this->tanggal ? $this->tanggal->format('Ymd') : now()->format('Ymd');

        return 'OPS-'.$datePart.'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Ringkasan tampilan ringkas & metadata rinci untuk tabel /operasional, modal detail, PDF A4, dan /laporan.
     *
     * @return array<string, mixed>
     */
    public function buildDisplayMeta(?UtilityLog $utilityLog = null, ?SarprasFuelLog $fuelLog = null): array
    {
        $fmtNum = static function (float|int|string|null $val): string {
            if ($val === null || $val === '') {
                return '';
            }
            $s = number_format((float) $val, 2, ',', '.');

            return rtrim(rtrim($s, '0'), ',') ?: '0';
        };

        $sourceBadge = $this->sourceLabel();
        $isVoucher = in_array($this->sumber_dana, ['voucher_agrinas', 'voucher_bantuan'], true);
        $title = $this->category?->nama ?? 'Pengeluaran Operasional';
        $subParts = [];
        $extraRows = [];

        if ($this->auto_source === 'utility_log' && $utilityLog) {
            $acc = $utilityLog->account;
            $accName = $acc?->nama_akun ?: ($this->category?->nama ?? 'Utilitas');
            $title = $accName;

            if ($acc?->nomor_pelanggan_atau_meter) {
                $subParts[] = 'ID: '.$acc->nomor_pelanggan_atau_meter;
                $extraRows[] = ['label' => 'ID Pelanggan / Meter', 'value' => $acc->nomor_pelanggan_atau_meter, 'mono' => true];
            }
            if ($utilityLog->jumlah_kwh !== null) {
                $kwhText = $fmtNum($utilityLog->jumlah_kwh).' kWh';
                $subParts[] = $kwhText;
                $extraRows[] = ['label' => 'Jumlah kWh', 'value' => $kwhText, 'mono' => false];
            } elseif ($utilityLog->pemakaian_m3 !== null) {
                $m3Text = $fmtNum($utilityLog->pemakaian_m3).' m³';
                $subParts[] = $m3Text;
                $extraRows[] = ['label' => 'Pemakaian Air', 'value' => $m3Text, 'mono' => false];
            } elseif ($utilityLog->kode_voucher_atau_paket) {
                $subParts[] = $utilityLog->kode_voucher_atau_paket;
            } elseif ($utilityLog->periode_bulan) {
                $subParts[] = 'Periode '.$utilityLog->periode_bulan;
            }

            if ($acc?->daya_atau_paket) {
                $extraRows[] = ['label' => 'Daya / Paket', 'value' => $acc->daya_atau_paket, 'mono' => false];
            }
            if ($utilityLog->periode_bulan) {
                $extraRows[] = ['label' => 'Periode Bulan', 'value' => $utilityLog->periode_bulan, 'mono' => false];
            }
            if ($utilityLog->meter_sebelum !== null || $utilityLog->meter_sesudah !== null) {
                $extraRows[] = [
                    'label' => 'Meter Listrik (Awal → Akhir)',
                    'value' => ($utilityLog->meter_sebelum !== null ? $fmtNum($utilityLog->meter_sebelum) : '-')
                        .' → '.($utilityLog->meter_sesudah !== null ? $fmtNum($utilityLog->meter_sesudah) : '-'),
                    'mono' => true,
                ];
            }
            if ($utilityLog->meter_m3_sebelum !== null || $utilityLog->meter_m3_sesudah !== null) {
                $extraRows[] = [
                    'label' => 'Meter Air m³ (Awal → Akhir)',
                    'value' => ($utilityLog->meter_m3_sebelum !== null ? $fmtNum($utilityLog->meter_m3_sebelum) : '-')
                        .' → '.($utilityLog->meter_m3_sesudah !== null ? $fmtNum($utilityLog->meter_m3_sesudah) : '-'),
                    'mono' => true,
                ];
            }
            if ($utilityLog->kode_token) {
                $extraRows[] = ['label' => 'Token Listrik (Tersamar)', 'value' => (string) $utilityLog->maskedToken(), 'mono' => true];
            } elseif ($utilityLog->kode_voucher_atau_paket) {
                $extraRows[] = ['label' => 'Paket / Kode Voucher', 'value' => $utilityLog->kode_voucher_atau_paket, 'mono' => true];
            }
            if ((float) $utilityLog->biaya_admin > 0) {
                $extraRows[] = ['label' => 'Biaya Admin', 'value' => rupiah((float) $utilityLog->biaya_admin), 'mono' => false];
            }
            if ($isVoucher) {
                if ((float) ($utilityLog->nominal_nilai_voucher ?? 0) > 0) {
                    $extraRows[] = ['label' => 'Nilai Voucher / Bantuan', 'value' => rupiah((float) $utilityLog->nominal_nilai_voucher), 'mono' => false];
                }
                if ($utilityLog->pemberi_voucher) {
                    $extraRows[] = ['label' => 'Pemberi Voucher / Bantuan', 'value' => $utilityLog->pemberi_voucher, 'mono' => false];
                }
            }
            if (trim((string) ($utilityLog->catatan ?? '')) !== '') {
                $extraRows[] = ['label' => 'Catatan Tambahan', 'value' => trim((string) $utilityLog->catatan), 'mono' => false];
            }
        } elseif ($this->auto_source === 'fuel_log' && $fuelLog) {
            $asset = $fuelLog->asset;
            $plat = trim((string) ($fuelLog->plat_nomor ?: ($asset?->nomor_seri_atau_plat ?? '')));
            $title = 'BBM '.($asset?->nama_aset ?? 'Kendaraan').($plat !== '' ? " ({$plat})" : '');

            $literStr = $fmtNum($fuelLog->liter).' L';
            $subParts[] = trim($fuelLog->jenis_bbm.' '.$literStr);
            if ($fuelLog->keperluan) {
                $subParts[] = $fuelLog->keperluan;
            }

            if ($asset) {
                $extraRows[] = ['label' => 'Kendaraan', 'value' => $asset->nama_aset.' ('.$asset->kode_aset.')', 'mono' => false];
            }
            if ($plat !== '') {
                $extraRows[] = ['label' => 'Nomor Polisi / Plat', 'value' => $plat, 'mono' => true];
            }
            $extraRows[] = ['label' => 'Jenis & Jumlah BBM', 'value' => $fuelLog->jenis_bbm.' • '.$literStr, 'mono' => false];
            if ((float) $fuelLog->harga_per_liter > 0) {
                $extraRows[] = ['label' => 'Harga / Liter', 'value' => rupiah((float) $fuelLog->harga_per_liter), 'mono' => false];
            }
            if ($fuelLog->odometer_km) {
                $extraRows[] = ['label' => 'Odometer', 'value' => number_format((int) $fuelLog->odometer_km, 0, ',', '.').' km', 'mono' => true];
            }
            if ($fuelLog->spbu_lokasi) {
                $extraRows[] = ['label' => 'SPBU / Lokasi', 'value' => $fuelLog->spbu_lokasi, 'mono' => false];
            }
            if ($fuelLog->keperluan) {
                $extraRows[] = ['label' => 'Keperluan Perjalanan', 'value' => $fuelLog->keperluan, 'mono' => false];
            }
            if ($isVoucher) {
                if ((float) ($fuelLog->nominal_nilai_voucher ?? 0) > 0) {
                    $extraRows[] = ['label' => 'Nilai Voucher / Bantuan', 'value' => rupiah((float) $fuelLog->nominal_nilai_voucher), 'mono' => false];
                }
                if ($fuelLog->pemberi_voucher) {
                    $extraRows[] = ['label' => 'Pemberi Voucher / Bantuan', 'value' => $fuelLog->pemberi_voucher, 'mono' => false];
                }
            }
            if (trim((string) ($fuelLog->catatan ?? '')) !== '') {
                $extraRows[] = ['label' => 'Catatan Tambahan', 'value' => trim((string) $fuelLog->catatan), 'mono' => false];
            }
        } else {
            // Entri manual atau fallback jika record SARPRAS sumber telah terhapus
            $rawKet = trim((string) $this->keterangan);
            if ($this->auto_source === 'utility_log' && preg_match('/^\[Utilitas[^\]]*\]\s*([^(—]+?)(?:\s*\(ID:|\s*—|$)/u', $rawKet, $m)) {
                $title = trim($m[1]);
            } elseif ($this->auto_source === 'fuel_log' && preg_match('/^\[BBM[^\]]*\]\s*([^—]+?)(?:\s*—|$)/u', $rawKet, $m)) {
                $title = 'BBM '.trim($m[1]);
            }

            if ($this->id_pelanggan) {
                $subParts[] = 'ID: '.$this->id_pelanggan;
                $extraRows[] = ['label' => 'ID Pelanggan / Meter', 'value' => $this->id_pelanggan, 'mono' => true];
            }
            if ($this->kode_voucher) {
                $subParts[] = 'Voucher: '.$this->kode_voucher;
                $extraRows[] = ['label' => 'Token / Kode Voucher', 'value' => $this->kode_voucher, 'mono' => true];
            }
            if ($rawKet !== '') {
                $subParts[] = $rawKet;
            }
        }

        return [
            'title' => $title,
            'source_badge' => $sourceBadge,
            'subtext' => $subParts !== [] ? implode(' · ', $subParts) : ($this->keterangan ?: '-'),
            'extra_rows' => $extraRows,
            'voucher_info' => $isVoucher
                ? [
                    'nominal_nilai' => $utilityLog?->nominal_nilai_voucher ?? $fuelLog?->nominal_nilai_voucher,
                    'pemberi' => $utilityLog?->pemberi_voucher ?? $fuelLog?->pemberi_voucher,
                ]
                : null,
        ];
    }

    /**
     * Peta metadata tampilan batch tanpa N+1 query.
     *
     * @param  iterable<int, self>  $expenses
     * @return array<int, array<string, mixed>>
     */
    public static function buildDisplayMetaMap(iterable $expenses): array
    {
        $collection = collect($expenses);
        $utilityIds = $collection->where('auto_source', 'utility_log')->pluck('auto_source_id')->filter()->unique()->values();
        $fuelIds = $collection->where('auto_source', 'fuel_log')->pluck('auto_source_id')->filter()->unique()->values();

        $utilityMap = $utilityIds->isNotEmpty()
            ? UtilityLog::with('account')->whereIn('id', $utilityIds)->get()->keyBy('id')
            : collect();
        $fuelMap = $fuelIds->isNotEmpty()
            ? SarprasFuelLog::with('asset')->whereIn('id', $fuelIds)->get()->keyBy('id')
            : collect();

        $out = [];
        foreach ($collection as $ex) {
            /** @var self $ex */
            $uLog = $ex->auto_source === 'utility_log' && $ex->auto_source_id ? $utilityMap->get($ex->auto_source_id) : null;
            $fLog = $ex->auto_source === 'fuel_log' && $ex->auto_source_id ? $fuelMap->get($ex->auto_source_id) : null;
            $out[$ex->id] = $ex->buildDisplayMeta($uLog, $fLog);
        }

        return $out;
    }
}
