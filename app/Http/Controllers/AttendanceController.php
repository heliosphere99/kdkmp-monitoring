<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeDayOff;
use App\Models\StoreHoliday;
use App\Models\StoreSchedule;
use App\Models\User;
use App\Services\DynamicConfigService;
use App\Services\HybridMediaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Throwable;

class AttendanceController extends Controller
{
    public function index(Request $request, DynamicConfigService $configService, HybridMediaService $media)
    {
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $user = $request->user();
        $canViewAll = $user->isManager() || kdkmp_can('sdm', 'can_view') || kdkmp_can('laporan', 'can_view');

        $query = Attendance::with(['user', 'employee', 'storeSchedule', 'employeeDayOff']);
        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        }

        if ($q !== '') {
            $query->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%"));
        }
        if ($tgl = $request->query('tanggal')) {
            $query->whereDate('tanggal', $tgl);
        }
        if ($tipe = $request->query('tipe')) {
            $query->where('tipe', $tipe);
        }
        if ($lok = $request->query('lokasi_absen')) {
            $query->where('lokasi_absen', $lok);
        }
        if ($userId = $request->query('user_id')) {
            $query->where('user_id', $userId);
        }

        if (in_array($sort, ['tanggal', 'waktu_absen', 'tipe', 'lokasi_absen', 'status_area', 'status_ketepatan'], true)) {
            $query->orderBy($sort, $dir);
        } else {
            $query->latest('waktu_absen');
        }

        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $nowTz = now($tz);
        $cycle = $this->resolveAttendanceCycle($nowTz, $configService, $user);

        $todayRecords = $cycle['cycleRecords'];
        $todaySchedule = $cycle['schedule'];
        $todayHoliday = $cycle['holiday'];
        $userDayOff = $cycle['userDayOff'];
        $absensiDisabled = $cycle['absensiDisabled'];
        $disabledReason = $cycle['disabledReason'];

        $attendances = $query->paginate($perPage)->withQueryString();
        $users = $canViewAll ? User::orderBy('name')->get() : collect([$user]);

        $geofence = [
            'lat' => (float) $configService->get('gerai_lat', -6.915230),
            'lng' => (float) $configService->get('gerai_lng', 109.113410),
            'radius' => (float) $configService->get('gerai_radius_meter', 150),
            'polygon' => $configService->get('gerai_polygon_geojson', ''),
            'luas_m2' => $configService->get('gerai_luas_m2', ''),
            'keliling_m' => $configService->get('gerai_keliling_m', ''),
            'alamat_lengkap' => kdkmp_alamat_lengkap(),
            'jam_masuk' => $cycle['openStr'],
            'jam_pulang' => $cycle['closeStr'],
        ];

        $telegramConfigured = $media->isTelegramConfigured();

