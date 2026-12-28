@extends('portal.public.layout')
@section('title', 'Stok Barang Gerai')

@section('content')
@php
    $geraiName = $settings['gerai_name'] ?? 'KDKMP Desa Lawatan';
    $waRaw = preg_replace('/\D+/', '', (string) ($settings['telepon_wa'] ?? ($settings['social_whatsapp'] ?? '')));
    if (str_starts_with($waRaw, '0')) {
        $waRaw = '62'.substr($waRaw, 1);
    }
    $hasFilter = ($q !== '') || ($category !== '') || (($subsidi ?? '') !== '');
@endphp

<div>
    {{-- Header Halaman Seragam --}}
    <section class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-7 sm:py-9 space-y-5">
            <div class="space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#134E5E]">Katalog Gerai</p>
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">Ketersediaan Stok Barang</h1>
                <p class="text-sm text-slate-600">Daftar produk yang sedang tersedia di gerai beserta harga jual resmi.</p>
            </div>

            <form method="GET" action="{{ route('portal.public.stock') }}" class="grid sm:grid-cols-2 lg:grid-cols-12 gap-2.5">
                <div class="lg:col-span-5">
                    <label for="stock-q" class="sr-only">Cari nama produk</label>
                    <input id="stock-q" type="text" name="q" value="{{ $q }}" placeholder="Cari nama produk..."
                           class="w-full min-h-[42px] rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">
                </div>
                <div class="lg:col-span-3">
                    <label for="stock-kat" class="sr-only">Filter kategori</label>
                    <select id="stock-kat" name="kategori" onchange="this.form.submit()"
                            class="w-full min-h-[42px] rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">
                        <option value="">Semua Kategori</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat }}" @selected($category === $cat)>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="stock-sub" class="sr-only">Filter jenis subsidi</label>
                    <select id="stock-sub" name="subsidi" onchange="this.form.submit()"
                            class="w-full min-h-[42px] rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20">
                        <option value="">Semua Jenis</option>
                        <option value="subsidi" @selected(($subsidi ?? '') === 'subsidi')>Subsidi</option>
                        <option value="non_subsidi" @selected(($subsidi ?? '') === 'non_subsidi')>Non-Subsidi</option>
                    </select>
                </div>
                <div class="lg:col-span-2 flex gap-2">
                    <button type="submit"
                            class="flex-1 min-h-[42px] px-4 py-2 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-sm font-semibold cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E] focus-visible:ring-offset-2">
                        Cari
                    </button>
                    @if($hasFilter)
                        <a href="{{ route('portal.public.stock') }}"
                           aria-label="Reset filter pencarian"
                           class="inline-flex items-center justify-center min-h-[42px] px-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </section>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 space-y-6">
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
            @forelse($products as $prod)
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
                            <h2 class="text-sm font-bold text-slate-900 leading-snug line-clamp-2">{{ $prod->nama }}</h2>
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
                            <a href="https://wa.me/{{ $waRaw }}?text={{ urlencode('Halo '.$geraiName.', apakah stok '.$prod->nama.' tersedia?') }}"
                               target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center justify-center min-h-[34px] px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:border-[#134E5E] hover:bg-[#134E5E] hover:text-white text-slate-700 text-xs font-semibold transition shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#134E5E]">
                                Tanya WA
                            </a>
                        @endif
                    </div>
                </article>
            @empty
                <div class="sm:col-span-2 lg:col-span-4 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center space-y-2">
                    <p class="text-sm font-semibold text-slate-800">Produk tidak ditemukan</p>
                    <p class="text-xs text-slate-600">
                        {{ $hasFilter ? 'Coba ubah kata kunci atau reset filter kategori.' : 'Belum ada produk tersedia di gerai saat ini.' }}
                    </p>
                    @if($hasFilter)
                        <div class="pt-1">
                            <a href="{{ route('portal.public.stock') }}" class="inline-flex items-center justify-center min-h-[38px] px-4 py-1.5 rounded-lg bg-[#134E5E] text-white text-xs font-semibold hover:bg-[#0F3D4C] transition">
                                Tampilkan Semua Produk
                            </a>
                        </div>
                    @endif
                </div>
            @endforelse
        </div>

        <div>
            {{ $products->links('vendor.pagination.simkopdes') }}
        </div>
    </div>
</div>
@endsection
