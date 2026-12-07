@extends('layouts.app')
@section('title', 'Absensi Karyawan GPS')

@section('content')
<div class="space-y-5"
    x-data="{
        lat: '',
        lng: '',
        accuracy: '',
        lokasiAbsen: '{{ old('lokasi_absen', 'kantor') }}',
        gpsStatus: 'Menunggu deteksi GPS...',
        gpsReady: false,
        distanceMeters: null,
        inArea: false,
        centerLat: {{ $geofence['lat'] }},
        centerLng: {{ $geofence['lng'] }},
        radiusMeters: {{ $geofence['radius'] }},
        polygonJson: @js($geofence['polygon']),
        liveMap: null,
        userMarker: null,
        absenModalOpen: {{ $errors->any() ? 'true' : 'false' }},
        mapModalOpen: false,
        verifyModalOpen: false,
        verifyInfo: {},
        modalTitle: '',
        modalMap: null,
        liveClockStr: '--:--:-- WIB',
        liveDateStr: '',
        updateLiveClock() {
            const now = new Date();
            const parts = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false
            }).formatToParts(now);
            const get = (t) => (parts.find(p => p.type === t) || {}).value || '00';
            this.liveClockStr = `${get('hour')}:${get('minute')}:${get('second')} WIB`;
            this.liveDateStr = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                day: '2-digit',
                month: 'short',
                year: 'numeric'
            }).format(now);
        },
        openVerifyModal(info) {
            this.verifyInfo = info || {};
            this.verifyModalOpen = true;
        },
        selfieDataUrl: '',
        cameraActive: false,
        cameraError: '',
        cameraStream: null,
        cameraFacing: 'user',
        absensiDisabled: {{ $absensiDisabled ? 'true' : 'false' }},
        tipe: '{{ old('tipe', $cycle['canCheckIn'] ? 'masuk' : ($cycle['canCheckOut'] ? 'pulang' : ($todayRecords->has('masuk') ? 'pulang' : 'masuk'))) }}',
        canCheckIn: {{ $cycle['canCheckIn'] ? 'true' : 'false' }},
        canCheckOut: {{ $cycle['canCheckOut'] ? 'true' : 'false' }},

        haversine(lat1, lon1, lat2, lon2) {
            const R = 6371000;
            const dLat = (lat2 - lat1) * Math.PI / 180;
            const dLon = (lon2 - lon1) * Math.PI / 180;
            const a = Math.sin(dLat / 2) ** 2 + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLon / 2) ** 2;
            return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        },
        pointInPolygon(lat, lng) {
            if (!this.polygonJson) return false;
            try {
                const decoded = JSON.parse(this.polygonJson);
                let ring = null;
                if (decoded.type === 'FeatureCollection') ring = decoded.features?.[0]?.geometry?.coordinates?.[0];
                else if (decoded.type === 'Feature') ring = decoded.geometry?.coordinates?.[0];
                else if (decoded.type === 'Polygon') ring = decoded.coordinates?.[0];
                if (!Array.isArray(ring) || ring.length < 3) return false;

                let inside = false;
                for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
                    const xi = Number(ring[i][0]), yi = Number(ring[i][1]);
                    const xj = Number(ring[j][0]), yj = Number(ring[j][1]);
                    if (((yi > lat) !== (yj > lat)) && (lng < (xj - xi) * (lat - yi) / ((yj - yi) || 1e-12) + xi)) {
                        inside = !inside;
                    }
                }
                return inside;
            } catch (e) { return false; }
        },
        initLiveMap() {
            if (!window.L || !document.getElementById('absensi-live-map')) return;
            this.liveMap = window.L.map('absensi-live-map').setView([this.centerLat, this.centerLng], 17);
            window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OSM' }).addTo(this.liveMap);
            window.L.marker([this.centerLat, this.centerLng]).addTo(this.liveMap).bindPopup(@js(kdkmp_setting('gerai_name', 'Gerai KDKMP')));
            window.L.circle([this.centerLat, this.centerLng], { radius: this.radiusMeters, color: '#134E5E', weight: 1.5, fillOpacity: 0.1 }).addTo(this.liveMap);
            if (this.polygonJson) {
                try {
                    const poly = window.L.geoJSON(JSON.parse(this.polygonJson), { style: { color: '#16A34A', weight: 2.5, fillOpacity: 0.2 } }).addTo(this.liveMap);
                    if (poly.getBounds().isValid()) this.liveMap.fitBounds(poly.getBounds(), { padding: [25, 25] });
                } catch (e) {}
            }
        },
        detectGps() {
            if (!navigator.geolocation) {
                this.gpsStatus = 'Browser tidak mendukung Geolocation.';
                return;
            }
            this.gpsStatus = 'Mendeteksi lokasi akurasi tinggi...';
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    const uLat = pos.coords.latitude;
                    const uLng = pos.coords.longitude;
                    this.lat = uLat.toFixed(7);
                    this.lng = uLng.toFixed(7);
                    this.accuracy = Math.round(pos.coords.accuracy);
                    this.distanceMeters = Math.round(this.haversine(this.centerLat, this.centerLng, uLat, uLng));
                    this.inArea = (this.distanceMeters <= this.radiusMeters) || this.pointInPolygon(uLat, uLng);
                    this.gpsStatus = `GPS Terkunci (${this.lat}, ${this.lng}) • Akurasi ±${this.accuracy} m`;
                    this.gpsReady = true;

                    if (this.liveMap) {
                        if (this.userMarker) this.liveMap.removeLayer(this.userMarker);
                        this.userMarker = window.L.circleMarker([uLat, uLng], {
                            radius: 7, color: '#ffffff', weight: 2, fillColor: this.inArea ? '#16A34A' : '#E11D48', fillOpacity: 1
                        }).addTo(this.liveMap).bindPopup('Posisi Anda Sekarang').openPopup();
                    }
                },
                (err) => {
                    this.gpsStatus = 'Gagal mengakses GPS: ' + err.message + '. Izinkan akses lokasi browser.';
                    this.gpsReady = false;
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
            );
        },
        get canSubmit() {
            if (this.absensiDisabled) return false;
            if (this.tipe === 'masuk' && !this.canCheckIn) return false;
            if (this.tipe === 'pulang' && !this.canCheckOut) return false;
            if (!this.gpsReady || !this.selfieDataUrl) return false;
            if (this.lokasiAbsen === 'kantor' && !this.inArea) return false;
            return true;
        },
        async startCamera(facing = null) {
            this.cameraError = '';
            if (facing) this.cameraFacing = facing;
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                this.cameraError = 'Browser tidak mendukung Kamera Live (pastikan menggunakan HTTPS atau localhost dan izinkan akses kamera).';
                return;
            }
            this.stopCamera();
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: this.cameraFacing }, width: { ideal: 960 }, height: { ideal: 720 } },
                    audio: false
                });
                this.cameraStream = stream;
                this.cameraActive = true;
                this.$nextTick(() => {
                    const video = this.$refs.cameraVideo;
                    if (video) {
                        video.srcObject = stream;
                        video.play().catch(() => {});
                    }
                });
            } catch (err) {
                this.cameraActive = false;
                this.cameraError = 'Tidak dapat membuka kamera live: ' + (err.message || 'Izin kamera ditolak');
            }
        },
        stopCamera() {
            if (this.cameraStream) {
                this.cameraStream.getTracks().forEach(t => t.stop());
                this.cameraStream = null;
            }
            if (this.$refs.cameraVideo) {
                this.$refs.cameraVideo.srcObject = null;
            }
            this.cameraActive = false;
        },
        switchCamera() {
            this.startCamera(this.cameraFacing === 'user' ? 'environment' : 'user');
        },
        captureSelfie() {
            const video = this.$refs.cameraVideo;
            if (!video || !video.videoWidth || !video.videoHeight) {
                window.showToast('warning', 'Kamera belum siap, tunggu sebentar.');
                return;
            }
            const maxDim = 960;
            let w = video.videoWidth;
            let h = video.videoHeight;
            if (w > maxDim || h > maxDim) {
                const r = Math.min(maxDim / w, maxDim / h);
                w = Math.round(w * r);
                h = Math.round(h * r);
            }
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');
            if (this.cameraFacing === 'user') {
                ctx.translate(w, 0);
                ctx.scale(-1, 1);
            }
            ctx.drawImage(video, 0, 0, w, h);
            this.selfieDataUrl = canvas.toDataURL('image/jpeg', 0.85);
            this.stopCamera();
        },
        retakeSelfie() {
            this.selfieDataUrl = '';
            this.startCamera();
        },
        openLocationMap(title, lat, lng) {
            this.modalTitle = title;
            this.mapModalOpen = true;
            this.$nextTick(() => {
                if (this.modalMap) { this.modalMap.remove(); }
                this.modalMap = window.L.map('absen-detail-map').setView([lat, lng], 17);
                window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(this.modalMap);
                window.L.marker([lat, lng]).addTo(this.modalMap).bindPopup(title).openPopup();
                window.L.circle([this.centerLat, this.centerLng], { radius: this.radiusMeters, color: '#134E5E', weight: 1.5, fillOpacity: 0.1 }).addTo(this.modalMap);
                if (this.polygonJson) {
                    try {
                        window.L.geoJSON(JSON.parse(this.polygonJson), { style: { color: '#16A34A', weight: 2.5, fillOpacity: 0.2 } }).addTo(this.modalMap);
                    } catch (e) {}
                }
            });
        },
        openAbsenModal() {
            this.absenModalOpen = true;
            this.$nextTick(() => {
                if (!this.liveMap) {
                    this.initLiveMap();
                } else {
                    this.liveMap.invalidateSize();
                }
            });
            this.detectGps();
        },
        closeAbsenModal() {
            this.stopCamera();
            this.absenModalOpen = false;
        },
        init() {
            this.updateLiveClock();
            setInterval(() => this.updateLiveClock(), 1000);
            if (this.absenModalOpen) {
                this.$nextTick(() => this.initLiveMap());
            }
            this.detectGps();
            window.addEventListener('beforeunload', () => this.stopCamera());
        }
    }"
