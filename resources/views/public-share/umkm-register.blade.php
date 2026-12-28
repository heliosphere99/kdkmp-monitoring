<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pendaftaran Mandiri UMKM - {{ $geraiName }}</title>
    @if($logoUrl)
        <link rel="icon" href="{{ $logoUrl }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 font-sans antialiased">
    <div class="max-w-3xl mx-auto px-4 py-6 sm:py-10 space-y-5" x-data="umkmPublicRegisterForm()">
        <!-- Header Identitas KDKMP -->
        <div class="rounded-2xl bg-gradient-to-r from-[#134E5E] to-[#1a687c] text-white shadow-sm p-5 sm:p-6">
            <div class="flex items-center gap-4">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Logo {{ $geraiName }}" class="w-12 h-12 sm:w-14 sm:h-14 rounded-xl bg-white/95 p-1.5 object-contain shrink-0 shadow-xs">
                @endif
                <div class="min-w-0">
                    <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/15 text-[10.5px] font-bold tracking-wide uppercase mb-1">
                        Formulir Resmi Pendaftaran Mandiri
                    </div>
                    <h1 class="text-lg sm:text-xl font-extrabold leading-snug">Pendataan UMKM &mdash; {{ $geraiName }}</h1>
                    @if($link->label)
                        <p class="text-xs text-white/85 mt-0.5">{{ $link->label }}</p>
                    @endif
                </div>
            </div>
        </div>

        <!-- Banner Informasi Masa Aktif & Kuota Submit Link -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs p-4 sm:p-5 grid sm:grid-cols-2 gap-4 text-xs">
            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded-xl bg-teal-50 border border-teal-100 text-[#134E5E] flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Masa Aktif Link</div>
                    @if($linkInfo['expires_text'])
                        <div class="font-bold text-slate-800 mt-0.5">Berlaku sampai {{ $linkInfo['expires_text'] }}</div>
                        <div class="text-[11px] text-emerald-700 font-semibold mt-0.5">({{ $linkInfo['remaining_text'] }})</div>
                    @else
                        <div class="font-bold text-slate-800 mt-0.5">Aktif selama belum dicabut pengelola</div>
                    @endif
                </div>
            </div>

            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded-xl bg-amber-50 border border-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z"/>
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Kuota Pendaftar</div>
                    @if($linkInfo['max'] !== null)
                        @php
                            $pct = $linkInfo['quota_pct'];
                            $barCls = $pct >= 90 ? 'bg-rose-500' : ($pct >= 70 ? 'bg-amber-500' : 'bg-emerald-500');
                        @endphp
                        <div class="font-bold text-slate-800 mt-0.5">
                            Kuota: {{ $linkInfo['used'] }} / {{ $linkInfo['max'] }} pendaftar
                            <span class="text-slate-500 font-semibold">(sisa {{ $linkInfo['remaining_quota'] }})</span>
                        </div>
                        <div class="mt-1.5 h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                            <div class="h-full rounded-full {{ $barCls }}" style="width: {{ $pct }}%"></div>
                        </div>
                    @else
                        <div class="font-bold text-slate-800 mt-0.5">Kuota: Tidak dibatasi</div>
                        <div class="text-[11px] text-slate-500 mt-0.5">{{ $linkInfo['used'] }} pendaftar telah masuk</div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Halaman Sukses -->
        @if(session('success'))
            <div class="rounded-2xl border-2 border-emerald-300 bg-emerald-50 p-5 sm:p-6 text-center space-y-2.5">
                <div class="w-12 h-12 mx-auto rounded-full bg-emerald-600 text-white flex items-center justify-center">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/>
                    </svg>
                </div>
                <div class="text-base font-extrabold text-emerald-900">Pendaftaran Berhasil Dikirim!</div>
                @if(session('submitted_business_name'))
                    <div class="text-xs font-bold text-emerald-800">Usaha: {{ session('submitted_business_name') }}</div>
                @endif
                <p class="text-xs sm:text-sm text-emerald-800/90 max-w-lg mx-auto leading-relaxed">
                    {{ session('success') }} Pengelola akan menghubungi nomor WhatsApp Anda bila diperlukan konfirmasi tambahan.
                </p>
                @if(session('warning'))
                    <div class="mt-2 rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2 text-[11px] font-semibold text-amber-900 max-w-lg mx-auto">
                        {{ session('warning') }}
                    </div>
                @endif
            </div>
        @endif

        @if($errors->any())
            <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800 space-y-1">
                <div class="font-extrabold">Mohon periksa kembali isian berikut:</div>
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Formulir 5 Section Bernomor -->
        <form
            method="POST"
            action="{{ route('umkm.public.store', ['token' => $link->token]) }}"
            enctype="multipart/form-data"
            @submit="onSubmit()"
            class="bg-white rounded-2xl border border-slate-200 shadow-2xs p-5 sm:p-7 space-y-7 text-xs"
        >
            @csrf

            <!-- Honeypot anti-bot tersembunyi -->
            <div aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;">
                <label for="website_url_hp">Jangan isi kolom ini</label>
                <input id="website_url_hp" type="text" name="website_url_hp" tabindex="-1" autocomplete="off" value="">
            </div>

            <div class="rounded-xl border border-amber-200 bg-amber-50/80 px-3.5 py-2.5 text-[11px] text-amber-900">
                Data yang dikirim otomatis masuk dengan status <strong>Menunggu Verifikasi</strong> dan tidak langsung tayang sebelum diperiksa oleh pengelola KDKMP.
            </div>

            <!-- Section 1: Identitas Pemilik & Usaha -->
            <section class="space-y-4">
                <div class="flex items-center gap-2.5 pb-2 border-b border-slate-100">
                    <span class="w-6 h-6 rounded-full bg-[#134E5E] text-white text-[11px] font-bold flex items-center justify-center shrink-0">1</span>
                    <h2 class="text-sm font-extrabold text-slate-900">Identitas Pemilik &amp; Usaha</h2>
                </div>

                <div class="grid sm:grid-cols-2 gap-3.5">
                    <div class="sm:col-span-2">
                        <label for="business_name" class="block font-bold text-slate-700 mb-1">Nama Usaha / Merk <span class="text-rose-500">*</span></label>
                        <input id="business_name" type="text" name="business_name" value="{{ old('business_name') }}" required maxlength="180"
                               placeholder="Contoh: Keripik Pisang Berkah"
                               class="w-full min-h-[42px] rounded-xl border @error('business_name') border-rose-400 @else border-slate-300 @enderror px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                        @error('business_name')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="owner_name" class="block font-bold text-slate-700 mb-1">Nama Lengkap Pemilik <span class="text-rose-500">*</span></label>
                        <input id="owner_name" type="text" name="owner_name" value="{{ old('owner_name') }}" required maxlength="160"
                               class="w-full min-h-[42px] rounded-xl border @error('owner_name') border-rose-400 @else border-slate-300 @enderror px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                        @error('owner_name')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="whatsapp" class="block font-bold text-slate-700 mb-1">No. WhatsApp Aktif <span class="text-rose-500">*</span></label>
                        <input id="whatsapp" type="text" name="whatsapp" value="{{ old('whatsapp') }}" required maxlength="20" placeholder="08xxxxxxxxxx"
                               class="w-full min-h-[42px] rounded-xl border @error('whatsapp') border-rose-400 @else border-slate-300 @enderror px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                        @error('whatsapp')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="nik" class="block font-bold text-slate-700 mb-1">NIK KTP (Opsional, 16 digit)</label>
                        <input id="nik" type="text" name="nik" value="{{ old('nik') }}" maxlength="16" inputmode="numeric" placeholder="3328xxxxxxxxxxxx"
                               class="w-full min-h-[42px] rounded-xl border @error('nik') border-rose-400 @else border-slate-300 @enderror px-3 py-2 text-sm font-mono focus:border-[#134E5E] focus:outline-none">
                        @error('nik')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="classification_id" class="block font-bold text-slate-700 mb-1">Klasifikasi / Sektor Usaha <span class="text-rose-500">*</span></label>
                        <select id="classification_id" name="classification_id" required
                                class="w-full min-h-[42px] rounded-xl border @error('classification_id') border-rose-400 @else border-slate-300 @enderror px-3 py-2 text-sm bg-white focus:border-[#134E5E] focus:outline-none">
                            <option value="">-- Pilih Klasifikasi --</option>
                            @foreach($classifications as $cls)
                                <option value="{{ $cls->id }}" @selected((int) old('classification_id') === $cls->id)>{{ $cls->name }}</option>
                            @endforeach
                        </select>
                        @error('classification_id')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                    </div>

                    @if($partnershipTypes->count() > 0)
                        <div>
                            <label for="partnership_type_id" class="block font-bold text-slate-700 mb-1">Minat Jenis Kemitraan (Opsional)</label>
                            <select id="partnership_type_id" name="partnership_type_id"
                                    class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white focus:border-[#134E5E] focus:outline-none">
                                <option value="">-- Belum Dipilih --</option>
                                @foreach($partnershipTypes as $pt)
                                    <option value="{{ $pt->id }}" @selected((int) old('partnership_type_id') === $pt->id)>{{ $pt->name }}</option>
                                @endforeach
                            </select>
                            @error('partnership_type_id')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                        </div>
                    @endif

                    @if($challenges->count() > 0)
                        <div>
                            <label for="challenge_id" class="block font-bold text-slate-700 mb-1">Kendala / Tantangan Utama (Opsional)</label>
                            <select id="challenge_id" name="challenge_id"
                                    class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white focus:border-[#134E5E] focus:outline-none">
                                <option value="">-- Tidak Ada / Pilih --</option>
                                @foreach($challenges as $ch)
                                    <option value="{{ $ch->id }}" @selected((int) old('challenge_id') === $ch->id)>{{ $ch->name }}</option>
                                @endforeach
                            </select>
                            @error('challenge_id')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                        </div>
                    @endif

                    <div class="sm:col-span-2">
                        <label for="main_products" class="block font-bold text-slate-700 mb-1">Daftar Produk Utama <span class="text-rose-500">*</span></label>
                        <textarea id="main_products" name="main_products" rows="2" required maxlength="2000" placeholder="Contoh: Keripik pisang, kue kering, sambal kemasan..."
                                  class="w-full rounded-xl border @error('main_products') border-rose-400 @else border-slate-300 @enderror px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">{{ old('main_products') }}</textarea>
                        @error('main_products')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="production_capacity" class="block font-bold text-slate-700 mb-1">Kapasitas Produksi (Opsional)</label>
                        <input id="production_capacity" type="text" name="production_capacity" value="{{ old('production_capacity') }}" maxlength="160" placeholder="mis. 100 pcs / minggu"
                               class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label for="established_year" class="block font-bold text-slate-700 mb-1">Thn. Berdiri</label>
                            <input id="established_year" type="number" name="established_year" value="{{ old('established_year') }}" min="1945" max="{{ (int) date('Y') + 1 }}"
                                   class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                            @error('established_year')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="employees_count" class="block font-bold text-slate-700 mb-1">Jml. Pekerja</label>
                            <input id="employees_count" type="number" name="employees_count" value="{{ old('employees_count', 1) }}" min="1" max="100000"
                                   class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                        </div>
                    </div>
                </div>
            </section>

            <!-- Section 2: Wilayah & Alamat Usaha -->
            <section class="space-y-4">
                <div class="flex items-center gap-2.5 pb-2 border-b border-slate-100">
                    <span class="w-6 h-6 rounded-full bg-[#134E5E] text-white text-[11px] font-bold flex items-center justify-center shrink-0">2</span>
                    <h2 class="text-sm font-extrabold text-slate-900">Wilayah &amp; Alamat Usaha</h2>
                </div>

                <div class="grid sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="province_name" class="block font-bold text-slate-700 mb-1">Provinsi</label>
                        <input id="province_name" type="text" name="province_name" value="{{ old('province_name', $defaultRegion['province_name']) }}" maxlength="120"
                               class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                    </div>
                    <div>
                        <label for="regency_name" class="block font-bold text-slate-700 mb-1">Kabupaten / Kota</label>
                        <input id="regency_name" type="text" name="regency_name" value="{{ old('regency_name', $defaultRegion['regency_name']) }}" maxlength="120"
                               class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                    </div>
                    <div>
                        <label for="district_name" class="block font-bold text-slate-700 mb-1">Kecamatan</label>
                        <input id="district_name" type="text" name="district_name" value="{{ old('district_name', $defaultRegion['district_name']) }}" maxlength="120"
                               class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                    </div>
                    <div>
                        <label for="village_name" class="block font-bold text-slate-700 mb-1">Desa / Kelurahan</label>
                        <input id="village_name" type="text" name="village_name" value="{{ old('village_name', $defaultRegion['village_name']) }}" maxlength="120"
                               class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="address_detail" class="block font-bold text-slate-700 mb-1">Detail Alamat (Jalan / Dusun / Patokan) <span class="text-rose-500">*</span></label>
                        <textarea id="address_detail" name="address_detail" rows="2" required maxlength="1000"
                                  class="w-full rounded-xl border @error('address_detail') border-rose-400 @else border-slate-300 @enderror px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">{{ old('address_detail') }}</textarea>
                        @error('address_detail')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="rt" class="block font-bold text-slate-700 mb-1">RT (Opsional)</label>
                        <input id="rt" type="text" name="rt" value="{{ old('rt') }}" maxlength="5" inputmode="numeric" placeholder="001"
                               class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                    </div>
                    <div>
                        <label for="rw" class="block font-bold text-slate-700 mb-1">RW (Opsional)</label>
                        <input id="rw" type="text" name="rw" value="{{ old('rw') }}" maxlength="5" inputmode="numeric" placeholder="002"
                               class="w-full min-h-[42px] rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="maps_url" class="block font-bold text-slate-700 mb-1">Tautan Google Maps Lokasi Usaha (Opsional)</label>
                        <input id="maps_url" type="url" name="maps_url" value="{{ old('maps_url') }}" maxlength="500" placeholder="https://maps.google.com/..."
                               class="w-full min-h-[42px] rounded-xl border @error('maps_url') border-rose-400 @else border-slate-300 @enderror px-3 py-2 text-sm font-mono focus:border-[#134E5E] focus:outline-none">
                        @error('maps_url')<p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>

            <!-- Section 3: Status Legalitas -->
            <section class="space-y-4">
                <div class="flex items-center gap-2.5 pb-2 border-b border-slate-100">
                    <span class="w-6 h-6 rounded-full bg-[#134E5E] text-white text-[11px] font-bold flex items-center justify-center shrink-0">3</span>
                    <h2 class="text-sm font-extrabold text-slate-900">Status Legalitas Usaha</h2>
                </div>

                <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-3.5">
                    <div class="grid sm:grid-cols-3 gap-3">
                        <div>
                            <label for="nib_status" class="block font-bold text-slate-700 mb-1">NIB</label>
                            <select id="nib_status" name="nib_status" class="w-full min-h-[40px] rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs font-semibold">
                                <option value="belum" @selected(old('nib_status', 'belum') === 'belum')>Belum</option>
                                <option value="proses" @selected(old('nib_status') === 'proses')>Proses</option>
                                <option value="punya" @selected(old('nib_status') === 'punya')>Punya</option>
                            </select>
                            <input type="text" name="nib_number" value="{{ old('nib_number') }}" maxlength="60" placeholder="No. NIB (opsional)"
                                   class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        </div>
                        <div>
                            <label for="halal_status" class="block font-bold text-slate-700 mb-1">Sertifikat Halal</label>
                            <select id="halal_status" name="halal_status" class="w-full min-h-[40px] rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs font-semibold">
                                <option value="belum" @selected(old('halal_status', 'belum') === 'belum')>Belum</option>
                                <option value="proses" @selected(old('halal_status') === 'proses')>Proses</option>
                                <option value="punya" @selected(old('halal_status') === 'punya')>Punya</option>
                            </select>
                            <input type="text" name="halal_number" value="{{ old('halal_number') }}" maxlength="60" placeholder="No. Halal (opsional)"
                                   class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        </div>
                        <div>
                            <label for="pirt_bpom_status" class="block font-bold text-slate-700 mb-1">PIRT / BPOM</label>
                            <select id="pirt_bpom_status" name="pirt_bpom_status" class="w-full min-h-[40px] rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs font-semibold">
                                <option value="belum" @selected(old('pirt_bpom_status', 'belum') === 'belum')>Belum</option>
                                <option value="proses" @selected(old('pirt_bpom_status') === 'proses')>Proses</option>
                                <option value="punya" @selected(old('pirt_bpom_status') === 'punya')>Punya</option>
                            </select>
                            <input type="text" name="pirt_bpom_number" value="{{ old('pirt_bpom_number') }}" maxlength="60" placeholder="No. PIRT/BPOM (opsional)"
                                   class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        </div>
                    </div>
                    <label class="inline-flex items-center gap-2 font-semibold text-slate-700 cursor-pointer">
                        <input type="checkbox" name="has_npwp" value="1" @checked(old('has_npwp')) class="rounded border-slate-300 text-[#134E5E]">
                        <span>Memiliki NPWP Usaha / Pribadi</span>
                    </label>
                </div>
            </section>

            <!-- Section 4: Lampiran Foto Bukti Usaha -->
            <section class="space-y-3">
                <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-100">
                    <div class="flex items-center gap-2.5">
                        <span class="w-6 h-6 rounded-full bg-[#134E5E] text-white text-[11px] font-bold flex items-center justify-center shrink-0">4</span>
                        <h2 class="text-sm font-extrabold text-slate-900">Lampiran Foto Bukti Usaha (Opsional)</h2>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[11px] font-bold font-mono" x-text="previews.length + '/5 foto'">0/5 foto</span>
                </div>

                <div
                    @dragover.prevent="dragging = true"
                    @dragleave.prevent="dragging = false"
                    @drop.prevent="onDrop($event)"
                    :class="dragging ? 'border-[#134E5E] bg-teal-50/70' : 'border-slate-300 bg-slate-50/70'"
                    class="rounded-2xl border-2 border-dashed p-5 text-center transition"
                >
                    <input
                        x-ref="photoInput"
                        type="file"
                        name="photos[]"
                        multiple
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        class="hidden"
                        @change="onFilesPicked($event)"
                    >
                    <svg class="w-8 h-8 mx-auto text-slate-400 mb-2" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5A1.5 1.5 0 0021.75 19.5V4.5A1.5 1.5 0 0020.25 3H3.75A1.5 1.5 0 002.25 4.5v15A1.5 1.5 0 003.75 21z"/>
                    </svg>
                    <p class="text-xs font-bold text-slate-700">Pilih atau tarik foto produk / tempat usaha ke sini</p>
                    <p class="text-[11px] text-slate-500 mt-0.5">Maks. <strong>5 foto</strong> &bull; Maks. <strong>1 MB per foto</strong> &bull; Format JPG, JPEG, PNG, atau WEBP</p>
                    <button
                        type="button"
                        @click="$refs.photoInput.click()"
                        :disabled="previews.length >= 5"
                        class="mt-3 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-[#134E5E] bg-white hover:bg-teal-50 disabled:opacity-50 text-[#134E5E] text-xs font-bold cursor-pointer transition"
                    >
                        + Pilih Foto dari Perangkat
                    </button>
                </div>

                <p x-show="photoError" x-cloak x-text="photoError" class="text-[11px] text-rose-600 font-semibold"></p>
                @error('photos')<p class="text-[11px] text-rose-600 font-semibold">{{ $message }}</p>@enderror
                @error('photos.*')<p class="text-[11px] text-rose-600 font-semibold">{{ $message }}</p>@enderror

                <div x-show="previews.length > 0" x-cloak class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-2.5">
                    <template x-for="(item, idx) in previews" :key="item.uid">
                        <div class="relative rounded-xl border border-slate-200 bg-white overflow-hidden shadow-2xs">
                            <img :src="item.url" :alt="item.name" class="w-full h-24 object-cover">
                            <button
                                type="button"
                                @click="removePhoto(idx)"
                                title="Hapus foto ini"
                                aria-label="Hapus foto"
                                class="absolute top-1 right-1 w-6 h-6 rounded-full bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold flex items-center justify-center shadow cursor-pointer"
                            >&times;</button>
                            <div class="px-1.5 py-1 text-[10px] text-slate-600 truncate" x-text="item.name + ' (' + item.sizeLabel + ')'"></div>
                        </div>
                    </template>
                </div>
            </section>

            <!-- Section 5: Catatan Tambahan -->
            <section class="space-y-3">
                <div class="flex items-center gap-2.5 pb-2 border-b border-slate-100">
                    <span class="w-6 h-6 rounded-full bg-[#134E5E] text-white text-[11px] font-bold flex items-center justify-center shrink-0">5</span>
                    <h2 class="text-sm font-extrabold text-slate-900">Catatan Tambahan (Opsional)</h2>
                </div>

                <div>
                    <textarea id="notes" name="notes" rows="2" maxlength="2000" placeholder="Ceritakan kebutuhan pendampingan, kemasan, atau catatan lain untuk pengelola..."
                              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#134E5E] focus:outline-none">{{ old('notes') }}</textarea>
                </div>
            </section>

            <!-- Submit Button dengan Indikator Loading -->
            <button
                type="submit"
                :disabled="submitting"
                class="w-full min-h-[46px] py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-60 text-white text-sm font-extrabold shadow-xs inline-flex items-center justify-center gap-2 cursor-pointer transition"
            >
                <svg x-show="submitting" x-cloak class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                </svg>
                <span x-show="!submitting">Kirim Pendaftaran UMKM</span>
                <span x-show="submitting" x-cloak>Mengirim Pendaftaran...</span>
            </button>
        </form>

        <div class="text-center text-[11px] text-slate-400">
            {{ kdkmp_app_branding() }} &bull; Formulir Resmi {{ $geraiName }}
        </div>
    </div>

    <script>
        function umkmPublicRegisterForm() {
            const MAX_FILES = 5;
            const MAX_BYTES = 1024 * 1024; // 1 MB
            const ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];

            return {
                submitting: false,
                dragging: false,
                photoError: '',
                files: [],
                previews: [],

                onFilesPicked(event) {
                    this.addFiles(Array.from(event.target.files || []));
                },

                onDrop(event) {
                    this.dragging = false;
                    this.addFiles(Array.from(event.dataTransfer?.files || []));
                },

                addFiles(incoming) {
                    this.photoError = '';
                    for (const file of incoming) {
                        if (this.files.length >= MAX_FILES) {
                            this.photoError = 'Maksimal 5 foto bukti yang dapat dipilih.';
                            break;
                        }
                        if (!ALLOWED.includes(file.type)) {
                            this.photoError = `Format "${file.name}" tidak didukung. Gunakan JPG, JPEG, PNG, atau WEBP.`;
                            continue;
                        }
                        if (file.size > MAX_BYTES) {
                            this.photoError = `Ukuran "${file.name}" melebihi batas 1 MB per foto.`;
                            continue;
                        }
                        const url = URL.createObjectURL(file);
                        const kb = Math.max(1, Math.round(file.size / 1024));
                        this.files.push(file);
                        this.previews.push({
                            uid: Math.random().toString(36).slice(2),
                            name: file.name,
                            url,
                            sizeLabel: kb >= 1024 ? (file.size / 1048576).toFixed(1) + ' MB' : kb + ' KB',
                        });
                    }
                    this.syncInput();
                },

                removePhoto(idx) {
                    const removed = this.previews[idx];
                    if (removed?.url) URL.revokeObjectURL(removed.url);
                    this.previews.splice(idx, 1);
                    this.files.splice(idx, 1);
                    this.photoError = '';
                    this.syncInput();
                },

                syncInput() {
                    try {
                        const dt = new DataTransfer();
                        this.files.forEach(f => dt.items.add(f));
                        this.$refs.photoInput.files = dt.files;
                    } catch (e) {}
                },

                onSubmit() {
                    this.submitting = true;
                },
            };
        }
    </script>
</body>
</html>
