@extends('layouts.app')
@section('title', 'Kalender Operasional & Agenda Terpadu')

@section('content')
@php
    $canDeleteAgenda = auth()->user()?->isManager() || kdkmp_can('kalender', 'can_delete');
    $canEditAgenda = auth()->user()?->isManager() || auth()->user()?->role_jabatan === 'Asisten Manajer' || kdkmp_can('kalender', 'can_edit');

    $calCfg = [
        'initial' => $initialPayload,
        'categories' => $categories,
        'canCreate' => (bool) $canManageAgenda,
        'canEdit' => (bool) $canEditAgenda,
        'canDelete' => (bool) $canDeleteAgenda,
        'eventsUrl' => route('kalender.events'),
        'storeUrl' => route('kalender.store'),
        'baseAgendaUrl' => url('/kalender'),
        'penjualanBaseUrl' => route('penjualan.index'),
        'stbBaseUrl' => route('stb.index'),
        'kadaluwarsaUrl' => route('qc.index', ['tab' => 'kadaluwarsa']),
        'absensiUrl' => route('absensi.board'),
        'homeUrl' => route('home'),
    ];
@endphp

<div x-data="operationalCalendarPage()" x-init="boot()" class="space-y-5">
    <!-- Header, Navigasi Bulan & Filter Layer Interaktif -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h1 class="text-lg sm:text-xl font-extrabold text-slate-800 flex items-center gap-2">
                    <span>📅 Kalender Operasional &amp; Agenda Terpadu</span>
                    <span x-show="loading" x-cloak class="inline-block w-4 h-4 border-2 border-[#134E5E] border-t-transparent rounded-full animate-spin"></span>
                </h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    Pantau agenda manual, hari libur gerai, penerimaan STB, omzet penjualan POS, produk kedaluwarsa, buku tamu, dan presensi staf dalam satu kalender.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <!-- Navigasi Bulan -->
                <div class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-50 p-1 gap-1">
                    <button type="button" @click="loadMonth(cal.prev_month)"
                        class="px-2.5 py-1.5 rounded-lg hover:bg-white text-xs font-bold text-slate-700 transition cursor-pointer" title="Bulan Sebelumnya">
                        &lsaquo; Sebelumnya
                    </button>
                    <span class="px-3 py-1 text-xs sm:text-sm font-extrabold text-[#134E5E] min-w-[130px] text-center" x-text="cal.month_label"></span>
                    <button type="button" @click="loadMonth(cal.next_month)"
                        class="px-2.5 py-1.5 rounded-lg hover:bg-white text-xs font-bold text-slate-700 transition cursor-pointer" title="Bulan Berikutnya">
                        Berikutnya &rsaquo;
                    </button>
                </div>

                <button type="button" @click="goToday()"
                    class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition cursor-pointer">
                    Hari Ini
                </button>

                @if($canManageAgenda)
                    <button type="button" @click="openCreateAgenda(selectedDate)"
                        class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition cursor-pointer">
                        + Tambah Agenda
                    </button>
                @endif
            </div>
        </div>

        <!-- Filter Chip Layer Interaktif -->
        <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center gap-2 text-xs">
            <span class="text-[11px] font-extrabold text-slate-500 uppercase tracking-wide mr-1">Layer Tampil:</span>

            <template x-for="chip in layerChips" :key="chip.key">
                <button type="button"
                    @click="layers[chip.key] = !layers[chip.key]"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full border text-[11px] font-bold transition cursor-pointer select-none"
                    :class="layers[chip.key] ? chip.activeClass : 'bg-white border-slate-200 text-slate-400 hover:text-slate-600'">
                    <span class="w-2 h-2 rounded-full" :class="layers[chip.key] ? chip.dotClass : 'bg-slate-300'"></span>
                    <span x-text="chip.label"></span>
                </button>
            </template>
        </div>
    </div>

    <!-- Split View: Kiri 70% Grid Kalender + Kanan 30% Panel Detail Harian -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
        <!-- SISI KIRI (~70% Desktop): Grid Kalender 7 Kolom -->
        <div class="xl:col-span-8 bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-3 sm:p-5 space-y-3">
            <!-- Header Hari (Sen s/d Min) -->
            <div class="grid grid-cols-7 gap-1.5 sm:gap-2 text-center">
                <template x-for="(dayName, idx) in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="dayName">
                    <div class="py-2 rounded-xl text-[11px] sm:text-xs font-extrabold uppercase tracking-wide"
                        :class="idx === 6 ? 'bg-rose-50 text-rose-700' : 'bg-slate-50 text-slate-600'"
                        x-text="dayName"></div>
                </template>
            </div>

            <!-- Sel-Sel Tanggal -->
            <div class="grid grid-cols-7 gap-1.5 sm:gap-2">
                <template x-for="day in (cal.days || [])" :key="day.date">
                    <button type="button"
                        @click="selectDay(day.date)"
                        class="text-left rounded-xl border p-1.5 sm:p-2.5 min-h-[76px] sm:min-h-[112px] flex flex-col justify-between gap-1 transition cursor-pointer relative group"
                        :class="cellClass(day)">
                        <!-- Baris Nomor Tanggal & Indikator Kecil -->
                        <div class="flex items-center justify-between gap-1 w-full">
                            <span class="inline-flex items-center justify-center w-6 h-6 sm:w-7 sm:h-7 rounded-lg text-xs font-extrabold"
                                :class="day.is_today
                                    ? 'bg-[#16A34A] text-white shadow-2xs'
                                    : (day.is_sunday || day.has_libur ? 'text-rose-700' : (day.in_month ? 'text-slate-800' : 'text-slate-400'))"
                                x-text="day.day"></span>

                            <div class="flex items-center gap-1">
                                <span x-show="layers.expired && day.expired.count > 0"
                                    class="w-2 h-2 rounded-full bg-orange-500"
                                    :title="`${day.expired.count} batch kedaluwarsa`"></span>
                                <span x-show="layers.guest_book && day.guest_book.count > 0"
                                    class="w-2 h-2 rounded-full bg-teal-500"
                                    :title="`${day.guest_book.count} tamu berkunjung`"></span>
                                <span x-show="day.is_closed_operational && layers.libur"
                                    class="hidden sm:inline-block px-1.5 py-0.5 rounded bg-rose-600 text-white text-[9px] font-extrabold">
                                    TUTUP
                                </span>
                            </div>
                        </div>

                        <!-- Indikator Anti-Penuh (Maks. 3 pil + '+N lainnya') -->
                        <div class="space-y-1 w-full overflow-hidden">
                            <template x-for="(badge, bIdx) in visibleBadges(day)" :key="badge.key + '-' + bIdx">
                                <div class="px-1.5 py-0.5 rounded-md text-[10px] font-bold truncate leading-tight"
                                    :class="badge.cls"
                                    :title="badge.text"
                                    x-text="badge.text"></div>
                            </template>
                            <div x-show="extraBadgesCount(day) > 0"
                                class="text-[9px] sm:text-[10px] font-extrabold text-slate-500 px-1"
                                x-text="`+${extraBadgesCount(day)} lainnya`"></div>
                        </div>
                    </button>
                </template>
            </div>

            <!-- Legenda Warna -->
            <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-[11px] text-slate-500">
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded bg-rose-500"></span> Libur / Tutup</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded bg-amber-500"></span> Dropping</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded bg-blue-700"></span> Rapat / Kunjungan</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded bg-purple-600"></span> Opname / Keuangan</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded bg-emerald-600"></span> Penerimaan STB</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded bg-sky-600"></span> Penjualan POS</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-orange-500"></span> Expired</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-teal-500"></span> Buku Tamu</span>
            </div>
        </div>

        <!-- SISI KANAN (~30% Desktop / Bawah Mobile): Panel Detail Harian -->
        <div class="xl:col-span-4 xl:sticky xl:top-20 space-y-4">
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4">
                <!-- Header Tanggal Terpilih -->
                <div class="pb-3 border-b border-slate-100 space-y-2">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Detail Aktivitas Harian</div>
                            <h2 class="text-base font-extrabold text-[#134E5E] mt-0.5" x-text="selectedDay?.date_label || selectedDate"></h2>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span x-show="selectedDay?.is_today" class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">Hari Ini</span>
                            <span x-show="selectedDay?.is_closed_operational" class="px-2 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-extrabold">Tutup Operasional</span>
                        </div>
                    </div>

                    @if($canManageAgenda)
                        <button type="button" @click="openCreateAgenda(selectedDate)"
                            class="w-full py-2 px-3 rounded-xl border border-dashed border-[#134E5E]/50 bg-teal-50/50 hover:bg-teal-50 text-[#134E5E] text-xs font-bold transition cursor-pointer">
                            + Tambah Agenda di Tanggal Ini
                        </button>
                    @endif
                </div>

                <!-- 1. Kartu Agenda & Hari Libur -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between text-xs font-extrabold text-slate-700">
                        <span>📌 Agenda &amp; Hari Libur</span>
                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px]" x-text="filteredSelectedAgendas.length"></span>
                    </div>
                    <template x-if="filteredSelectedAgendas.length === 0">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 text-[11px] text-slate-400">
                            Tidak ada agenda manual atau hari libur pada tanggal ini.
                        </div>
                    </template>
                    <template x-for="ag in filteredSelectedAgendas" :key="ag.uid">
                        <div class="p-3 rounded-xl border space-y-1.5 text-xs" :class="agendaCardClass(ag.category)">
                            <div class="flex items-start justify-between gap-2">
                                <div class="space-y-0.5 min-w-0">
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-extrabold" :class="agendaBadgeClass(ag.category)" x-text="ag.category_label"></span>
                                    <div class="font-extrabold text-slate-900 leading-snug" x-text="ag.title"></div>
                                </div>
                                <template x-if="ag.editable && (canEdit || canDelete)">
                                    <div class="flex items-center gap-1 shrink-0">
                                        <button type="button" x-show="canEdit" @click="openEditAgenda(ag)"
                                            class="px-2 py-1 rounded-lg bg-white/80 hover:bg-white border border-slate-200 text-slate-700 text-[10px] font-bold cursor-pointer" title="Edit Agenda">
                                            ✏️
                                        </button>
                                        <button type="button" x-show="canDelete" @click="deleteAgenda(ag)"
                                            class="px-2 py-1 rounded-lg bg-white/80 hover:bg-rose-600 border border-rose-200 text-rose-600 hover:text-white text-[10px] font-bold cursor-pointer" title="Hapus Agenda">
                                            🗑️
                                        </button>
                                    </div>
                                </template>
                            </div>
                            <div class="text-[11px] text-slate-600 space-y-0.5">
                                <div>🕒 <strong x-text="ag.time_label"></strong></div>
                                <div x-show="ag.location">📍 <span x-text="ag.location"></span></div>
                                <div x-show="ag.is_closed_operational" class="inline-block px-2 py-0.5 rounded bg-rose-600 text-white text-[10px] font-extrabold">
                                    Gerai Tutup Operasional
                                </div>
                                <p x-show="ag.description" class="text-slate-600 pt-0.5 whitespace-pre-line" x-text="ag.description"></p>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- 2. Kartu Ringkasan Penjualan POS -->
                <div x-show="layers.sales" class="p-3.5 rounded-2xl bg-sky-50/70 border border-sky-200 space-y-2 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-extrabold text-sky-900">🛒 Ringkasan Penjualan POS</span>
                        <a :href="`${cfg.penjualanBaseUrl}?tab=penjualan&start_date=${selectedDate}&end_date=${selectedDate}`"
                            class="text-[11px] font-bold text-sky-700 hover:underline">Buka POS &rarr;</a>
                    </div>
                    <template x-if="(selectedDay?.sales?.count ?? 0) > 0">
                        <div class="grid grid-cols-2 gap-2 text-[11px]">
                            <div class="p-2 rounded-xl bg-white border border-sky-100">
                                <div class="text-slate-500">Jumlah Transaksi</div>
                                <div class="text-sm font-black text-sky-900" x-text="`${selectedDay.sales.count} Nota`"></div>
                                <div class="text-[10px] text-slate-400" x-text="`Tunai ${selectedDay.sales.tunai_count} • Non-Tunai ${selectedDay.sales.non_tunai_count}`"></div>
                            </div>
                            <div class="p-2 rounded-xl bg-white border border-sky-100">
                                <div class="text-slate-500">Total Omzet</div>
                                <div class="text-sm font-black text-emerald-700" x-text="selectedDay.sales.total_omzet_fmt || '-'"></div>
                            </div>
                        </div>
                    </template>
                    <template x-if="(selectedDay?.sales?.count ?? 0) === 0">
                        <div class="text-[11px] text-sky-800/70">Belum ada transaksi penjualan pada tanggal ini.</div>
                    </template>
                </div>

                <!-- 3. Kartu Penerimaan Barang (STB) -->
                <div x-show="layers.stb" class="p-3.5 rounded-2xl bg-emerald-50/70 border border-emerald-200 space-y-2 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-extrabold text-emerald-900">📦 Penerimaan Barang (STB)</span>
                        <a :href="`${cfg.stbBaseUrl}?tanggal_dari=${selectedDate}&tanggal_sampai=${selectedDate}`"
                            class="text-[11px] font-bold text-emerald-700 hover:underline">Lihat STB &rarr;</a>
                    </div>
                    <template x-if="(selectedDay?.stb?.count ?? 0) > 0">
                        <div class="space-y-1.5">
                            <template x-for="s in selectedDay.stb.items" :key="s.id">
                                <div class="p-2 rounded-xl bg-white border border-emerald-100 text-[11px]">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-mono font-bold text-[#134E5E]" x-text="s.no_stb"></span>
                                        <span class="px-1.5 py-0.5 rounded-full text-[9px] font-bold"
                                            :class="s.qc_status === 'completed' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                            x-text="s.qc_status === 'completed' ? 'Selesai QC' : 'Menunggu QC'"></span>
                                    </div>
                                    <div class="font-semibold text-slate-700 mt-0.5" x-text="s.supplier"></div>
                                    <div class="text-[10px] text-slate-500" x-text="`${s.item_count} jenis barang (${s.total_qty_fmt} unit POS) • DO: ${s.no_do}`"></div>
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="(selectedDay?.stb?.count ?? 0) === 0">
                        <div class="text-[11px] text-emerald-800/70">Tidak ada penerimaan STB pada tanggal ini.</div>
                    </template>
                </div>

                <!-- 4. Kartu Peringatan Kedaluwarsa Produk -->
                <div x-show="layers.expired" class="p-3.5 rounded-2xl bg-orange-50/70 border border-orange-200 space-y-2 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-extrabold text-orange-900">⚠️ Peringatan Kedaluwarsa</span>
                        <a :href="cfg.kadaluwarsaUrl" class="text-[11px] font-bold text-orange-700 hover:underline">Cek Batch &rarr;</a>
                    </div>
                    <template x-if="(selectedDay?.expired?.count ?? 0) > 0">
                        <div class="space-y-1.5">
                            <template x-for="ex in selectedDay.expired.items" :key="ex.id">
                                <div class="p-2 rounded-xl bg-white border border-orange-100 text-[11px]">
                                    <div class="font-bold text-slate-800" x-text="ex.product_nama"></div>
                                    <div class="text-[10px] text-orange-800 font-semibold">
                                        Batch <span class="font-mono" x-text="ex.kode_batch"></span> &bull; Sisa: <strong x-text="`${ex.qty_sisa_fmt} ${ex.unit}`"></strong>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="(selectedDay?.expired?.count ?? 0) === 0">
                        <div class="text-[11px] text-orange-800/70">Tidak ada batch produk yang jatuh kedaluwarsa pada tanggal ini.</div>
                    </template>
                </div>

                <!-- 5. Kartu Buku Tamu -->
                <div x-show="layers.guest_book" class="p-3.5 rounded-2xl bg-teal-50/70 border border-teal-200 space-y-2 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-extrabold text-[#134E5E]">👥 Buku Tamu (<span x-text="selectedDay?.guest_book?.count ?? 0"></span>)</span>
                        <a :href="`${cfg.homeUrl}?visit_date=${selectedDate}`" class="text-[11px] font-bold text-[#134E5E] hover:underline">Buku Tamu &rarr;</a>
                    </div>
                    <template x-if="(selectedDay?.guest_book?.count ?? 0) > 0">
                        <div class="space-y-1.5">
                            <template x-for="g in selectedDay.guest_book.guests" :key="g.id">
                                <div class="p-2 rounded-xl bg-white border border-teal-100 text-[11px]">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-bold text-slate-800" x-text="g.guest_name"></span>
                                        <span class="text-[10px] text-slate-500" x-text="g.visit_time"></span>
                                    </div>
                                    <div class="text-[10px] font-semibold text-[#134E5E]" x-text="g.institution"></div>
                                    <div class="text-[10px] text-slate-500 truncate" x-text="g.purpose"></div>
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="(selectedDay?.guest_book?.count ?? 0) === 0">
                        <div class="text-[11px] text-[#134E5E]/70">Belum ada kunjungan tamu tercatat pada tanggal ini.</div>
                    </template>
                </div>

                <!-- 6. Kartu Rekap Presensi Pegawai -->
                <div x-show="layers.attendance" class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="font-extrabold text-slate-800">🕒 Presensi Pegawai</span>
                        <a :href="cfg.absensiUrl" class="text-[11px] font-bold text-[#134E5E] hover:underline">Papan Hadir &rarr;</a>
                    </div>
                    <div class="grid grid-cols-3 gap-1.5 text-center text-[10px]">
                        <div class="p-1.5 rounded-lg bg-white border border-slate-200">
                            <div class="text-slate-400">Hadir</div>
                            <div class="text-xs font-extrabold text-emerald-700" x-text="selectedDay?.attendance?.masuk_count ?? 0"></div>
                        </div>
                        <div class="p-1.5 rounded-lg bg-white border border-slate-200">
                            <div class="text-slate-400">Pulang</div>
                            <div class="text-xs font-extrabold text-slate-700" x-text="selectedDay?.attendance?.pulang_count ?? 0"></div>
                        </div>
                        <div class="p-1.5 rounded-lg bg-white border border-slate-200">
                            <div class="text-slate-400">Izin / Off</div>
                            <div class="text-xs font-extrabold text-amber-700" x-text="selectedDay?.attendance?.izin_off_count ?? 0"></div>
                        </div>
                    </div>
                    <template x-if="(selectedDay?.attendance?.records || []).length > 0">
                        <div class="space-y-1 max-h-40 overflow-y-auto pt-1">
                            <template x-for="(rec, rIdx) in selectedDay.attendance.records" :key="rIdx">
                                <div class="flex items-center justify-between gap-2 px-2 py-1 rounded-lg bg-white border border-slate-100 text-[11px]">
                                    <div class="truncate">
                                        <span class="font-bold text-slate-700" x-text="rec.name"></span>
                                        <span x-show="rec.dinas_luar" class="ml-1 px-1 py-0.5 rounded bg-sky-100 text-sky-800 text-[9px] font-bold">DL</span>
                                    </div>
                                    <span class="font-mono text-[10px] text-slate-500 shrink-0" x-text="`${rec.masuk_time || '-'} / ${rec.pulang_time || '-'}`"></span>
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="(selectedDay?.attendance?.day_offs || []).length > 0">
                        <div class="space-y-1 pt-1 border-t border-slate-200/70">
                            <div class="text-[10px] font-bold text-amber-800">Jadwal Libur / Izin Staf:</div>
                            <template x-for="(off, oIdx) in selectedDay.attendance.day_offs" :key="oIdx">
                                <div class="text-[10px] text-slate-600">• <strong x-text="off.name"></strong> (<span x-text="off.keterangan"></span>)</div>
                            </template>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit Agenda Manual -->
    <div x-show="agendaModalOpen" x-cloak class="fixed inset-0 z-[75] flex items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-xs overflow-y-auto">
        <div @click.outside="agendaModalOpen = false" class="bg-white rounded-3xl shadow-2xl max-w-lg w-full p-5 sm:p-6 my-6 border border-slate-200 space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="font-extrabold text-base text-[#134E5E]" x-text="agendaForm.id ? 'Edit Agenda Operasional' : 'Tambah Agenda / Hari Libur Baru'"></h3>
                <button type="button" @click="agendaModalOpen = false" class="text-slate-400 hover:text-slate-700 font-bold text-lg px-1 cursor-pointer">✕</button>
            </div>

            <div x-show="formError" x-cloak class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold" x-text="formError"></div>

            <form @submit.prevent="submitAgenda()" class="space-y-3.5 text-xs">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Judul Agenda / Hari Libur *</label>
                    <input type="text" x-model="agendaForm.title" required placeholder="Contoh: Pengiriman Beras SPHP Tahap 2 / Libur Nasional"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Kategori Agenda *</label>
                    <select x-model="agendaForm.category" @change="if(agendaForm.category === 'libur' && !agendaForm.id) agendaForm.is_closed_operational = true"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                        @foreach($categories as $catK => $catL)
                            <option value="{{ $catK }}">{{ $catL }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Mulai *</label>
                        <input type="date" x-model="agendaForm.start_date" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Selesai <span class="font-normal text-slate-400">(Opsional)</span></label>
                        <input type="date" x-model="agendaForm.end_date" :min="agendaForm.start_date" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Jam Mulai (WIB)</label>
                        <input type="time" x-model="agendaForm.start_time" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Jam Selesai (WIB)</label>
                        <input type="time" x-model="agendaForm.end_time" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                </div>

                <label class="flex items-center gap-2.5 p-3 rounded-xl border border-rose-200 bg-rose-50/60 cursor-pointer">
                    <input type="checkbox" x-model="agendaForm.is_closed_operational" class="accent-rose-600 rounded">
                    <div class="text-xs">
                        <div class="font-bold text-rose-900">Tandai Gerai Tutup Operasional</div>
                        <div class="text-[10px] text-rose-700">Menampilkan penanda merah khusus bahwa layanan gerai libur/tutup pada tanggal tersebut.</div>
                    </div>
                </label>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Lokasi Kegiatan <span class="font-normal text-slate-400">(Opsional)</span></label>
                    <input type="text" x-model="agendaForm.location" placeholder="Contoh: Gerai KDKMP Desa Lawatan / Makodim 0712/Tegal"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Rincian / Catatan Persiapan <span class="font-normal text-slate-400">(Opsional)</span></label>
                    <textarea x-model="agendaForm.description" rows="3" placeholder="Tuliskan detail barang, peserta rapat, atau persiapan yang dibutuhkan..."
                        class="w-full rounded-xl border border-slate-300 p-3 text-xs"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="agendaModalOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 cursor-pointer">Batal</button>
                    <button type="submit" :disabled="saving" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-50 text-white text-xs font-bold shadow-xs cursor-pointer">
                        <span x-show="!saving" x-text="agendaForm.id ? 'Simpan Perubahan' : 'Simpan Agenda'"></span>
                        <span x-show="saving" x-cloak>Menyimpan...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
const KDKMP_CAL_CFG = @js($calCfg);

document.addEventListener('alpine:init', () => {
    if (!window.Alpine) return;
    window.Alpine.data('operationalCalendarPage', () => ({
        cfg: KDKMP_CAL_CFG,
        cal: KDKMP_CAL_CFG.initial || { days: [] },
        selectedDate: KDKMP_CAL_CFG.initial?.today || '',
        loading: false,
        canEdit: Boolean(KDKMP_CAL_CFG.canEdit),
        canDelete: Boolean(KDKMP_CAL_CFG.canDelete),

        agendaModalOpen: false,
        saving: false,
        formError: '',
        agendaForm: {
            id: null,
            title: '',
            category: 'dropping',
            start_date: '',
            end_date: '',
            start_time: '',
            end_time: '',
            is_closed_operational: false,
            location: '',
            description: '',
        },

        layers: {
            libur: true,
            dropping: true,
            rapat_kunjungan: true,
            opname_keuangan: true,
            stb: true,
            sales: true,
            expired: true,
            guest_book: true,
            attendance: true,
        },

        layerChips: [
            { key: 'libur', label: 'Hari Libur', dotClass: 'bg-rose-500', activeClass: 'bg-rose-50 border-rose-300 text-rose-800' },
            { key: 'dropping', label: 'Jadwal Dropping', dotClass: 'bg-amber-500', activeClass: 'bg-amber-50 border-amber-300 text-amber-800' },
            { key: 'rapat_kunjungan', label: 'Rapat & Kunjungan', dotClass: 'bg-blue-700', activeClass: 'bg-blue-50 border-blue-300 text-blue-900' },
            { key: 'opname_keuangan', label: 'Opname & Keuangan', dotClass: 'bg-purple-600', activeClass: 'bg-purple-50 border-purple-300 text-purple-800' },
            { key: 'stb', label: 'Penerimaan STB', dotClass: 'bg-emerald-600', activeClass: 'bg-emerald-50 border-emerald-300 text-emerald-800' },
            { key: 'sales', label: 'Penjualan POS', dotClass: 'bg-sky-600', activeClass: 'bg-sky-50 border-sky-300 text-sky-800' },
            { key: 'expired', label: 'Expired Produk', dotClass: 'bg-orange-500', activeClass: 'bg-orange-50 border-orange-300 text-orange-800' },
            { key: 'guest_book', label: 'Buku Tamu', dotClass: 'bg-teal-500', activeClass: 'bg-teal-50 border-teal-300 text-[#134E5E]' },
            { key: 'attendance', label: 'Presensi Pegawai', dotClass: 'bg-slate-600', activeClass: 'bg-slate-100 border-slate-300 text-slate-800' },
        ],

        boot() {
            const days = this.cal.days || [];
            if (!days.find(d => d.date === this.selectedDate)) {
                const firstInMonth = days.find(d => d.in_month) || days[0];
                this.selectedDate = firstInMonth ? firstInMonth.date : '';
            }
        },

        get selectedDay() {
            const days = this.cal.days || [];
            return days.find(d => d.date === this.selectedDate) || days[0] || null;
        },

        isAgendaCategoryVisible(category) {
            if (category === 'libur') return this.layers.libur;
            if (category === 'dropping') return this.layers.dropping;
            if (category === 'rapat_kunjungan') return this.layers.rapat_kunjungan;
            return this.layers.opname_keuangan;
        },

        get filteredSelectedAgendas() {
            const list = this.selectedDay?.agendas || [];
            return list.filter(a => this.isAgendaCategoryVisible(a.category));
        },

        selectDay(dateStr) {
            this.selectedDate = dateStr;
        },

        async loadMonth(monthStr, preserveSelectedDate = false) {
            this.loading = true;
            try {
                const res = await fetch(`${this.cfg.eventsUrl}?month=${encodeURIComponent(monthStr)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const json = await res.json();
                if (res.ok && json.ok && json.data) {
                    this.cal = json.data;
                    const days = this.cal.days || [];
                    if (!preserveSelectedDate || !days.find(d => d.date === this.selectedDate)) {
                        const todayCell = days.find(d => d.is_today);
                        const firstInMonth = days.find(d => d.in_month) || days[0];
                        this.selectedDate = (todayCell || firstInMonth)?.date || '';
                    }
                }
            } catch (e) {
                window.showToast?.('error', 'Gagal memuat data kalender.');
            } finally {
                this.loading = false;
            }
        },

        goToday() {
            const todayIso = this.cal.today || new Date().toISOString().slice(0, 10);
            const todayMonth = todayIso.slice(0, 7);
            this.selectedDate = todayIso;
            if (this.cal.month !== todayMonth) {
                this.loadMonth(todayMonth, true);
            }
        },

        cellClass(day) {
            const isSelected = day.date === this.selectedDate;
            const showLiburBg = (day.has_libur && this.layers.libur) || day.is_sunday;

            let cls = [];
            if (isSelected) {
                cls.push('border-[#134E5E] bg-teal-50/70 shadow-xs');
            } else if (showLiburBg && day.in_month) {
                cls.push('border-rose-200 bg-rose-50/70 hover:border-rose-300');
            } else if (day.in_month) {
                cls.push('border-slate-200 bg-white hover:border-[#134E5E]/50 hover:bg-slate-50/60');
            } else {
                cls.push('border-slate-100 bg-slate-50/70 opacity-60 hover:opacity-90');
            }

            if (day.is_today) {
                cls.push('ring-2 ring-[#16A34A]/70');
            }
            return cls.join(' ');
        },

        agendaPillClass(category) {
            if (category === 'libur') return 'bg-rose-100 text-rose-800 border border-rose-200';
            if (category === 'dropping') return 'bg-amber-100 text-amber-900 border border-amber-200';
            if (category === 'rapat_kunjungan') return 'bg-blue-100 text-blue-900 border border-blue-200';
            if (category === 'stock_opname' || category === 'pelaporan_keuangan') return 'bg-purple-100 text-purple-900 border border-purple-200';
            return 'bg-slate-100 text-slate-700 border border-slate-200';
        },

        agendaCardClass(category) {
            if (category === 'libur') return 'bg-rose-50/70 border-rose-200';
            if (category === 'dropping') return 'bg-amber-50/70 border-amber-200';
            if (category === 'rapat_kunjungan') return 'bg-blue-50/70 border-blue-200';
            if (category === 'stock_opname' || category === 'pelaporan_keuangan') return 'bg-purple-50/70 border-purple-200';
            return 'bg-slate-50 border-slate-200';
        },

        agendaBadgeClass(category) {
            if (category === 'libur') return 'bg-rose-100 text-rose-800';
            if (category === 'dropping') return 'bg-amber-100 text-amber-900';
            if (category === 'rapat_kunjungan') return 'bg-blue-100 text-blue-900';
            if (category === 'stock_opname' || category === 'pelaporan_keuangan') return 'bg-purple-100 text-purple-900';
            return 'bg-slate-200 text-slate-700';
        },

        allCellBadges(day) {
            const list = [];
            (day.agendas || []).forEach(ag => {
                if (this.isAgendaCategoryVisible(ag.category)) {
                    list.push({
                        key: ag.uid,
                        text: ag.title,
                        cls: this.agendaPillClass(ag.category),
                    });
                }
            });
            if (this.layers.stb && (day.stb?.count || 0) > 0) {
                list.push({
                    key: 'stb-' + day.date,
                    text: `${day.stb.count} STB`,
                    cls: 'bg-emerald-100 text-emerald-800 border border-emerald-200',
                });
            }
            if (this.layers.sales && (day.sales?.count || 0) > 0) {
                const txt = day.sales.total_omzet_fmt
                    ? `${day.sales.total_omzet_fmt} / ${day.sales.count} Trx`
                    : `${day.sales.count} Trx`;
                list.push({
                    key: 'sales-' + day.date,
                    text: txt,
                    cls: 'bg-sky-100 text-sky-900 border border-sky-200',
                });
            }
            if (this.layers.expired && (day.expired?.count || 0) > 0) {
                list.push({
                    key: 'exp-' + day.date,
                    text: `⚠️ ${day.expired.count} Exp`,
                    cls: 'bg-orange-100 text-orange-800 border border-orange-200',
                });
            }
            if (this.layers.guest_book && (day.guest_book?.count || 0) > 0) {
                list.push({
                    key: 'gb-' + day.date,
                    text: `👥 ${day.guest_book.count} Tamu`,
                    cls: 'bg-teal-100 text-[#134E5E] border border-teal-200',
                });
            }
            if (this.layers.attendance && (day.attendance?.masuk_count || 0) > 0) {
                list.push({
                    key: 'att-' + day.date,
                    text: `🕒 ${day.attendance.masuk_count} Hadir`,
                    cls: 'bg-slate-100 text-slate-700 border border-slate-200',
                });
            }
            return list;
        },

        visibleBadges(day) {
            return this.allCellBadges(day).slice(0, 3);
        },

        extraBadgesCount(day) {
            return Math.max(0, this.allCellBadges(day).length - 3);
        },

        openCreateAgenda(dateStr) {
            this.formError = '';
            this.agendaForm = {
                id: null,
                title: '',
                category: 'dropping',
                start_date: dateStr || this.selectedDate || this.cal.today || '',
                end_date: '',
                start_time: '',
                end_time: '',
                is_closed_operational: false,
                location: '',
                description: '',
            };
            this.agendaModalOpen = true;
        },

        openEditAgenda(ag) {
            this.formError = '';
            this.agendaForm = {
                id: ag.id,
                title: ag.title || '',
                category: ag.category || 'lainnya',
                start_date: ag.start_date || '',
                end_date: ag.end_date || '',
                start_time: ag.start_time || '',
                end_time: ag.end_time || '',
                is_closed_operational: Boolean(ag.is_closed_operational),
                location: ag.location || '',
                description: ag.description || '',
            };
            this.agendaModalOpen = true;
        },

        async submitAgenda() {
            this.saving = true;
            this.formError = '';
            const isEdit = Boolean(this.agendaForm.id);
            const url = isEdit
                ? `${this.cfg.baseAgendaUrl}/${this.agendaForm.id}`
                : this.cfg.storeUrl;

            try {
                const res = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                    },
                    body: JSON.stringify(this.agendaForm),
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
                    this.formError = firstErr || json.message || 'Gagal menyimpan agenda operasional.';
                    return;
                }
                this.agendaModalOpen = false;
                window.showToast?.('success', json.message || 'Agenda berhasil disimpan.');
                await this.loadMonth(this.cal.month, true);
            } catch (e) {
                this.formError = 'Terjadi kesalahan jaringan saat menyimpan agenda.';
            } finally {
                this.saving = false;
            }
        },

        async deleteAgenda(ag) {
            if (!ag?.id) return;
            let confirmed = true;
            if (window.Swal) {
                const res = await window.Swal.fire({
                    title: 'Hapus Agenda?',
                    text: `Agenda "${ag.title}" akan dihapus dari kalender.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Hapus',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#dc2626',
                });
                confirmed = Boolean(res.isConfirmed);
            }
            if (!confirmed) return;

            try {
                const res = await fetch(`${this.cfg.baseAgendaUrl}/${ag.id}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                    },
                });
                const json = await res.json();
                if (res.ok && json.ok) {
                    window.showToast?.('success', json.message || 'Agenda dihapus.');
                    await this.loadMonth(this.cal.month, true);
                } else {
                    window.showToast?.('error', json.message || 'Gagal menghapus agenda.');
                }
            } catch (e) {
                window.showToast?.('error', 'Gagal menghapus agenda.');
            }
        }
    }));
});
</script>
@endpush
@endsection