>
    <!-- Peringatan Absensi Backup -->
    <div class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 shadow-2xs flex items-start gap-3">
        <span class="w-8 h-8 rounded-xl bg-amber-100 text-amber-700 inline-flex items-center justify-center flex-shrink-0 text-base">⚠️</span>
        <div class="text-xs text-amber-900 leading-relaxed">
            <div class="font-extrabold uppercase tracking-wide text-amber-800">Informasi Penting: Absensi Ini Hanya Sebagai Backup</div>
            <p class="mt-0.5">Pencatatan kehadiran pada halaman ini <strong>hanya sebagai backup</strong> sistem internal gerai. Seluruh karyawan wajib <strong>tetap melakukan absensi di aplikasi utama</strong>.</p>
        </div>
    </div>

    @if($absensiDisabled)
        <div class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3.5 shadow-2xs flex items-start gap-3">
            <span class="w-8 h-8 rounded-xl bg-rose-100 text-rose-700 inline-flex items-center justify-center flex-shrink-0 text-base">🔒</span>
            <div class="text-xs text-rose-900">
                <div class="font-extrabold text-rose-800">Fitur Absensi Sedang Dinonaktifkan</div>
                <p class="mt-0.5">{{ $disabledReason ?: 'Gerai sedang dalam jadwal off resmi atau tutup hari ini.' }}</p>
            </div>
        </div>
    @elseif($userDayOff)
        <div class="rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3 shadow-2xs flex items-start gap-3">
            <span class="w-8 h-8 rounded-xl bg-sky-100 text-sky-700 inline-flex items-center justify-center flex-shrink-0 text-base">ℹ️</span>
            <div class="text-xs text-sky-900">
                <div class="font-extrabold text-sky-800">Info Jadwal Off Karyawan ({{ $userDayOff->jadwal_label }})</div>
                <p class="mt-0.5">Hari ini Anda tercatat memiliki jadwal off karyawan{{ $userDayOff->keterangan ? " ({$userDayOff->keterangan})" : '' }}. Fitur absensi tetap aktif apabila Anda tetap hadir bertugas atau menggantikan shift karyawan lain.</p>
            </div>
        </div>
    @endif

    <!-- Info Lokasi Gerai Terbaru -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <div class="text-xs font-bold text-[#134E5E] uppercase tracking-wider">Lokasi Pusat & Geofencing Gerai</div>
            <div class="text-sm font-extrabold text-slate-800 mt-0.5">{{ kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan') }}</div>
            <div class="text-xs text-slate-500">{{ $geofence['alamat_lengkap'] }}</div>
        </div>
        <div class="flex flex-wrap gap-2 text-[11px]">
            <span class="px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 font-mono">Centroid: <strong>{{ $geofence['lat'] }}, {{ $geofence['lng'] }}</strong></span>
            <span class="px-3 py-1.5 rounded-xl bg-teal-50 border border-teal-200 text-[#134E5E] font-bold">Radius: {{ $geofence['radius'] }} m</span>
            @if(!empty($geofence['luas_m2']))
                <span class="px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold">Polygon: {{ number_format((float)$geofence['luas_m2'], 2, ',', '.') }} m²</span>
            @endif
            @if($todaySchedule)
                <span class="px-3 py-1.5 rounded-xl border font-bold {{ $todaySchedule->is_open ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-700' }}">
                    Jadwal {{ $todaySchedule->day_name }}: {{ $todaySchedule->is_open ? substr((string) $todaySchedule->open_time, 0, 5).' – '.substr((string) $todaySchedule->close_time, 0, 5) : 'TUTUP' }}
                </span>
            @else
                <span class="px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 font-semibold">Jam Kerja: {{ $geofence['jam_masuk'] }} – {{ $geofence['jam_pulang'] }}</span>
            @endif
        </div>
    </div>

    <!-- Quick Status & Trigger Absensi Lokasi GPS -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex flex-wrap items-center gap-3 text-xs">
            <div class="flex items-center gap-2 px-3 py-2 rounded-xl border {{ $todayRecords->has('masuk') ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : ($cycle['canCheckIn'] ? 'bg-teal-50 border-teal-200 text-[#134E5E]' : 'bg-slate-50 border-slate-200 text-slate-600') }}">
                <span class="font-extrabold">Cek In:</span>
                <span>{{ $todayRecords->has('masuk') ? '✓ Sudah (' . format_tanggal_id($todayRecords->get('masuk')->waktu_absen, true) . ')' : ($cycle['canCheckIn'] ? 'Aktif (Maks ' . $cycle['maxCheckInStr'] . ')' : $cycle['checkInReason']) }}</span>
            </div>
            <div class="flex items-center gap-2 px-3 py-2 rounded-xl border {{ $todayRecords->has('pulang') ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : ($cycle['canCheckOut'] ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-amber-50 border-amber-200 text-amber-800') }}">
                <span class="font-extrabold">Cek Out:</span>
                <span>{{ $todayRecords->has('pulang') ? '✓ Sudah (' . format_tanggal_id($todayRecords->get('pulang')->waktu_absen, true) . ')' : ($cycle['canCheckOut'] ? 'Aktif Sekarang' : 'Menunggu ' . $cycle['closeStr'] . ' WIB') }}</span>
            </div>
            <div class="px-3 py-2 rounded-xl border text-xs font-semibold" :class="gpsReady ? (inArea ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-700') : 'bg-slate-50 border-slate-200 text-slate-600'">
                <span x-text="gpsReady ? (inArea ? `✓ GPS Siap (Dalam Area • ${distanceMeters} m)` : `⚠ GPS Luar Area (${distanceMeters} m)`) : '📡 Mendeteksi GPS...'"></span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
            <a href="{{ route('absensi.board') }}" class="px-3.5 py-2.5 rounded-xl bg-teal-50 hover:bg-teal-100 border border-teal-200 text-[#134E5E] text-xs font-bold transition">
                📋 Papan Kehadiran Hari Ini →
            </a>
            <button
                type="button"
                @click="openAbsenModal()"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-extrabold shadow-xs transition cursor-pointer"
            >
                <span>📍</span>
                <span>{{ $cycle['canCheckIn'] ? 'Absen Masuk (GPS & Selfie)' : ($cycle['canCheckOut'] ? 'Absen Pulang (GPS & Selfie)' : 'Buka Modal Absensi GPS') }}</span>
            </button>
        </div>
    </div>

    <!-- Full-Width: Rekap & Pemantauan Absensi Karyawan -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <div>
                <h2 class="text-base font-extrabold text-slate-800">Log & Pemantauan Absensi Karyawan</h2>
                <p class="text-xs text-slate-500">Daftar riwayat cek in, cek out, jarak titik GPS terhadap gerai, status jadwal, catatan, dan bukti selfie live.</p>
            </div>
            <span class="text-[11px] text-slate-500">Reset: <strong>{{ $cycle['resetTime'] }}</strong> &bull; Maks Cek In: <strong>{{ $cycle['maxCheckInStr'] }}</strong> &bull; Cek Out: <strong>{{ $cycle['closeStr'] }}</strong></span>
        </div>

        <form method="GET" action="{{ route('absensi.index') }}" class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3 mb-4">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama karyawan..." class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            <input type="date" name="tanggal" value="{{ request('tanggal') }}" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            <select name="tipe" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <option value="">Semua Tipe</option>
                <option value="masuk" @selected(request('tipe') === 'masuk')>Masuk</option>
                <option value="pulang" @selected(request('tipe') === 'pulang')>Pulang</option>
            </select>
            <select name="lokasi_absen" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <option value="">Semua Lokasi</option>
                <option value="kantor" @selected(request('lokasi_absen') === 'kantor')>Di Kantor</option>
                <option value="luar" @selected(request('lokasi_absen') === 'luar')>Di Luar Kantor</option>
            </select>
            @if($canViewAll)
                <select name="user_id" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    <option value="">Semua Karyawan</option>
                    @foreach($users as $u)
                        <option value="{{ $u->id }}" @selected((string) request('user_id') === (string) $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
            @endif
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3.5 py-3 text-left">Karyawan</th>
                        <x-sort-th column="waktu_absen" label="Waktu" />
                        <x-sort-th column="tipe" label="Tipe" />
                        <x-sort-th column="lokasi_absen" label="Lokasi" />
                        <x-sort-th column="status_area" label="Area GPS" />
                        <x-sort-th column="status_ketepatan" label="Ketepatan & Jadwal" />
                        <th class="px-3.5 py-3 text-left">Catatan</th>
                        <th class="px-3.5 py-3 text-center">Selfie & Peta</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($attendances as $a)
                        @php
                            $selfieUrl = $a->selfie_url;
                            $isTelegramSelfie = ! empty($a->foto_selfie['telegram_file_id']) && empty($a->foto_selfie['local_path']);
                            $verifHash = $a->verification_hash ?: ($a->foto_selfie['verification_hash'] ?? null);
                            $verifyPayload = [
                                'name' => $a->user?->name ?? '-',
                                'role' => $a->user?->role_jabatan ?? '-',
                                'tipe' => strtoupper($a->tipe),
                                'waktu' => $a->waktu_absen ? $a->waktu_absen->copy()->timezone(kdkmp_setting('timezone', 'Asia/Jakarta'))->format('d M Y • H:i:s').' WIB' : '-',
                                'gps' => number_format((float) $a->latitude, 6).', '.number_format((float) $a->longitude, 6),
                                'area' => $a->status_area,
                                'ip' => $a->ip_address ?: '-',
                                'hash' => $verifHash ?: '-',
                                'photo_url' => $selfieUrl,
                                'is_telegram' => $isTelegramSelfie,
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3.5 py-2.5">
                                <div class="font-bold text-slate-800">{{ $a->user?->name }}</div>
                                <div class="text-[10px] text-slate-500">{{ $a->user?->role_jabatan }}</div>
                                @if($verifHash)
                                    <div class="mt-0.5 font-mono text-[10px] font-bold text-[#134E5E]">{{ $verifHash }}</div>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 whitespace-nowrap">{{ format_tanggal_id($a->waktu_absen, true) }}</td>
                            <td class="px-3.5 py-2.5 uppercase font-extrabold {{ $a->tipe === 'masuk' ? 'text-[#134E5E]' : 'text-[#16A34A]' }}">{{ $a->tipe }}</td>
                            <td class="px-3.5 py-2.5 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $a->lokasi_absen === 'luar' ? 'bg-sky-50 text-sky-700' : 'bg-teal-50 text-[#134E5E]' }}">
                                    {{ $a->lokasi_absen === 'luar' ? '🚗 Di Luar Kantor' : '🏢 Di Kantor' }}
                                </span>
                            </td>
                            <td class="px-3.5 py-2.5 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $a->status_area === 'Dalam Area Gerai' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                    {{ $a->status_area }} ({{ round($a->distance_meters) }} m)
                                </span>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $a->status_ketepatan === 'Terlambat' ? 'bg-amber-50 text-amber-700' : 'bg-teal-50 text-[#134E5E]' }}">
                                    {{ $a->status_ketepatan }}
                                </span>
                                @if($a->status_jadwal)
                                    <span class="ml-1 px-2 py-0.5 rounded-full text-[10px] font-bold {{ str_contains($a->status_jadwal, 'Off') ? 'bg-sky-50 text-sky-700' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $a->status_jadwal }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 text-slate-600 max-w-xs">{{ $a->catatan ?: '-' }}</td>
                            <td class="px-3.5 py-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    @if($selfieUrl)
                                        <div class="relative inline-block">
                                            <img src="{{ $selfieUrl }}" @click="openVerifyModal(@js($verifyPayload))" class="w-8 h-8 rounded-lg object-cover border cursor-zoom-in" alt="Selfie Presensi">
                                            @if($isTelegramSelfie)
                                                <span title="Tersimpan di Telegram Cloud" class="absolute -top-1 -right-1 w-3.5 h-3.5 rounded-full bg-sky-600 text-white text-[8px] font-bold flex items-center justify-center">✈</span>
                                            @endif
                                        </div>
                                        @if($verifHash)
                                            <button type="button" @click="openVerifyModal(@js($verifyPayload))" title="Verifikasi Bukti Foto Presensi"
                                                class="px-2 py-1 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E]/20 text-[#134E5E] text-[10px] font-mono font-bold cursor-pointer">
                                                ✓ Validasi
                                            </button>
                                        @endif
                                    @endif
                                    <button type="button" @click="openLocationMap(@js($a->user?->name . ' (' . $a->tipe . ')'), {{ $a->latitude }}, {{ $a->longitude }})" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-semibold cursor-pointer">🗺️ Peta</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-8 text-center text-slate-400">Belum ada catatan absensi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $attendances->links('vendor.pagination.simkopdes') }}
    </div>

    <!-- Modal Absensi Lokasi GPS + Selfie Live -->
    <div
        x-show="absenModalOpen"
        x-cloak
        @keydown.escape.window="closeAbsenModal()"
        class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/55 backdrop-blur-xs"
    >
        <div
            @click.outside="closeAbsenModal()"
            class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-4xl max-h-[92vh] flex flex-col overflow-hidden"
        >
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                <div>
                    <h1 class="text-base sm:text-lg font-extrabold text-[#134E5E]">Absensi Lokasi GPS &amp; Selfie Live</h1>
                    <p class="text-[11px] text-slate-500">Reset: <strong>{{ $cycle['resetTime'] }}</strong> &bull; Maks Cek In: <strong>{{ $cycle['maxCheckInStr'] }}</strong> &bull; Cek Out: <strong>{{ $cycle['closeStr'] }}</strong></p>
                </div>
                <button type="button" @click="closeAbsenModal()" class="w-8 h-8 rounded-xl hover:bg-slate-200 text-slate-500 font-bold text-lg leading-none cursor-pointer">&times;</button>
            </div>

            <form action="{{ route('absensi.store') }}" method="POST" class="p-5 overflow-y-auto">
                @csrf
                <input type="hidden" name="latitude" x-model="lat">
                <input type="hidden" name="longitude" x-model="lng">
                <input type="hidden" name="accuracy_meters" x-model="accuracy">

                <div class="grid md:grid-cols-2 gap-5">
                    <!-- Kolom Kiri Modal: Peta Live, Status GPS, Lokasi & Jenis Absen -->
                    <div class="space-y-4">
                        <div id="absensi-live-map" class="w-full h-48 rounded-xl border border-slate-200 z-10"></div>

                        <div class="space-y-2">
                            <div class="p-3 rounded-xl border text-xs flex items-center justify-between gap-2" :class="gpsReady ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-amber-50 border-amber-200 text-amber-800'">
                                <span x-text="gpsStatus"></span>
                                <button type="button" @click="detectGps()" class="px-2.5 py-1 rounded-lg bg-white border text-[11px] font-bold flex-shrink-0 cursor-pointer">🔄 Refresh</button>
                            </div>

                            <div x-show="gpsReady" class="px-3 py-2 rounded-xl border text-xs flex items-center justify-between" :class="inArea ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-700'">
                                <span x-text="inArea ? '✓ Posisi di Dalam Area / Range Gerai' : '⚠ Posisi di Luar Area / Range Gerai'"></span>
                                <strong x-text="distanceMeters !== null ? `${distanceMeters} m` : ''"></strong>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold mb-1.5">Lokasi Kehadiran *</label>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="flex flex-col p-2.5 rounded-xl border border-slate-200 cursor-pointer has-[:checked]:border-[#134E5E] has-[:checked]:bg-[#134E5E]/5">
                                    <div class="flex items-center gap-2 text-xs font-bold text-slate-800">
                                        <input type="radio" name="lokasi_absen" value="kantor" x-model="lokasiAbsen">
                                        <span>🏢 Di Kantor</span>
                                    </div>
                                    <span class="text-[10px] text-slate-500 mt-0.5">Wajib dalam range gerai</span>
                                </label>
                                <label class="flex flex-col p-2.5 rounded-xl border border-slate-200 cursor-pointer has-[:checked]:border-[#16A34A] has-[:checked]:bg-emerald-50/50">
                                    <div class="flex items-center gap-2 text-xs font-bold text-slate-800">
                                        <input type="radio" name="lokasi_absen" value="luar" x-model="lokasiAbsen">
                                        <span>🚗 Di Luar Kantor</span>
                                    </div>
                                    <span class="text-[10px] text-slate-500 mt-0.5">Dinas luar / bebas jarak</span>
                                </label>
                            </div>
                        </div>

                        <div x-show="gpsReady && lokasiAbsen === 'kantor' && !inArea" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700 leading-relaxed">
                            <strong>Di luar jangkauan!</strong> Untuk absen <em>Di Kantor</em>, posisi Anda wajib berada di dalam poligon atau radius <strong>{{ $geofence['radius'] }} m</strong> (saat ini jarak <strong x-text="distanceMeters + ' m'"></strong>). Pilih <em>Di Luar Kantor</em> jika sedang dinas luar.
                        </div>

                        <div class="space-y-2">
                            <label class="block text-xs font-bold">Jenis Absensi *</label>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="flex flex-col p-2.5 rounded-xl border transition"
                                       :class="[
                                           !canCheckIn ? 'border-slate-200 bg-slate-100/80 opacity-65 cursor-not-allowed' : 'cursor-pointer border-slate-200',
                                           tipe === 'masuk' && canCheckIn ? 'border-[#134E5E] bg-[#134E5E]/5' : ''
                                       ]">
                                    <div class="flex items-center justify-between gap-1 text-xs font-bold">
                                        <span class="inline-flex items-center gap-1.5">
                                            <input type="radio" name="tipe" value="masuk" x-model="tipe" :disabled="!canCheckIn">
                                            <span>Cek In (Masuk)</span>
                                        </span>
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $cycle['canCheckIn'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                            {{ $todayRecords->has('masuk') ? '✓ Sudah' : ($cycle['canCheckIn'] ? 'Aktif' : 'Terkunci') }}
                                        </span>
                                    </div>
                                    <span class="text-[10px] text-slate-500 mt-1 leading-snug">{{ $cycle['checkInReason'] }}</span>
                                </label>

                                <label class="flex flex-col p-2.5 rounded-xl border transition"
                                       :class="[
                                           !canCheckOut ? 'border-slate-200 bg-slate-100/80 opacity-65 cursor-not-allowed' : 'cursor-pointer border-slate-200',
                                           tipe === 'pulang' && canCheckOut ? 'border-[#16A34A] bg-emerald-50/50' : ''
                                       ]">
                                    <div class="flex items-center justify-between gap-1 text-xs font-bold">
                                        <span class="inline-flex items-center gap-1.5">
                                            <input type="radio" name="tipe" value="pulang" x-model="tipe" :disabled="!canCheckOut">
                                            <span>Cek Out (Pulang)</span>
                                        </span>
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $cycle['canCheckOut'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                            {{ $todayRecords->has('pulang') ? '✓ Sudah' : ($cycle['canCheckOut'] ? 'Aktif' : 'Terkunci') }}
                                        </span>
                                    </div>
                                    <span class="text-[10px] text-slate-500 mt-1 leading-snug">{{ $cycle['checkOutReason'] }}</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Kolom Kanan Modal: Kamera Live Selfie, Catatan & Submit -->
                    <div class="space-y-4 flex flex-col justify-between">
                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <label class="block text-xs font-bold text-slate-700">Foto Selfie Kamera Live *</label>
                                <span x-show="selfieDataUrl" x-cloak class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">✓ Foto Siap</span>
                            </div>

                            <div x-show="cameraError" x-cloak class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-700" x-text="cameraError"></div>

                            <div x-show="!cameraActive && !selfieDataUrl" class="p-6 rounded-2xl border border-dashed border-[#134E5E]/40 bg-slate-50/70 text-center space-y-2.5">
                                <button type="button" @click="startCamera()" :disabled="absensiDisabled" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-bold shadow-xs transition cursor-pointer">
                                    <span>📷</span>
                                    <span>Buka Kamera Live</span>
                                </button>
                                <p class="text-[11px] text-slate-500">Wajib mengambil foto langsung melalui Kamera Live (tidak menerima upload galeri). Foto otomatis disimpan ke <strong>Telegram Cloud</strong>.</p>
                            </div>

                            <!-- Viewfinder Kamera Live -->
                            <div x-show="cameraActive" x-cloak class="rounded-2xl border border-slate-200 bg-black overflow-hidden space-y-2 p-2">
                                <div class="relative rounded-xl overflow-hidden aspect-[4/3] bg-black">
                                    <video x-ref="cameraVideo" autoplay playsinline muted class="w-full h-full object-cover" :class="cameraFacing === 'user' ? '-scale-x-100' : ''"></video>
                                    <span class="absolute top-2 left-2 px-2 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-bold animate-pulse">● LIVE</span>
                                    <!-- Overlay Waktu & GPS Real-Time sebelum capture -->
                                    <div class="absolute inset-x-0 bottom-0 px-3 py-2 bg-slate-950/75 border-t border-emerald-500/60 text-white text-[10px] font-mono leading-snug pointer-events-none">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold text-emerald-300 truncate">{{ kdkmp_setting('gerai_name', 'KDKMP Monitoring') }}</span>
                                            <span class="font-bold tabular-nums" x-text="liveDateStr + ' • ' + liveClockStr"></span>
                                        </div>
                                        <div class="text-white/85 truncate mt-0.5" x-text="lat && lng ? `GPS: ${lat}, ${lng} (±${accuracy}m)` : 'GPS: Mendeteksi koordinat...'"></div>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <button type="button" @click="switchCamera()" class="px-3 py-1.5 rounded-xl bg-white/90 hover:bg-white text-slate-800 text-[11px] font-bold cursor-pointer">
                                        🔄 Putar Kamera
                                    </button>
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" @click="stopCamera()" class="px-3 py-1.5 rounded-xl bg-slate-700 hover:bg-slate-600 text-white text-[11px] font-semibold cursor-pointer">
                                            Tutup
                                        </button>
                                        <button type="button" @click="captureSelfie()" class="px-4 py-1.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                                            📸 Ambil Foto
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Preview Hasil Foto Live -->
                            <div x-show="selfieDataUrl" x-cloak class="rounded-2xl border border-emerald-200 bg-emerald-50/40 p-2.5 space-y-2">
                                <div class="relative rounded-xl overflow-hidden aspect-[4/3] bg-slate-100 cursor-zoom-in" @click="window.openLightbox(selfieDataUrl, 'Selfie Live Absensi')">
                                    <img :src="selfieDataUrl" alt="Preview Selfie Live" class="w-full h-full object-cover">
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <button type="button" @click="retakeSelfie()" class="px-3 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-[11px] font-bold cursor-pointer">
                                        🔄 Ambil Ulang (Kamera Live)
                                    </button>
                                    <button type="button" @click="selfieDataUrl = ''" class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white text-[11px] font-bold transition cursor-pointer">
                                        Hapus
                                    </button>
                                </div>
                            </div>

                            <template x-if="selfieDataUrl">
                                <div>
                                    <input type="hidden" name="selfie[0][data_url]" :value="selfieDataUrl">
                                    <input type="hidden" name="selfie[0][name]" value="selfie-live.jpg">
                                </div>
                            </template>

                            <div>
                                <label class="block text-xs font-bold mb-1">Catatan <span class="font-normal text-slate-400" x-text="lokasiAbsen === 'luar' ? '(Disarankan isi lokasi dinas luar)' : '(Opsional)'"></span></label>
                                <input type="text" name="catatan" value="{{ old('catatan') }}" :placeholder="lokasiAbsen === 'luar' ? 'Misal: Kunjungan ke Balai Desa / PT. Agrinas' : 'Misal: Shift pagi'" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                        </div>

                        <div class="pt-2 space-y-2">
                            <div class="flex items-center gap-2">
                                <button type="button" @click="closeAbsenModal()" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer">
                                    Batal
                                </button>
                                <button type="submit" :disabled="!canSubmit" class="flex-1 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-bold transition cursor-pointer">
                                    <span x-text="absensiDisabled
                                        ? 'Absensi Dinonaktifkan (Hari Libur / Tutup)'
                                        : ((tipe === 'masuk' && !canCheckIn)
                                            ? 'Tombol Cek In Sedang Terkunci'
                                            : ((tipe === 'pulang' && !canCheckOut)
                                                ? 'Tombol Cek Out Menunggu Jam Tutup ({{ $cycle['closeStr'] }} WIB)'
                                                : (tipe === 'pulang' ? 'Kirim Cek Out GPS & Selfie Live' : 'Kirim Cek In GPS & Selfie Live')))"></span>
                                </button>
                            </div>
                            <p x-show="!absensiDisabled && ((tipe === 'masuk' && canCheckIn) || (tipe === 'pulang' && canCheckOut)) && gpsReady && !selfieDataUrl" class="text-[11px] text-amber-700 font-semibold text-center">
                                * Klik tombol "Buka Kamera Live" dan ambil foto selfie terlebih dahulu.
                            </p>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Peta Titik Absen -->
    <div x-show="mapModalOpen" x-cloak @keydown.escape.window="mapModalOpen=false" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50">
        <div @click.outside="mapModalOpen=false" class="bg-white rounded-2xl max-w-lg w-full p-5">
            <div class="flex items-center justify-between mb-3">
                <h4 class="font-bold text-sm text-[#134E5E]" x-text="modalTitle"></h4>
                <button type="button" @click="mapModalOpen=false" class="text-slate-400 cursor-pointer">✕</button>
            </div>
            <div id="absen-detail-map" class="w-full h-72 rounded-xl border"></div>
        </div>
    </div>

    <!-- Modal Verifikasi Foto Presensi & Hash -->
    <div x-show="verifyModalOpen" x-cloak @keydown.escape.window="verifyModalOpen=false" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/65 backdrop-blur-xs">
        <div @click.outside="verifyModalOpen=false" class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-2xl border border-slate-200">
            <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                <div>
                    <h4 class="font-extrabold text-sm text-[#134E5E]">Bukti Autentikasi Foto Presensi</h4>
                    <p class="text-[11px] font-mono text-emerald-700 font-bold" x-text="verifyInfo.hash || '-'"></p>
                </div>
                <button type="button" @click="verifyModalOpen=false" class="w-8 h-8 rounded-full hover:bg-slate-200 text-slate-500 font-bold cursor-pointer">✕</button>
            </div>
            <div class="p-4 space-y-3 text-xs">
                <template x-if="verifyInfo.photo_url">
                    <div class="rounded-xl overflow-hidden border border-slate-200 bg-slate-950 flex justify-center">
                        <img :src="verifyInfo.photo_url" alt="Foto Presensi Ber-Watermark" class="max-h-80 w-auto object-contain">
                    </div>
                </template>
                <div class="grid grid-cols-2 gap-2.5">
                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Pegawai &amp; Jenis</div>
                        <div class="font-bold text-slate-800 mt-0.5" x-text="(verifyInfo.name || '-') + ' (' + (verifyInfo.tipe || '-') + ')'"></div>
                        <div class="text-[11px] text-slate-500" x-text="verifyInfo.role || '-'"></div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-[10px] font-bold uppercase text-slate-400">Waktu Server WIB</div>
                        <div class="font-mono font-bold text-slate-800 mt-0.5" x-text="verifyInfo.waktu || '-'"></div>
                        <div class="text-[11px] text-slate-500 font-mono" x-text="'IP: ' + (verifyInfo.ip || '-')"></div>
                    </div>
                    <div class="col-span-2 p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between gap-2">
                        <div>
                            <div class="text-[10px] font-bold uppercase text-emerald-700">Koordinat GPS &amp; Validasi</div>
                            <div class="font-mono font-bold text-emerald-900 mt-0.5" x-text="(verifyInfo.gps || '-') + ' • ' + (verifyInfo.area || '-')"></div>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg bg-[#16A34A] text-white font-mono font-extrabold text-[11px]" x-text="verifyInfo.hash || '-'"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
