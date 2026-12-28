@extends('portal.public.layout')
@section('title', 'Beranda')

@section('content')
@php
    $geraiName = $settings['gerai_name'] ?? 'KDKMP Desa Lawatan';
    $tagline = $settings['portal_tagline'] ?? 'Layanan kebutuhan pokok, kemitraan usaha, dan informasi koperasi untuk warga desa.';
    $waRaw = preg_replace('/\D+/', '', (string) ($settings['telepon_wa'] ?? ($settings['social_whatsapp'] ?? '')));
    if (str_starts_with($waRaw, '0')) {
        $waRaw = '62'.substr($waRaw, 1);
    }
    $canShowStock = $showPublicStock ?? (kdkmp_setting('portal_show_public_stock', '1') === '1');
@endphp

<div>
    {{-- Hero / Banner Utama --}}
    <section
        x-data="{
            active: 0,
            total: {{ max(1, $banners->count()) }},
            timer: null,
            init() {
                if (this.total > 1) {
                    this.timer = setInterval(() => { this.active = (this.active + 1) % this.total; }, 6000);
                }
            },
            prev() { this.active = (this.active - 1 + this.total) % this.total; },
            next() { this.active = (this.active + 1) % this.total; }
        }"
        class="bg-[#134E5E] text-white border-b border-slate-200"
    >
        @if($banners->count() > 0)
            <div class="relative w-full aspect-[16/7] sm:aspect-[3/1] min-h-[240px] max-h-[440px] bg-slate-900 overflow-hidden">
                @foreach($banners as $idx => $b)
                    <div x-show="active === {{ $idx }}" x-transition.opacity.duration.300ms class="absolute inset-0">
                        <img src="{{ asset($b->image_path) }}" alt="{{ $b->title ?: $geraiName }}" class="w-full h-full object-cover">
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-950/80 via-slate-950/35 to-transparent flex items-end">
                            <div class="max-w-6xl mx-auto w-full px-4 sm:px-6 lg:px-8 pb-8 sm:pb-11 space-y-2.5">
                                @if($b->title)
                                    <h1 class="text-xl sm:text-3xl lg:text-4xl font-bold tracking-tight text-white max-w-3xl leading-tight">{{ $b->title }}</h1>
                                @endif
                                @if($b->subtitle)
                                    <p class="text-sm sm:text-base text-slate-100 max-w-2xl leading-relaxed">{{ $b->subtitle }}</p>
                                @endif
                                @if($b->link_url)
                                    <div class="pt-1">
                                        <a href="{{ $b->link_url }}"
                                           class="inline-flex items-center min-h-[40px] px-4 py-2 rounded-lg bg-white text-[#134E5E] hover:bg-slate-100 text-xs sm:text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-slate-900">
                                            Lihat Detail
                                        </a>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach

                @if($banners->count() > 1)
                    <div class="absolute inset-y-0 left-3 sm:left-5 flex items-center z-10">
                        <button type="button" @click="prev()" aria-label="Banner sebelumnya"
                                class="inline-flex items-center justify-center w-10 h-10 rounded-full bg-slate-950/55 hover:bg-slate-950/80 text-white cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                        </button>
                    </div>
                    <div class="absolute inset-y-0 right-3 sm:right-5 flex items-center z-10">
                        <button type="button" @click="next()" aria-label="Banner berikutnya"
                                class="inline-flex items-center justify-center w-10 h-10 rounded-full bg-slate-950/55 hover:bg-slate-950/80 text-white cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </button>
                    </div>
                    <div class="absolute bottom-3 right-4 sm:right-6 flex items-center gap-1.5 z-10">
                        @foreach($banners as $idx => $b)
                            <button type="button" @click="active = {{ $idx }}" aria-label="Pilih banner {{ $idx + 1 }}"
                                    :class="active === {{ $idx }} ? 'bg-white w-6' : 'bg-white/55 hover:bg-white/80 w-2.5'"
                                    class="h-2.5 rounded-full transition-all cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"></button>
                        @endforeach
                    </div>
                @endif
            </div>
        @else
            <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 grid lg:grid-cols-12 gap-8 items-center">
                <div class="lg:col-span-7 space-y-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-200">Koperasi Desa/Kelurahan Merah Putih</p>
                    <h1 class="text-2xl sm:text-4xl font-bold tracking-tight leading-tight text-white">{{ $geraiName }}</h1>
                    <p class="text-sm sm:text-base text-slate-100 leading-relaxed max-w-2xl">{{ $tagline }}</p>
                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        @if($canShowStock)
                            <a href="{{ route('portal.public.stock') }}"
                               class="inline-flex items-center justify-center min-h-[44px] px-5 py-2.5 rounded-lg bg-white text-[#134E5E] hover:bg-slate-100 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-[#134E5E]">
                                Cek Ketersediaan Stok
                            </a>
                        @endif
                        @auth
                            <a href="{{ route('buku-tamu.index') }}"
                               class="inline-flex items-center justify-center min-h-[44px] px-5 py-2.5 rounded-lg bg-[#0F3D4C] hover:bg-slate-900/60 border border-white/25 text-white text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                                Isi Buku Tamu
                            </a>
                        @endauth
                        <a href="{{ route('portal.public.about') }}"
                           class="inline-flex items-center justify-center min-h-[44px] px-5 py-2.5 rounded-lg border border-white/40 hover:bg-white/10 text-white text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            Profil &amp; Lokasi
                        </a>
                    </div>
                </div>

                <div class="lg:col-span-5">
                    <div class="rounded-2xl bg-[#0F3D4C] border border-white/15 p-5 sm:p-6 space-y-3.5 text-sm">
                        <h2 class="text-sm font-bold text-white uppercase tracking-wider">Informasi Gerai</h2>
                        <dl class="space-y-2.5 text-xs sm:text-sm text-slate-100">
                            <div>
                                <dt class="text-slate-300 text-xs">Alamat</dt>
                                <dd class="font-medium leading-relaxed mt-0.5">{{ kdkmp_alamat_lengkap() ?: 'Alamat gerai koperasi belum diisi.' }}</dd>
                            </div>
                            <div class="pt-2 border-t border-white/10">
                                <dt class="text-slate-300 text-xs">Jam Operasional</dt>
                                <dd class="font-semibold mt-0.5">{{ $settings['jam_masuk_standar'] ?? '08:00' }} &ndash; {{ $settings['jam_pulang_standar'] ?? '17:00' }} {{ kdkmp_tz_label() }}</dd>
                            </div>
                            @if(!empty($settings['telepon_wa']))
                                <div class="pt-2 border-t border-white/10">
                                    <dt class="text-slate-300 text-xs">WhatsApp Resmi</dt>
                                    <dd class="font-semibold mt-0.5">{{ $settings['telepon_wa'] }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                </div>
            </div>
        @endif
    </section>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-12">
        {{-- Ketersediaan Barang Gerai --}}
        @if($canShowStock)
            <section class="space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                    <div>
                        <h2 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Ketersediaan Barang Gerai</h2>
                        <p class="text-sm text-slate-600 mt-1">Daftar produk yang tersedia di gerai beserta harga jual resmi.</p>
                    </div>
                    <a href="{{ route('portal.public.stock') }}"
                       class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded-lg border border-slate-300 bg-white hover:border-[#134E5E] hover:text-[#134E5E] text-slate-700 text-xs font-semibold transition self-start sm:self-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                        Lihat Semua Stok
                    </a>
                </div>

                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    @forelse($stockPreview as $prod)
                        @php
                            $prodPhoto = $prod->public_photo_url;
                            $totalStock = max((float) $prod->stok_jual, 0) + max((float) $prod->stok_gudang, 0);
                            $kritis = (float) ($prod->stok_kritis ?? 5);
                            if ($totalStock <= 0) {
                                $badge = ['label' => 'Habis', 'cls' => 'bg-rose-50 text-rose-800 border-rose-200'];
                            } elseif ($totalStock <= $kritis) {
                                $badge = ['label' => 'Stok Menipis', 'cls' => 'bg-amber-50 text-amber-800 border-amber-200'];
                            } else {
                                $badge = ['label' => 'Tersedia', 'cls' => 'bg-emerald-50 text-emerald-800 border-emerald-200'];
                            }
                        @endphp
                        <article class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden flex flex-col justify-between">
                            <div>
                                @if($prodPhoto)
                                    <button type="button"
                                            @click.stop="window.openLightbox?.(@js($prodPhoto), @js($prod->nama))"
                                            aria-label="Perbesar foto {{ $prod->nama }}"
                                            class="block w-full aspect-[4/3] bg-slate-100 border-b border-slate-100 overflow-hidden cursor-zoom-in focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#134E5E]">
                                        <img src="{{ $prodPhoto }}" alt="{{ $prod->nama }}" class="w-full h-full object-cover">
                                    </button>
                                @endif
                                <div class="p-4 pb-0 space-y-2">
                                    <div class="flex flex-wrap items-center justify-between gap-1.5">
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[11px] font-semibold">{{ $prod->kategori_display }}</span>
                                        <span class="px-2 py-0.5 rounded-md border text-[11px] font-semibold {{ $badge['cls'] }}">{{ $badge['label'] }}</span>
                                    </div>
                                    <h3 class="text-sm font-bold text-slate-900 leading-snug line-clamp-2">{{ $prod->nama }}</h3>
                                    <div>
                                        @if($prod->is_subsidized)
                                            <span class="inline-block px-2 py-0.5 rounded-md bg-[#134E5E]/10 text-[#134E5E] text-[11px] font-semibold">Subsidi</span>
                                        @else
                                            <span class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-medium">Non-Subsidi</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="p-4 pt-3 mt-3 border-t border-slate-100 flex items-end justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-[11px] text-slate-600">Harga Jual</div>
                                    <div class="text-sm font-bold text-[#134E5E]">
                                        Rp {{ number_format((float) $prod->harga_jual, 0, ',', '.') }}<span class="text-xs font-normal text-slate-600"> / {{ $prod->unit?->kode ?? 'Unit' }}</span>
                                    </div>
                                </div>
                                @if($waRaw)
                                    <a href="https://wa.me/{{ $waRaw }}?text={{ urlencode('Halo '.$geraiName.', saya ingin menanyakan ketersediaan '.$prod->nama) }}"
                                       target="_blank" rel="noopener noreferrer"
                                       class="inline-flex items-center justify-center min-h-[34px] px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:border-[#134E5E] hover:bg-[#134E5E] hover:text-white text-slate-700 text-xs font-semibold transition shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                                        Tanya WA
                                    </a>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="sm:col-span-2 lg:col-span-4 rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-600">
                            Belum ada produk yang tersedia untuk ditampilkan saat ini.
                        </div>
                    @endforelse
                </div>
            </section>
        @endif

        {{-- Infografis & Pengumuman --}}
        @if($infographics->count() > 0)
            <section class="space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                    <div>
                        <h2 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Infografis &amp; Pengumuman</h2>
                        <p class="text-sm text-slate-600 mt-1">Pilih gambar untuk melihat informasi dalam ukuran penuh.</p>
                    </div>
                    <a href="{{ route('portal.public.infographics') }}"
                       class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded-lg border border-slate-300 bg-white hover:border-[#134E5E] hover:text-[#134E5E] text-slate-700 text-xs font-semibold transition self-start sm:self-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                        Semua Infografis
                    </a>
                </div>

                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
                    @foreach($infographics as $inf)
                        <article class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs flex flex-col">
                            <button type="button"
                                    @click.stop="window.openLightbox?.(@js(route('portal.media', $inf->file_id)), @js($inf->title))"
                                    aria-label="Perbesar infografis {{ $inf->title }}"
                                    class="block w-full aspect-[4/3] bg-slate-100 border-b border-slate-100 overflow-hidden cursor-zoom-in focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#134E5E]">
                                <img src="{{ route('portal.media', $inf->file_id) }}" alt="{{ $inf->title }}" class="w-full h-full object-cover">
                            </button>
                            <div class="p-4 space-y-1.5">
                                <span class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[11px] font-semibold">{{ \App\Models\PortalInfographic::CATEGORIES[$inf->category] ?? $inf->category }}</span>
                                <h3 class="text-sm font-bold text-slate-900 leading-snug">{{ $inf->title }}</h3>
                                @if($inf->description)
                                    <p class="text-xs text-slate-600 leading-relaxed line-clamp-2">{{ $inf->description }}</p>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Artikel & Berita Terbaru --}}
        <section class="space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                <div>
                    <h2 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Artikel &amp; Berita</h2>
                    <p class="text-sm text-slate-600 mt-1">Kabar kegiatan, pengumuman, dan panduan layanan koperasi.</p>
                </div>
                <a href="{{ route('portal.public.articles') }}"
                   class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded-lg border border-slate-300 bg-white hover:border-[#134E5E] hover:text-[#134E5E] text-slate-700 text-xs font-semibold transition self-start sm:self-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                    Semua Artikel
                </a>
            </div>

            <div class="grid md:grid-cols-3 gap-5">
                @forelse($articles as $art)
                    <a href="{{ route('portal.public.article.show', $art->slug) }}"
                       class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-2xs hover:border-[#134E5E]/50 transition flex flex-col focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                        <div class="aspect-[16/9] bg-slate-100 border-b border-slate-100 overflow-hidden">
                            @if($art->thumbnail_file_id)
                                <img src="{{ route('portal.media', $art->thumbnail_file_id) }}" alt="{{ $art->title }}" class="w-full h-full object-cover">
                            @else
                                <div class="w-full h-full bg-slate-100 flex items-center justify-center text-slate-400" aria-hidden="true">
                                    <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                                </div>
                            @endif
                        </div>
                        <div class="p-4 flex-1 flex flex-col justify-between gap-3">
                            <div class="space-y-1.5">
                                <h3 class="text-sm font-bold text-slate-900 leading-snug line-clamp-2">{{ $art->title }}</h3>
                                @if($art->excerpt)
                                    <p class="text-xs text-slate-600 leading-relaxed line-clamp-2">{{ $art->excerpt }}</p>
                                @endif
                            </div>
                            <div class="text-xs text-slate-600 pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2">
                                <span>{{ $art->published_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y') }}</span>
                                <span>{{ number_format($art->views_count) }} dibaca</span>
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="md:col-span-3 rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-600">
                        Belum ada artikel yang diterbitkan.
                    </div>
                @endforelse
            </div>
        </section>

        {{-- Testimoni Warga & Mitra --}}
        @if($testimonials->count() > 0)
            <section class="space-y-5">
                <div>
                    <h2 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Testimoni Warga &amp; Mitra</h2>
                    <p class="text-sm text-slate-600 mt-1">Pengalaman anggota, petani, dan pelaku usaha lokal bersama koperasi.</p>
                </div>

                <div class="grid md:grid-cols-3 gap-5">
                    @foreach($testimonials as $tm)
                        <figure class="bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs flex flex-col justify-between gap-4">
                            <div class="space-y-2.5">
                                <div class="text-amber-600 text-xs tracking-wide" aria-label="Penilaian {{ $tm->rating }} dari 5 bintang">{{ str_repeat('★', $tm->rating) }}</div>
                                <blockquote class="text-sm text-slate-700 leading-relaxed">&ldquo;{{ $tm->quote }}&rdquo;</blockquote>
                            </div>
                            <figcaption class="flex items-center gap-3 pt-3 border-t border-slate-100">
                                @if($tm->photo_file_id)
                                    <img src="{{ route('portal.media', $tm->photo_file_id) }}" alt="{{ $tm->name }}" class="w-10 h-10 rounded-full object-cover border border-slate-200 shrink-0">
                                @else
                                    <div class="w-10 h-10 rounded-full bg-[#134E5E]/10 text-[#134E5E] font-bold text-sm flex items-center justify-center shrink-0" aria-hidden="true">
                                        {{ mb_strtoupper(mb_substr($tm->name, 0, 1)) }}
                                    </div>
                                @endif
                                <div class="min-w-0">
                                    <div class="text-sm font-bold text-slate-900 truncate">{{ $tm->name }}</div>
                                    <div class="text-xs text-slate-600 truncate">{{ $tm->role_label }}</div>
                                </div>
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Agenda 7 Hari ke Depan --}}
        @if(!empty($upcomingAgendas))
            <section class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-2xs space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg sm:text-xl font-bold tracking-tight text-slate-900">Agenda Gerai 7 Hari ke Depan</h2>
                        <p class="text-sm text-slate-600 mt-0.5">Jadwal operasional dan kegiatan koperasi dalam sepekan mendatang.</p>
                    </div>
                    @auth
                        <a href="{{ route('buku-tamu.index') }}"
                           class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded-lg border border-slate-300 bg-white hover:border-[#134E5E] hover:text-[#134E5E] text-slate-700 text-xs font-semibold transition self-start sm:self-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                            Isi Buku Tamu
                        </a>
                    @endauth
                </div>

                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach($upcomingAgendas as $ag)
                        <div class="rounded-xl border border-slate-200 bg-[#F7F9F8] p-4 space-y-1">
                            <div class="text-xs font-semibold text-[#134E5E]">{{ $ag['category_label'] }}</div>
                            <div class="text-sm font-bold text-slate-900 leading-snug">{{ $ag['title'] }}</div>
                            <div class="text-xs text-slate-600">{{ $ag['date_label'] }} &middot; {{ $ag['time_label'] }}</div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- FAQ & Form Kritik Saran --}}
        <section id="faq" class="grid lg:grid-cols-2 gap-6 items-start">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-2xs space-y-4">
                <div>
                    <h2 class="text-lg sm:text-xl font-bold tracking-tight text-slate-900">Pertanyaan Umum (FAQ)</h2>
                    <p class="text-sm text-slate-600 mt-0.5">Informasi ringkas mengenai layanan dan keanggotaan gerai.</p>
                </div>

                <div x-data="{ openFaq: null }" class="divide-y divide-slate-200 border border-slate-200 rounded-xl overflow-hidden">
                    @forelse($faqs as $idx => $faq)
                        <div>
                            <button type="button"
                                    @click="openFaq = openFaq === {{ $idx }} ? null : {{ $idx }}"
                                    :aria-expanded="(openFaq === {{ $idx }}).toString()"
                                    class="w-full min-h-[48px] px-4 py-3 text-left flex items-center justify-between gap-3 text-sm font-semibold text-slate-900 bg-white hover:bg-slate-50 cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#134E5E]">
                                <span>{{ $faq->question }}</span>
                                <span x-text="openFaq === {{ $idx }} ? '−' : '+'" class="text-base font-bold text-[#134E5E] shrink-0" aria-hidden="true"></span>
                            </button>
                            <div x-show="openFaq === {{ $idx }}" x-cloak class="px-4 py-3.5 text-sm text-slate-700 leading-relaxed bg-[#F7F9F8] border-t border-slate-200 whitespace-pre-line">
                                {{ $faq->answer }}
                            </div>
                        </div>
                    @empty
                        <div class="p-6 text-center text-sm text-slate-600">
                            Belum ada daftar pertanyaan yang diterbitkan.
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Form Kritik & Saran (Anti-DDoS 5 Lapis) --}}
            <div id="kritik-saran" class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-2xs space-y-4">
                <div>
                    <h2 class="text-lg sm:text-xl font-bold tracking-tight text-slate-900">Kritik, Saran &amp; Pertanyaan</h2>
                    <p class="text-sm text-slate-600 mt-0.5">Kirimkan masukan langsung kepada pengurus koperasi.</p>
                </div>

                @if(session('feedback_success'))
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
                        {{ session('feedback_success') }}
                    </div>
                @endif

                <form action="{{ route('portal.public.feedback.store') }}" method="POST" class="space-y-4 text-sm relative">
                    @csrf
                    {{-- Lapis 2: Honeypot off-screen --}}
                    <div style="position:absolute;left:-9999px;top:-9999px;opacity:0;" aria-hidden="true">
                        <label for="hp_website_url">Website URL</label>
                        <input id="hp_website_url" type="text" name="hp_website_url" tabindex="-1" autocomplete="off" value="">
                    </div>
                    {{-- Lapis 3: Encrypted Time-Trap Token --}}
                    <input type="hidden" name="_pt_trap" value="{{ $timeTrapToken }}">

                    <div class="grid sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="fb-name" class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Lengkap *</label>
                            <input id="fb-name" type="text" name="name" value="{{ old('name') }}" required
                                   class="w-full min-h-[42px] rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">
                            @error('name') <p class="text-rose-700 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="fb-email" class="block text-xs font-semibold text-slate-700 mb-1.5">Alamat Email *</label>
                            <input id="fb-email" type="email" name="email" value="{{ old('email') }}" required
                                   class="w-full min-h-[42px] rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">
                            @error('email') <p class="text-rose-700 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="fb-category" class="block text-xs font-semibold text-slate-700 mb-1.5">Kategori Masukan *</label>
                        <select id="fb-category" name="category" required
                                class="w-full min-h-[42px] rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">
                            @foreach(\App\Models\PortalFeedback::CATEGORIES as $cat)
                                <option value="{{ $cat }}" @selected(old('category', 'Saran') === $cat)>{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="fb-message" class="block text-xs font-semibold text-slate-700 mb-1.5">Isi Pesan (10 &ndash; 1.000 karakter) *</label>
                        <textarea id="fb-message" name="message" rows="3" minlength="10" maxlength="1000" required
                                  class="w-full rounded-lg border border-slate-300 bg-white p-3 text-sm text-slate-900 focus:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">{{ old('message') }}</textarea>
                        @error('message') <p class="text-rose-700 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>

                    {{-- Lapis 4: Captcha Matematika Lokal Berbasis Session --}}
                    <div class="p-3.5 rounded-xl bg-[#F7F9F8] border border-slate-200 flex flex-wrap items-center justify-between gap-3">
                        <label for="fb-captcha" class="text-xs font-semibold text-slate-800">Verifikasi Keamanan: <span class="text-[#134E5E] font-bold">{{ $captcha['question'] }}</span> *</label>
                        <input id="fb-captcha" type="number" name="captcha_answer" required placeholder="Jawaban"
                               class="w-28 min-h-[40px] rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-center font-mono text-sm font-bold text-slate-900 focus:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">
                    </div>
                    @error('captcha_answer') <p class="text-rose-700 text-xs font-semibold">{{ $message }}</p> @enderror

                    <button type="submit"
                            class="w-full min-h-[44px] py-2.5 px-4 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-sm font-semibold cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2">
                        Kirim Pesan
                    </button>
                </form>
            </div>
        </section>
    </div>
</div>
@endsection