        return view('absensi.index', compact(
            'attendances',
            'todayRecords',
            'users',
            'canViewAll',
            'geofence',
            'todaySchedule',
            'todayHoliday',
            'userDayOff',
            'absensiDisabled',
            'disabledReason',
            'cycle',
            'telegramConfigured'
        ));
    }

    public function board(Request $request, DynamicConfigService $configService)
    {
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $todayCarbon = now($tz)->startOfDay();
        $rawDate = trim((string) $request->query('tanggal', $todayCarbon->toDateString()));

        try {
            $selectedCarbon = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)
                ? Carbon::createFromFormat('Y-m-d', $rawDate, $tz)->startOfDay()
                : $todayCarbon->copy();
        } catch (\Throwable) {
            $selectedCarbon = $todayCarbon->copy();
        }

        $selectedDate = $selectedCarbon->toDateString();
        $schedule = StoreSchedule::forDate($selectedCarbon);
        $holiday = StoreHoliday::activeForDate($selectedCarbon);

        $employees = Employee::with([
            'user',
            'dayOffs' => fn ($q) => $q->where('is_active', true),
        ])->where('is_active', true)->orderBy('no_pegawai')->get();

        $dayAttendances = Attendance::whereDate('tanggal', $selectedDate)
            ->orderBy('waktu_absen')
            ->get();

        $allRows = $employees->map(function (Employee $emp) use ($dayAttendances, $selectedCarbon, $holiday, $schedule, $tz) {
            $empLogs = $dayAttendances->filter(function (Attendance $att) use ($emp) {
                if ($att->employee_id) {
                    return (int) $att->employee_id === (int) $emp->id;
                }

                return $emp->user_id && (int) $att->user_id === (int) $emp->user_id;
            });

            $masuk = $empLogs->firstWhere('tipe', 'masuk');
            $pulang = $empLogs->firstWhere('tipe', 'pulang');
            $activeOff = $emp->dayOffs->first(fn (EmployeeDayOff $off) => $off->matchesDate($selectedCarbon));

            if ($masuk && $pulang) {
                $statusKey = 'hadir_lengkap';
                $statusLabel = $activeOff ? 'Hadir Saat Off (Lengkap)' : 'Hadir Lengkap';
                $badgeClass = 'bg-emerald-100 text-emerald-800 border-emerald-200';
                $keterangan = $activeOff
                    ? 'Masuk saat jadwal off: ' . ($activeOff->keterangan ?: $activeOff->jadwal_label)
                    : ($masuk->status_ketepatan . ' • ' . $masuk->status_area);
            } elseif ($masuk) {
                $statusKey = 'bertugas';
                $statusLabel = $activeOff ? 'Bertugas Saat Off' : 'Sedang Bertugas (Sudah Cek In)';
                $badgeClass = 'bg-sky-100 text-sky-800 border-sky-200';
                $keterangan = $activeOff
                    ? 'Bertugas saat jadwal off: ' . ($activeOff->keterangan ?: $activeOff->jadwal_label)
                    : ($masuk->status_ketepatan . ' • Menunggu Cek Out');
            } elseif ($pulang) {
                $statusKey = 'pulang_saja';
                $statusLabel = 'Cek Out Tanpa Cek In';
                $badgeClass = 'bg-indigo-100 text-indigo-800 border-indigo-200';
                $keterangan = 'Tercatat Cek Out pukul ' . $pulang->waktu_absen->timezone($tz)->format('H:i');
            } elseif ($holiday && $holiday->disable_absensi) {
                $statusKey = 'libur_resmi';
                $statusLabel = 'Hari Libur Resmi';
                $badgeClass = 'bg-rose-100 text-rose-800 border-rose-200';
                $keterangan = $holiday->nama_libur . ($holiday->keterangan ? " ({$holiday->keterangan})" : '');
            } elseif ($schedule && ! $schedule->is_open) {
                $statusKey = 'gerai_tutup';
                $statusLabel = 'Gerai Tutup';
                $badgeClass = 'bg-slate-200 text-slate-700 border-slate-300';
                $keterangan = "Gerai tutup sesuai jadwal hari {$schedule->day_name}" . ($schedule->notes ? " ({$schedule->notes})" : '');
            } elseif ($activeOff) {
                $statusKey = 'off_karyawan';
                $statusLabel = 'Jadwal Off Karyawan';
                $badgeClass = 'bg-amber-100 text-amber-800 border-amber-200';
                $keterangan = $activeOff->jadwal_label . ($activeOff->keterangan ? " — {$activeOff->keterangan}" : '');
            } else {
                $statusKey = 'belum_hadir';
                $statusLabel = 'Belum / Tidak Absen';
                $badgeClass = 'bg-slate-100 text-slate-600 border-slate-200';
                $keterangan = 'Belum tercatat absensi pada tanggal ini';
            }

            return [
                'employee' => $emp,
                'masuk' => $masuk,
                'pulang' => $pulang,
                'active_off' => $activeOff,
                'status_key' => $statusKey,
                'status_label' => $statusLabel,
                'badge_class' => $badgeClass,
                'keterangan' => $keterangan,
                'masuk_jam' => $masuk ? $masuk->waktu_absen->timezone($tz)->format('H:i') : null,
                'pulang_jam' => $pulang ? $pulang->waktu_absen->timezone($tz)->format('H:i') : null,
            ];
        });

        $stats = [
            'total' => $allRows->count(),
            'hadir_lengkap' => $allRows->where('status_key', 'hadir_lengkap')->count(),
            'bertugas' => $allRows->where('status_key', 'bertugas')->count(),
            'off_karyawan' => $allRows->where('status_key', 'off_karyawan')->count(),
            'belum_hadir' => $allRows->where('status_key', 'belum_hadir')->count(),
        ];

        $statusFilter = trim((string) $request->query('status', ''));
        $q = trim((string) $request->query('q', ''));

        $rows = $allRows->filter(function (array $row) use ($statusFilter, $q) {
            if ($statusFilter !== '' && $row['status_key'] !== $statusFilter) {
                return false;
            }
            if ($q !== '') {
                $needle = mb_strtolower($q);
                $haystack = mb_strtolower($row['employee']->nama_lengkap . ' ' . $row['employee']->no_pegawai . ' ' . $row['employee']->jabatan . ' ' . $row['keterangan']);

                return str_contains($haystack, $needle);
            }

            return true;
        })->values();

        $prevDate = $selectedCarbon->copy()->subDay()->toDateString();
        $nextDate = $selectedCarbon->copy()->addDay()->toDateString();
        $todayDate = $todayCarbon->toDateString();

        return view('absensi.board', compact(
            'rows',
            'stats',
            'selectedDate',
            'selectedCarbon',
            'prevDate',
            'nextDate',
            'todayDate',
            'schedule',
            'holiday',
            'statusFilter',
            'q',
            'tz'
        ));
    }

    public function store(Request $request, DynamicConfigService $configService, HybridMediaService $media)
    {
        $tz = (string) $configService->get('timezone', 'Asia/Jakarta');
        $now = now($tz);
        $user = $request->user();
        $cycle = $this->resolveAttendanceCycle($now, $configService, $user);

        if ($cycle['absensiDisabled']) {
            return back()->with('error', $cycle['disabledReason']);
        }

        $data = $request->validate([
            'tipe' => 'required|in:masuk,pulang',
            'lokasi_absen' => 'required|in:kantor,luar',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy_meters' => 'nullable|numeric|min:0',
            'catatan' => 'nullable|string|max:300',
            'selfie' => 'required|array|min:1|max:1',
        ], [
            'selfie.required' => 'Foto selfie wajib diambil menggunakan Kamera Live saat melakukan absensi.',
        ]);

        if ($data['tipe'] === 'masuk' && ! $cycle['canCheckIn']) {
            return back()->withInput()->with('error', $cycle['checkInReason']);
        }
        if ($data['tipe'] === 'pulang' && ! $cycle['canCheckOut']) {
            return back()->withInput()->with('error', $cycle['checkOutReason']);
        }

        $centerLat = (float) $configService->get('gerai_lat', -6.915230);
        $centerLng = (float) $configService->get('gerai_lng', 109.113410);
        $radius = (float) $configService->get('gerai_radius_meter', 150);
        $polygonRaw = (string) $configService->get('gerai_polygon_geojson', '');

        $lat = (float) $data['latitude'];
        $lng = (float) $data['longitude'];
        $distance = $this->haversineMeters($centerLat, $centerLng, $lat, $lng);

        $inArea = $distance <= $radius;
        if (! $inArea && $polygonRaw !== '') {
            $inArea = $this->pointInGeoJsonPolygon($lat, $lng, $polygonRaw);
        }
        $statusArea = $inArea ? 'Dalam Area Gerai' : 'Di Luar Area';

        if ($data['lokasi_absen'] === 'kantor' && ! $inArea) {
            $distRound = round($distance);
            return back()->withInput()->with('error', "Absen 'Di Kantor' ditolak: posisi GPS Anda berada di luar area/range gerai ({$distRound} m dari pusat, maks. {$radius} m). Pilih 'Di Luar Kantor' jika sedang dinas luar.");
        }

        $statusKetepatan = 'Pulang';
        if ($data['tipe'] === 'masuk') {
            $statusKetepatan = $now->lessThanOrEqualTo($cycle['openAt']) ? 'Tepat Waktu' : 'Terlambat';
        }

        $todaySchedule = $cycle['schedule'];
        $userDayOff = $cycle['userDayOff'];
        $statusJadwal = $userDayOff
            ? 'Masuk Saat Off (' . ($userDayOff->keterangan ?: $userDayOff->jadwal_label) . ')'
            : ($todaySchedule ? "Jadwal {$todaySchedule->day_name} ({$cycle['openStr']}-{$cycle['closeStr']})" : 'Sesuai Jadwal');

        $selfieInput = $request->input('selfie', []);
        $firstSelfie = is_array($selfieInput[0] ?? null) ? $selfieInput[0] : [];
        $dataUrl = (string) ($firstSelfie['data_url'] ?? '');

        $hashRaw = hash_hmac('sha256', $user->id.'|'.$now->toIso8601String(), (string) config('app.key'));
        $verificationHash = '#VERIF-'.strtoupper(substr($hashRaw, 0, 10));
        $geraiName = (string) $configService->get('gerai_name', 'KDKMP Desa Lawatan');
        $clientIp = (string) ($request->ip() ?: '-');
        $modeLabel = strtoupper($data['tipe']).($data['lokasi_absen'] === 'luar' ? ' / DINAS LUAR' : '');
        $serverTimeFormatted = $now->locale('id')->translatedFormat('l, d M Y').' • '.$now->format('H:i:s').' WIB';
        $gpsText = number_format($lat, 6).', '.number_format($lng, 6)." ({$statusArea})";

        $watermarkLines = [
            "PRESENSI RESMI • {$geraiName}",
            "{$user->name} ({$user->role_jabatan}) — {$modeLabel}",
            "Waktu Server WIB: {$serverTimeFormatted}",
            "GPS: {$gpsText} • IP: {$clientIp}",
            "Kode Validasi: {$verificationHash}",
        ];

        $caption = implode("\n", [
            '[PRESENSI '.strtoupper($data['tipe']).'] '.$user->name.' ('.$user->role_jabatan.')',
            'Waktu Server: '.$serverTimeFormatted,
            'Area: '.($data['lokasi_absen'] === 'luar' ? 'Di Luar Kantor' : 'Di Kantor')." — {$statusArea}",
            'GPS: '.number_format($lat, 6).', '.number_format($lng, 6)." | IP: {$clientIp}",
            'Validasi: '.$verificationHash,
        ]);

        $fotoSelfie = null;
        if ($dataUrl !== '' && $media->isTelegramConfigured()) {
            try {
                $fotoSelfie = $media->uploadBase64PhotoDirectToTelegram(
                    $dataUrl,
                    $caption,
                    $firstSelfie['name'] ?? null,
                    $watermarkLines
                );
            } catch (Throwable) {
                $fotoSelfie = null;
            }
        }

        if (! $fotoSelfie && $dataUrl !== '') {
            try {
                [$rawBin] = $media->decodeImageDataUrl($dataUrl);
                $stampedBin = $media->applyAttendanceWatermark($rawBin, $watermarkLines);
                $fotoSelfie = $media->storeBinaryImage(
                    $stampedBin,
                    'jpg',
                    'absensi',
                    $caption,
                    $firstSelfie['name'] ?? 'selfie-live.jpg',
                    false
                );
            } catch (Throwable) {
                $selfieArr = $media->processUploaderItems([], $selfieInput, 'absensi', "Absen {$data['tipe']} {$user->name}", 1, false);
                $fotoSelfie = $selfieArr[0] ?? null;
            }
        }

        if (is_array($fotoSelfie)) {
            $fotoSelfie['verification_hash'] = $verificationHash;
        }

        Attendance::create([
            'user_id' => $user->id,
            'employee_id' => $user->employee?->id,
            'store_schedule_id' => $todaySchedule?->id,
            'employee_day_off_id' => $userDayOff?->id,
            'tanggal' => $cycle['logicalDate'],
            'tipe' => $data['tipe'],
            'lokasi_absen' => $data['lokasi_absen'],
            'waktu_absen' => $now,
            'latitude' => $lat,
            'longitude' => $lng,
            'accuracy_meters' => $data['accuracy_meters'] ?? null,
            'distance_meters' => round($distance, 2),
            'status_area' => $statusArea,
            'status_ketepatan' => $statusKetepatan,
            'status_jadwal' => $statusJadwal,
            'foto_selfie' => $fotoSelfie,
            'verification_hash' => $verificationHash,
            'ip_address' => $clientIp,
            'catatan' => $data['catatan'] ?? null,
        ]);

        \App\Services\ActivityLogger::log(
            'PRESENSI',
            'Presensi',
            'Presensi ' . strtoupper((string) $data['tipe']) . " ({$data['lokasi_absen']}) • {$statusKetepatan}",
            $user,
            $request
        );

        return redirect()->route('absensi.index')
            ->with('success', "Absen {$data['tipe']} tercatat ({$statusArea}, {$statusKetepatan}).");
    }

    public function media(string $fileId, Request $request, HybridMediaService $media)
    {
        $user = $request->user();
        $canViewAll = $user->isManager() || kdkmp_can('sdm', 'can_view') || kdkmp_can('laporan', 'can_view');
        abort_unless($canViewAll || kdkmp_can('absensi', 'can_view'), 403);

        $candidates = Attendance::query()
            ->where('foto_selfie', 'like', '%'.$fileId.'%')
            ->get(['id', 'user_id', 'foto_selfie']);

        $matched = $candidates->first(fn (Attendance $att) => ($att->foto_selfie['telegram_file_id'] ?? null) === $fileId);
        abort_if(! $matched, 404, 'Foto presensi tidak ditemukan.');

        if (! $canViewAll && (int) $matched->user_id !== (int) $user->id) {
            abort(403, 'Anda tidak berhak melihat foto presensi karyawan lain.');
        }

        try {
            $stream = $media->streamFileFromTelegram($fileId);
        } catch (Throwable $e) {
            abort(502, $e->getMessage());
        }

        $ext = strtolower(pathinfo((string) ($stream['file_path'] ?? ''), PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => (string) ($matched->foto_selfie['mime_type'] ?? 'image/jpeg'),
        };

        return response($stream['body'], 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) $stream['size'],
            'Content-Disposition' => 'inline; filename="presensi-'.$matched->id.'.'.($ext ?: 'jpg').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function resolveAttendanceCycle(Carbon $nowTz, DynamicConfigService $configService, User $user): array
    {
        $resetRaw = (string) $configService->get('jam_reset_absensi', '04:00');
        $resetTime = preg_match('/^\d{2}:\d{2}$/', $resetRaw) ? $resetRaw : '04:00';
        $toleransiMenit = max(0, (int) $configService->get('toleransi_terlambat_menit', 30));

        $resetToday = $nowTz->copy()->setTimeFromTimeString($resetTime.':00');
        $beforeReset = $nowTz->lt($resetToday);
        $cycleBase = $beforeReset ? $resetToday->copy()->subDay()->startOfDay() : $nowTz->copy()->startOfDay();
        $logicalDate = $cycleBase->toDateString();

        $schedule = StoreSchedule::forDate($cycleBase);
        $holiday = StoreHoliday::activeForDate($cycleBase);
        $userDayOff = EmployeeDayOff::activeForUserOnDate($user, $cycleBase);

        $cycleRecords = Attendance::where('user_id', $user->id)
            ->whereDate('tanggal', $logicalDate)
            ->get()
            ->keyBy('tipe');

        $absensiDisabled = false;
        $disabledReason = null;
        if ($holiday && $holiday->disable_absensi) {
            $absensiDisabled = true;
            $tglMulai = format_tanggal_id($holiday->tanggal_mulai);
            $tglSelesai = format_tanggal_id($holiday->tanggal_selesai);
            $rangeText = $tglMulai === $tglSelesai ? $tglMulai : "{$tglMulai} s/d {$tglSelesai}";
            $disabledReason = "Absensi dinonaktifkan sementara karena Jadwal Off Resmi: {$holiday->nama_libur} ({$rangeText}).";
        } elseif ($schedule && ! $schedule->is_open) {
            $absensiDisabled = true;
            $disabledReason = "Gerai KDKMP terjadwal TUTUP hari ini ({$schedule->day_name}). Absensi dinonaktifkan sementara.";
        }

        $openStr = substr((string) ($schedule?->open_time ?: $configService->get('jam_masuk_standar', '08:00')), 0, 5);
        $closeStr = substr((string) ($schedule?->close_time ?: $configService->get('jam_pulang_standar', '17:00')), 0, 5);

        $openAt = $cycleBase->copy()->setTimeFromTimeString($openStr.':00');
        $maxCheckInAt = $openAt->copy()->addMinutes($toleransiMenit);
        $closeAt = $cycleBase->copy()->setTimeFromTimeString($closeStr.':00');
        if ($closeAt->lt($openAt)) {
            $closeAt->addDay();
        }

        if ($absensiDisabled) {
            $canCheckIn = false;
            $checkInReason = $disabledReason;
        } elseif ($beforeReset) {
            $canCheckIn = false;
            $checkInReason = "Tombol Cek In di-reset setiap pukul {$resetTime} WIB. Cek In hari baru dibuka mulai {$resetTime} WIB.";
        } elseif ($cycleRecords->has('masuk')) {
            $canCheckIn = false;
            $jamMasukDone = $cycleRecords->get('masuk')->waktu_absen->timezone($nowTz->timezone)->format('H:i');
            $checkInReason = "Sudah melakukan Cek In pada siklus hari ini (pukul {$jamMasukDone} WIB).";
        } elseif ($nowTz->gt($maxCheckInAt)) {
            $canCheckIn = false;
            $checkInReason = "Batas toleransi keterlambatan Cek In ({$toleransiMenit} menit dari buka gerai {$openStr}, maks. {$maxCheckInAt->format('H:i')} WIB) telah berakhir.";
        } else {
            $canCheckIn = true;
            $checkInReason = "Dibuka s/d {$maxCheckInAt->format('H:i')} WIB (buka {$openStr} + toleransi {$toleransiMenit} mnt).";
        }

        if ($absensiDisabled) {
            $canCheckOut = false;
            $checkOutReason = $disabledReason;
        } elseif ($cycleRecords->has('pulang')) {
            $canCheckOut = false;
            $jamPulangDone = $cycleRecords->get('pulang')->waktu_absen->timezone($nowTz->timezone)->format('H:i');
            $checkOutReason = "Sudah melakukan Cek Out pada siklus hari ini (pukul {$jamPulangDone} WIB).";
        } elseif ($nowTz->lt($closeAt)) {
            $canCheckOut = false;
            $checkOutReason = "Tombol Cek Out baru bisa diklik mulai jam tutup gerai ({$closeStr} WIB).";
        } else {
            $canCheckOut = true;
            $checkOutReason = "Aktif (jam tutup gerai {$closeStr} WIB telah tiba).";
        }

        return [
            'logicalDate' => $logicalDate,
            'resetTime' => $resetTime,
            'toleransiMenit' => $toleransiMenit,
            'openStr' => $openStr,
            'closeStr' => $closeStr,
            'openAt' => $openAt,
            'maxCheckInAt' => $maxCheckInAt,
            'maxCheckInStr' => $maxCheckInAt->format('H:i'),
            'closeAt' => $closeAt,
            'schedule' => $schedule,
            'holiday' => $holiday,
            'userDayOff' => $userDayOff,
            'cycleRecords' => $cycleRecords,
            'absensiDisabled' => $absensiDisabled,
            'disabledReason' => $disabledReason,
            'canCheckIn' => $canCheckIn,
            'checkInReason' => $checkInReason,
            'canCheckOut' => $canCheckOut,
            'checkOutReason' => $checkOutReason,
        ];
    }

    private function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function pointInGeoJsonPolygon(float $lat, float $lng, string $geoJsonString): bool
    {
        $decoded = json_decode($geoJsonString, true);
        if (! is_array($decoded)) {
            return false;
        }

        $ring = null;
        if (($decoded['type'] ?? '') === 'FeatureCollection') {
            $ring = $decoded['features'][0]['geometry']['coordinates'][0] ?? null;
        } elseif (($decoded['type'] ?? '') === 'Feature') {
            $ring = $decoded['geometry']['coordinates'][0] ?? null;
        } elseif (($decoded['type'] ?? '') === 'Polygon') {
            $ring = $decoded['coordinates'][0] ?? null;
        }

        if (! is_array($ring) || count($ring) < 3) {
            return false;
        }

        $inside = false;
        $count = count($ring);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $xi = (float) ($ring[$i][0] ?? 0); // lng
            $yi = (float) ($ring[$i][1] ?? 0); // lat
            $xj = (float) ($ring[$j][0] ?? 0);
            $yj = (float) ($ring[$j][1] ?? 0);

            $intersect = (($yi > $lat) !== ($yj > $lat))
                && ($lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi);
            if ($intersect) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
