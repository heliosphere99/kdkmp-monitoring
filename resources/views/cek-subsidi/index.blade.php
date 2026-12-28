@extends('layouts.app')
@section('title', 'Cek Kuota Komoditas Subsidi')

@section('content')
<div
    class="space-y-5"
    x-data="{
        historyOpen: false,
        historyLoading: false,
        historyError: '',
        historyUrlBase: '',
        historyMeta: { rule: {}, customer: {}, pagination: { current_page: 1, last_page: 1, total: 0 } },
        historyItems: [],

        searchEndpoint: @js(route('cek-subsidi.search')),
        baseUrl: @js(route('cek-subsidi.index')),
        searchQuery: @js($q),
        liveMode: false,
        searchLoading: false,
        searchError: '',
        searchDone: false,
        searchResults: [],
        searchMeta: { total: 0, current_page: 1, last_page: 1, from: null, to: null, is_exact_kk: false },
        searchTimer: null,
        searchAbort: null,

        onSearchInput() {
            clearTimeout(this.searchTimer);
            const q = (this.searchQuery || '').trim();
            if (q === '') {
                this.abortInFlight();
                this.liveMode = true;
                this.searchLoading = false;
                this.searchError = '';
                this.searchDone = false;
                this.searchResults = [];
                this.searchMeta = { total: 0, current_page: 1, last_page: 1, from: null, to: null, is_exact_kk: false };
                this.syncUrl('');
                return;
            }
            this.liveMode = true;
            this.searchLoading = true;
            this.searchError = '';
            this.searchTimer = setTimeout(() => this.runLiveSearch(1), 300);
        },

        clearSearch() {
            clearTimeout(this.searchTimer);
            this.abortInFlight();
            this.searchQuery = '';
            this.liveMode = true;
            this.searchLoading = false;
            this.searchError = '';
            this.searchDone = false;
            this.searchResults = [];
            this.searchMeta = { total: 0, current_page: 1, last_page: 1, from: null, to: null, is_exact_kk: false };
            this.syncUrl('');
            this.$nextTick(() => this.$refs.searchInput?.focus());
        },

        abortInFlight() {
            if (this.searchAbort) {
                this.searchAbort.abort();
                this.searchAbort = null;
            }
        },

        syncUrl(q) {
            try {
                const url = new URL(this.baseUrl, window.location.origin);
                if (q) {
                    url.searchParams.set('q', q);
                }
                window.history.replaceState({}, '', url.pathname + url.search);
            } catch (e) {}
        },

        async runLiveSearch(page = 1) {
            const q = (this.searchQuery || '').trim();
            if (q === '') {
                this.clearSearch();
                return;
            }
            this.abortInFlight();
            const controller = new AbortController();
            this.searchAbort = controller;
            this.liveMode = true;
            this.searchLoading = true;
            this.searchError = '';
            this.syncUrl(q);
            try {
                const params = new URLSearchParams({ q, page: String(page), per_page: '12' });
                const res = await fetch(`${this.searchEndpoint}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal,
                });
                const json = await res.json().catch(() => null);
                if (!res.ok || !json || !json.ok) {
                    this.searchError = json?.message || `Gagal mencari warga (HTTP ${res.status}).`;
                    this.searchResults = [];
                    this.searchDone = true;
                    return;
                }
                this.searchResults = Array.isArray(json.items) ? json.items : [];
                this.searchMeta = {
                    ...(json.pagination || {}),
                    is_exact_kk: Boolean(json.is_exact_kk),
                };
                this.searchDone = true;
            } catch (e) {
                if (e && e.name === 'AbortError') return;
                this.searchError = 'Koneksi bermasalah saat mencari data konsumen.';
                this.searchResults = [];
                this.searchDone = true;
            } finally {
                if (this.searchAbort === controller) {
                    this.searchAbort = null;
                    this.searchLoading = false;
                }
            }
        },

        async openHistory(url, page = 1) {
            this.historyOpen = true;
            this.historyLoading = true;
            this.historyError = '';
            this.historyUrlBase = url;
            try {
                const sep = url.includes('?') ? '&' : '?';
                const res = await fetch(`${url}${sep}page=${page}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const json = await res.json().catch(() => null);
                if (!res.ok || !json || !json.ok) {
                    this.historyError = json?.message || `Gagal memuat riwayat (HTTP ${res.status}).`;
                    this.historyItems = [];
                    return;
                }
                this.historyMeta = { rule: json.rule || {}, customer: json.customer || {}, pagination: json.pagination || {} };
                this.historyItems = Array.isArray(json.items) ? json.items : [];
            } catch (e) {
                this.historyError = 'Koneksi bermasalah saat memuat riwayat pembelian.';
                this.historyItems = [];
            } finally {
                this.historyLoading = false;
            }
        }
    }"
