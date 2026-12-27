@extends('portal.public.layout')
@section('title', 'Beranda')

@section('content')
@php
    $geraiName = $settings['gerai_name'] ?? 'KDKMP Desa Lawatan';
    $tagline = $settings['portal_tagline'] ?? 'Melayani Warga & Mitra Koperasi dengan Transparan';
    $waRaw = preg_replace('/\D+/', '', (string) ($settings['telepon_wa'] ?? ($settings['social_whatsapp'] ?? '')));
    if (str_starts_with($waRaw, '0')) {
        $waRaw = '62'.substr($waRaw, 1);
    }
@endphp

<div class="space-y-12">
    <!-- Hero Banner Slider -->
    <section x-data="{
        active: 0,
        total: {{ max(1, $banners->count()) }},
        init() {
            if (this.total > 1) {
                setInterval(() => { this.active = (this.active + 1) % this.total; }, 5500);
            }
        }
    }" class="relative bg-gradient-to-br from-[#0F3D4C] via-[#134E5E] to-[#16A34A] text-white overflow-hidden">
        @if($banners->count() > 0)
            <div class="relative w-full aspect-[3/1] min-h-[240px] max-h-[460px] bg-slate-900">
                @foreach($banners as $idx => $b)
                    <div x-show="active === {{ $idx }}" x-transition.opacity class="absolute inset-0">
                        <img src="{{ asset($b->image_path) }}" alt="{{ $b->title ?: $geraiName }}" class="w-full h-full object-cover">
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-950/75 via-slate-900/35 to-transparent flex items-end">
                            <div class="max-w-7xl mx-auto w-full px-4 sm:px-6 pb-8 sm:pb-12 space-y-2">
                                @if($b->title)
                                    <h1 class="text-xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-white max-w-3xl">{{ $b->title }}</h1>
                                @endif
                                @if($b->subtitle)
                                    <p class="text-xs sm:text-base text-white/90 max-w-2xl">{{ $b->subtitle }}</p>
                                @endif
                                @if($b->link_url)
                                    <div class="pt-1">
                                        <a href="{{ $b->link_url }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-extrabold shadow-md">
                                            Selengkapnya &rarr;
                                        </a>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach

                @if($banners->count() > 1)
                    <div class="absolute bottom-3 right-4 flex gap-1.5 z-10">
                        @foreach($banners as $idx => $b)
                            <button type="button" @click="active = {{ $idx }}" :class="active === {{ $idx }} ? 'bg-white w-6' : 'bg-white/50 w-2'" class="h-2 rounded-full transition-all cursor-pointer"></button>
                        @endforeach
                    </div>
                @endif
            </div>
        @else
            <div class="max-w-7xl mx-auto px-4 sm:px-6 py-12 sm:py-16 grid md:grid-cols-2 gap-8 items-center">
                <div class="space-y-4">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/15 border border-white/25 text-[11px] font-bold">
                        ✨ Portal Resmi Koperasi Desa/Kelurahan Merah Putih
                    </span>
                    <h1 class="text-2xl sm:text-4xl font-extrabold leading-tight">{{ $geraiName }}</h1>
                    <p class="text-sm sm:text-base text-teal-100 leading-relaxed">{{ $tagline }}</p>
                    <div class="flex flex-wrap gap-2.5 pt-2">
                        @if($showPublicStock ?? (kdkmp_setting('portal_show_public_stock', '1') === '1'))
                            <a href="{{ route('portal.public.stock') }}" class="px-5 py-2.5 rounded-xl bg-white text-[#134E5E] text-xs font-extrabold shadow-md hover:bg-teal-50 transition">Cek Ketersediaan Stok</a>
                        @endif
                        @auth
                            <a href="{{ route('buku-tamu.index') }}" class="px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-500 text-white text-xs font-extrabold shadow-md transition">Isi Buku Tamu</a>
                        @endauth
                        <a href="{{ route('portal.public.about') }}" class="px-5 py-2.5 rounded-xl border border-white/35 hover:bg-white/10 text-white text-xs font-bold transition">Profil &amp; Lokasi</a>
                    </div>
                </div>
                <div class="bg-white/10 backdrop-blur-xs border border-white/20 rounded-3xl p-6 space-y-3 text-xs">
                    <div class="font-extrabold text-sm text-emerald-300">Informasi Layanan Gerai</div>
                    <div>📍 {{ kdkmp_alamat_lengkap() ?: 'Alamat gerai koperasi' }}</div>
                    <div>🕒 Buka Reguler: <strong>{{ $settings['jam_masuk_standar'] ?? '08:00' }} &ndash; {{ $settings['jam_pulang_standar'] ?? '17:00' }} {{ kdkmp_tz_label() }}</strong></div>
                    @if(!empty($settings['telepon_wa']))
                        <div>📞 WhatsApp Resmi: <strong>{{ $settings['telepon_wa'] }}</strong></div>
                    @endif
                </div>
            </div>
        @endif
    </section>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 space-y-14">
        @if($showPublicStock ?? (kdkmp_setting('portal_show_public_stock', '1') === '1'))
        {{-- Cuplikan Ketersediaan Stok (Tanpa Angka Stok Eksak) --}}
        <section class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-lg sm:text-xl font-extrabold text-[#134E5E]">Ketersediaan Barang Gerai</h2>
                    <p class="text-xs text-slate-500">Status ketersediaan sembako, pupuk, gas LPG, dan produk unggulan UMKM.</p>
                </div>
                <a href="{{ route('portal.public.stock') }}" class="px-4 py-2 rounded-xl bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-xs font-bold transition">
                    Lihat Semua Stok &rarr;
                </a>
            </div>

            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                @forelse($stockPreview as $prod)
                    @php
                        $prodPhoto = $prod->public_photo_url;
                        $totalStock = max((float) $prod->stok_jual, 0) + max((float) $prod->stok_gudang, 0);
                        $kritis = (float) ($prod->stok_kritis ?? 5);
                        if ($totalStock <= 0) {
                            $badge = ['label' => 'Habis', 'cls' => 'bg-rose-100 text-rose-800 border-rose-200'];
                        } elseif ($totalStock <= $kritis) {
                            $badge = ['label' => 'Stok Menipis', 'cls' => 'bg-amber-100 text-amber-800 border-amber-200'];
                        } else {
                            $badge = ['label' => 'Tersedia', 'cls' => 'bg-emerald-100 text-emerald-800 border-emerald-200'];
                        }
                    @endphp
                    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden flex flex-col justify-between">
                        <div>
                            @if($prodPhoto)
                                <div class="aspect-[4/3] bg-slate-50 border-b border-slate-100 overflow-hidden cursor-zoom-in"
                                     @click.stop="window.openLightbox?.(@js($prodPhoto), @js($prod->nama))">
                                    <img src="{{ $prodPhoto }}" alt="{{ $prod->nama }}" class="w-full h-full object-cover hover:scale-105 transition duration-300">
                                </div>
                            @endif
                            <div class="p-4 pb-0">
                                <div class="flex flex-wrap items-start justify-between gap-1.5">
                                    <div class="flex flex-wrap items-center gap-1">
                                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-bold">{{ $prod->kategori_display }}</span>
                                        @if($prod->is_subsidized)
                                            <span class="px-2 py-0.5 rounded-full bg-sky-50 border border-sky-200 text-sky-800 text-[10px] font-extrabold">Subsidi</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full bg-slate-50 border border-slate-200 text-slate-500 text-[10px] font-bold">Non-Subsidi</span>
                                        @endif
                                    </div>
                                    <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-extrabold {{ $badge['cls'] }}">{{ $badge['label'] }}</span>
                                </div>
                                <h3 class="text-sm font-extrabold text-slate-900 mt-2 line-clamp-2">{{ $prod->nama }}</h3>
                            </div>
                        </div>
                        <div class="mx-4 mb-4 mt-3 flex items-end justify-between pt-2 border-t border-slate-100">
                            <div>
                                <div class="text-[10px] text-slate-400">Harga Jual</div>
                                <div class="text-sm font-black text-[#134E5E]">Rp {{ number_format((float) $prod->harga_jual, 0, ',', '.') }}<span class="text-[10px] font-normal text-slate-500"> / {{ $prod->unit?->kode ?? 'Unit' }}</span></div>
                            </div>
                            @if($waRaw)
                                <a href="https://wa.me/{{ $waRaw }}?text={{ urlencode('Halo '.$geraiName.', saya ingin menanyakan ketersediaan '.$prod->nama) }}" target="_blank" rel="noopener noreferrer"
                                   class="px-2.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-[#16A34A] text-emerald-700 hover:text-white text-[10px] font-bold transition">
                                    Tanya WA
                                </a>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="sm:col-span-2 lg:col-span-4 rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-xs text-slate-400">
                        Belum ada katalog barang aktif untuk ditampilkan.
                    </div>
                @endforelse
            </div>
        </section>
        @endif

        <!-- Sorotan Infografis & Promo -->
        @if($infographics->count() > 0)
            <section class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-lg sm:text-xl font-extrabold text-[#134E5E]">Infografis Layanan &amp; Promo Gerai</h2>
                        <p class="text-xs text-slate-500">Klik poster untuk memperbesar tampilan dan melihat informasi detail.</p>
                    </div>
                    <a href="{{ route('portal.public.infographics') }}" class="px-4 py-2 rounded-xl bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-xs font-bold transition">
                        Semua Infografis &rarr;
                    </a>
                </div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach($infographics as $inf)
                        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs group">
                            <div class="aspect-[4/3] bg-slate-100 overflow-hidden cursor-zoom-in"
                                 @click.stop="window.openLightbox?.(@js(route('portal.media', $inf->file_id)), @js($inf->title))">
                                <img src="{{ route('portal.media', $inf->file_id) }}" alt="{{ $inf->title }}" class="w-full h-full object-cover group-hover:scale-105 transition duration-300">
                            </div>
                            <div class="p-4">
                                <span class="px-2 py-0.5 rounded bg-sky-50 text-sky-800 text-[10px] font-bold">{{ \App\Models\PortalInfographic::CATEGORIES[$inf->category] ?? $inf->category }}</span>
                                <h3 class="text-sm font-extrabold text-slate-900 mt-1.5">{{ $inf->title }}</h3>
                                @if($inf->description)<p class="text-xs text-slate-500 mt-1 line-clamp-2">{{ $inf->description }}</p>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <!-- Artikel & Berita Terbaru -->
        <section class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-lg sm:text-xl font-extrabold text-[#134E5E]">Artikel &amp; Berita Koperasi</h2>
                    <p class="text-xs text-slate-500">Kabar kegiatan, panduan anggota, dan informasi layanan desa.</p>
                </div>
                <a href="{{ route('portal.public.articles') }}" class="px-4 py-2 rounded-xl bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-xs font-bold transition">
                    Semua Artikel &rarr;
                </a>
            </div>
            <div class="grid md:grid-cols-3 gap-4">
                @forelse($articles as $art)
                    <a href="{{ route('portal.public.article.show', $art->slug) }}" class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs hover:shadow-md transition flex flex-col">
                        <div class="aspect-[16/9] bg-slate-100 overflow-hidden">
                            @if($art->thumbnail_file_id)
                                <img src="{{ route('portal.media', $art->thumbnail_file_id) }}" alt="{{ $art->title }}" class="w-full h-full object-cover">
                            @else
                                <div class="w-full h-full bg-gradient-to-br from-[#134E5E]/15 to-emerald-100 flex items-center justify-center text-2xl">📰</div>
                            @endif
                        </div>
                        <div class="p-4 flex-1 flex flex-col justify-between space-y-2">
                            <div>
                                <h3 class="text-sm font-extrabold text-slate-900 line-clamp-2">{{ $art->title }}</h3>
                                @if($art->excerpt)<p class="text-xs text-slate-500 mt-1 line-clamp-2">{{ $art->excerpt }}</p>@endif
                            </div>
                            <div class="text-[10px] text-slate-400 pt-2 border-t border-slate-100 flex items-center justify-between">
                                <span>{{ $art->published_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y') }}</span>
                                <span>👁️ {{ number_format($art->views_count) }} dibaca</span>
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="md:col-span-3 rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-xs text-slate-400">
                        Belum ada artikel yang dipublikasikan.
                    </div>
                @endforelse
            </div>
        </section>

        <!-- Testimoni Warga & Mitra -->
        @if($testimonials->count() > 0)
            <section class="space-y-4">
                <div class="text-center max-w-2xl mx-auto">
                    <h2 class="text-lg sm:text-xl font-extrabold text-[#134E5E]">Testimoni Warga &amp; Mitra</h2>
                    <p class="text-xs text-slate-500">Suara anggota, petani, pelaku UMKM, dan masyarakat desa.</p>
                </div>
                <div class="grid md:grid-cols-3 gap-4">
                    @foreach($testimonials as $tm)
                        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs flex flex-col justify-between gap-3">
                            <div class="space-y-2">
                                <div class="text-amber-500 text-xs">{{ str_repeat('★', $tm->rating) }}</div>
                                <p class="text-xs text-slate-700 leading-relaxed italic">"{{ $tm->quote }}"</p>
                            </div>
                            <div class="flex items-center gap-2.5 pt-2 border-t border-slate-100">
                                @if($tm->photo_file_id)
                                    <img src="{{ route('portal.media', $tm->photo_file_id) }}" alt="{{ $tm->name }}" class="w-9 h-9 rounded-full object-cover border border-slate-200">
                                @else
                                    <div class="w-9 h-9 rounded-full bg-teal-100 text-[#134E5E] font-extrabold text-xs flex items-center justify-center">
                                        {{ mb_strtoupper(mb_substr($tm->name, 0, 1)) }}
                                    </div>
                                @endif
                                <div>
                                    <div class="text-xs font-bold text-slate-900">{{ $tm->name }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $tm->role_label }}</div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Agenda 7 Hari ke Depan --}}
        @if(!empty($upcomingAgendas))
            <section class="bg-white rounded-3xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base sm:text-lg font-extrabold text-[#134E5E]">📅 Agenda &amp; Jadwal Gerai 7 Hari ke Depan</h2>
                        <p class="text-xs text-slate-500">Informasi jadwal buka/libur gerai dan kegiatan koperasi.</p>
                    </div>
                    @auth
                        <a href="{{ route('buku-tamu.index') }}" class="px-3.5 py-2 rounded-xl bg-teal-50 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-xs font-bold transition">
                            📖 Isi Buku Tamu &rarr;
                        </a>
                    @endauth
                </div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @foreach($upcomingAgendas as $ag)
                        <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5 text-xs space-y-1">
                            <div class="font-bold text-[#134E5E]">{{ $ag['category_label'] }}</div>
                            <div class="font-extrabold text-slate-900">{{ $ag['title'] }}</div>
                            <div class="text-[11px] text-slate-500">🗓️ {{ $ag['date_label'] }} &bull; {{ $ag['time_label'] }}</div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <!-- FAQ Akordeon + Form Kritik & Saran (5 Lapis Anti-DDoS) -->
        <section id="faq" class="grid lg:grid-cols-2 gap-6 items-start">
            <div class="bg-white rounded-3xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs space-y-4">
                <div>
                    <h2 class="text-lg font-extrabold text-[#134E5E]">Pertanyaan Umum (FAQ)</h2>
                    <p class="text-xs text-slate-500">Jawaban cepat seputar layanan gerai, keanggotaan, dan produk koperasi.</p>
                </div>
                <div x-data="{ openFaq: null }" class="space-y-2.5">
                    @forelse($faqs as $idx => $faq)
                        <div class="rounded-2xl border border-slate-200 overflow-hidden">
                            <button type="button" @click="openFaq = openFaq === {{ $idx }} ? null : {{ $idx }}"
                                    class="w-full px-4 py-3 text-left flex items-center justify-between gap-2 text-xs font-bold text-slate-900 bg-slate-50/70 hover:bg-slate-100 cursor-pointer">
                                <span>{{ $faq->question }}</span>
                                <span x-text="openFaq === {{ $idx }} ? '−' : '+'" class="text-sm font-black text-[#134E5E]"></span>
                            </button>
                            <div x-show="openFaq === {{ $idx }}" x-cloak class="px-4 py-3 text-xs text-slate-600 leading-relaxed bg-white border-t border-slate-100 whitespace-pre-line">
                                {{ $faq->answer }}
                            </div>
                        </div>
                    @empty
                        <div class="p-6 text-center text-xs text-slate-400 border border-dashed border-slate-200 rounded-2xl">Belum ada FAQ dipublikasikan.</div>
                    @endforelse
                </div>
            </div>

            <!-- Form Kritik & Saran (Anti-DDoS 5 Lapis, Tanpa Nomor WhatsApp) -->
            <div id="kritik-saran" class="bg-white rounded-3xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs space-y-4">
                <div>
                    <h2 class="text-lg font-extrabold text-[#134E5E]">Kotak Kritik, Saran &amp; Pertanyaan</h2>
                    <p class="text-xs text-slate-500">Sampaikan masukan membangun secara langsung kepada pengurus koperasi.</p>
                </div>

                @if(session('feedback_success'))
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800">
                        {{ session('feedback_success') }}
                    </div>
                @endif

                <form action="{{ route('portal.public.feedback.store') }}" method="POST" class="space-y-3 text-xs relative">
                    @csrf
                    <!-- Lapis 2: Honeypot off-screen -->
                    <div style="position:absolute;left:-9999px;top:-9999px;opacity:0;" aria-hidden="true">
                        <label>Website URL</label>
                        <input type="text" name="hp_website_url" tabindex="-1" autocomplete="off" value="">
                    </div>
                    <!-- Lapis 3: Encrypted Time-Trap Token -->
                    <input type="hidden" name="_pt_trap" value="{{ $timeTrapToken }}">

                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Nama Lengkap *</label>
                            <input type="text" name="name" value="{{ old('name') }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @error('name') <p class="text-rose-600 text-[11px] mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Alamat Email *</label>
                            <input type="email" name="email" value="{{ old('email') }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @error('email') <p class="text-rose-600 text-[11px] mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Kategori Masukan *</label>
                        <select name="category" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach(\App\Models\PortalFeedback::CATEGORIES as $cat)
                                <option value="{{ $cat }}" @selected(old('category', 'Saran') === $cat)>{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Isi Pesan (10 &ndash; 1.000 karakter) *</label>
                        <textarea name="message" rows="3" minlength="10" maxlength="1000" required class="w-full rounded-xl border border-slate-300 p-2.5">{{ old('message') }}</textarea>
                        @error('message') <p class="text-rose-600 text-[11px] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <!-- Lapis 4: Captcha Matematika Lokal Berbasis Session -->
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <label class="font-extrabold text-[#134E5E]">Verifikasi Keamanan: {{ $captcha['question'] }} *</label>
                        <input type="number" name="captcha_answer" required placeholder="Hasil..." class="w-28 rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-center font-mono font-bold">
                    </div>
                    @error('captcha_answer') <p class="text-rose-600 text-[11px] font-bold">{{ $message }}</p> @enderror

                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-extrabold cursor-pointer transition">
                        Kirim Kritik &amp; Saran
                    </button>
                </form>
            </div>
        </section>
    </div>
</div>
@endsection
