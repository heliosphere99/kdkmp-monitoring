@extends('portal.public.layout')
@section('title', 'Ketersediaan Stok Gerai')

@section('content')
@php
    $geraiName = $settings['gerai_name'] ?? 'KDKMP Desa Lawatan';
    $waRaw = preg_replace('/\D+/', '', (string) ($settings['telepon_wa'] ?? ($settings['social_whatsapp'] ?? '')));
    if (str_starts_with($waRaw, '0')) {
        $waRaw = '62'.substr($waRaw, 1);
    }
@endphp

<div class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6">
    <div class="bg-white rounded-3xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs space-y-4">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <h1 class="text-xl sm:text-2xl font-extrabold text-[#134E5E]">Katalog &amp; Ketersediaan Stok Barang</h1>
                <p class="text-xs text-slate-500 mt-0.5">Informasi harga jual dan status ketersediaan produk gerai secara transparan.</p>
            </div>

            <form method="GET" action="{{ route('portal.public.stock') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama produk..." class="w-44 sm:w-56 rounded-xl border border-slate-300 px-3 py-2">
                <select name="kategori" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2">
                    <option value="">Semua Kategori</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat }}" @selected($category === $cat)>{{ $cat }}</option>
                    @endforeach
                </select>
                <select name="subsidi" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2">
                    <option value="">Subsidi &amp; Non-Subsidi</option>
                    <option value="subsidi" @selected(($subsidi ?? '') === 'subsidi')>Subsidi</option>
                    <option value="non_subsidi" @selected(($subsidi ?? '') === 'non_subsidi')>Non-Subsidi</option>
                </select>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer">Cari</button>
            </form>
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            @forelse($products as $prod)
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
                <div class="rounded-2xl border border-slate-200 bg-slate-50/40 overflow-hidden flex flex-col justify-between">
                    <div>
                        @if($prodPhoto)
                            <div class="aspect-[4/3] bg-white border-b border-slate-100 overflow-hidden cursor-zoom-in"
                                 @click.stop="window.openLightbox?.(@js($prodPhoto), @js($prod->nama))">
                                <img src="{{ $prodPhoto }}" alt="{{ $prod->nama }}" class="w-full h-full object-cover hover:scale-105 transition duration-300">
                            </div>
                        @endif
                        <div class="p-4 pb-0">
                            <div class="flex flex-wrap items-start justify-between gap-1.5">
                                <div class="flex flex-wrap items-center gap-1">
                                    <span class="px-2 py-0.5 rounded-full bg-white border border-slate-200 text-slate-600 text-[10px] font-bold">{{ $prod->kategori_display }}</span>
                                    @if($prod->is_subsidized)
                                        <span class="px-2 py-0.5 rounded-full bg-sky-50 border border-sky-200 text-sky-800 text-[10px] font-extrabold">Subsidi</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-slate-500 text-[10px] font-bold">Non-Subsidi</span>
                                    @endif
                                </div>
                                <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-extrabold {{ $badge['cls'] }}">{{ $badge['label'] }}</span>
                            </div>
                            <h2 class="text-sm font-extrabold text-slate-900 mt-2">{{ $prod->nama }}</h2>
                        </div>
                    </div>

                    <div class="mx-4 mb-4 mt-3 pt-2.5 border-t border-slate-200/80 flex items-end justify-between gap-2">
                        <div>
                            <div class="text-[10px] text-slate-400">Harga Jual Resmi</div>
                            <div class="text-sm font-black text-[#134E5E]">Rp {{ number_format((float) $prod->harga_jual, 0, ',', '.') }}<span class="text-[10px] font-normal text-slate-500"> / {{ $prod->unit?->kode ?? 'Unit' }}</span></div>
                        </div>
                        @if($waRaw)
                            <a href="https://wa.me/{{ $waRaw }}?text={{ urlencode('Halo '.$geraiName.', apakah stok '.$prod->nama.' tersedia?') }}" target="_blank" rel="noopener noreferrer"
                               class="px-3 py-1.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-[10px] font-bold">
                                Tanya via WA
                            </a>
                        @endif
                    </div>
                </div>
            @empty
                <div class="sm:col-span-2 lg:col-span-4 py-10 text-center text-xs text-slate-400 border border-dashed border-slate-300 rounded-2xl">
                    Tidak ada produk yang cocok dengan pencarian Anda.
                </div>
            @endforelse
        </div>

        {{ $products->links('vendor.pagination.simkopdes') }}
    </div>
</div>
@endsection