>
    <!-- Header Halaman (Murni Read-Only) -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full bg-teal-50 border border-teal-200 text-[#134E5E] text-[11px] font-bold">
                    Read-Only &middot; Sumber Data Penjualan
                </span>
                <span class="px-2.5 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-slate-700 text-[11px] font-semibold">
                    {{ $activeRulesCount }} komoditas aktif (non-pupuk)
                </span>
            </div>
            <h1 class="text-xl font-extrabold text-[#134E5E]">Cek Kuota Komoditas Subsidi</h1>
            <p class="text-xs text-slate-600 max-w-3xl">
                Cari konsumen berdasarkan <strong>Nama</strong>, <strong>NIK</strong>, atau <strong>No. KK</strong> untuk memeriksa status kelayakan seluruh barang subsidi (selain pupuk) langsung dari histori transaksi penjualan. Data NIK &amp; KK tetap disamarkan (<em>masked</em>).
            </p>
        </div>

        @if($canManageRules)
            <a
                href="{{ route('cek-subsidi.rules') }}"
                class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shrink-0 transition"
            >
                Atur Komoditas &amp; Batas Kuota
            </a>
        @endif
    </div>

    <!-- Kotak Pencarian Tunggal (Live Search Debounce ~300ms) -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs p-5">
        <form method="GET" action="{{ route('cek-subsidi.index') }}" @submit.prevent="runLiveSearch(1)" class="flex flex-col sm:flex-row gap-2.5">
            <div class="flex-1">
                <label for="subsidi-search" class="block text-xs font-bold text-slate-700 mb-1.5">Cari Konsumen (Nama, NIK 16 digit, atau No. KK 16 digit)</label>
                <div class="relative">
                    <input
                        id="subsidi-search"
                        x-ref="searchInput"
                        type="text"
                        name="q"
                        value="{{ $q }}"
                        x-model="searchQuery"
                        @input="onSearchInput()"
                        placeholder="Ketik nama warga, 16 digit NIK, atau 16 digit No. KK..."
                        autocomplete="off"
                        autofocus
                        class="w-full min-h-[44px] rounded-xl border border-slate-300 pl-4 pr-16 py-2.5 text-sm focus:border-[#134E5E] focus:outline-none focus:ring-2 focus:ring-[#134E5E]/20"
                    >
                    <div class="absolute inset-y-0 right-2 flex items-center gap-1">
                        <span x-show="searchLoading" x-cloak class="inline-flex items-center justify-center w-6 h-6 text-[#134E5E]" title="Mencari...">
                            <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-85" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                            </svg>
                        </span>
                        <button
                            type="button"
                            x-show="searchQuery.length > 0"
                            x-cloak
                            @click="clearSearch()"
                            aria-label="Hapus pencarian"
                            title="Hapus pencarian"
                            class="w-7 h-7 rounded-lg flex items-center justify-center text-slate-400 hover:text-rose-600 hover:bg-slate-100 font-bold cursor-pointer transition"
                        >&times;</button>
                    </div>
                </div>
                <div x-show="searchLoading" x-cloak class="mt-1.5 h-1 w-full rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full w-1/2 rounded-full bg-[#134E5E] animate-pulse"></div>
                </div>
                <p x-show="searchLoading" x-cloak class="mt-1 text-[11px] font-semibold text-[#134E5E]">Mencari data warga...</p>
            </div>
            <div class="flex items-start sm:pt-6 gap-2 shrink-0">
                <button
                    type="submit"
                    class="min-h-[44px] px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-sm font-bold cursor-pointer transition"
                >
                    Cek Kuota
                </button>
                <a
                    href="{{ route('cek-subsidi.index') }}"
                    x-show="searchQuery.length > 0 || {{ $selectedCustomer ? 'true' : 'false' }}"
                    x-cloak
                    @click.prevent="clearSearch()"
                    class="inline-flex items-center justify-center min-h-[44px] px-4 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-sm font-semibold transition"
                >
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Hasil Live Search (AJAX) -->
    <div x-show="liveMode" x-cloak class="space-y-4">
        <template x-if="searchQuery.trim() === ''">
            <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center space-y-1.5">
                <p class="text-sm font-bold text-slate-800">Siap Mengecek Kuota</p>
                <p class="text-xs text-slate-500">Ketik nama konsumen, 16 digit NIK, atau 16 digit No. KK pada kotak pencarian di atas untuk melihat status seluruh komoditas subsidi sekaligus.</p>
            </div>
        </template>

        <template x-if="searchQuery.trim() !== ''">
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900">Hasil Pencarian Konsumen</h2>
                        <p class="text-xs text-slate-500">
                            <template x-if="searchMeta.is_exact_kk && (searchMeta.total || 0) > 1">
                                <span>Terdeteksi <strong>No. KK</strong> &mdash; klik salah satu anggota keluarga di bawah untuk memeriksa status kuota masing-masing (NIK/KK tetap <em>masked</em>).</span>
                            </template>
                            <template x-if="!(searchMeta.is_exact_kk && (searchMeta.total || 0) > 1)">
                                <span>Pilih salah satu konsumen untuk melihat status seluruh komoditas subsidi.</span>
                            </template>
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span x-show="searchMeta.is_exact_kk && (searchMeta.total || 0) > 1" class="px-2.5 py-0.5 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-800 text-[11px] font-bold">
                            Anggota se-KK
                        </span>
                        <span x-show="searchDone" class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 text-xs font-bold" x-text="(searchMeta.total || 0) + ' ditemukan'"></span>
                    </div>
                </div>

                <div x-show="searchLoading && searchResults.length === 0" class="p-8 text-center text-xs font-semibold text-slate-500">
                    Mencari data warga...
                </div>

                <div x-show="!searchLoading && searchError" class="m-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700" x-text="searchError"></div>

                <div x-show="searchDone && !searchLoading && !searchError && searchResults.length === 0" class="p-8 text-center space-y-1">
                    <p class="text-sm font-bold text-slate-700">Konsumen tidak ditemukan</p>
                    <p class="text-xs text-slate-500">Pastikan ejaan nama benar, atau masukkan tepat 16 digit NIK / No. KK yang terdaftar di Master Konsumen.</p>
                </div>

                <div x-show="searchResults.length > 0" :class="searchLoading ? 'opacity-60 pointer-events-none' : ''" class="divide-y divide-slate-100 transition-opacity">
                    <template x-for="c in searchResults" :key="c.id">
                        <a
                            :href="c.quota_url"
                            class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 hover:bg-slate-50/80 transition"
                        >
                            <div class="min-w-0 space-y-0.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-bold text-slate-900" x-text="c.nama_lengkap"></span>
                                    <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-semibold" x-text="c.asal_wilayah"></span>
                                    <span x-show="c.rt_rw_label && c.rt_rw_label !== '-'" class="text-[11px] text-slate-500" x-text="c.rt_rw_label"></span>
                                </div>
                                <div class="flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-slate-600 font-mono">
                                    <span>NIK: <strong x-text="c.nik_masked"></strong></span>
                                    <span>KK: <strong x-text="c.kk_masked"></strong></span>
                                </div>
                            </div>
                            <span class="inline-flex items-center justify-center min-h-[38px] px-4 py-1.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shrink-0 transition">
                                Lihat Kuota &rarr;
                            </span>
                        </a>
                    </template>
                </div>

                <div x-show="searchDone && (searchMeta.last_page || 1) > 1" class="px-5 py-3 border-t border-slate-100 bg-slate-50/70 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="text-slate-600">
                        Menampilkan <strong x-text="searchMeta.from || 0"></strong>&ndash;<strong x-text="searchMeta.to || 0"></strong> dari <strong x-text="searchMeta.total || 0"></strong> warga
                    </div>
                    <div class="flex items-center gap-1.5">
                        <button
                            type="button"
                            :disabled="(searchMeta.current_page || 1) <= 1 || searchLoading"
                            @click="runLiveSearch((searchMeta.current_page || 1) - 1)"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white disabled:opacity-40 font-bold text-slate-700 cursor-pointer"
                        >
                            &larr; Sebelumnya
                        </button>
                        <span class="px-2 font-semibold text-slate-600" x-text="'Hal ' + (searchMeta.current_page || 1) + ' / ' + (searchMeta.last_page || 1)"></span>
                        <button
                            type="button"
                            :disabled="(searchMeta.current_page || 1) >= (searchMeta.last_page || 1) || searchLoading"
                            @click="runLiveSearch((searchMeta.current_page || 1) + 1)"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white disabled:opacity-40 font-bold text-slate-700 cursor-pointer"
                        >
                            Berikutnya &rarr;
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>

    <!-- Wrapper Konten SSR (tersinkron saat reload / ?q=... / ?customer_id=...) -->
    <div x-show="!liveMode" class="space-y-5">
    <!-- Daftar Hasil Pencarian (Berpaginasi) -->
    @if($customers !== null && ! $selectedCustomer)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-900">Hasil Pencarian Konsumen</h2>
                    <p class="text-xs text-slate-500">Pilih salah satu konsumen (atau anggota keluarga) untuk melihat status seluruh komoditas subsidi.</p>
                </div>
                <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 text-xs font-bold">{{ $customers->total() }} ditemukan</span>
            </div>

            @if($customers->count() > 0)
                <div class="divide-y divide-slate-100">
                    @foreach($customers as $c)
                        <div class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 hover:bg-slate-50/70 transition">
                            <div class="min-w-0 space-y-0.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-bold text-slate-900">{{ $c->nama_lengkap }}</span>
                                    <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-semibold">{{ $c->asal_wilayah }}</span>
                                    @if($c->rt_rw_label !== '-')
                                        <span class="text-[11px] text-slate-500">{{ $c->rt_rw_label }}</span>
                                    @endif
                                </div>
                                <div class="flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-slate-600 font-mono">
                                    <span>NIK: <strong>{{ $c->nik_masked ?: '-' }}</strong></span>
                                    <span>KK: <strong>{{ $c->kk_masked ?: '-' }}</strong></span>
                                </div>
                            </div>
                            <a
                                href="{{ route('cek-subsidi.index', ['q' => $q, 'customer_id' => $c->id]) }}"
                                class="inline-flex items-center justify-center min-h-[38px] px-4 py-1.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shrink-0 transition"
                            >
                                Lihat Kuota &rarr;
                            </a>
                        </div>
                    @endforeach
                </div>

                @if($customers->hasPages())
                    <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/50">
                        {{ $customers->links('vendor.pagination.simkopdes') }}
                    </div>
                @endif
            @else
                <div class="p-8 text-center space-y-1">
                    <p class="text-sm font-bold text-slate-700">Konsumen tidak ditemukan</p>
                    <p class="text-xs text-slate-500">Pastikan ejaan nama benar, atau masukkan tepat 16 digit NIK / No. KK yang terdaftar di Master Konsumen.</p>
                </div>
            @endif
        </div>
    @endif

    <!-- Panel Konsumen Terpilih + Pemilih Anggota Keluarga se-KK -->
    @if($selectedCustomer)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs p-5 space-y-4">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-extrabold text-slate-900">{{ $selectedCustomer->nama_lengkap }}</h2>
                        <span class="px-2.5 py-0.5 rounded-full bg-teal-50 border border-teal-200 text-[#134E5E] text-[11px] font-bold">{{ $selectedCustomer->asal_wilayah }}</span>
                        @if($selectedCustomer->rt_rw_label !== '-')
                            <span class="text-xs text-slate-500">{{ $selectedCustomer->rt_rw_label }}</span>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-600 font-mono">
                        <span>NIK: <strong class="text-slate-900">{{ $selectedCustomer->nik_masked ?: '-' }}</strong></span>
                        <span>No. KK: <strong class="text-slate-900">{{ $selectedCustomer->kk_masked ?: '-' }}</strong></span>
                    </div>
                </div>

                <a href="{{ route('cek-subsidi.index', $q !== '' ? ['q' => $q] : []) }}"
                   class="inline-flex items-center justify-center min-h-[38px] px-3.5 py-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold self-start md:self-auto transition">
                    Ganti Konsumen
                </a>
            </div>

            @if($familyMembers->count() > 1)
                <div class="pt-3 border-t border-slate-100 space-y-2">
                    <div class="text-xs font-bold text-slate-700">
                        Anggota Keluarga Terdaftar se-KK ({{ $familyMembers->count() }} orang)
                        <span class="font-normal text-slate-500">&mdash; barang berbasis <strong>Per KK</strong> terhitung sama se-KK, berbasis <strong>Per NIK</strong> dihitung per orang.</span>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @foreach($familyMembers as $fm)
                            @php $isActiveMember = (int) $fm->id === (int) $selectedCustomer->id; @endphp
                            <a
                                href="{{ route('cek-subsidi.index', ['q' => $q, 'customer_id' => $fm->id]) }}"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border text-xs font-bold transition {{ $isActiveMember ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-[#134E5E]' }}"
                            >
                                <span>{{ $fm->nama_lengkap }}</span>
                                <span class="text-[10px] font-mono opacity-80">{{ $fm->nik_masked ? substr($fm->nik_masked, -4) : '' }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <!-- Daftar Semua Komoditas Subsidi Aktif (Non-Pupuk) -->
        @if(count($evaluations) > 0)
            <div class="grid md:grid-cols-2 gap-4">
                @foreach($evaluations as $ev)
                    @php
                        $ok = $ev['can_buy'];
                        $cardBorder = $ok ? 'border-emerald-300' : 'border-rose-300';
                        $headerBg = $ok ? 'bg-emerald-50/80 border-emerald-200' : 'bg-rose-50/80 border-rose-200';
                        $statusBadge = $ok ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white';
                        $scopeBadge = match ($ev['scope_mode']) {
                            'kk' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                            'kombinasi' => 'bg-amber-100 text-amber-900 border-amber-200',
                            default => 'bg-sky-100 text-sky-800 border-sky-200',
                        };
                    @endphp
                    <div class="bg-white rounded-2xl border-2 {{ $cardBorder }} shadow-2xs overflow-hidden flex flex-col justify-between">
                        <div>
                            <!-- Baris Status & Acuan -->
                            <div class="px-5 py-3.5 border-b {{ $headerBg }} flex flex-wrap items-start justify-between gap-2">
                                <div class="space-y-1 min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded-md border text-[10.5px] font-extrabold {{ $scopeBadge }}">{{ $ev['scope_label'] }}</span>
                                        <span class="text-[11px] font-mono text-slate-600">{{ $ev['sku'] }}</span>
                                    </div>
                                    <h3 class="text-base font-extrabold text-slate-900 leading-snug">{{ $ev['product_name'] }}</h3>
                                </div>

                                <span class="px-3 py-1 rounded-full text-xs font-extrabold shrink-0 {{ $statusBadge }}">
                                    {{ $ev['status_label'] }}
                                </span>
                            </div>

                            <div class="p-5 space-y-3.5 text-xs">
                                <!-- Sisa Kuota Utama -->
                                <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3">
                                    <div>
                                        <div class="text-[11px] text-slate-500">Sisa Kuota Tersedia (Periode Aktif)</div>
                                        <div class="text-xs text-slate-600 mt-0.5">Aturan: <strong>{{ $ev['limit_summary'] }}</strong></div>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-2xl font-black {{ $ok ? 'text-emerald-700' : 'text-rose-700' }}">
                                            {{ $ev['remaining_formatted'] }}
                                        </div>
                                        <div class="text-[11px] font-semibold text-slate-500">{{ $ev['unit_label'] }}</div>
                                    </div>
                                </div>

                                <!-- Rincian Tiap Lapis Periode -->
                                <div class="space-y-2">
                                    @foreach($ev['layers'] as $layer)
                                        <div class="rounded-xl border {{ $layer['is_blocked'] ? 'border-rose-200 bg-rose-50/40' : 'border-slate-200 bg-white' }} p-3 space-y-1">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="font-bold text-slate-800">{{ $layer['period_label'] }} <span class="font-normal text-slate-500">({{ $layer['range_label'] }})</span></span>
                                                <span class="font-extrabold {{ $layer['is_blocked'] ? 'text-rose-700' : 'text-emerald-700' }}">
                                                    Sisa {{ $layer['remaining_formatted'] }} / {{ $layer['limit_formatted'] }} {{ $ev['unit_label'] }}
                                                </span>
                                            </div>
                                            <div class="flex flex-wrap gap-x-4 gap-y-0.5 text-[11px] text-slate-600">
                                                @if(in_array($ev['scope_mode'], ['nik', 'kombinasi'], true))
                                                    <span>Terpakai NIK: <strong>{{ $layer['nik_used_formatted'] }}</strong></span>
                                                @endif
                                                @if(in_array($ev['scope_mode'], ['kk', 'kombinasi'], true))
                                                    <span>Terpakai KK: <strong>{{ $layer['kk_used_formatted'] }}</strong></span>
                                                @endif
                                                @if($layer['other_used'] > 0)
                                                    <span class="text-amber-800 font-semibold">Oleh anggota KK lain: {{ $layer['other_used_formatted'] }} {{ $ev['unit_label'] }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                <!-- Peringatan jika aturan butuh KK tapi No. KK belum diisi -->
                                @if($ev['missing_kk_warning'])
                                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2 text-[11px] text-amber-900">
                                        No. KK konsumen ini belum tercatat di Master Konsumen, sehingga perhitungan sementara hanya memeriksa histori transaksi atas nama yang bersangkutan.
                                    </div>
                                @endif

                                <!-- Info Terpakai Anggota Keluarga Lain -->
                                @if($ev['used_by_other_family'] && ! empty($ev['other_member_names']))
                                    <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 px-3.5 py-2 text-[11px] text-indigo-900">
                                        Kuota KK periode ini juga telah digunakan oleh anggota keluarga lain: <strong>{{ implode(', ', $ev['other_member_names']) }}</strong>.
                                    </div>
                                @endif

                                <!-- Alasan Ditolak -->
                                @if(! empty($ev['blocked_reasons']))
                                    <ul class="list-disc pl-4 space-y-0.5 text-[11px] font-semibold text-rose-700">
                                        @foreach($ev['blocked_reasons'] as $reason)
                                            <li>{{ $reason }}</li>
                                        @endforeach
                                    </ul>
                                @endif

                                <!-- Terakhir Beli WIB -->
                                <div class="pt-2 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-600">
                                    <span>Terakhir beli:</span>
                                    @if($ev['last_purchased_at'])
                                        <span class="font-bold text-slate-900 text-right">
                                            {{ $ev['last_purchased_at'] }} ({{ $ev['last_qty_formatted'] }} {{ $ev['unit_label'] }})
                                            @if($ev['last_by_other'] && $ev['last_buyer_name'])
                                                <span class="text-indigo-700">&middot; {{ $ev['last_buyer_name'] }}</span>
                                            @endif
                                        </span>
                                    @else
                                        <span class="text-slate-400">Belum pernah tercatat</span>
                                    @endif
                                </div>

                                <!-- Pengingat Web Eksternal (Hanya Tampilan) -->
                                @if(! empty($ev['external_notice']) || ! empty($ev['external_url']))
                                    <div class="rounded-xl border border-amber-200 bg-amber-50/80 px-3.5 py-2.5 text-[11px] text-amber-950 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                        <span>{{ $ev['external_notice'] ?: 'Lakukan pengecekan tambahan pada portal eksternal resmi.' }}</span>
                                        @if(! empty($ev['external_url']))
                                            <a href="{{ $ev['external_url'] }}" target="_blank" rel="noopener noreferrer"
                                               class="inline-flex items-center px-2.5 py-1 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold shrink-0 transition">
                                                Buka Portal ↗
                                            </a>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Aksi Tunggal Read-Only: Riwayat -->
                        <div class="px-5 py-3 bg-slate-50 border-t border-slate-100 flex justify-end">
                            <button
                                type="button"
                                @click="openHistory(@js($ev['history_url']), 1)"
                                class="inline-flex items-center justify-center min-h-[36px] px-4 py-1.5 rounded-xl border border-slate-300 bg-white hover:border-[#134E5E] hover:text-[#134E5E] text-slate-700 text-xs font-bold cursor-pointer transition"
                            >
                                Riwayat
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center space-y-2">
                <p class="text-sm font-bold text-slate-700">Belum ada aturan komoditas subsidi aktif</p>
                <p class="text-xs text-slate-500">Tambahkan komoditas subsidi non-pupuk melalui menu Pengaturan Aturan Kuota Subsidi.</p>
            </div>
        @endif
    @elseif($customers === null)
        <!-- Empty State Awal -->
        <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center space-y-1.5">
            <p class="text-sm font-bold text-slate-800">Siap Mengecek Kuota</p>
            <p class="text-xs text-slate-500">Ketik nama konsumen, 16 digit NIK, atau 16 digit No. KK pada kotak pencarian di atas untuk melihat status seluruh komoditas subsidi sekaligus.</p>
        </div>
    @endif
    </div>

    <!-- Modal Riwayat Pembelian (Read-Only + Paginasi AJAX) -->
    <div
        x-show="historyOpen"
        x-cloak
        class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4"
        @keydown.escape.window="historyOpen = false"
    >
        <div @click.outside="historyOpen = false" class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-3xl max-h-[85vh] flex flex-col overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-extrabold text-[#134E5E]" x-text="'Riwayat: ' + (historyMeta.rule.name || '')"></h3>
                    <p class="text-xs text-slate-600 mt-0.5">
                        <span x-text="historyMeta.customer.name || ''"></span>
                        &middot; Acuan: <strong x-text="historyMeta.rule.scope_label || ''"></strong>
                        &middot; Aturan: <strong x-text="historyMeta.rule.limit_summary || ''"></strong>
                    </p>
                </div>
                <button type="button" @click="historyOpen = false" aria-label="Tutup riwayat" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-500 font-bold cursor-pointer">✕</button>
            </div>

            <div class="p-5 overflow-y-auto flex-1 space-y-3 text-xs">
                <div x-show="historyLoading" class="py-10 text-center text-slate-500 font-semibold">Memuat riwayat transaksi...</div>
                <div x-show="!historyLoading && historyError" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-rose-700 font-semibold" x-text="historyError"></div>

                <div x-show="!historyLoading && !historyError && historyItems.length === 0" class="py-10 text-center text-slate-500 border border-dashed border-slate-200 rounded-xl">
                    Belum ada transaksi pembelian tercatat untuk komoditas ini.
                </div>

                <div x-show="!historyLoading && !historyError && historyItems.length > 0" class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-3 py-2.5 text-left">Waktu (WIB)</th>
                                <th class="px-3 py-2.5 text-left">No. Nota</th>
                                <th class="px-3 py-2.5 text-left">Pembeli</th>
                                <th class="px-3 py-2.5 text-right">Jumlah</th>
                                <th class="px-3 py-2.5 text-left">Acuan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="row in historyItems" :key="row.id">
                                <tr>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-slate-700" x-text="row.tanggal_wib"></td>
                                    <td class="px-3 py-2.5 font-mono text-[11px] text-slate-700" x-text="row.no_nota"></td>
                                    <td class="px-3 py-2.5">
                                        <div class="font-bold text-slate-900">
                                            <span x-text="row.buyer_name"></span>
                                            <span x-show="row.is_other_member" class="ml-1 px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-800 text-[10px] font-bold">Anggota KK</span>
                                        </div>
                                        <div class="text-[10px] font-mono text-slate-500" x-text="'NIK: ' + row.buyer_nik_masked"></div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-extrabold text-[#134E5E] whitespace-nowrap" x-text="row.qty + ' ' + row.unit"></td>
                                    <td class="px-3 py-2.5 text-slate-600" x-text="row.scope_label"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <div x-show="!historyLoading && historyMeta.pagination.total > 0" class="px-5 py-3 border-t border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="text-slate-600">
                    Menampilkan <strong x-text="historyMeta.pagination.from || 0"></strong>–<strong x-text="historyMeta.pagination.to || 0"></strong> dari <strong x-text="historyMeta.pagination.total || 0"></strong> transaksi
                </div>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        :disabled="(historyMeta.pagination.current_page || 1) <= 1"
                        @click="openHistory(historyUrlBase, (historyMeta.pagination.current_page || 1) - 1)"
                        class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white disabled:opacity-40 font-bold text-slate-700 cursor-pointer"
                    >
                        &larr; Sebelumnya
                    </button>
                    <span class="px-2 font-semibold text-slate-600" x-text="'Hal ' + (historyMeta.pagination.current_page || 1) + ' / ' + (historyMeta.pagination.last_page || 1)"></span>
                    <button
                        type="button"
                        :disabled="(historyMeta.pagination.current_page || 1) >= (historyMeta.pagination.last_page || 1)"
                        @click="openHistory(historyUrlBase, (historyMeta.pagination.current_page || 1) + 1)"
                        class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white disabled:opacity-40 font-bold text-slate-700 cursor-pointer"
                    >
                        Berikutnya &rarr;
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
