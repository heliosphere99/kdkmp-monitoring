@extends('layouts.app')
@section('title', 'Papan Informasi Kehadiran Harian')

@section('content')
@php
    $dayName = \App\Models\StoreSchedule::DAYS[$selectedCarbon->dayOfWeekIso] ?? '';
    $isToday = $selectedDate === $todayDate;
@endphp

<div class="space-y-5">
    <!-- Top Information Header & Date Chooser -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full bg-teal-50 border border-teal-200 text-[#134E5E] text-[11px] font-bold mb-1.5">
                <span>📋 Papan Informasi Kehadiran Gerai</span>
                @if($isToday)
                    <span class="px-1.5 py-0.2 rounded-full bg-[#16A34A] text-white text-[9px]">HARI INI</span>
                @endif
            </div>
            <h1 class="text-lg font-extrabold text-[#134E5E]">
                Daftar Karyawan — {{ $dayName }}, {{ format_tanggal_id($selectedCarbon) }}
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Pantau seluruh karyawan yang hadir, jadwal off karyawan, serta status operasional &amp; hari libur resmi pada tanggal yang dipilih.
            </p>
        </div>

        <form method="GET" action="{{ route('absensi.board') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="q" value="{{ $q }}">
            <input type="hidden" name="status" value="{{ $statusFilter }}">

            <a href="{{ route('absensi.board', ['tanggal' => $prevDate, 'q' => $q, 'status' => $statusFilter]) }}"
               class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition">
                ← Sebelumnya
            </a>
            <input type="date" name="tanggal" value="{{ $selectedDate }}" onchange="this.form.submit()"
                   class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold text-slate-800 bg-white">
            <a href="{{ route('absensi.board', ['tanggal' => $todayDate, 'q' => $q, 'status' => $statusFilter]) }}"
               class="px-3 py-2 rounded-xl border {{ $isToday ? 'border-[#16A34A] bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-white hover:bg-slate-50 text-slate-700' }} text-xs font-bold transition">
                Hari Ini
            </a>
            <a href="{{ route('absensi.board', ['tanggal' => $nextDate, 'q' => $q, 'status' => $statusFilter]) }}"
               class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition">
                Berikutnya →
            </a>
        </form>
    </div>

    <!-- Store Schedule & Official Holiday Announcements -->
    <div class="grid grid-cols-1 {{ $holiday ? 'lg:grid-cols-2' : '' }} gap-4">
        @if($holiday)
            <div class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3.5 shadow-2xs flex items-start gap-3">
                <span class="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 inline-flex items-center justify-center flex-shrink-0 text-lg">🎉</span>
                <div class="text-xs text-rose-900">
                    <div class="font-extrabold text-rose-800 uppercase tracking-wide">
                        Jadwal Off Resmi / Hari Libur: {{ $holiday->nama_libur }}
                    </div>
                    <p class="mt-0.5">
                        Rentang: <strong>{{ format_tanggal_id($holiday->tanggal_mulai) }}</strong>
                        @if(!$holiday->tanggal_mulai->isSameDay($holiday->tanggal_selesai))
                            s/d <strong>{{ format_tanggal_id($holiday->tanggal_selesai) }}</strong>
                        @endif
                        &bull; Status Absensi: <strong>{{ $holiday->disable_absensi ? 'Dinonaktifkan' : 'Tetap Aktif' }}</strong>
                    </p>
                    @if($holiday->keterangan)
                        <p class="text-[11px] text-rose-700 mt-0.5">{{ $holiday->keterangan }}</p>
                    @endif
                </div>
            </div>
        @endif

        <div class="rounded-2xl border {{ ($schedule && !$schedule->is_open) ? 'border-rose-200 bg-rose-50/50' : 'border-teal-200 bg-teal-50/40' }} px-4 py-3.5 shadow-2xs flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 text-xs">
                <span class="w-9 h-9 rounded-xl {{ ($schedule && !$schedule->is_open) ? 'bg-rose-100 text-rose-700' : 'bg-teal-100 text-[#134E5E]' }} inline-flex items-center justify-center flex-shrink-0 text-base">🏪</span>
                <div>
                    <div class="font-extrabold text-slate-800">Jadwal Operasional Gerai ({{ $dayName }})</div>
                    <div class="text-slate-600 mt-0.5">
                        @if($schedule && $schedule->is_open)
                            Gerai Buka Pukul <strong>{{ substr((string) $schedule->open_time, 0, 5) }} – {{ substr((string) $schedule->close_time, 0, 5) }} WIB</strong>
                            @if($schedule->notes)
                                <span class="text-slate-500">({{ $schedule->notes }})</span>
                            @endif
                        @elseif($schedule)
                            <strong class="text-rose-700">Gerai Terjadwal Tutup (Off)</strong>
                            @if($schedule->notes)
                                <span class="text-slate-500">({{ $schedule->notes }})</span>
                            @endif
                        @endif
                    </div>
                </div>
            </div>
            <a href="{{ route('absensi.index') }}" class="px-3 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-xs font-bold text-[#134E5E] flex-shrink-0">
                Buka Absensi GPS
            </a>
        </div>
    </div>

    <!-- Summary Stat Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 text-xs">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
            <div class="text-slate-500 font-semibold">Total Karyawan Aktif</div>
            <div class="text-2xl font-black text-slate-800 mt-1">{{ $stats['total'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-emerald-200 p-4 shadow-2xs">
            <div class="text-emerald-700 font-bold">Hadir Lengkap</div>
            <div class="text-2xl font-black text-emerald-700 mt-1">{{ $stats['hadir_lengkap'] }}</div>
            <div class="text-[10px] text-slate-400">Cek In &amp; Cek Out</div>
        </div>
        <div class="bg-white rounded-2xl border border-sky-200 p-4 shadow-2xs">
            <div class="text-sky-700 font-bold">Sedang Bertugas</div>
            <div class="text-2xl font-black text-sky-700 mt-1">{{ $stats['bertugas'] }}</div>
            <div class="text-[10px] text-slate-400">Sudah Cek In</div>
        </div>
        <div class="bg-white rounded-2xl border border-amber-200 p-4 shadow-2xs">
            <div class="text-amber-700 font-bold">Jadwal Off Karyawan</div>
            <div class="text-2xl font-black text-amber-700 mt-1">{{ $stats['off_karyawan'] }}</div>
            <div class="text-[10px] text-slate-400">Libur Mingguan / Cuti</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs col-span-2 sm:col-span-1">
            <div class="text-slate-500 font-bold">Belum / Tidak Absen</div>
            <div class="text-2xl font-black text-slate-600 mt-1">{{ $stats['belum_hadir'] }}</div>
            <div class="text-[10px] text-slate-400">Menunggu kehadiran</div>
        </div>
    </div>

    <!-- Roster Filter & Board Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
        <form method="GET" action="{{ route('absensi.board') }}" class="flex flex-wrap items-center justify-between gap-3">
            <input type="hidden" name="tanggal" value="{{ $selectedDate }}">
            <div class="flex flex-wrap items-center gap-2.5 flex-1">
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama, no. pegawai, jabatan, atau keterangan..."
                       class="w-full sm:w-72 rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
                <select name="status" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Status</option>
                    <option value="hadir_lengkap" @selected($statusFilter === 'hadir_lengkap')>Hadir Lengkap</option>
                    <option value="bertugas" @selected($statusFilter === 'bertugas')>Sedang Bertugas (Cek In)</option>
                    <option value="off_karyawan" @selected($statusFilter === 'off_karyawan')>Jadwal Off Karyawan</option>
                    <option value="libur_resmi" @selected($statusFilter === 'libur_resmi')>Hari Libur Resmi</option>
                    <option value="gerai_tutup" @selected($statusFilter === 'gerai_tutup')>Gerai Tutup</option>
                    <option value="belum_hadir" @selected($statusFilter === 'belum_hadir')>Belum / Tidak Absen</option>
                </select>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Filter</button>
            </div>
            <div class="text-[11px] text-slate-500">
                Menampilkan <strong>{{ $rows->count() }}</strong> dari {{ $stats['total'] }} karyawan aktif
            </div>
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-3 text-center w-12">No</th>
                        <th class="px-3 py-3 text-left">Karyawan</th>
                        <th class="px-3 py-3 text-left">Jabatan</th>
                        <th class="px-3 py-3 text-left">Status Hari Ini</th>
                        <th class="px-3 py-3 text-center">Cek In</th>
                        <th class="px-3 py-3 text-center">Cek Out</th>
                        <th class="px-3 py-3 text-left">Keterangan (Hadir / Off / Libur)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($rows as $idx => $row)
                        @php
                            $emp = $row['employee'];
                            $fotoPath = $emp->pas_foto['local_path'] ?? '';
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3 py-2.5 text-center text-slate-500 font-semibold">{{ $idx + 1 }}</td>
                            <td class="px-3 py-2.5">
                                <div class="flex items-center gap-2.5">
                                    @if($fotoPath)
                                        <img src="{{ asset($fotoPath) }}" class="w-8 h-8 rounded-full object-cover border flex-shrink-0">
                                    @else
                                        <div class="w-8 h-8 rounded-full bg-[#134E5E]/10 text-[#134E5E] font-bold flex items-center justify-center flex-shrink-0 text-[11px]">
                                            {{ strtoupper(substr($emp->nama_lengkap, 0, 1)) }}
                                        </div>
                                    @endif
                                    <div>
                                        <div class="font-bold text-slate-800">{{ $emp->nama_lengkap }}</div>
                                        <div class="text-[10px] font-mono text-slate-500">{{ $emp->no_pegawai }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-2.5">
                                <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[10px] font-bold">{{ $emp->jabatan }}</span>
                            </td>
                            <td class="px-3 py-2.5">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-[10px] font-bold {{ $row['badge_class'] }}">
                                    {{ $row['status_label'] }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-center font-mono font-semibold {{ $row['masuk_jam'] ? 'text-emerald-700' : 'text-slate-400' }}">
                                {{ $row['masuk_jam'] ? $row['masuk_jam'].' '.kdkmp_tz_label() : '-' }}
                            </td>
                            <td class="px-3 py-2.5 text-center font-mono font-semibold {{ $row['pulang_jam'] ? 'text-[#134E5E]' : 'text-slate-400' }}">
                                {{ $row['pulang_jam'] ? $row['pulang_jam'].' '.kdkmp_tz_label() : '-' }}
                            </td>
                            <td class="px-3 py-2.5 text-slate-600">
                                <div>{{ $row['keterangan'] }}</div>
                                @if($row['active_off'] && !in_array($row['status_key'], ['off_karyawan'], true))
                                    <div class="text-[10px] text-amber-700 font-semibold mt-0.5">Jadwal Off: {{ $row['active_off']->jadwal_label }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-slate-400">Tidak ada data karyawan sesuai filter pada tanggal ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
