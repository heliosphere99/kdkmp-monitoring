<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\EmployeeDayOff;
use App\Models\GuestBook;
use App\Models\OperationalAgenda;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\Stb;
use App\Models\StoreHoliday;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Schema;

class OperationalCalendarService
{
    public function __construct(private readonly DynamicConfigService $config) {}

    public function buildMonthPayload(?string $monthParam, bool $includeSalesNominal): array
    {
        $tz = (string) $this->config->get('timezone', 'Asia/Jakarta');
        $nowTz = Carbon::now($tz);

        $monthStr = trim((string) $monthParam);
        if (! preg_match('/^\d{4}-\d{2}$/', $monthStr)) {
            $monthStr = $nowTz->format('Y-m');
        }

        try {
            $monthStart = Carbon::createFromFormat('Y-m-d', $monthStr.'-01', $tz)->startOfDay();
        } catch (\Throwable) {
            $monthStart = $nowTz->copy()->startOfMonth();
            $monthStr = $monthStart->format('Y-m');
        }

        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $gridStart = $monthStart->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $gridEnd = $monthEnd->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay();

        $gridStartStr = $gridStart->toDateString();
        $gridEndStr = $gridEnd->toDateString();
        $todayStr = $nowTz->toDateString();

        $dayMap = [];
        foreach (CarbonPeriod::create($gridStart, $gridEnd) as $dt) {
            $iso = $dt->toDateString();
            $dayMap[$iso] = [
                'date' => $iso,
                'day' => (int) $dt->day,
                'in_month' => $dt->month === $monthStart->month && $dt->year === $monthStart->year,
                'is_today' => $iso === $todayStr,
                'is_sunday' => $dt->dayOfWeekIso === 7,
                'date_label' => $dt->copy()->locale('id')->translatedFormat('l, d F Y'),
                'agendas' => [],
                'has_libur' => false,
                'is_closed_operational' => false,
                'stb' => [
                    'count' => 0,
                    'total_qty' => 0.0,
                    'total_qty_fmt' => '0',
                    'suppliers' => [],
                    'items' => [],
                ],
                'sales' => [
                    'count' => 0,
                    'total_omzet' => null,
                    'total_omzet_fmt' => null,
                    'tunai_count' => 0,
                    'non_tunai_count' => 0,
                ],
                'expired' => [
                    'count' => 0,
                    'items' => [],
                ],
                'guest_book' => [
                    'count' => 0,
                    'institutions' => [],
                    'guests' => [],
                ],
                'attendance' => [
                    'masuk_count' => 0,
                    'pulang_count' => 0,
                    'dinas_luar_count' => 0,
                    'izin_off_count' => 0,
                    'records' => [],
                    'day_offs' => [],
                ],
            ];
        }

        // 1a. Operational Agendas (Manual & Libur)
        if (Schema::hasTable('operational_agendas')) {
            $agendas = OperationalAgenda::with('creator')
                ->whereDate('start_date', '<=', $gridEndStr)
                ->whereRaw('COALESCE(end_date, start_date) >= ?', [$gridStartStr])
                ->orderBy('start_date')
                ->orderBy('start_time')
                ->get();

            foreach ($agendas as $ag) {
                $sDate = $ag->start_date ? $ag->start_date->copy()->startOfDay() : null;
                if (! $sDate) {
                    continue;
                }
                $eDate = $ag->end_date ? $ag->end_date->copy()->startOfDay() : $sDate->copy();
                if ($eDate->lt($sDate)) {
                    $eDate = $sDate->copy();
                }

                $spanStart = $sDate->lt($gridStart) ? $gridStart->copy() : $sDate;
                $spanEnd = $eDate->gt($gridEnd) ? $gridEnd->copy() : $eDate;

                $startTimeStr = $ag->start_time ? substr((string) $ag->start_time, 0, 5) : '';
                $endTimeStr = $ag->end_time ? substr((string) $ag->end_time, 0, 5) : '';
                $timeLabel = $startTimeStr !== ''
                    ? ($endTimeStr !== '' ? "{$startTimeStr} – {$endTimeStr} WIB" : "{$startTimeStr} WIB")
                    : 'Sepanjang Hari';

                $payload = [
                    'uid' => 'agenda-'.$ag->id,
                    'id' => $ag->id,
                    'source' => 'agenda',
                    'editable' => true,
                    'title' => $ag->title,
                    'category' => $ag->category,
                    'category_label' => $ag->category_label,
                    'start_date' => $sDate->toDateString(),
                    'end_date' => $ag->end_date?->toDateString(),
                    'start_time' => $startTimeStr,
                    'end_time' => $endTimeStr,
                    'time_label' => $timeLabel,
                    'is_closed_operational' => (bool) $ag->is_closed_operational,
                    'location' => $ag->location ?: '',
                    'description' => $ag->description ?: '',
                    'creator_name' => $ag->creator?->name ?? 'Manajer',
                ];

                foreach (CarbonPeriod::create($spanStart, $spanEnd) as $dt) {
                    $iso = $dt->toDateString();
                    if (! isset($dayMap[$iso])) {
                        continue;
                    }
                    $dayMap[$iso]['agendas'][] = $payload;
                    if ($ag->category === 'libur') {
                        $dayMap[$iso]['has_libur'] = true;
                    }
                    if ($ag->is_closed_operational) {
                        $dayMap[$iso]['is_closed_operational'] = true;
                    }
                }
            }
        }

        // 1b. Store Holidays dari Pengaturan Jadwal (otomatis ikut tampil sebagai layer Hari Libur)
        if (Schema::hasTable('store_holidays')) {
            $holidays = StoreHoliday::with('creator')
                ->whereDate('tanggal_mulai', '<=', $gridEndStr)
                ->whereDate('tanggal_selesai', '>=', $gridStartStr)
                ->orderBy('tanggal_mulai')
                ->get();

            foreach ($holidays as $hol) {
                $sDate = $hol->tanggal_mulai?->copy()->startOfDay();
                $eDate = $hol->tanggal_selesai?->copy()->startOfDay() ?? $sDate?->copy();
                if (! $sDate || ! $eDate) {
                    continue;
                }
                $spanStart = $sDate->lt($gridStart) ? $gridStart->copy() : $sDate;
                $spanEnd = $eDate->gt($gridEnd) ? $gridEnd->copy() : $eDate;

                $payload = [
                    'uid' => 'holiday-'.$hol->id,
                    'id' => null,
                    'source' => 'store_holiday',
                    'editable' => false,
                    'title' => $hol->nama_libur,
                    'category' => 'libur',
                    'category_label' => 'Hari Libur Gerai (Pengaturan)',
                    'start_date' => $sDate->toDateString(),
                    'end_date' => $eDate->toDateString(),
                    'start_time' => '',
                    'end_time' => '',
                    'time_label' => 'Sepanjang Hari',
                    'is_closed_operational' => (bool) $hol->disable_absensi,
                    'location' => 'Seluruh Gerai',
                    'description' => $hol->keterangan ?: 'Terdaftar pada Master Pengaturan Jadwal Buka & Libur.',
                    'creator_name' => $hol->creator?->name ?? 'Pengaturan Jadwal',
                ];

                foreach (CarbonPeriod::create($spanStart, $spanEnd) as $dt) {
                    $iso = $dt->toDateString();
                    if (! isset($dayMap[$iso])) {
                        continue;
                    }
                    $dayMap[$iso]['agendas'][] = $payload;
                    $dayMap[$iso]['has_libur'] = true;
                    if ($hol->disable_absensi) {
                        $dayMap[$iso]['is_closed_operational'] = true;
                    }
                }
            }
        }

        // 2. Penerimaan Barang / STB
        if (Schema::hasTable('stbs')) {
            $stbs = Stb::with(['supplier', 'items.product.unit'])
                ->whereBetween('tanggal_terima', [$gridStartStr.' 00:00:00', $gridEndStr.' 23:59:59'])
                ->orderBy('tanggal_terima')
                ->get();

            foreach ($stbs as $stb) {
                $iso = $stb->tanggal_terima?->copy()->setTimezone($tz)->toDateString();
                if (! $iso || ! isset($dayMap[$iso])) {
                    continue;
                }
                $qtySum = (float) $stb->items->sum('qty_diterima');
                $supName = $stb->supplier?->nama ?? '-';

                $dayMap[$iso]['stb']['count']++;
                $dayMap[$iso]['stb']['total_qty'] += $qtySum;
                $dayMap[$iso]['stb']['total_qty_fmt'] = $this->fmtNum($dayMap[$iso]['stb']['total_qty']);
                if ($supName !== '-' && ! in_array($supName, $dayMap[$iso]['stb']['suppliers'], true)) {
                    $dayMap[$iso]['stb']['suppliers'][] = $supName;
                }
                $dayMap[$iso]['stb']['items'][] = [
                    'id' => $stb->id,
                    'no_stb' => $stb->no_stb,
                    'no_do' => $stb->no_do ?: '-',
                    'supplier' => $supName,
                    'qc_status' => $stb->qc_status,
                    'item_count' => $stb->items->count(),
                    'total_qty_fmt' => $this->fmtNum($qtySum),
                    'jam' => $stb->tanggal_terima?->copy()->setTimezone($tz)->format('H:i').' '.kdkmp_tz_label(),
                ];
            }
        }

        // 3. Rekap Penjualan Harian (nominal omzet hanya untuk pengguna login)
        if (Schema::hasTable('sales')) {
            $sales = Sale::query()
                ->select(['id', 'tanggal_transaksi', 'total_grand', 'tipe_pembayaran'])
                ->whereBetween('tanggal_transaksi', [$gridStartStr.' 00:00:00', $gridEndStr.' 23:59:59'])
                ->get();

            $omzetByDate = [];
            foreach ($sales as $sale) {
                $iso = $sale->tanggal_transaksi?->copy()->setTimezone($tz)->toDateString();
                if (! $iso || ! isset($dayMap[$iso])) {
                    continue;
                }
                $dayMap[$iso]['sales']['count']++;
                if ($sale->tipe_pembayaran === 'tunai') {
                    $dayMap[$iso]['sales']['tunai_count']++;
                } else {
                    $dayMap[$iso]['sales']['non_tunai_count']++;
                }
                $omzetByDate[$iso] = ($omzetByDate[$iso] ?? 0.0) + (float) $sale->total_grand;
            }

            if ($includeSalesNominal) {
                foreach ($omzetByDate as $iso => $val) {
                    $dayMap[$iso]['sales']['total_omzet'] = $val;
                    $dayMap[$iso]['sales']['total_omzet_fmt'] = rupiah($val);
                }
            }
        }

        // 4. Peringatan Kedaluwarsa Produk (batch stok sisa > 0)
        if (Schema::hasTable('product_batches')) {
            $batches = ProductBatch::with(['product.unit', 'supplier'])
                ->where('qty_sisa', '>', 0)
                ->whereNotNull('expired_date')
                ->whereDate('expired_date', '>=', $gridStartStr)
                ->whereDate('expired_date', '<=', $gridEndStr)
                ->orderBy('expired_date')
                ->get();

            foreach ($batches as $batch) {
                $iso = $batch->expired_date?->toDateString();
                if (! $iso || ! isset($dayMap[$iso])) {
                    continue;
                }
                $dayMap[$iso]['expired']['count']++;
                $dayMap[$iso]['expired']['items'][] = [
                    'id' => $batch->id,
                    'kode_batch' => $batch->kode_batch,
                    'product_nama' => $batch->product?->nama ?? '-',
                    'sku' => $batch->product?->sku ?? '-',
                    'qty_sisa_fmt' => $this->fmtNum((float) $batch->qty_sisa),
                    'unit' => $batch->product?->unit?->nama ?? 'unit',
                    'supplier' => $batch->supplier?->nama ?? '-',
                ];
            }
        }

        // 5. Kunjungan Buku Tamu
        if (Schema::hasTable('guest_books')) {
            $guests = GuestBook::query()
                ->whereDate('visit_date', '>=', $gridStartStr)
                ->whereDate('visit_date', '<=', $gridEndStr)
                ->orderBy('visit_date')
                ->orderBy('visit_time')
                ->get();

            foreach ($guests as $gb) {
                $iso = $gb->visit_date?->toDateString();
                if (! $iso || ! isset($dayMap[$iso])) {
                    continue;
                }
                $inst = trim((string) ($gb->institution ?: 'Masyarakat Umum'));
                $dayMap[$iso]['guest_book']['count']++;
                if (! in_array($inst, $dayMap[$iso]['guest_book']['institutions'], true)) {
                    $dayMap[$iso]['guest_book']['institutions'][] = $inst;
                }
                $dayMap[$iso]['guest_book']['guests'][] = [
                    'id' => $gb->id,
                    'guest_name' => $gb->guest_name,
                    'institution' => $inst,
                    'visit_time' => $gb->visit_time ? substr((string) $gb->visit_time, 0, 5).' WIB' : '-',
                    'purpose' => $gb->purpose,
                    'host_received_by' => $gb->host_received_by ?: '-',
                ];
            }
        }

        // 6. Rekap Presensi Pegawai & Jadwal Izin/Off
        if (Schema::hasTable('attendances')) {
            $atts = Attendance::with(['user', 'employee'])
                ->whereDate('tanggal', '>=', $gridStartStr)
                ->whereDate('tanggal', '<=', $gridEndStr)
                ->orderBy('waktu_absen')
                ->get();

            $staffPerDay = [];
            foreach ($atts as $att) {
                $iso = $att->tanggal?->toDateString();
                if (! $iso || ! isset($dayMap[$iso])) {
                    continue;
                }
                $uid = (string) ($att->employee_id ?: ('u-'.$att->user_id));
                $staffName = $att->employee?->nama_lengkap ?? $att->user?->name ?? 'Staf';
                $staffRole = $att->employee?->jabatan ?? $att->user?->role_jabatan ?? '-';

                if (! isset($staffPerDay[$iso][$uid])) {
                    $staffPerDay[$iso][$uid] = [
                        'name' => $staffName,
                        'role' => $staffRole,
                        'masuk_time' => null,
                        'pulang_time' => null,
                        'dinas_luar' => false,
                    ];
                }

                $timeStr = $att->waktu_absen ? $att->waktu_absen->copy()->setTimezone($tz)->format('H:i') : '-';
                if ($att->tipe === 'masuk') {
                    $staffPerDay[$iso][$uid]['masuk_time'] = $timeStr;
                    if ($att->lokasi_absen === 'luar') {
                        $staffPerDay[$iso][$uid]['dinas_luar'] = true;
                    }
                } elseif ($att->tipe === 'pulang') {
                    $staffPerDay[$iso][$uid]['pulang_time'] = $timeStr;
                }
            }

            foreach ($staffPerDay as $iso => $members) {
                $col = collect(array_values($members));
                $dayMap[$iso]['attendance']['masuk_count'] = $col->filter(fn ($m) => $m['masuk_time'] !== null)->count();
                $dayMap[$iso]['attendance']['pulang_count'] = $col->filter(fn ($m) => $m['pulang_time'] !== null)->count();
                $dayMap[$iso]['attendance']['dinas_luar_count'] = $col->filter(fn ($m) => $m['dinas_luar'])->count();
                $dayMap[$iso]['attendance']['records'] = $col->all();
            }
        }

        if (Schema::hasTable('employee_day_offs')) {
            $dayOffs = EmployeeDayOff::with(['employee', 'user'])
                ->where('is_active', true)
                ->get();

            if ($dayOffs->isNotEmpty()) {
                foreach (CarbonPeriod::create($gridStart, $gridEnd) as $dt) {
                    $iso = $dt->toDateString();
                    foreach ($dayOffs as $off) {
                        if ($off->matchesDate($dt)) {
                            $dayMap[$iso]['attendance']['izin_off_count']++;
                            $dayMap[$iso]['attendance']['day_offs'][] = [
                                'name' => $off->employee?->nama_lengkap ?? $off->user?->name ?? '-',
                                'keterangan' => $off->keterangan ?: $off->jadwal_label,
                            ];
                        }
                    }
                }
            }
        }

        $monthDays = collect(array_values($dayMap))->filter(fn ($d) => $d['in_month']);
        $monthStats = [
            'agendas_count' => $monthDays->sum(fn ($d) => count($d['agendas'])),
            'libur_days' => $monthDays->filter(fn ($d) => $d['has_libur'])->count(),
            'stb_count' => $monthDays->sum(fn ($d) => $d['stb']['count']),
            'sales_count' => $monthDays->sum(fn ($d) => $d['sales']['count']),
            'expired_count' => $monthDays->sum(fn ($d) => $d['expired']['count']),
            'guest_count' => $monthDays->sum(fn ($d) => $d['guest_book']['count']),
        ];

        return [
            'month' => $monthStr,
            'month_label' => $monthStart->copy()->locale('id')->translatedFormat('F Y'),
            'prev_month' => $monthStart->copy()->subMonth()->format('Y-m'),
            'next_month' => $monthStart->copy()->addMonth()->format('Y-m'),
            'today' => $todayStr,
            'grid_start' => $gridStartStr,
            'grid_end' => $gridEndStr,
            'days' => array_values($dayMap),
            'month_stats' => $monthStats,
        ];
    }

