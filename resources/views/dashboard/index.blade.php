@extends('layouts.app')
@section('title', 'Beranda')

@section('content')
@php
    $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
    $lat = (float) kdkmp_setting('gerai_lat', -6.91523);
    $lng = (float) kdkmp_setting('gerai_lng', 109.11341);
    $radius = (float) kdkmp_setting('gerai_radius_meter', 150);
    $polygon = kdkmp_setting('gerai_polygon_geojson', '');
    $luasM2 = kdkmp_setting('gerai_luas_m2', '');
    $kelilingM = kdkmp_setting('gerai_keliling_m', '');
    $geraiName = kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan');

    $mTotal = max(1, (float) ($kpi['omzet_month'] ?? 0));
    $tTotal = max(1, (float) ($kpi['omzet_today'] ?? 0));

    $monthSegCards = [
        ['label' => 'Agrinas Subsidi', 'val' => (float) ($kpi['omzet_agrinas_subsidi_month'] ?? 0), 'color' => 'bg-[#16A34A]', 'badge' => 'bg-emerald-50 text-emerald-800 border-emerald-200'],
        ['label' => 'Agrinas Non-Subsidi', 'val' => (float) ($kpi['omzet_agrinas_non_subsidi_month'] ?? 0), 'color' => 'bg-sky-600', 'badge' => 'bg-sky-50 text-sky-800 border-sky-200'],
        ['label' => 'UMKM Mitra', 'val' => (float) ($kpi['omzet_umkm_month'] ?? 0), 'color' => 'bg-amber-500', 'badge' => 'bg-amber-50 text-amber-800 border-amber-200'],
    ];
    $todaySegCards = [
        ['label' => 'Agrinas Subsidi', 'val' => (float) ($kpi['omzet_agrinas_subsidi_today'] ?? 0), 'color' => 'bg-[#16A34A]', 'badge' => 'bg-emerald-50 text-emerald-800 border-emerald-200'],
        ['label' => 'Agrinas Non-Subsidi', 'val' => (float) ($kpi['omzet_agrinas_non_subsidi_today'] ?? 0), 'color' => 'bg-sky-600', 'badge' => 'bg-sky-50 text-sky-800 border-sky-200'],
        ['label' => 'UMKM Mitra', 'val' => (float) ($kpi['omzet_umkm_today'] ?? 0), 'color' => 'bg-amber-500', 'badge' => 'bg-amber-50 text-amber-800 border-amber-200'],
    ];

    $tunaiWajib = max(0, (float) ($kpi['agrinas_tunai_omzet'] ?? 0));
    $tunaiDisetor = max(0, (float) ($kpi['agrinas_total_setor'] ?? 0));
    $agrinasProgress = $tunaiWajib > 0 ? min(100, round(($tunaiDisetor / $tunaiWajib) * 100, 1)) : 100;
@endphp

