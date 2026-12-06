@extends('layouts.app')
@section('title', 'Beranda')

@section('content')
@php
    $lat = (float) kdkmp_setting('gerai_lat', -6.91523);
    $lng = (float) kdkmp_setting('gerai_lng', 109.11341);
    $radius = (float) kdkmp_setting('gerai_radius_meter', 150);
    $polygon = kdkmp_setting('gerai_polygon_geojson', '');
    $luasM2 = kdkmp_setting('gerai_luas_m2', '');
    $kelilingM = kdkmp_setting('gerai_keliling_m', '');
@endphp

<div class="space-y-5">
    <!-- Top Welcome Banner -->
    <div class="bg-gradient-to-r from-[#134E5E] to-[#0F3D4C] rounded-2xl p-5 sm:p-6 text-white shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="text-xs text-emerald-200 font-semibold uppercase tracking-wider">Dashboard Operasional Gerai</div>
            <h1 class="text-xl sm:text-2xl font-extrabold mt-1">{{ kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan') }}</h1>
            <p class="text-xs text-white/80 mt-1">{{ format_tanggal_id(now(), true) }} &bull; Selamat bertugas, <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->role_jabatan }})</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(kdkmp_can('absensi', 'can_create'))
                <a href="{{ route('absensi.index') }}" class="px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-xs font-bold transition">📍 Absensi GPS</a>
            @endif
            @if(kdkmp_can('penjualan', 'can_create'))
                <a href="{{ route('penjualan.index') }}" class="px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-600 text-xs font-bold shadow-xs transition">+ Transaksi Baru</a>
            @endif
        </div>
    </div>

    <!-- 4 KPI Cards -->
    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <!-- Omzet Hari Ini -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Omzet Penjualan Hari Ini</span>
                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold">{{ $kpi['transaksi_count'] }} trx</span>
            </div>
            <div class="text-2xl font-black text-[#134E5E] mt-2">{{ rupiah($kpi['omzet_today']) }}</div>
            <div class="mt-2 pt-2 border-t border-slate-100 text-[11px] text-slate-600 space-y-0.5">
                <div class="flex justify-between"><span>Agrinas Subsidi:</span><strong class="text-emerald-700">{{ rupiah($kpi['omzet_agrinas_subsidi_today']) }}</strong></div>
                <div class="flex justify-between"><span>Agrinas Non-Subsidi:</span><strong class="text-sky-700">{{ rupiah($kpi['omzet_agrinas_non_subsidi_today']) }}</strong></div>
                <div class="flex justify-between"><span>UMKM:</span><strong class="text-amber-700">{{ rupiah($kpi['omzet_umkm_today']) }}</strong></div>
                <div class="flex justify-between text-slate-400"><span>Tunai / Non-Tunai:</span><span>{{ rupiah($kpi['tunai_today']) }} / {{ rupiah($kpi['non_tunai_today']) }}</span></div>
            </div>
        </div>

        <!-- Stok Kritis & Expired -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Peringatan Stok & Expired</span>
                <a href="{{ route('qc.index', ['tab' => 'kadaluwarsa']) }}" class="px-2 py-0.5 rounded-full {{ ($kpi['stok_kritis_count'] + $kpi['expired_soon_count'] + $kpi['expired_already_count']) > 0 ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }} text-[10px] font-bold hover:underline">Monitor →</a>
            </div>
            <div class="mt-2 flex items-baseline gap-4">
                <div>
                    <span class="text-2xl font-black {{ $kpi['stok_kritis_count'] > 0 ? 'text-rose-600' : 'text-slate-800' }}">{{ $kpi['stok_kritis_count'] }}</span>
                    <span class="text-xs text-slate-500">Stok Kritis</span>
                </div>
                <div>
                    <span class="text-2xl font-black {{ ($kpi['expired_soon_count'] + $kpi['expired_already_count']) > 0 ? 'text-amber-600' : 'text-slate-800' }}">{{ $kpi['expired_soon_count'] + $kpi['expired_already_count'] }}</span>
                    <span class="text-xs text-slate-500">Exp &le;{{ $kpi['expired_threshold'] }}h</span>
                </div>
            </div>
            <div class="mt-2 pt-2 border-t border-slate-100 text-[11px] text-slate-600 space-y-0.5">
                @forelse($stokKritisList->take(2) as $sk)
                    <div class="flex justify-between truncate"><span>{{ $sk->nama }}</span><strong class="text-rose-600">{{ rtrim(rtrim(number_format($sk->stok_jual, 2, ',', '.'), '0'), ',') }} {{ $sk->unit?->nama }}</strong></div>
                @empty
                    <div class="text-emerald-600">Semua stok aman di atas batas kritis.</div>
                @endforelse
            </div>
        </div>

        <!-- Saldo Fisik Gas LPG -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Saldo Fisik Tabung Gas LPG</span>
                <span class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 text-[10px] font-bold">Sirkulasi</span>
            </div>
            <div class="mt-2 space-y-1.5 text-xs">
                @foreach($gasBalances as $gb)
                    <div class="flex items-center justify-between p-1.5 rounded-lg bg-slate-50">
                        <span class="font-bold text-slate-700">{{ $gb->ukuran_gas }}</span>
                        <span class="text-[11px]">
                            <strong class="text-emerald-700">{{ $gb->isi_layak_jual }} Isi</strong> &bull;
                            <strong class="text-sky-700">{{ $gb->kosong_layak_tukar }} Kosong</strong> &bull;
                            <strong class="text-rose-600">{{ $gb->tabung_rusak }} Rusak</strong>
                        </span>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Status Setoran Rekening Agrinas -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Setoran Rekening Agrinas</span>
                <a href="{{ route('penjualan.index', ['tab' => 'setoran-agrinas']) }}" class="text-[11px] font-bold text-[#134E5E] hover:underline">Detail →</a>
            </div>
            <div class="text-2xl font-black {{ $kpi['agrinas_belum_disetor'] > 0 ? 'text-amber-700' : 'text-emerald-700' }} mt-2">
                {{ rupiah($kpi['agrinas_belum_disetor']) }}
            </div>
            <div class="text-[10px] {{ $kpi['agrinas_belum_disetor'] > 0 ? 'text-amber-700 font-semibold' : 'text-emerald-700 font-semibold' }}">
                @if($kpi['agrinas_belum_disetor'] > 0)
                    Dana Tunai Belum Disetor
                @elseif($kpi['agrinas_non_tunai_omzet'] > 0)
                    Setoran Tunai Lunas (Non-Tunai Otomatis)
                @else
                    Semua Kewajiban Tunai Lunas
                @endif
            </div>
            <div class="mt-2 pt-2 border-t border-slate-100 text-[11px] text-slate-600 space-y-0.5">
                <div class="flex justify-between"><span>Omzet Agrinas:</span><strong>{{ rupiah($kpi['agrinas_total_omzet']) }}</strong></div>
                <div class="flex justify-between text-[10px] text-slate-500"><span>Subsidi / Non-Subsidi:</span><span>{{ rupiah($kpi['agrinas_subsidi_omzet']) }} / {{ rupiah($kpi['agrinas_non_subsidi_omzet']) }}</span></div>
                <div class="flex justify-between"><span>Non-Tunai (Otomatis):</span><strong class="text-sky-700">{{ rupiah($kpi['agrinas_non_tunai_omzet']) }}</strong></div>
                <div class="flex justify-between"><span>Tunai (Wajib Setor):</span><strong>{{ rupiah($kpi['agrinas_tunai_omzet']) }}</strong></div>
                <div class="flex justify-between"><span>Sudah Disetor (Tunai):</span><strong class="text-[#16A34A]">{{ rupiah($kpi['agrinas_total_setor']) }}</strong></div>
            </div>
        </div>
    </div>

    <!-- Segmentasi Penjualan Barang & Metode Pembayaran (Bulan Berjalan) -->
    @php
        $mTotal = max(1, (float) ($kpi['omzet_month'] ?? 0));
        $monthSegCards = [
            ['label' => 'Agrinas Subsidi', 'val' => (float) ($kpi['omzet_agrinas_subsidi_month'] ?? 0), 'color' => 'bg-[#16A34A]', 'badge' => 'bg-emerald-50 text-emerald-800 border-emerald-200'],
            ['label' => 'Agrinas Non-Subsidi', 'val' => (float) ($kpi['omzet_agrinas_non_subsidi_month'] ?? 0), 'color' => 'bg-sky-600', 'badge' => 'bg-sky-50 text-sky-800 border-sky-200'],
            ['label' => 'UMKM Mitra', 'val' => (float) ($kpi['omzet_umkm_month'] ?? 0), 'color' => 'bg-amber-500', 'badge' => 'bg-amber-50 text-amber-800 border-amber-200'],
        ];
    @endphp
    <div class="grid lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-[#134E5E]">Segmentasi Produk Terlaris Bulan Ini</h2>
                    <p class="text-[11px] text-slate-500">Perbandingan omzet Agrinas Subsidi, Agrinas Non-Subsidi, dan UMKM ({{ $kpi['transaksi_month'] ?? 0 }} transaksi).</p>
                </div>
                <a href="{{ route('penjualan.index', ['tab' => 'penjualan-barang']) }}" class="text-[11px] font-bold text-[#134E5E] hover:underline">Analisis Produk →</a>
            </div>
            <div class="space-y-2.5 text-xs">
                @foreach($monthSegCards as $sc)
                    @php $pct = $kpi['omzet_month'] > 0 ? round(($sc['val'] / $mTotal) * 100, 1) : 0; @endphp
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $sc['badge'] }}">{{ $sc['label'] }}</span>
                            <span class="font-extrabold text-slate-800">{{ rupiah($sc['val']) }} <span class="text-[10px] font-semibold text-slate-500">({{ number_format($pct, 1, ',', '.') }}%)</span></span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                            <div class="h-full rounded-full {{ $sc['color'] }}" style="width: {{ min(100, $pct) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-[#134E5E]">Segmentasi Metode Pembayaran Bulan Ini</h2>
                    <p class="text-[11px] text-slate-500">Tunai: <strong>{{ rupiah($kpi['tunai_month'] ?? 0) }}</strong> &bull; Non-Tunai: <strong class="text-sky-700">{{ rupiah($kpi['non_tunai_month'] ?? 0) }}</strong></p>
                </div>
                <a href="{{ route('laporan.index', ['tab' => 'keuangan']) }}" class="text-[11px] font-bold text-[#134E5E] hover:underline">Laporan Keuangan →</a>
            </div>
            <div class="grid sm:grid-cols-2 gap-2 text-xs max-h-44 overflow-y-auto pr-1">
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
        </div>
    </div>

    <!-- Peringatan Batch Kedaluwarsa (FEFO - First Expired, First Out) -->
    <div class="bg-white rounded-2xl border {{ ($kpi['expired_soon_count'] + $kpi['expired_already_count']) > 0 ? 'border-amber-300' : 'border-slate-200/80' }} p-5 shadow-2xs">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div>
                <h2 class="text-base font-extrabold text-slate-800 flex items-center gap-2">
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
            <a href="{{ route('qc.index', ['tab' => 'kadaluwarsa']) }}" class="px-3.5 py-1.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold transition">
                Kelola Batch &amp; Export Excel →
            </a>
        </div>

        @if($expiredBatches->isNotEmpty())
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($expiredBatches as $eb)
                    @php
                        $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
                        $days = $eb->remainingDays($tz);
                        $isExp = $days !== null && $days < 0;
                    @endphp
                    <div class="p-3 rounded-xl border {{ $isExp ? 'border-rose-200 bg-rose-50/50' : 'border-amber-200 bg-amber-50/50' }} flex items-start justify-between gap-2 text-xs">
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

    <!-- Peta Lokasi Gerai (Leaflet OSM vs Satelit) & Top 5 Warga/Anggota -->
    <div class="grid lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs"
            x-data="{
                layerMode: 'osm',
                map: null,
                osmLayer: null,
                satLayer: null,
                init() {
                    if (!window.L) return;
                    const lat = {{ $lat }};
                    const lng = {{ $lng }};
                    const radius = {{ $radius }};
                    this.map = window.L.map('gerai-map').setView([lat, lng], 17);
                    this.osmLayer = window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(this.map);
                    this.satLayer = window.L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { attribution: '© Esri World Imagery' });
                    window.L.marker([lat, lng]).addTo(this.map).bindPopup(@js(kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan'))).openPopup();
                    window.L.circle([lat, lng], { radius, color: '#134E5E', fillColor: '#16A34A', fillOpacity: 0.15 }).addTo(this.map);
                    const polyRaw = @js($polygon);
                    if (polyRaw) {
                        try {
                            window.L.geoJSON(JSON.parse(polyRaw), { style: { color: '#16A34A', weight: 2, fillOpacity: 0.15 } }).addTo(this.map);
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
            }"
        >
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div>
                    <h2 class="text-base font-extrabold text-slate-800">Peta Lokasi & Geofencing Gerai</h2>
                    <p class="text-xs text-slate-500">
                        {{ kdkmp_alamat_lengkap() }} (Radius {{ $radius }} m)
                        @if($luasM2)
                            &bull; <strong class="text-[#16A34A]">Luas: {{ number_format((float)$luasM2, 2, ',', '.') }} m²</strong>
                            @if($kelilingM) (Keliling: {{ number_format((float)$kelilingM, 1, ',', '.') }} m) @endif
                        @endif
                    </p>
                </div>
                <div class="inline-flex rounded-xl border border-slate-200 p-0.5 bg-slate-50 text-xs font-semibold">
                    <button type="button" @click="switchLayer('osm')" :class="layerMode === 'osm' ? 'bg-[#134E5E] text-white' : 'text-slate-600'" class="px-3 py-1.5 rounded-lg transition">Peta Jalan</button>
                    <button type="button" @click="switchLayer('sat')" :class="layerMode === 'sat' ? 'bg-[#134E5E] text-white' : 'text-slate-600'" class="px-3 py-1.5 rounded-lg transition">Citra Satelit</button>
                </div>
            </div>
            <div id="gerai-map" class="w-full h-72 rounded-2xl border border-slate-200 z-10"></div>
        </div>

        <!-- Top 5 Warga Desa & Anggota Aktif Bulan Ini + Medsos -->
        <div class="space-y-5">
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
                <h2 class="text-base font-extrabold text-slate-800 mb-3">Top 5 Warga & Anggota Aktif Bulan Ini</h2>
                <div class="space-y-2.5">
                    @forelse($topCustomers as $idx => $tc)
                        <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-100 text-xs">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="w-6 h-6 rounded-full bg-[#134E5E] text-white font-bold flex items-center justify-center flex-shrink-0">{{ $idx + 1 }}</span>
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-800 truncate">{{ $tc->nama_lengkap }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $tc->asal_wilayah }} &bull; {{ $tc->trx_count }}x belanja</div>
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

    <!-- Galeri Foto Gerai & Log Aktivitas Terbaru -->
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
            <h2 class="text-base font-extrabold text-slate-800 mb-3">Log Aktivitas Terbaru</h2>
            <div class="space-y-2 text-xs">
                @foreach($recentSales as $rs)
                    <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-100">
                        <div>
                            <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px]">PENJUALAN</span>
                            <strong class="ml-1">{{ $rs->no_nota }}</strong>
                            <span class="text-slate-500">oleh {{ $rs->cashier?->name }}</span>
                        </div>
                        <div class="text-right">
                            <div class="font-bold text-[#134E5E]">{{ rupiah($rs->total_grand) }}</div>
                            <div class="text-[10px] text-slate-400">{{ format_tanggal_id($rs->tanggal_transaksi, true) }}</div>
                        </div>
                    </div>
                @endforeach
                @foreach($recentStbs as $rstb)
                    <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-100">
                        <div>
                            <span class="px-1.5 py-0.5 rounded bg-sky-100 text-sky-800 font-bold text-[10px]">STB MASUK</span>
                            <strong class="ml-1">{{ $rstb->no_stb }}</strong>
                            <span class="text-slate-500">dari {{ $rstb->supplier?->nama }}</span>
                        </div>
                        <div class="text-[10px] text-slate-400">{{ format_tanggal_id($rstb->tanggal_terima, true) }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