    /**
     * Ringkasan 5 agenda/hari libur terdekat dalam 7 hari ke depan untuk widget halaman Home (/).
     */
    public function getUpcomingHomeAgendas(int $limit = 5): array
    {
        $tz = (string) $this->config->get('timezone', 'Asia/Jakarta');
        $start = Carbon::now($tz)->startOfDay();
        $end = $start->copy()->addDays(6)->startOfDay();
        $startStr = $start->toDateString();
        $endStr = $end->toDateString();

        $items = [];

        if (Schema::hasTable('operational_agendas')) {
            $agendas = OperationalAgenda::query()
                ->whereDate('start_date', '<=', $endStr)
                ->whereRaw('COALESCE(end_date, start_date) >= ?', [$startStr])
                ->orderBy('start_date')
                ->orderBy('start_time')
                ->get();

            foreach ($agendas as $ag) {
                $sDate = $ag->start_date?->copy()->startOfDay();
                $eDate = $ag->end_date?->copy()->startOfDay() ?? $sDate?->copy();
                if (! $sDate) {
                    continue;
                }
                $displayDate = $sDate->lt($start) ? $start->copy() : $sDate->copy();
                $startTimeStr = $ag->start_time ? substr((string) $ag->start_time, 0, 5) : '';
                $endTimeStr = $ag->end_time ? substr((string) $ag->end_time, 0, 5) : '';

                $items[] = [
                    'sort_key' => $displayDate->toDateString().'|'.($startTimeStr ?: '00:00'),
                    'title' => $ag->title,
                    'category' => $ag->category,
                    'category_label' => $ag->category_label,
                    'date_label' => $sDate->equalTo($eDate)
                        ? format_tanggal_id($sDate)
                        : format_tanggal_id($sDate).' – '.format_tanggal_id($eDate),
                    'is_today' => $displayDate->toDateString() === $startStr,
                    'time_label' => $startTimeStr !== ''
                        ? ($endTimeStr !== '' ? "{$startTimeStr} – {$endTimeStr} WIB" : "{$startTimeStr} WIB")
                        : 'Sepanjang Hari',
                    'is_closed_operational' => (bool) $ag->is_closed_operational,
                    'location' => $ag->location ?: null,
                ];
            }
        }

        if (Schema::hasTable('store_holidays')) {
            $holidays = StoreHoliday::query()
                ->whereDate('tanggal_mulai', '<=', $endStr)
                ->whereDate('tanggal_selesai', '>=', $startStr)
                ->orderBy('tanggal_mulai')
                ->get();

            foreach ($holidays as $hol) {
                $sDate = $hol->tanggal_mulai?->copy()->startOfDay();
                $eDate = $hol->tanggal_selesai?->copy()->startOfDay() ?? $sDate?->copy();
                if (! $sDate || ! $eDate) {
                    continue;
                }
                $displayDate = $sDate->lt($start) ? $start->copy() : $sDate->copy();
                $items[] = [
                    'sort_key' => $displayDate->toDateString().'|00:00',
                    'title' => $hol->nama_libur,
                    'category' => 'libur',
                    'category_label' => 'Hari Libur Gerai',
                    'date_label' => $sDate->equalTo($eDate)
                        ? format_tanggal_id($sDate)
                        : format_tanggal_id($sDate).' – '.format_tanggal_id($eDate),
                    'is_today' => $displayDate->toDateString() === $startStr,
                    'time_label' => 'Sepanjang Hari',
                    'is_closed_operational' => (bool) $hol->disable_absensi,
                    'location' => 'Seluruh Gerai',
                ];
            }
        }

        usort($items, fn (array $a, array $b) => strcmp($a['sort_key'], $b['sort_key']));

        return array_slice($items, 0, $limit);
    }

    private function fmtNum(float $num): string
    {
        if (abs($num - round($num)) < 0.005) {
            return number_format($num, 0, ',', '.');
        }

        return rtrim(rtrim(number_format($num, 2, ',', '.'), '0'), ',');
    }
}