<div class="space-y-5" x-data="kdkmpDashboardPage()">
    {{-- 1. Hero Command Banner (Teal-Emerald KDKMP Identity + Jam Live + Status Shift) --}}
    <div class="relative overflow-hidden bg-gradient-to-br from-[#134E5E] via-[#114655] to-[#0B323E] rounded-2xl p-5 sm:p-6 text-white shadow-md border border-[#1a6275]/40">
        <div class="pointer-events-none absolute -right-14 -top-14 w-56 h-56 rounded-full bg-emerald-400/10 blur-2xl"></div>
        <div class="pointer-events-none absolute right-24 -bottom-16 w-44 h-44 rounded-full bg-white/5 blur-xl"></div>

        <div class="relative flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/10 border border-white/15 text-[11px] font-bold uppercase tracking-wider text-emerald-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                        Dashboard Operasional Gerai
                    </span>

                    @if($activeShift)
                        <a href="{{ route('penjualan.index', ['tab' => 'tutup-shift']) }}"
                           class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-500/20 border border-emerald-400/40 text-[11px] font-bold text-emerald-100 hover:bg-emerald-500/30 transition">
                            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                            Shift Aktif: {{ $activeShift->opener?->name ?? 'Kasir' }}
                        </a>
                    @else
                        <a href="{{ route('penjualan.index', ['tab' => 'tutup-shift']) }}"
                           class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-amber-400/20 border border-amber-300/40 text-[11px] font-bold text-amber-100 hover:bg-amber-400/30 transition">
                            <span class="w-2 h-2 rounded-full bg-amber-300"></span>
                            Kasir Belum Open Shift
                        </a>
                    @endif
                </div>

                <div>
                    <h1 class="text-xl sm:text-2xl font-black tracking-tight">{{ $geraiName }}</h1>
                    <p class="text-xs text-white/80 mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                        <span>{{ format_tanggal_id(now($tz)) }}</span>
                        <span>&bull;</span>
                        <span class="font-mono font-bold text-emerald-200" x-text="clockText"></span>
                        <span>&bull;</span>
                        <span>Selamat bertugas, <strong class="text-white">{{ auth()->user()->name }}</strong> ({{ auth()->user()->role_jabatan }})</span>
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if(kdkmp_can('penjualan', 'can_create'))
                    <a href="{{ route('penjualan.index') }}" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-500 text-white text-xs font-bold shadow-sm transition">
                        <i class="fa-solid fa-cash-register"></i>
                        <span>+ Transaksi Baru</span>
                    </a>
                @endif
                @if(kdkmp_can('absensi', 'can_create'))
                    <a href="{{ route('absensi.index') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white/15 hover:bg-white/25 border border-white/15 text-xs font-bold transition">
                        <i class="fa-solid fa-location-dot text-emerald-300"></i>
                        <span>Absensi GPS</span>
                    </a>
                @endif
                @if(kdkmp_can('stb', 'can_create'))
                    <a href="{{ route('stb.index') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-xs font-bold transition">
                        <i class="fa-solid fa-boxes-stacked text-sky-200"></i>
                        <span>STB Masuk</span>
                    </a>
                @endif
                @if(kdkmp_can('kalender', 'can_view'))
                    <a href="{{ route('kalender.index') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-xs font-bold transition">
                        <i class="fa-regular fa-calendar text-amber-200"></i>
                        <span>Kalender</span>
                    </a>
                @endif
            </div>
        </div>
    </div>

    {{-- 2. 4 KPI Utama Interaktif --}}
    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {{-- KPI 1: Omzet Penjualan (Switch Hari Ini / Bulan Ini) --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs hover:shadow-md hover:border-teal-300/80 transition-all flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-500">Omzet Penjualan</span>
                    <div class="inline-flex rounded-lg bg-slate-100 p-0.5 text-[10px] font-bold">
                        <button type="button" @click="kpiPeriod = 'today'"
                                :class="kpiPeriod === 'today' ? 'bg-[#134E5E] text-white shadow-2xs' : 'text-slate-600'"
                                class="px-2 py-0.5 rounded-md transition cursor-pointer">Hari Ini</button>
                        <button type="button" @click="kpiPeriod = 'month'"
                                :class="kpiPeriod === 'month' ? 'bg-[#134E5E] text-white shadow-2xs' : 'text-slate-600'"
                                class="px-2 py-0.5 rounded-md transition cursor-pointer">Bulan Ini</button>
                    </div>
                </div>

                <div x-show="kpiPeriod === 'today'" class="mt-2.5">
                    <div class="flex items-baseline justify-between gap-2">
                        <div class="text-2xl font-black text-[#134E5E]">{{ rupiah($kpi['omzet_today']) }}</div>
                        <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold shrink-0">{{ $kpi['transaksi_count'] }} trx</span>
                    </div>
                    <div class="mt-1 flex items-center gap-1.5 text-[10.5px]">
                        @if($kpi['omzet_growth_pct'] >= 0)
                            <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">&#9650; +{{ number_format((float) $kpi['omzet_growth_pct'], 1, ',', '.') }}%</span>
                        @else
                            <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 font-bold">&#9660; {{ number_format((float) $kpi['omzet_growth_pct'], 1, ',', '.') }}%</span>
                        @endif
                        <span class="text-slate-400">vs kemarin ({{ rupiah($kpi['omzet_yesterday']) }})</span>
                    </div>
                </div>

                <div x-show="kpiPeriod === 'month'" x-cloak class="mt-2.5">
                    <div class="flex items-baseline justify-between gap-2">
                        <div class="text-2xl font-black text-[#134E5E]">{{ rupiah($kpi['omzet_month']) }}</div>
                        <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[10px] font-bold shrink-0">{{ $kpi['transaksi_month'] }} trx</span>
                    </div>
                    <div class="mt-1 text-[10.5px] text-slate-400">Akumulasi bulan {{ now($tz)->translatedFormat('F Y') }}</div>
                </div>
            </div>

            <div class="mt-3 pt-2.5 border-t border-slate-100 text-[11px] text-slate-600 space-y-0.5">
                <template x-if="kpiPeriod === 'today'">
                    <div class="space-y-0.5">
                        <div class="flex justify-between"><span>Agrinas Subsidi:</span><strong class="text-emerald-700">{{ rupiah($kpi['omzet_agrinas_subsidi_today']) }}</strong></div>
                        <div class="flex justify-between"><span>Agrinas Non-Subsidi:</span><strong class="text-sky-700">{{ rupiah($kpi['omzet_agrinas_non_subsidi_today']) }}</strong></div>
                        <div class="flex justify-between"><span>UMKM:</span><strong class="text-amber-700">{{ rupiah($kpi['omzet_umkm_today']) }}</strong></div>
                        <div class="flex justify-between text-slate-400"><span>Tunai / Non-Tunai:</span><span>{{ rupiah($kpi['tunai_today']) }} / {{ rupiah($kpi['non_tunai_today']) }}</span></div>
                    </div>
                </template>
                <template x-if="kpiPeriod === 'month'">
                    <div class="space-y-0.5">
                        <div class="flex justify-between"><span>Agrinas Subsidi:</span><strong class="text-emerald-700">{{ rupiah($kpi['omzet_agrinas_subsidi_month']) }}</strong></div>
                        <div class="flex justify-between"><span>Agrinas Non-Subsidi:</span><strong class="text-sky-700">{{ rupiah($kpi['omzet_agrinas_non_subsidi_month']) }}</strong></div>
                        <div class="flex justify-between"><span>UMKM:</span><strong class="text-amber-700">{{ rupiah($kpi['omzet_umkm_month']) }}</strong></div>
                        <div class="flex justify-between text-slate-400"><span>Tunai / Non-Tunai:</span><span>{{ rupiah($kpi['tunai_month']) }} / {{ rupiah($kpi['non_tunai_month']) }}</span></div>
                    </div>
                </template>
            </div>
        </div>

        {{-- KPI 2: Peringatan Stok Kritis & Expired (Switchable) --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs hover:shadow-md hover:border-teal-300/80 transition-all flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-500">Peringatan Stok &amp; Expired</span>
                    <a href="{{ route('qc.index', ['tab' => 'kadaluwarsa']) }}" class="px-2 py-0.5 rounded-full {{ ($kpi['stok_kritis_count'] + $kpi['expired_soon_count'] + $kpi['expired_already_count']) > 0 ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }} text-[10px] font-bold hover:underline">Monitor →</a>
                </div>

                <div class="mt-2.5 grid grid-cols-2 gap-2">
                    <button type="button" @click="alertFocus = 'stok'"
                            :class="alertFocus === 'stok' ? 'border-rose-300 bg-rose-50/70' : 'border-slate-200 bg-slate-50/60'"
                            class="text-left p-2 rounded-xl border transition cursor-pointer">
                        <div class="text-xl font-black {{ $kpi['stok_kritis_count'] > 0 ? 'text-rose-600' : 'text-slate-800' }}">{{ $kpi['stok_kritis_count'] }}</div>
                        <div class="text-[10.5px] font-semibold text-slate-600">Stok Kritis</div>
                    </button>
                    <button type="button" @click="alertFocus = 'exp'"
                            :class="alertFocus === 'exp' ? 'border-amber-300 bg-amber-50/70' : 'border-slate-200 bg-slate-50/60'"
                            class="text-left p-2 rounded-xl border transition cursor-pointer">
                        <div class="text-xl font-black {{ ($kpi['expired_soon_count'] + $kpi['expired_already_count']) > 0 ? 'text-amber-600' : 'text-slate-800' }}">{{ $kpi['expired_soon_count'] + $kpi['expired_already_count'] }}</div>
                        <div class="text-[10.5px] font-semibold text-slate-600">Exp &le;{{ $kpi['expired_threshold'] }}h</div>
                    </button>
                </div>
            </div>

            <div class="mt-3 pt-2.5 border-t border-slate-100 text-[11px] text-slate-600 space-y-1">
                <div x-show="alertFocus === 'stok'" class="space-y-0.5">
                    @forelse($stokKritisList->take(3) as $sk)
                        <div class="flex justify-between gap-2">
                            <span class="truncate">{{ $sk->nama }}</span>
                            <strong class="text-rose-600 shrink-0">{{ rtrim(rtrim(number_format($sk->stok_jual, 2, ',', '.'), '0'), ',') }} {{ $sk->unit?->nama }}</strong>
                        </div>
                    @empty
                        <div class="text-emerald-600 font-semibold">Semua stok aman di atas batas kritis.</div>
                    @endforelse
                </div>
                <div x-show="alertFocus === 'exp'" x-cloak class="space-y-0.5">
                    @forelse($expiredBatches->take(3) as $ebMini)
                        <div class="flex justify-between gap-2">
                            <span class="truncate">{{ $ebMini->product?->nama ?? '-' }}</span>
                            <strong class="text-amber-700 shrink-0">{{ $ebMini->expired_date?->format('d/m/y') }}</strong>
                        </div>
                    @empty
                        <div class="text-emerald-600 font-semibold">Tidak ada batch mendekati kedaluwarsa.</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- KPI 3: Saldo Fisik Gas LPG + Proporsi Visual --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs hover:shadow-md hover:border-teal-300/80 transition-all flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-500">Saldo Fisik Tabung Gas LPG</span>
                    <a href="{{ route('qc.index', ['tab' => 'gas']) }}" class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 text-[10px] font-bold hover:underline">Sirkulasi →</a>
                </div>
                <div class="mt-2.5 space-y-2.5 text-xs">
                    @forelse($gasBalances as $gb)
                        @php
                            $gTotal = max(1, (int) $gb->isi_layak_jual + (int) $gb->kosong_layak_tukar + (int) $gb->tabung_rusak);
                            $pIsi = round(($gb->isi_layak_jual / $gTotal) * 100, 1);
                            $pKos = round(($gb->kosong_layak_tukar / $gTotal) * 100, 1);
                            $pRus = max(0, 100 - $pIsi - $pKos);
                        @endphp
                        <div class="p-2 rounded-xl bg-slate-50 border border-slate-100">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-extrabold text-slate-800">{{ $gb->ukuran_gas }}</span>
                                <span class="text-[10.5px]">
                                    <strong class="text-emerald-700">{{ $gb->isi_layak_jual }} Isi</strong> &bull;
                                    <strong class="text-sky-700">{{ $gb->kosong_layak_tukar }} Kosong</strong> &bull;
                                    <strong class="text-rose-600">{{ $gb->tabung_rusak }} Rusak</strong>
                                </span>
                            </div>
                            <div class="mt-1.5 w-full h-1.5 rounded-full bg-slate-200 overflow-hidden flex">
                                <div class="bg-[#16A34A] h-full" style="width: {{ $pIsi }}%"></div>
                                <div class="bg-sky-500 h-full" style="width: {{ $pKos }}%"></div>
                                <div class="bg-rose-500 h-full" style="width: {{ $pRus }}%"></div>
                            </div>
                        </div>
                    @empty
                        <div class="text-slate-400 text-xs py-4 text-center">Belum ada data tabung LPG.</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- KPI 4: Status Setoran Rekening Agrinas --}}
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs hover:shadow-md hover:border-teal-300/80 transition-all flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-500">Setoran Rekening Agrinas</span>
                    <a href="{{ route('penjualan.index', ['tab' => 'setoran-agrinas']) }}" class="text-[11px] font-bold text-[#134E5E] hover:underline">Detail →</a>
                </div>
                <div class="text-2xl font-black {{ $kpi['agrinas_belum_disetor'] > 0 ? 'text-amber-700' : 'text-emerald-700' }} mt-2">
                    {{ rupiah($kpi['agrinas_belum_disetor']) }}
                </div>
                <div class="text-[10.5px] {{ $kpi['agrinas_belum_disetor'] > 0 ? 'text-amber-700 font-semibold' : 'text-emerald-700 font-semibold' }}">
                    @if($kpi['agrinas_belum_disetor'] > 0)
                        Dana Tunai Belum Disetor
                    @elseif($kpi['agrinas_non_tunai_omzet'] > 0)
                        Setoran Tunai Lunas (Non-Tunai Otomatis)
                    @else
                        Semua Kewajiban Tunai Lunas
                    @endif
                </div>
                <div class="mt-2 w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full rounded-full {{ $kpi['agrinas_belum_disetor'] > 0 ? 'bg-amber-500' : 'bg-[#16A34A]' }}" style="width: {{ $agrinasProgress }}%"></div>
                </div>
            </div>
            <div class="mt-2.5 pt-2 border-t border-slate-100 text-[11px] text-slate-600 space-y-0.5">
                <div class="flex justify-between"><span>Omzet Agrinas:</span><strong>{{ rupiah($kpi['agrinas_total_omzet']) }}</strong></div>
                <div class="flex justify-between text-[10px] text-slate-500"><span>Subsidi / Non-Subsidi:</span><span>{{ rupiah($kpi['agrinas_subsidi_omzet']) }} / {{ rupiah($kpi['agrinas_non_subsidi_omzet']) }}</span></div>
                <div class="flex justify-between"><span>Non-Tunai (Otomatis):</span><strong class="text-sky-700">{{ rupiah($kpi['agrinas_non_tunai_omzet']) }}</strong></div>
                <div class="flex justify-between"><span>Tunai (Wajib Setor):</span><strong>{{ rupiah($kpi['agrinas_tunai_omzet']) }}</strong></div>
                <div class="flex justify-between"><span>Sudah Disetor (Tunai):</span><strong class="text-[#16A34A]">{{ rupiah($kpi['agrinas_total_setor']) }}</strong></div>
            </div>
        </div>
    </div>

    {{-- 3. Grafik Tren Omzet Interaktif (7 / 14 Hari) + Pulse Operasional Hari Ini --}}
    <div class="grid lg:grid-cols-12 gap-5">
        {{-- Grafik Tren Omzet Interaktif --}}
        <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs flex flex-col justify-between">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-base font-extrabold text-[#134E5E] flex items-center gap-2">
                        <i class="fa-solid fa-chart-column text-[#16A34A]"></i>
                        <span>Tren Penjualan Harian Interaktif</span>
                    </h2>
                    <p class="text-[11px] text-slate-500">Arahkan kursor atau ketuk batang grafik untuk memeriksa omzet Agrinas, UMKM, dan jumlah transaksi.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-[11px] font-bold">
                        <button type="button" @click="setTrendRange(7)"
                                :class="trendDays === 7 ? 'bg-[#134E5E] text-white shadow-xs' : 'text-slate-600'"
                                class="px-2.5 py-1 rounded-lg transition cursor-pointer">7 Hari</button>
                        <button type="button" @click="setTrendRange(14)"
                                :class="trendDays === 14 ? 'bg-[#134E5E] text-white shadow-xs' : 'text-slate-600'"
                                class="px-2.5 py-1 rounded-lg transition cursor-pointer">14 Hari</button>
                    </div>
                    <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-[11px] font-bold">
                        <button type="button" @click="chartMode = 'total'"
                                :class="chartMode === 'total' ? 'bg-[#16A34A] text-white shadow-xs' : 'text-slate-600'"
                                class="px-2.5 py-1 rounded-lg transition cursor-pointer">Total</button>
                        <button type="button" @click="chartMode = 'stacked'"
                                :class="chartMode === 'stacked' ? 'bg-[#16A34A] text-white shadow-xs' : 'text-slate-600'"
                                class="px-2.5 py-1 rounded-lg transition cursor-pointer">Agrinas / UMKM</button>
                    </div>
                </div>
            </div>

            {{-- Detail Card Hari Terpilih / Di-Hover --}}
            <div class="mb-4 rounded-xl border border-teal-200/80 bg-gradient-to-r from-teal-50/70 to-emerald-50/50 px-4 py-2.5 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div>
                    <span class="text-[10.5px] font-bold uppercase text-teal-700" x-text="activeDay.is_today ? 'Hari Ini' : 'Tanggal Terpilih'"></span>
                    <div class="font-extrabold text-slate-900" x-text="activeDay.full_date || '-'"></div>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <div>
                        <span class="text-[10.5px] text-slate-500 block">Total Omzet</span>
                        <strong class="text-sm font-black text-[#134E5E]" x-text="activeDay.omzet_rp || 'Rp 0'"></strong>
                    </div>
                    <div>
                        <span class="text-[10.5px] text-slate-500 block">Agrinas</span>
                        <strong class="font-bold text-[#134E5E]" x-text="activeDay.agrinas_rp || 'Rp 0'"></strong>
                    </div>
                    <div>
                        <span class="text-[10.5px] text-slate-500 block">UMKM</span>
                        <strong class="font-bold text-amber-700" x-text="activeDay.umkm_rp || 'Rp 0'"></strong>
                    </div>
                    <div>
                        <span class="text-[10.5px] text-slate-500 block">Transaksi</span>
                        <strong class="px-2 py-0.5 rounded-full bg-white border border-teal-200 text-[#134E5E]" x-text="(activeDay.trx_count || 0) + ' nota'"></strong>
                    </div>
                </div>
            </div>

            {{-- Bar Chart Interaktif --}}
            <div class="h-48 flex items-end gap-1.5 sm:gap-2.5 pt-4 pb-1 border-b border-slate-200">
                <template x-for="day in visibleTrend" :key="day.date">
                    <button
                        type="button"
                        @mouseenter="selectedDate = day.date"
                        @click="selectedDate = day.date"
                        class="flex-1 h-full flex flex-col items-center justify-end group cursor-pointer focus:outline-none"
                    >
                        <div class="w-full flex-1 flex flex-col justify-end items-center">
                            <template x-if="chartMode === 'total'">
                                <div
                                    class="w-full max-w-[34px] rounded-t-lg transition-all duration-300"
                                    :class="selectedDate === day.date ? 'bg-[#16A34A] ring-2 ring-emerald-300' : (day.is_today ? 'bg-[#134E5E]' : 'bg-[#134E5E]/70 group-hover:bg-[#16A34A]/85')"
                                    :style="'height: ' + barPercent(day.omzet) + '%'"
                                ></div>
                            </template>
                            <template x-if="chartMode === 'stacked'">
                                <div
                                    class="w-full max-w-[34px] rounded-t-lg overflow-hidden flex flex-col-reverse transition-all duration-300"
                                    :class="selectedDate === day.date ? 'ring-2 ring-emerald-400' : ''"
                                    :style="'height: ' + barPercent(day.omzet) + '%'"
                                >
                                    <div class="w-full bg-[#134E5E]" :style="'height: ' + subPercent(day.agrinas, day.omzet) + '%'"></div>
                                    <div class="w-full bg-amber-400" :style="'height: ' + subPercent(day.umkm, day.omzet) + '%'"></div>
                                </div>
                            </template>
                        </div>
                    </button>
                </template>
            </div>
            <div class="flex items-center gap-1.5 sm:gap-2.5 mt-1.5">
                <template x-for="day in visibleTrend" :key="'lbl-' + day.date">
                    <div class="flex-1 text-center text-[9.5px] sm:text-[10px] truncate"
                         :class="selectedDate === day.date ? 'font-extrabold text-[#16A34A]' : (day.is_today ? 'font-bold text-[#134E5E]' : 'text-slate-400')"
                         x-text="day.short"></div>
                </template>
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-xs bg-[#134E5E]"></span> Agrinas / Standar</span>
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-xs bg-[#16A34A]"></span> Hari Dipilih</span>
                    <span class="inline-flex items-center gap-1" x-show="chartMode === 'stacked'"><span class="w-2.5 h-2.5 rounded-xs bg-amber-400"></span> UMKM</span>
                </div>
                <a href="{{ route('penjualan.index', ['tab' => 'statistik']) }}" class="font-bold text-[#134E5E] hover:underline">Statistik Lengkap &rarr;</a>
            </div>
        </div>

        {{-- Pulse Operasional: Presensi, Basis Warga & Agenda Terdekat --}}
        <div class="lg:col-span-4 space-y-4">
            {{-- Kehadiran Hari Ini --}}
            <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#134E5E]">Kehadiran Staf Hari Ini</h3>
                    <a href="{{ route('absensi.board') }}" class="text-[11px] font-bold text-[#134E5E] hover:underline">Papan &rarr;</a>
                </div>
                <div class="flex items-baseline justify-between">
                    <div class="text-2xl font-black text-[#16A34A]">
                        {{ $attendanceSummary['hadir_count'] }} <span class="text-sm font-bold text-slate-400">/ {{ $attendanceSummary['total_employees'] }}</span>
                    </div>
                    <span class="text-[11px] text-slate-500 font-semibold">{{ $attendanceSummary['pulang_count'] }} sudah Cek Out</span>
                </div>
                @if($attendanceSummary['names']->isNotEmpty())
                    <div class="mt-2.5 flex flex-wrap gap-1.5">
                        @foreach($attendanceSummary['names'] as $staffName)
                            <span class="px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10.5px] font-semibold">{{ $staffName }}</span>
                        @endforeach
                    </div>
                @else
                    <p class="mt-2 text-[11px] text-slate-400">Belum ada catatan absen masuk hari ini.</p>
                @endif
            </div>

            {{-- Basis Katalog & Data Warga --}}
            <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#134E5E]">Basis Produk &amp; Warga</h3>
                    <a href="{{ route('master.index', ['tab' => 'konsumen']) }}" class="text-[11px] font-bold text-[#134E5E] hover:underline">Master &rarr;</a>
                </div>
                <div class="grid grid-cols-2 gap-2 text-xs">
                    <div class="p-2 rounded-xl bg-slate-50 border border-slate-100">
                        <div class="text-[10px] text-slate-500">Produk Aktif</div>
                        <div class="font-black text-[#134E5E] text-base">{{ number_format($masterSummary['products_active']) }}</div>
                    </div>
                    <div class="p-2 rounded-xl bg-slate-50 border border-slate-100">
                        <div class="text-[10px] text-slate-500">Warga Terdaftar</div>
                        <div class="font-black text-[#134E5E] text-base">{{ number_format($masterSummary['customers_total']) }}</div>
                        <div class="text-[10px] text-emerald-700">{{ $masterSummary['warga_desa'] }} Warga Desa</div>
                    </div>
                    <div class="p-2 rounded-xl bg-teal-50/50 border border-teal-100">
                        <div class="text-[10px] text-teal-700">Anggota Koperasi</div>
                        <div class="font-black text-[#134E5E]">{{ number_format($masterSummary['anggota']) }}</div>
                    </div>
                    <div class="p-2 rounded-xl bg-amber-50/50 border border-amber-100">
                        <div class="text-[10px] text-amber-800">Petani e-RDKK</div>
                        <div class="font-black text-amber-800">{{ number_format($masterSummary['petani']) }}</div>
                    </div>
                </div>
            </div>

            {{-- Agenda Terdekat & Buku Tamu --}}
            <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#134E5E]">Agenda &amp; Tamu Gerai</h3>
                    <span class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-800 text-[10px] font-bold">{{ $guestTodayCount }} Tamu Hari Ini</span>
                </div>
                <div class="space-y-1.5 text-[11px]">
                    @forelse($upcomingAgendas as $ag)
                        <div class="flex items-center justify-between gap-2 p-2 rounded-xl {{ $ag->is_closed_operational ? 'bg-rose-50 border border-rose-200' : 'bg-slate-50 border border-slate-100' }}">
                            <span class="font-bold text-slate-800 truncate">{{ $ag->title }}</span>
                            <span class="shrink-0 font-mono text-[10px] {{ $ag->is_closed_operational ? 'text-rose-700 font-bold' : 'text-slate-500' }}">
                                {{ $ag->start_date?->format('d/m') }}
                            </span>
                        </div>
                    @empty
                        <p class="text-slate-400">Tidak ada agenda terjadwal 7 hari ke depan.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- 4. Segmentasi Penjualan Barang & Metode Pembayaran (Interactive Periode Toggle) --}}
    <div class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-extrabold text-[#134E5E]">Analisis Segmentasi Penjualan &amp; Kanal Bayar</h2>
            <div class="inline-flex rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-bold shadow-2xs">
                <button type="button" @click="segPeriod = 'month'"
                        :class="segPeriod === 'month' ? 'bg-[#134E5E] text-white' : 'text-slate-600'"
                        class="px-3 py-1 rounded-lg transition cursor-pointer">Bulan Ini</button>
                <button type="button" @click="segPeriod = 'today'"
                        :class="segPeriod === 'today' ? 'bg-[#134E5E] text-white' : 'text-slate-600'"
                        class="px-3 py-1 rounded-lg transition cursor-pointer">Hari Ini</button>
            </div>
        </div>

        <div class="grid lg:grid-cols-2 gap-4">
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="segPeriod === 'month' ? 'Segmentasi Produk Terlaris Bulan Ini' : 'Segmentasi Produk Hari Ini'"></h3>
                        <p class="text-[11px] text-slate-500" x-text="segPeriod === 'month' ? 'Perbandingan omzet Agrinas Subsidi, Non-Subsidi, dan UMKM ({{ $kpi['transaksi_month'] ?? 0 }} transaksi).' : 'Perbandingan segmen pada {{ $kpi['transaksi_count'] ?? 0 }} transaksi hari ini.'"></p>
                    </div>
                    <a href="{{ route('penjualan.index', ['tab' => 'penjualan-barang']) }}" class="text-[11px] font-bold text-[#134E5E] hover:underline">Analisis Produk →</a>
                </div>

                <div x-show="segPeriod === 'month'" class="space-y-2.5 text-xs">
                    @foreach($monthSegCards as $sc)
                        @php $pct = $kpi['omzet_month'] > 0 ? round(($sc['val'] / $mTotal) * 100, 1) : 0; @endphp
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $sc['badge'] }}">{{ $sc['label'] }}</span>
                                <span class="font-extrabold text-slate-800">{{ rupiah($sc['val']) }} <span class="text-[10px] font-semibold text-slate-500">({{ number_format($pct, 1, ',', '.') }}%)</span></span>
                            </div>
                            <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full rounded-full {{ $sc['color'] }} transition-all duration-500" style="width: {{ min(100, $pct) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div x-show="segPeriod === 'today'" x-cloak class="space-y-2.5 text-xs">
                    @foreach($todaySegCards as $sc)
                        @php $pct = $kpi['omzet_today'] > 0 ? round(($sc['val'] / $tTotal) * 100, 1) : 0; @endphp
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $sc['badge'] }}">{{ $sc['label'] }}</span>
                                <span class="font-extrabold text-slate-800">{{ rupiah($sc['val']) }} <span class="text-[10px] font-semibold text-slate-500">({{ number_format($pct, 1, ',', '.') }}%)</span></span>
                            </div>
                            <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full rounded-full {{ $sc['color'] }} transition-all duration-500" style="width: {{ min(100, $pct) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="segPeriod === 'month' ? 'Segmentasi Metode Pembayaran Bulan Ini' : 'Metode Pembayaran Hari Ini'"></h3>
                        <p class="text-[11px] text-slate-500" x-show="segPeriod === 'month'">
                            Tunai: <strong>{{ rupiah($kpi['tunai_month'] ?? 0) }}</strong> &bull; Non-Tunai: <strong class="text-sky-700">{{ rupiah($kpi['non_tunai_month'] ?? 0) }}</strong>
                        </p>
                        <p class="text-[11px] text-slate-500" x-show="segPeriod === 'today'" x-cloak>
                            Tunai: <strong>{{ rupiah($kpi['tunai_today'] ?? 0) }}</strong> &bull; Non-Tunai: <strong class="text-sky-700">{{ rupiah($kpi['non_tunai_today'] ?? 0) }}</strong>
                        </p>
                    </div>
                    <a href="{{ route('laporan.index', ['tab' => 'keuangan']) }}" class="text-[11px] font-bold text-[#134E5E] hover:underline">Laporan Keuangan →</a>
                </div>

                <div x-show="segPeriod === 'month'" class="grid sm:grid-cols-2 gap-2 text-xs max-h-44 overflow-y-auto pr-1">
                    @forelse($monthPayments ?? [] as $pm)
                        <div class="p-2.5 rounded-xl border {{ $pm['tipe'] === 'tunai' ? 'border-emerald-200 bg-emerald-50/40' : 'border-sky-200 bg-sky-50/40' }}">
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-bold text-slate-800 truncate">{{ $pm['nama'] }}</span>
                                <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $pm['tipe'] === 'tunai' ? 'bg-emerald-100 text-emerald-800' : 'bg-sky-100 text-sky-800' }}">
                                    {{ $pm['tipe'] === 'tunai' ? 'Tunai' : 'Non-Tunai' }}
                                </span>
                            </div>
                            <div class="mt-1 flex items-baseline justify-between">
                                <strong class="text-sm font-black text-[#134E5E]">{{ $pm['omzet_rp'] }}</strong>
                                <span class="text-[10px] text-slate-500">{{ $pm['count'] }}x ({{ number_format($pm['pct'], 1, ',', '.') }}%)</span>
                            </div>
                        </div>
                    @empty
                        <div class="col-span-2 text-center py-6 text-slate-400">Belum ada metode pembayaran aktif.</div>
                    @endforelse
                </div>

                <div x-show="segPeriod === 'today'" x-cloak class="grid sm:grid-cols-2 gap-2 text-xs max-h-44 overflow-y-auto pr-1">
                    @forelse($todayPayments ?? [] as $pm)
                        <div class="p-2.5 rounded-xl border {{ $pm['tipe'] === 'tunai' ? 'border-emerald-200 bg-emerald-50/40' : 'border-sky-200 bg-sky-50/40' }}">
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-bold text-slate-800 truncate">{{ $pm['nama'] }}</span>
                                <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $pm['tipe'] === 'tunai' ? 'bg-emerald-100 text-emerald-800' : 'bg-sky-100 text-sky-800' }}">
                                    {{ $pm['tipe'] === 'tunai' ? 'Tunai' : 'Non-Tunai' }}
                                </span>
                            </div>
                            <div class="mt-1 flex items-baseline justify-between">
                                <strong class="text-sm font-black text-[#134E5E]">{{ $pm['omzet_rp'] }}</strong>
                                <span class="text-[10px] text-slate-500">{{ $pm['count'] }}x ({{ number_format($pm['pct'], 1, ',', '.') }}%)</span>
                            </div>
                        </div>
                    @empty
                        <div class="col-span-2 text-center py-6 text-slate-400">Belum ada transaksi hari ini.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- 5. Peringatan Batch Kedaluwarsa (FEFO) dengan Filter Chips --}}
    <div class="bg-white rounded-2xl border {{ ($kpi['expired_soon_count'] + $kpi['expired_already_count']) > 0 ? 'border-amber-300' : 'border-slate-200/80' }} p-5 shadow-2xs">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div>
                <h2 class="text-base font-extrabold text-slate-800 flex flex-wrap items-center gap-2">
                    <span>⏳ Peringatan Batch Kedaluwarsa &amp; Prioritas Jual (FEFO)</span>
                    @if($kpi['expired_already_count'] > 0)
                        <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[10px] font-bold">{{ $kpi['expired_already_count'] }} Sudah Expired</span>
                    @endif
                    @if($kpi['expired_soon_count'] > 0)
                        <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">{{ $kpi['expired_soon_count'] }} Segera Jual (&le;{{ $kpi['expired_threshold'] }}h)</span>
                    @endif
                </h2>
                <p class="text-xs text-slate-500">Daftar batch mendekati atau melewati tanggal kedaluwarsa berdasarkan zona waktu aktif.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($expiredBatches->isNotEmpty())
                    <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-[11px] font-bold">
                        <button type="button" @click="fefoFilter = 'all'" :class="fefoFilter === 'all' ? 'bg-[#134E5E] text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg transition cursor-pointer">Semua</button>
                        <button type="button" @click="fefoFilter = 'expired'" :class="fefoFilter === 'expired' ? 'bg-rose-600 text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg transition cursor-pointer">Expired</button>
                        <button type="button" @click="fefoFilter = 'soon'" :class="fefoFilter === 'soon' ? 'bg-amber-600 text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg transition cursor-pointer">Segera</button>
                    </div>
                @endif
                <a href="{{ route('qc.index', ['tab' => 'kadaluwarsa']) }}" class="px-3.5 py-1.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition">
                    Kelola Batch &amp; Export Excel →
                </a>
            </div>
        </div>

        @if($expiredBatches->isNotEmpty())
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($expiredBatches as $eb)
                    @php
                        $days = $eb->remainingDays($tz);
                        $isExp = $days !== null && $days < 0;
                    @endphp
                    <div
                        x-show="fefoFilter === 'all' || (fefoFilter === 'expired' && {{ $isExp ? 'true' : 'false' }}) || (fefoFilter === 'soon' && {{ ! $isExp ? 'true' : 'false' }})"
                        class="p-3 rounded-xl border {{ $isExp ? 'border-rose-200 bg-rose-50/50' : 'border-amber-200 bg-amber-50/50' }} flex items-start justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-800 truncate">{{ $eb->product?->nama ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500 font-mono">
                                {{ $eb->kode_batch }} &bull; {{ $eb->supplier?->nama ?? 'Mandiri' }}
                            </div>
                            <div class="text-[11px] font-semibold mt-1 {{ $isExp ? 'text-rose-700' : 'text-amber-800' }}">
                                Exp: {{ $eb->expired_date?->format('d/m/Y') }}
                                ({{ $isExp ? 'Terlewat ' . abs($days) . ' hari' : ($days === 0 ? 'Hari Ini' : $days . ' hari lagi') }})
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="font-extrabold text-[#134E5E]">{{ number_format((int) round((float) $eb->qty_sisa), 0, ',', '.') }}</div>
                            <div class="text-[10px] text-slate-500">{{ $eb->product?->unit?->nama ?? '' }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="p-4 rounded-xl bg-emerald-50/60 border border-emerald-200 text-xs text-emerald-800 font-semibold">
                ✓ Tidak ada batch stok yang mendekati atau melewati tanggal kedaluwarsa dalam {{ $kpi['expired_threshold'] }} hari ke depan.
            </div>
        @endif
    </div>

    {{-- 6. Peta Lokasi Gerai (Leaflet OSM vs Satelit) & Top 5 Warga/Anggota --}}
    <div class="grid lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs"
            x-data="kdkmpGeraiMap({
                lat: {{ $lat }},
                lng: {{ $lng }},
                radius: {{ $radius }},
                geraiName: @js($geraiName),
                polygonRaw: @js($polygon),
            })"
        >
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div>
                    <h2 class="text-base font-extrabold text-slate-800">Peta Lokasi &amp; Geofencing Gerai</h2>
                    <p class="text-xs text-slate-500">
                        {{ kdkmp_alamat_lengkap() }} (Radius {{ $radius }} m)
                        @if($luasM2)
                            &bull; <strong class="text-[#16A34A]">Luas: {{ number_format((float)$luasM2, 2, ',', '.') }} m²</strong>
                            @if($kelilingM) (Keliling: {{ number_format((float)$kelilingM, 1, ',', '.') }} m) @endif
                        @endif
                    </p>
                </div>
                <div class="inline-flex rounded-xl border border-slate-200 p-0.5 bg-slate-50 text-xs font-semibold">
                    <button type="button" @click="switchLayer('osm')" :class="layerMode === 'osm' ? 'bg-[#134E5E] text-white' : 'text-slate-600'" class="px-3 py-1.5 rounded-lg transition cursor-pointer">Peta Jalan</button>
                    <button type="button" @click="switchLayer('sat')" :class="layerMode === 'sat' ? 'bg-[#134E5E] text-white' : 'text-slate-600'" class="px-3 py-1.5 rounded-lg transition cursor-pointer">Citra Satelit</button>
                </div>
            </div>
            <div id="gerai-map" class="w-full h-72 rounded-2xl border border-slate-200 z-10"></div>
        </div>

        <div class="space-y-5">
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-base font-extrabold text-slate-800">Top 5 Warga &amp; Anggota Bulan Ini</h2>
                    <a href="{{ route('laporan.index', ['tab' => 'peringkat']) }}" class="text-[11px] font-bold text-[#134E5E] hover:underline">Peringkat →</a>
                </div>
                <div class="space-y-2.5">
                    @forelse($topCustomers as $idx => $tc)
                        <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-100 text-xs hover:border-teal-200 transition">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="w-6 h-6 rounded-full {{ $idx === 0 ? 'bg-[#16A34A]' : 'bg-[#134E5E]' }} text-white font-bold flex items-center justify-center flex-shrink-0">{{ $idx + 1 }}</span>
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-800 truncate">{{ $tc->nama_lengkap }}</div>
                                    <div class="text-[10px] text-slate-500 flex flex-wrap items-center gap-1">
                                        <span>{{ $tc->asal_wilayah }}</span>
                                        @if($tc->rt || $tc->rw)
                                            <span class="font-mono font-bold text-sky-800">({{ \App\Models\Customer::formatRtRwLabel($tc->rt, $tc->rw) }})</span>
                                        @endif
                                        <span>&bull; {{ $tc->trx_count }}x</span>
                                    </div>
                                </div>
                            </div>
                            <strong class="text-[#16A34A] whitespace-nowrap">{{ rupiah($tc->total_belanja) }}</strong>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400 text-center py-6">Belum ada transaksi konsumen bulan ini.</p>
                    @endforelse
                </div>
            </div>

            @if(!empty($socials))
                <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3">Media Sosial Resmi Gerai</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach($socials as $label => $url)
                            <a href="{{ $url }}" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-xl bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-xs font-bold transition">
                                {{ $label }} ↗
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- 7. Galeri Foto Gerai & Pusat Aktivitas Terbaru (Bertab Interaktif) --}}
    <div class="grid lg:grid-cols-2 gap-5">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-base font-extrabold text-slate-800">Galeri Foto Gerai KDKMP</h2>
                @if(kdkmp_can('pengaturan'))
                    <a href="{{ route('pengaturan.index', ['tab' => 'logo']) }}" class="text-xs font-bold text-[#134E5E] hover:underline">Kelola Galeri →</a>
                @endif
            </div>
            @if($galleryPhotos->isNotEmpty())
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    @foreach($galleryPhotos as $gp)
                        @php $path = $gp->photo['local_path'] ?? ''; @endphp
                        @if($path)
                            <div class="group relative rounded-xl overflow-hidden border border-slate-200 cursor-zoom-in" @click="window.openLightbox('{{ asset($path) }}', @js($gp->judul))">
                                <img src="{{ asset($path) }}" alt="{{ $gp->judul }}" class="h-28 w-full object-cover group-hover:scale-105 transition">
                                <div class="p-2 bg-white text-[11px] font-semibold text-slate-700 truncate">{{ $gp->judul }}</div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @else
                <p class="text-xs text-slate-400 text-center py-8">Belum ada foto galeri gerai yang diunggah di Master Pengaturan.</p>
            @endif
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h2 class="text-base font-extrabold text-slate-800">Log Aktivitas Terbaru</h2>
                <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-[10.5px] font-bold">
                    <button type="button" @click="activityTab = 'all'" :class="activityTab === 'all' ? 'bg-[#134E5E] text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg transition cursor-pointer">Semua</button>
                    <button type="button" @click="activityTab = 'sales'" :class="activityTab === 'sales' ? 'bg-[#16A34A] text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg transition cursor-pointer">Penjualan</button>
                    <button type="button" @click="activityTab = 'stb'" :class="activityTab === 'stb' ? 'bg-sky-600 text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg transition cursor-pointer">STB</button>
                    <button type="button" @click="activityTab = 'ops'" :class="activityTab === 'ops' ? 'bg-amber-600 text-white' : 'text-slate-600'" class="px-2.5 py-1 rounded-lg transition cursor-pointer">Presensi &amp; Tamu</button>
                </div>
            </div>

            <div class="space-y-2 text-xs max-h-80 overflow-y-auto pr-1">
                <div x-show="activityTab === 'all' || activityTab === 'sales'" class="space-y-2">
                    @foreach($recentSales as $rs)
                        <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-100 hover:border-emerald-200 transition">
                            <div>
                                <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px]">PENJUALAN</span>
                                <strong class="ml-1">{{ $rs->no_nota }}</strong>
                                <span class="text-slate-500">oleh {{ $rs->cashier?->name ?? '-' }}</span>
                            </div>
                            <div class="text-right">
                                <div class="font-bold text-[#134E5E]">{{ rupiah($rs->total_grand) }}</div>
                                <div class="text-[10px] text-slate-400">{{ format_tanggal_id($rs->tanggal_transaksi, true) }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div x-show="activityTab === 'all' || activityTab === 'stb'" class="space-y-2">
                    @foreach($recentStbs as $rstb)
                        <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-100 hover:border-sky-200 transition">
                            <div>
                                <span class="px-1.5 py-0.5 rounded bg-sky-100 text-sky-800 font-bold text-[10px]">STB MASUK</span>
                                <strong class="ml-1">{{ $rstb->no_stb }}</strong>
                                <span class="text-slate-500">dari {{ $rstb->supplier?->nama ?? '-' }}</span>
                            </div>
                            <div class="text-[10px] text-slate-400 shrink-0">{{ format_tanggal_id($rstb->tanggal_terima, true) }}</div>
                        </div>
                    @endforeach
                </div>

                <div x-show="activityTab === 'ops'" x-cloak class="space-y-2">
                    @foreach($recentPresences as $att)
                        <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-100">
                            <div>
                                <span class="px-1.5 py-0.5 rounded bg-teal-100 text-[#134E5E] font-bold text-[10px]">PRESENSI {{ strtoupper((string) $att->tipe) }}</span>
                                <strong class="ml-1">{{ $att->user?->name ?? 'Pegawai' }}</strong>
                                <span class="text-slate-500">({{ $att->status_ketepatan }})</span>
                            </div>
                            <div class="text-[10px] text-slate-400 shrink-0">{{ format_tanggal_id($att->waktu_absen, true) }}</div>
                        </div>
                    @endforeach
                    @foreach($recentGuestBooks as $gb)
                        <div class="flex items-center justify-between p-2.5 rounded-xl bg-amber-50/40 border border-amber-100">
                            <div>
                                <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold text-[10px]">BUKU TAMU</span>
                                <strong class="ml-1">{{ $gb->guest_name }}</strong>
                                @if($gb->institution)
                                    <span class="text-slate-500">({{ $gb->institution }})</span>
                                @endif
                            </div>
                            <div class="text-[10px] text-slate-400 shrink-0">{{ $gb->visit_date?->format('d/m/Y') }} {{ substr((string) $gb->visit_time, 0, 5) }}</div>
                        </div>
                    @endforeach
                </div>
            </div>

            @if(auth()->user()?->isManager())
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex justify-end">
                    <a href="{{ route('log-aktivitas.index') }}" class="text-xs font-bold text-[#134E5E] hover:underline">
                        Buka Audit Lengkap Log Aktivitas &amp; ISP &rarr;
                    </a>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.KDKMP_DASHBOARD_TREND = @js($trend14Days);
window.KDKMP_DASHBOARD_TZ_LABEL = @js(kdkmp_tz_label());

window.kdkmpDashboardPage = function () {
    const allTrend = window.KDKMP_DASHBOARD_TREND || [];
    const lastEntry = allTrend[allTrend.length - 1] || {};

    return {
        kpiPeriod: 'today',
        segPeriod: 'month',
        alertFocus: 'stok',
        fefoFilter: 'all',
        activityTab: 'all',
        trendDays: 7,
        chartMode: 'total',
        selectedDate: lastEntry.date || '',
        clockText: '',
        init() {
            const updateClock = () => {
                const now = new Date();
                const hh = String(now.getHours()).padStart(2, '0');
                const mm = String(now.getMinutes()).padStart(2, '0');
                const ss = String(now.getSeconds()).padStart(2, '0');
                this.clockText = hh + ':' + mm + ':' + ss + ' ' + (window.KDKMP_DASHBOARD_TZ_LABEL || 'WIB');
            };
            updateClock();
            setInterval(updateClock, 1000);
        },
        setTrendRange(days) {
            this.trendDays = days;
            const visible = this.visibleTrend;
            if (visible.length && !visible.some(d => d.date === this.selectedDate)) {
                this.selectedDate = visible[visible.length - 1].date;
            }
        },
        get visibleTrend() {
            return this.trendDays === 7 ? allTrend.slice(-7) : allTrend;
        },
        get maxOmzet() {
            const vals = this.visibleTrend.map(d => Number(d.omzet || 0));
            return Math.max(1, ...vals);
        },
        get activeDay() {
            return this.visibleTrend.find(d => d.date === this.selectedDate)
                || this.visibleTrend[this.visibleTrend.length - 1]
                || {};
        },
        barPercent(val) {
            const v = Number(val || 0);
            if (v <= 0) return 6;
            return Math.max(10, Math.round((v / this.maxOmzet) * 100));
        },
        subPercent(part, total) {
            const p = Number(part || 0);
            const t = Number(total || 0);
            if (t <= 0) return 0;
            return Math.round((p / t) * 100);
        }
    };
};

window.kdkmpGeraiMap = function (cfg) {
    return {
        layerMode: 'osm',
        map: null,
        osmLayer: null,
        satLayer: null,
        init() {
            if (!window.L) return;
            this.map = window.L.map('gerai-map').setView([cfg.lat, cfg.lng], 17);
            this.osmLayer = window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(this.map);
            this.satLayer = window.L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { attribution: '© Esri World Imagery' });
            window.L.marker([cfg.lat, cfg.lng]).addTo(this.map).bindPopup(cfg.geraiName).openPopup();
            window.L.circle([cfg.lat, cfg.lng], { radius: cfg.radius, color: '#134E5E', fillColor: '#16A34A', fillOpacity: 0.15 }).addTo(this.map);
            if (cfg.polygonRaw) {
                try {
                    window.L.geoJSON(JSON.parse(cfg.polygonRaw), { style: { color: '#16A34A', weight: 2, fillOpacity: 0.15 } }).addTo(this.map);
                } catch (e) {}
            }
        },
        switchLayer(mode) {
            this.layerMode = mode;
            if (!this.map) return;
            if (mode === 'sat') {
                this.map.removeLayer(this.osmLayer);
                this.satLayer.addTo(this.map);
            } else {
                this.map.removeLayer(this.satLayer);
                this.osmLayer.addTo(this.map);
            }
        }
    };
};
</script>
@endpush
