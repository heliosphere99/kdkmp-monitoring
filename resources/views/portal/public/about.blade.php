@extends('portal.public.layout')
@section('title', 'Tentang Koperasi & Lokasi')

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
        .kdkmp-rich-note { font-size: 0.9375rem; line-height: 1.75; color: #334155; }
        .kdkmp-rich-note p { margin: 0.5em 0; }
        .kdkmp-rich-note ul { list-style: disc; padding-left: 1.35rem; margin: 0.5em 0; }
        .kdkmp-rich-note ol { list-style: decimal; padding-left: 1.35rem; margin: 0.5em 0; }
    </style>
@endpush

@section('content')
@php
    $geraiName = $settings['gerai_name'] ?? 'KDKMP Desa Lawatan';
    $alamat = kdkmp_alamat_lengkap();
    $gmapsUrl = "https://www.google.com/maps/dir/?api=1&destination={$lat},{$lng}";
    $totalStructure = $pengawas->count() + $pengurus->count() + $karyawan->count();
@endphp

<div>
    {{-- Header Halaman Seragam --}}
    <section class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-7 sm:py-9 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#134E5E]">Profil Koperasi</p>
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">{{ $geraiName }}</h1>
                @if(!empty($settings['badan_hukum']))
                    <p class="text-sm text-slate-600">Badan Hukum / SK AHU: <strong class="font-semibold text-slate-800">{{ $settings['badan_hukum'] }}</strong></p>
                @endif
            </div>
            <a href="{{ $gmapsUrl }}" target="_blank" rel="noopener noreferrer"
               class="inline-flex items-center justify-center gap-2 min-h-[44px] px-4 py-2.5 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-sm font-semibold transition self-start md:self-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z"/></svg>
                <span>Petunjuk Arah Google Maps</span>
            </a>
        </div>
    </section>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 space-y-8">
        {{-- Ringkasan Identitas & Jam Operasional --}}
        <section class="grid md:grid-cols-3 gap-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs space-y-1.5">
                <h2 class="text-xs font-bold uppercase tracking-wider text-[#134E5E]">Alamat Gerai</h2>
                <p class="text-sm text-slate-700 leading-relaxed">{{ $alamat ?: 'Alamat belum dilengkapi.' }}</p>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs space-y-1.5">
                <h2 class="text-xs font-bold uppercase tracking-wider text-[#134E5E]">Kontak Resmi</h2>
                <div class="text-sm text-slate-700 space-y-1">
                    <div>WhatsApp: <strong class="font-semibold text-slate-900">{{ $settings['telepon_wa'] ?? '-' }}</strong></div>
                    <div>Email: <strong class="font-semibold text-slate-900 break-all">{{ $settings['smtp_from_email'] ?? '-' }}</strong></div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs space-y-2">
                <h2 class="text-xs font-bold uppercase tracking-wider text-[#134E5E]">Jam Operasional</h2>
                <div class="space-y-1 text-xs">
                    @forelse($schedules as $sch)
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-700">{{ $sch->day_name }}</span>
                            <span class="font-semibold {{ $sch->is_open ? 'text-emerald-800' : 'text-rose-700' }}">
                                {{ $sch->is_open ? "{$sch->open_time} - {$sch->close_time}" : 'Tutup' }}
                            </span>
                        </div>
                    @empty
                        <p class="text-slate-600">Jadwal operasional reguler mengikuti jam kerja gerai.</p>
                    @endforelse
                </div>
            </div>
        </section>

        {{-- Profil Singkat, Visi & Misi --}}
        @if(!empty($settings['portal_history_html']) || !empty($settings['portal_vision']) || !empty($settings['portal_mission']))
            <section class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-2xs space-y-6">
                @if(!empty($settings['portal_history_html']))
                    <div class="space-y-2">
                        <h2 class="text-lg font-bold text-slate-900">Profil &amp; Sejarah Singkat</h2>
                        <div class="kdkmp-rich-note">{!! $settings['portal_history_html'] !!}</div>
                    </div>
                @endif

                @if(!empty($settings['portal_vision']) || !empty($settings['portal_mission']))
                    <div class="grid md:grid-cols-2 gap-5 {{ !empty($settings['portal_history_html']) ? 'pt-4 border-t border-slate-100' : '' }}">
                        @if(!empty($settings['portal_vision']))
                            <div class="p-5 rounded-xl bg-[#F7F9F8] border border-slate-200 space-y-2">
                                <h3 class="text-sm font-bold text-[#134E5E] uppercase tracking-wider">Visi</h3>
                                <p class="text-sm text-slate-700 leading-relaxed whitespace-pre-line">{{ $settings['portal_vision'] }}</p>
                            </div>
                        @endif
                        @if(!empty($settings['portal_mission']))
                            @php
                                $missionLines = collect(preg_split('/\r\n|\r|\n/', (string) $settings['portal_mission']) ?: [])
                                    ->map(fn ($line) => trim((string) preg_replace('/^\s*(?:\d+[\.\)]\s*|[-•*]\s+)/u', '', trim($line))))
                                    ->filter()
                                    ->values();
                            @endphp
                            <div class="p-5 rounded-xl bg-[#F7F9F8] border border-slate-200 space-y-2">
                                <h3 class="text-sm font-bold text-[#134E5E] uppercase tracking-wider">Misi</h3>
                                @if($missionLines->isNotEmpty())
                                    <ol class="list-decimal pl-5 space-y-1.5 text-sm text-slate-700 leading-relaxed marker:font-semibold marker:text-[#134E5E]">
                                        @foreach($missionLines as $mLine)
                                            <li class="pl-1">{{ $mLine }}</li>
                                        @endforeach
                                    </ol>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif
            </section>
        @endif

        {{-- Peta Lokasi Interaktif --}}
        <section class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-2xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-2">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Peta Lokasi Gerai</h2>
                    <p class="text-sm text-slate-600 mt-0.5">Pilih tampilan peta jalan atau citra satelit lewat tombol di sudut kanan atas peta.</p>
                </div>
                <span class="text-xs font-mono text-slate-600">{{ number_format($lat, 6) }}, {{ number_format($lng, 6) }}</span>
            </div>
            <div id="portal-about-map" class="w-full h-80 sm:h-96 rounded-xl border border-slate-200 z-10"></div>
        </section>

        {{-- Struktur Organisasi --}}
        <section class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-2xs space-y-6">
            <div>
                <h2 class="text-lg sm:text-xl font-bold text-slate-900">Struktur Organisasi</h2>
                <p class="text-sm text-slate-600 mt-0.5">Susunan pengawas, pengurus, dan pengelola operasional koperasi.</p>
            </div>

            @if($totalStructure > 0)
                <div class="space-y-6">
                    @foreach([
                        ['title' => 'Pengawas Koperasi', 'items' => $pengawas, 'is_emp' => false],
                        ['title' => 'Pengurus Koperasi', 'items' => $pengurus, 'is_emp' => false],
                        ['title' => 'Pengelola / Karyawan Gerai', 'items' => $karyawan, 'is_emp' => true],
                    ] as $grp)
                        @if($grp['items']->count() > 0)
                            <div class="space-y-3">
                                <h3 class="text-sm font-bold text-[#134E5E] border-b border-slate-200 pb-2">{{ $grp['title'] }}</h3>
                                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                                    @foreach($grp['items'] as $person)
                                        @php
                                            $pName = $grp['is_emp'] ? $person->nama_lengkap : $person->name;
                                            $pRole = $grp['is_emp'] ? $person->jabatan : $person->position;
                                            $pPhotoUrl = $grp['is_emp']
                                                ? (!empty($person->pas_foto) ? route('portal.media.employee', $person) : null)
                                                : (!empty($person->photo_file_id) ? route('portal.media', $person->photo_file_id) : null);
                                        @endphp
                                        <div class="flex items-center gap-3.5 p-3.5 rounded-xl border border-slate-200 bg-[#F7F9F8]">
                                            @if($pPhotoUrl)
                                                <img src="{{ $pPhotoUrl }}" alt="{{ $pName }}" class="w-12 h-12 rounded-full object-cover border border-slate-200 shrink-0">
                                            @else
                                                <div class="w-12 h-12 rounded-full bg-[#134E5E]/10 text-[#134E5E] font-bold text-sm flex items-center justify-center shrink-0" aria-hidden="true">
                                                    {{ mb_strtoupper(mb_substr($pName, 0, 1)) }}
                                                </div>
                                            @endif
                                            <div class="min-w-0">
                                                <div class="text-sm font-bold text-slate-900 truncate">{{ $pName }}</div>
                                                <div class="text-xs font-medium text-slate-600 truncate">{{ $pRole }}</div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @else
                <div class="rounded-xl border border-dashed border-slate-300 bg-[#F7F9F8] p-6 text-center text-sm text-slate-600">
                    Data struktur organisasi belum ditampilkan.
                </div>
            @endif
        </section>
    </div>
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

    const popupHtml = `<div style="font-size:12px;"><strong>{{ addslashes($geraiName) }}</strong><br><a href="{{ $gmapsUrl }}" target="_blank" rel="noopener noreferrer" style="color:#134E5E;font-weight:bold;">Buka Rute di Google Maps &rarr;</a></div>`;
    L.marker([lat, lng]).addTo(map).bindPopup(popupHtml).openPopup();

    const rawGeo = @js($polygonGeoJson);
    if (rawGeo) {
        try {
            const parsed = JSON.parse(rawGeo);
            const polyLayer = L.geoJSON(parsed, {
                style: { color: '#134E5E', weight: 2.5, fillColor: '#134E5E', fillOpacity: 0.16 }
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
