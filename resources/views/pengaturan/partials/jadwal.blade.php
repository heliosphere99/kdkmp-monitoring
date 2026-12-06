<div class="space-y-6" x-data="jadwalManager()">
    <!-- 0. Pengaturan Reset Harian & Toleransi Keterlambatan Cek In -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
        <div class="pb-3 border-b border-slate-100">
            <h2 class="text-sm font-extrabold text-[#134E5E] flex items-center gap-2">
                <span class="w-7 h-7 rounded-xl bg-emerald-50 text-[#16A34A] inline-flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z"/></svg>
                </span>
                Aturan Tombol Cek In, Reset Harian &amp; Cek Out Absensi
            </h2>
            <p class="text-[11px] text-slate-500 mt-1">Atur jam reset siklus absensi harian (default <strong>04:00</strong>) dan batas maksimal toleransi keterlambatan Cek In dari jam buka gerai. Tombol Cek Out otomatis baru dapat diklik saat memasuki jam tutup gerai.</p>
        </div>

        <form action="{{ route('pengaturan.general') }}" method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
            @csrf
            <input type="hidden" name="group" value="jadwal">
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Jam Reset Siklus Cek In Harian</label>
                <input type="time" name="settings[jam_reset_absensi]" value="{{ $settings['jam_reset_absensi'] ?? '04:00' }}" required
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-800">
                <p class="text-[10px] text-slate-400 mt-1">Default: 04:00 (Cek In di-reset setiap pagi).</p>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Maks. Toleransi Terlambat Cek In (Menit dari Buka Gerai)</label>
                <div class="flex items-center gap-2">
                    <input type="number" min="0" max="720" name="settings[toleransi_terlambat_menit]" value="{{ $settings['toleransi_terlambat_menit'] ?? '30' }}" required
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-800">
                    <span class="text-xs font-bold text-slate-500 flex-shrink-0">Menit</span>
                </div>
                <p class="text-[10px] text-slate-400 mt-1">Mis. buka 08:00 + toleransi 30 menit &rarr; Cek In maksimal 08:30.</p>
            </div>
            <div class="flex items-center justify-between md:justify-end gap-3">
                <div class="text-[11px] text-slate-600 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 md:hidden">
                    Cek Out aktif sesuai Jam Tutup tiap hari.
                </div>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold transition cursor-pointer">
                    Simpan Aturan Absensi
                </button>
            </div>
        </form>
    </div>

    <!-- 1. Setting Jadwal Buka Gerai KDKMP (Custom 7 Hari) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 pb-3 border-b border-slate-100">
            <div>
                <h2 class="text-sm font-extrabold text-[#134E5E] flex items-center gap-2">
                    <span class="w-7 h-7 rounded-xl bg-teal-50 text-[#134E5E] inline-flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </span>
                    Jadwal Operasional Buka Gerai KDKMP (Custom)
                </h2>
                <p class="text-[11px] text-slate-500 mt-1">Atur hari buka/tutup mingguan serta jam operasional gerai. Jika hari tertentu diatur <strong>Tutup</strong>, fitur absensi otomatis dinonaktifkan pada hari tersebut.</p>
            </div>
            <div class="flex flex-wrap gap-1.5">
                <button type="button" @click="applyPreset('mon_sat')" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition cursor-pointer">
                    Senin–Sabtu Buka
                </button>
                <button type="button" @click="applyPreset('everyday')" class="px-2.5 py-1.5 rounded-lg bg-teal-50 hover:bg-teal-100 text-[#134E5E] text-[11px] font-bold transition cursor-pointer">
                    Buka Setiap Hari
                </button>
                <button type="button" @click="applyPreset('standard_hours')" class="px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 text-[11px] font-bold transition cursor-pointer">
                    Set 08:00–17:00
                </button>
            </div>
        </div>

        <form action="{{ route('pengaturan.jadwal.save') }}" method="POST" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
                <template x-for="day in days" :key="day.day_of_week">
                    <div class="rounded-2xl border p-3.5 transition flex flex-col justify-between gap-3"
                         :class="day.is_open ? 'border-emerald-200 bg-emerald-50/20' : 'border-rose-200 bg-rose-50/40'">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-2.5">
                                <div>
                                    <p class="text-xs font-extrabold text-slate-800" x-text="day.day_name"></p>
                                    <p class="text-[10px] font-semibold" :class="day.is_open ? 'text-emerald-700' : 'text-rose-600'"
                                       x-text="day.is_open ? 'Gerai Buka' : 'Gerai Tutup (Off)'"></p>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="hidden" :name="`days[${day.day_of_week}][is_open]`" :value="day.is_open ? 1 : 0">
                                    <input type="checkbox" x-model="day.is_open" class="sr-only peer">
                                    <div class="w-10 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-[#16A34A]"></div>
                                </label>
                            </div>

                            <div class="grid grid-cols-2 gap-2" :class="!day.is_open ? 'opacity-50 pointer-events-none' : ''">
                                <div>
                                    <label class="text-[10px] font-bold text-slate-500 block mb-0.5">Jam Buka</label>
                                    <input type="time" :name="`days[${day.day_of_week}][open_time]`" x-model="day.open_time"
                                           class="w-full px-2 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700">
                                </div>
                                <div>
                                    <label class="text-[10px] font-bold text-slate-500 block mb-0.5">Jam Tutup</label>
                                    <input type="time" :name="`days[${day.day_of_week}][close_time]`" x-model="day.close_time"
                                           class="w-full px-2 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700">
                                </div>
                            </div>
                        </div>

                        <div>
                            <input type="text" :name="`days[${day.day_of_week}][notes]`" x-model="day.notes"
                                   placeholder="Catatan opsional (mis. Jam pendek)"
                                   class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-[11px] text-slate-600">
                        </div>
                    </div>
                </template>
            </div>

            <div class="flex items-center justify-between pt-2">
                <p class="text-[11px] text-slate-500">
                    Buka <strong class="text-emerald-700" x-text="days.filter(d => d.is_open).length"></strong> hari/minggu,
                    Tutup <strong class="text-rose-600" x-text="days.filter(d => !d.is_open).length"></strong> hari/minggu.
                </p>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition cursor-pointer">
                    Simpan Jadwal Buka Gerai
                </button>
            </div>
        </form>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
        <!-- 2. Jadwal Off Resmi Gerai (Libur Nasional / Cuti Bersama) -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <div class="pb-3 border-b border-slate-100">
                <h2 class="text-sm font-extrabold text-rose-800 flex items-center gap-2">
                    <span class="w-7 h-7 rounded-xl bg-rose-50 text-rose-600 inline-flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    </span>
                    Jadwal Off Resmi Gerai (Hari Libur Nasional / Khusus)
                </h2>
                <p class="text-[11px] text-slate-500 mt-1">Contoh: <strong>Libur Natal, Libur Lebaran, Cuti Bersama</strong>. Selama tanggal libur resmi aktif dan opsi kunci dicentang, fitur absensi otomatis <strong>dinonaktifkan</strong> untuk seluruh pengguna.</p>
            </div>

            <form action="{{ route('pengaturan.libur.store') }}" method="POST" class="bg-slate-50/70 rounded-xl border border-slate-200/80 p-3.5 space-y-3">
                @csrf
                <div>
                    <label class="text-[11px] font-bold text-slate-600 block mb-1">Nama Hari Libur Resmi</label>
                    <input type="text" name="nama_libur" required placeholder="Mis. Libur Hari Raya Idul Fitri 1448 H"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="text-[11px] font-bold text-slate-600 block mb-1">Tanggal Mulai</label>
                        <input type="date" name="tanggal_mulai" required value="{{ now()->toDateString() }}"
                               class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium">
                    </div>
                    <div>
                        <label class="text-[11px] font-bold text-slate-600 block mb-1">Tanggal Selesai</label>
                        <input type="date" name="tanggal_selesai" required value="{{ now()->toDateString() }}"
                               class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium">
                    </div>
                </div>
                <div>
                    <label class="text-[11px] font-bold text-slate-600 block mb-1">Keterangan (Opsional)</label>
                    <input type="text" name="keterangan" placeholder="Info tambahan bagi karyawan..."
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium">
                </div>
                <label class="flex items-center gap-2 text-xs font-semibold text-rose-800 cursor-pointer">
                    <input type="checkbox" name="disable_absensi" value="1" checked class="w-4 h-4 rounded text-rose-600">
                    Nonaktifkan fitur Absensi selama jadwal libur resmi ini berlangsung
                </label>
                <div class="text-right">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition cursor-pointer">
                        + Tambah Libur Resmi
                    </button>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 border-y border-slate-200 text-slate-500">
                        <tr>
                            <th class="px-3 py-2 text-left font-bold">Nama Libur</th>
                            <th class="px-3 py-2 text-left font-bold">Rentang Tanggal</th>
                            <th class="px-3 py-2 text-center font-bold">Status Absensi</th>
                            <th class="px-3 py-2 text-right font-bold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($storeHolidays as $h)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-3 py-2.5">
                                    <p class="font-bold text-slate-800">{{ $h->nama_libur }}</p>
                                    @if($h->keterangan)
                                        <p class="text-[10px] text-slate-400">{{ $h->keterangan }}</p>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-slate-600 font-medium whitespace-nowrap">
                                    {{ $h->tanggal_mulai->format('d/m/Y') }}
                                    @if(!$h->tanggal_mulai->isSameDay($h->tanggal_selesai))
                                        s/d {{ $h->tanggal_selesai->format('d/m/Y') }}
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $h->disable_absensi ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $h->disable_absensi ? 'Absensi Ditutup' : 'Info Saja' }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 text-right">
                                    <form action="{{ route('pengaturan.libur.destroy', $h) }}" method="POST" class="inline js-confirm"
                                          data-title="Hapus Jadwal Libur?" data-text="Jadwal {{ $h->nama_libur }} akan dihapus.">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="inline-flex items-center justify-center p-1.5 rounded-lg text-rose-600 hover:bg-rose-50 transition cursor-pointer" title="Hapus">
                                            <x-action-icon name="delete" />
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-3 py-6 text-center text-slate-400">Belum ada jadwal libur resmi terdaftar.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 3. Jadwal Off Karyawan (Personal / Per Orang) -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <div class="pb-3 border-b border-slate-100">
                <h2 class="text-sm font-extrabold text-amber-800 flex items-center gap-2">
                    <span class="w-7 h-7 rounded-xl bg-amber-50 text-amber-700 inline-flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    </span>
                    Jadwal Off Karyawan (Per Karyawan)
                </h2>
                <p class="text-[11px] text-slate-500 mt-1">Atur hari libur mingguan rutin atau tanggal cuti/off karyawan tertentu. <strong>Penting:</strong> Jadwal off karyawan <u>tidak</u> menonaktifkan absensi agar karyawan lain tetap bisa absen.</p>
            </div>

            <form action="{{ route('pengaturan.off.store') }}" method="POST" class="bg-amber-50/40 rounded-xl border border-amber-200/80 p-3.5 space-y-3"
                  x-data="{ tipeOff: 'mingguan' }">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="text-[11px] font-bold text-slate-600 block mb-1">Pilih Karyawan</label>
                        <select name="employee_id" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium">
                            <option value="">-- Pilih Karyawan --</option>
                            @foreach($employeesList as $emp)
                                <option value="{{ $emp->id }}">{{ $emp->nama_lengkap }} ({{ $emp->jabatan }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="text-[11px] font-bold text-slate-600 block mb-1">Jenis Jadwal Off</label>
                        <select name="tipe" x-model="tipeOff" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium">
                            <option value="mingguan">Rutin Mingguan (Pilih Hari)</option>
                            <option value="tanggal">Tanggal Khusus / Cuti</option>
                        </select>
                    </div>
                </div>

                <div x-show="tipeOff === 'mingguan'">
                    <label class="text-[11px] font-bold text-slate-600 block mb-1">Hari Off Mingguan</label>
                    <select name="hari_ke" :disabled="tipeOff !== 'mingguan'" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium">
                        @foreach(\App\Models\StoreSchedule::DAYS as $num => $dayLabel)
                            <option value="{{ $num }}">{{ $dayLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="tipeOff === 'tanggal'" class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="text-[11px] font-bold text-slate-600 block mb-1">Tanggal Mulai Off</label>
                        <input type="date" name="tanggal_mulai" :disabled="tipeOff !== 'tanggal'" value="{{ now()->toDateString() }}"
                               class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium">
                    </div>
                    <div>
                        <label class="text-[11px] font-bold text-slate-600 block mb-1">Tanggal Selesai Off</label>
                        <input type="date" name="tanggal_selesai" :disabled="tipeOff !== 'tanggal'" value="{{ now()->toDateString() }}"
                               class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium">
                    </div>
                </div>

                <div>
                    <label class="text-[11px] font-bold text-slate-600 block mb-1">Keterangan (Opsional)</label>
                    <input type="text" name="keterangan" placeholder="Mis. Shift Off Kasir / Cuti Keluarga"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium">
                </div>

                <div class="text-right">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition cursor-pointer">
                        + Simpan Jadwal Off Karyawan
                    </button>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 border-y border-slate-200 text-slate-500">
                        <tr>
                            <th class="px-3 py-2 text-left font-bold">Karyawan</th>
                            <th class="px-3 py-2 text-left font-bold">Jadwal Off</th>
                            <th class="px-3 py-2 text-left font-bold">Keterangan</th>
                            <th class="px-3 py-2 text-right font-bold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($employeeDayOffs as $off)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-3 py-2.5">
                                    <p class="font-bold text-slate-800">{{ $off->employee->nama_lengkap ?? '-' }}</p>
                                    <p class="text-[10px] text-slate-400">{{ $off->employee->jabatan ?? '' }}</p>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $off->tipe === 'mingguan' ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-700' }}">
                                        {{ $off->jadwal_label }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 text-slate-600">{{ $off->keterangan ?: '-' }}</td>
                                <td class="px-3 py-2.5 text-right">
                                    <form action="{{ route('pengaturan.off.destroy', $off) }}" method="POST" class="inline js-confirm"
                                          data-title="Hapus Jadwal Off?" data-text="Jadwal off untuk {{ $off->employee->nama_lengkap ?? 'karyawan' }} akan dihapus.">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="inline-flex items-center justify-center p-1.5 rounded-lg text-rose-600 hover:bg-rose-50 transition cursor-pointer" title="Hapus">
                                            <x-action-icon name="delete" />
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-3 py-6 text-center text-slate-400">Belum ada jadwal off karyawan terdaftar.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@php
    $initialDays = $storeSchedules->map(fn($s) => [
        'day_of_week' => $s->day_of_week,
        'day_name' => $s->day_name,
        'is_open' => (bool) $s->is_open,
        'open_time' => substr((string) $s->open_time, 0, 5),
        'close_time' => substr((string) $s->close_time, 0, 5),
        'notes' => $s->notes ?? '',
    ])->values();
@endphp

<script>
function jadwalManager() {
    return {
        days: @json($initialDays),
        applyPreset(preset) {
            if (preset === 'mon_sat') {
                this.days = this.days.map(d => ({ ...d, is_open: d.day_of_week <= 6 }));
            } else if (preset === 'everyday') {
                this.days = this.days.map(d => ({ ...d, is_open: true }));
            } else if (preset === 'standard_hours') {
                this.days = this.days.map(d => ({ ...d, open_time: '08:00', close_time: '17:00' }));
            }
        }
    };
}
</script>
