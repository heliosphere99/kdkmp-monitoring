@extends('portal.public.layout')
@section('title', 'Tentang Koperasi & Lokasi')

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
        .kdkmp-rich-note { font-size: 13.5px; line-height: 1.75; color: #334155; }
        .kdkmp-rich-note p { margin: 0.45em 0; }
        .kdkmp-rich-note ul { list-style: disc; padding-left: 1.35rem; }
        .kdkmp-rich-note ol { list-style: decimal; padding-left: 1.35rem; }
    </style>
@endpush

@section('content')
@php
    $geraiName = $settings['gerai_name'] ?? 'KDKMP Desa Lawatan';
    $alamat = kdkmp_alamat_lengkap();
    $gmapsUrl = "https://www.google.com/maps/dir/?api=1&destination={$lat},{$lng}";
@endphp

<div class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-8">
    {{-- Identitas Resmi (Privat Legalitas) --}}
    <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-2xs space-y-5">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 pb-4 border-b border-slate-100">
            <div>
                <span class="px-2.5 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[10px] font-extrabold uppercase">Profil Resmi Koperasi</span>
                <h1 class="text-2xl font-extrabold text-[#134E5E] mt-1.5">{{ $geraiName }}</h1>
                @if(!empty($settings['badan_hukum']))
                    <div class="text-xs font-semibold text-slate-600 mt-0.5">Badan Hukum / SK AHU: <strong>{{ $settings['badan_hukum'] }}</strong></div>
                @endif
            </div>
            <a href="{{ $gmapsUrl }}" target="_blank" rel="noopener noreferrer"
               class="px-4 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-extrabold shadow-xs self-start md:self-auto">
                📍 Buka Rute di Google Maps &rarr;
            </a>
        </div>

        <div class="grid md:grid-cols-3 gap-4 text-xs">
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-1">
                <div class="font-extrabold text-[#134E5E]">Alamat Gerai</div>
                <p class="text-slate-600 leading-relaxed">{{ $alamat ?: '-' }}</p>
            </div>
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-1">
                <div class="font-extrabold text-[#134E5E]">Kontak Resmi</div>
                <div>WhatsApp: <strong>{{ $settings['telepon_wa'] ?? '-' }}</strong></div>
                <div>Email: <strong>{{ $settings['smtp_from_email'] ?? '-' }}</strong></div>
            </div>
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-1">
                <div class="font-extrabold text-[#134E5E]">Jam Operasional</div>
                <div class="space-y-0.5 text-[11px]">
                    @foreach($schedules as $sch)
                        <div class="flex justify-between">
                            <span>{{ $sch->day_name }}</span>
                            <span class="font-bold {{ $sch->is_open ? 'text-emerald-700' : 'text-rose-600' }}">
                                {{ $sch->is_open ? "{$sch->open_time} - {$sch->close_time}" : 'Tutup' }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        @if(!empty($settings['portal_history_html']))
            <div class="pt-2">
                <h2 class="text-base font-extrabold text-[#134E5E] mb-2">Profil &amp; Sejarah Singkat</h2>
                <div class="kdkmp-rich-note">{!! $settings['portal_history_html'] !!}</div>
            </div>
        @endif

        @if(!empty($settings['portal_vision']) || !empty($settings['portal_mission']))
            <div class="grid md:grid-cols-2 gap-4 pt-2">
                @if(!empty($settings['portal_vision']))
                    <div class="p-5 rounded-2xl bg-teal-50/70 border border-teal-200 space-y-1.5">
                        <h3 class="text-sm font-extrabold text-[#134E5E]">Visi Koperasi</h3>
                        <p class="text-xs text-slate-700 leading-relaxed whitespace-pre-line">{{ $settings['portal_vision'] }}</p>
                    </div>
                @endif
                @if(!empty($settings['portal_mission']))
                    @php
                        $missionLines = collect(preg_split('/\r\n|\r|\n/', (string) $settings['portal_mission']) ?: [])
                            ->map(fn ($line) => trim((string) preg_replace('/^\s*(?:\d+[\.\)]\s*|[-•*]\s+)/u', '', trim($line))))
                            ->filter()
                            ->values();
                    @endphp
                    <div class="p-5 rounded-2xl bg-emerald-50/70 border border-emerald-200 space-y-2">
                        <h3 class="text-sm font-extrabold text-emerald-900">Misi Koperasi</h3>
                        @if($missionLines->isNotEmpty())
                            <ol class="list-decimal pl-5 space-y-1.5 text-xs text-slate-700 leading-relaxed marker:font-bold marker:text-emerald-800">
                                @foreach($missionLines as $mLine)
                                    <li class="pl-1">{{ $mLine }}</li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>

    <!-- Peta Lokasi Interaktif (Leaflet.js + GeoJSON app_settings + Layer Switcher OSM vs Satellite) -->
    <div class="bg-white rounded-3xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-extrabold text-[#134E5E]">Peta Lokasi &amp; Area Gerai Koperasi</h2>
                <p class="text-xs text-slate-500">Gunakan kontrol lapisan di pojok kanan atas peta untuk beralih antara Peta Jalan (OpenStreetMap) dan Citra Satelit.</p>
            </div>
            <span class="text-[11px] font-mono text-slate-500">{{ number_format($lat, 6) }}, {{ number_format($lng, 6) }}</span>
        </div>
        <div id="portal-about-map" class="w-full h-80 sm:h-96 rounded-2xl border border-slate-200 z-10"></div>
    </div>

    <!-- Struktur Organisasi (List Rapi 3 Kelompok Tanpa Bagan) -->
    @if(($pengawas->count() + $pengurus->count() + $karyawan->count()) > 0)
        <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-2xs space-y-6">
            <div>
                <h2 class="text-lg font-extrabold text-[#134E5E]">Struktur Organisasi Koperasi</h2>
                <p class="text-xs text-slate-500">Susunan pengawas, pengurus, dan karyawan operasional gerai.</p>
            </div>

            @foreach([
                ['title' => 'Pengawas Koperasi', 'items' => $pengawas, 'badge' => 'bg-amber-100 text-amber-800', 'is_emp' => false],
                ['title' => 'Pengurus Koperasi', 'items' => $pengurus, 'badge' => 'bg-sky-100 text-sky-800', 'is_emp' => false],
                ['title' => 'Karyawan / Pengelola Gerai', 'items' => $karyawan, 'badge' => 'bg-emerald-100 text-emerald-800', 'is_emp' => true],
            ] as $grp)
                @if($grp['items']->count() > 0)
                    <div class="space-y-3">
                        <h3 class="text-sm font-extrabold text-[#134E5E] border-b border-slate-100 pb-1.5">{{ $grp['title'] }}</h3>
                        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                            @foreach($grp['items'] as $person)
                                @php
                                    $pName = $grp['is_emp'] ? $person->nama_lengkap : $person->name;
                                    $pRole = $grp['is_emp'] ? $person->jabatan : $person->position;
                                    $pPhotoUrl = $grp['is_emp']
                                        ? (!empty($person->pas_foto) ? route('portal.media.employee', $person) : null)
                                        : (!empty($person->photo_file_id) ? route('portal.media', $person->photo_file_id) : null);
                                @endphp
                                <div class="flex items-center gap-3 p-3.5 rounded-2xl border border-slate-200 bg-slate-50/50">
                                    @if($pPhotoUrl)
                                        <img src="{{ $pPhotoUrl }}" alt="{{ $pName }}" class="w-12 h-12 rounded-full object-cover border border-slate-200 shrink-0">
                                    @else
                                        <div class="w-12 h-12 rounded-full bg-teal-100 text-[#134E5E] font-extrabold text-sm flex items-center justify-center shrink-0">
                                            {{ mb_strtoupper(mb_substr($pName, 0, 1)) }}
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="text-xs font-extrabold text-slate-900 truncate">{{ $pName }}</div>
                                        <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $grp['badge'] }}">{{ $pRole }}</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const mapEl = document.getElementById('portal-about-map');
    if (!mapEl || typeof L === 'undefined') return;

    const lat = {{ $lat }};
    const lng = {{ $lng }};
    const osm = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' });
    const sat = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: '&copy; Esri Satellite' });

    const map = L.map(mapEl, { center: [lat, lng], zoom: 17, layers: [osm] });
    L.control.layers({ 'Peta Jalan (OSM)': osm, 'Citra Satelit (Esri)': sat }).addTo(map);

    const popupHtml = `<div style="font-size:12px;"><strong>{{ addslashes($geraiName) }}</strong><br><a href="{{ $gmapsUrl }}" target="_blank" rel="noopener noreferrer" style="color:#16A34A;font-weight:bold;">Buka Rute di Google Maps &rarr;</a></div>`;
    L.marker([lat, lng]).addTo(map).bindPopup(popupHtml).openPopup();

    const rawGeo = @js($polygonGeoJson);
    if (rawGeo) {
        try {
            const parsed = JSON.parse(rawGeo);
            const polyLayer = L.geoJSON(parsed, {
                style: { color: '#134E5E', weight: 2.5, fillColor: '#16A34A', fillOpacity: 0.2 }
            }).addTo(map);
            const bounds = polyLayer.getBounds();
            if (bounds && bounds.isValid()) {
                map.fitBounds(bounds, { padding: [24, 24] });
            }
        } catch (e) {}
    }
});
</script>
@endpush
