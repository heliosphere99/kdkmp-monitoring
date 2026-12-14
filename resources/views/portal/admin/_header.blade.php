@php
    $portalEnabled = kdkmp_setting('enable_public_portal', '0') === '1';
    $publicStockEnabled = kdkmp_setting('portal_show_public_stock', '1') === '1';
@endphp
<div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-3">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-2 mb-1">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $portalEnabled ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-rose-100 text-rose-700 border border-rose-200' }}">
                    {{ $portalEnabled ? '🌐 PORTAL PUBLIK: AKTIF' : '🔒 PORTAL PUBLIK: NONAKTIF (DRAFT MODE)' }}
                </span>
                @if($portalEnabled)
                    <a href="{{ route('home') }}" target="_blank" class="text-[11px] font-bold text-[#134E5E] hover:underline">
                        Buka Halaman Depan Publik ↗
                    </a>
                @endif
            </div>
            <h1 class="text-lg sm:text-xl font-extrabold text-slate-900">{{ $pageTitle ?? 'Portal & Beranda' }}</h1>
            @if(!empty($pageSubtitle))
                <p class="text-xs text-slate-500 mt-0.5">{{ $pageSubtitle }}</p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if(kdkmp_can('portal', 'can_edit') || auth()->user()?->isManager())
                <form action="{{ route('portal.toggle-stock') }}" method="POST" class="inline">
                    @csrf
                    <button type="submit"
                            title="Aktifkan/sembunyikan menu Stok Barang (/stok) dan cuplikan stok di Beranda Publik"
                            class="px-3.5 py-2 rounded-xl border text-xs font-bold cursor-pointer transition {{ $publicStockEnabled ? 'bg-emerald-50 border-emerald-300 text-emerald-800 hover:bg-emerald-100' : 'bg-amber-50 border-amber-300 text-amber-800 hover:bg-amber-100' }}">
                        {{ $publicStockEnabled ? '📦 Stok Publik (/stok): ON' : '🙈 Stok Publik (/stok): OFF' }}
                    </button>
                </form>
            @endif
            @if(kdkmp_can('pengaturan', 'can_edit'))
                <a href="{{ route('pengaturan.index', ['tab' => 'integrasi']) }}"
                   class="px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition">
                    ⚙️ Saklar On/Off Portal
                </a>
            @endif
            @isset($headerAction)
                {!! $headerAction !!}
            @endisset
        </div>
    </div>

    @if(!$portalEnabled)
        <div class="rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2 text-[11px] text-amber-900">
            <strong>Info:</strong> Saat Portal Publik berstatus <strong>NONAKTIF</strong>, pengunjung yang mengakses URL <code>/</code> tetap diarahkan ke halaman Jam WIB &amp; Buku Tamu internal, dan halaman publik (<code>/tentang</code>, <code>/stok</code>, <code>/artikel</code>, <code>/infografis</code>, <code>/unduhan</code>) otomatis ditutup. Anda tetap dapat menyiapkan seluruh konten di sini sebelum mengaktifkannya di <strong>Pengaturan → Integrasi</strong>.
        </div>
    @endif
</div>
