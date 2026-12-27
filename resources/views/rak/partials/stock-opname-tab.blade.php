@php
    $canEditOpname = kdkmp_can('rak', 'can_edit');
    $canExportOpname = kdkmp_can('rak', 'can_export');
    $canViewHistory = kdkmp_can('riwayat_barang', 'can_view');
    $opnameQuery = array_filter([
        'q' => $opnameFilters['q'] ?? '',
        'rack_status' => $opnameFilters['rack_status'] ?? '',
        'rack_id' => $opnameFilters['rack_id'] ?? '',
        'kategori' => $opnameFilters['kategori'] ?? '',
    ], fn ($v) => $v !== null && $v !== '');
@endphp

<div
    data-kdkmp-ajax-root
    x-data="rackStockOpname()"
    class="space-y-4"
>
    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 text-xs">
        <div class="bg-white rounded-xl border border-slate-200/80 p-3.5 shadow-2xs">
            <div class="text-[10px] font-bold text-slate-500 uppercase">Total Produk Aktif</div>
            <div class="text-xl font-black text-[#134E5E] mt-0.5">{{ number_format($opnameStats['total_products'] ?? 0) }}</div>
            <div class="text-[10px] text-slate-400">Semua produk aktif di katalog</div>
        </div>
        <div class="bg-white rounded-xl border border-emerald-200 p-3.5 shadow-2xs">
            <div class="text-[10px] font-bold text-emerald-700 uppercase">Sudah Disusun di Rak</div>
            <div class="text-xl font-black text-emerald-700 mt-0.5">{{ number_format($opnameStats['arranged_count'] ?? 0) }}</div>
            <div class="text-[10px] text-slate-400">Memiliki lokasi rak display</div>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 bg-amber-50/30 p-3.5 shadow-2xs">
            <div class="text-[10px] font-bold text-amber-800 uppercase">Belum Disusun di Rak</div>
            <div class="text-xl font-black text-amber-700 mt-0.5">{{ number_format($opnameStats['unarranged_count'] ?? 0) }}</div>
            <div class="text-[10px] text-amber-700/80">Tetap dapat di-opname langsung</div>
        </div>
        <div class="bg-white rounded-xl border border-rose-200 p-3.5 shadow-2xs">
            <div class="text-[10px] font-bold text-rose-700 uppercase">Stok Jual &le; 0</div>
            <div class="text-xl font-black text-rose-700 mt-0.5">{{ number_format($opnameStats['zero_or_minus_count'] ?? 0) }}</div>
            <div class="text-[10px] text-slate-400">Perlu cek fisik / pengisian</div>
        </div>
    </div>

    <!-- Filter Bar & Export Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-3">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h2 class="text-sm sm:text-base font-extrabold text-[#134E5E]">Stock Opname Semua Produk Aktif</h2>
                <p class="text-[11px] text-slate-500">
                    Acuan <strong>Stok Sistem</strong> adalah <strong>Stok Jual (Etalase / POS)</strong>. Barang yang belum disusun di rak tetap muncul dan bisa langsung disesuaikan ke database.
                </p>
            </div>

            @if($canExportOpname)
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a
                        href="{{ route('rak.display.opname.print', $opnameQuery) }}"
                        data-base-url="{{ route('rak.display.opname.print') }}"
                        data-kdkmp-ajax-export-link
                        target="_blank"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition"
                    >
                        🖨️ Export PDF A4
                    </a>
                    <a
                        href="{{ route('rak.display.opname.excel', $opnameQuery) }}"
                        data-base-url="{{ route('rak.display.opname.excel') }}"
                        data-kdkmp-ajax-export-link
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-emerald-600 text-emerald-700 hover:bg-emerald-50 text-xs font-bold transition"
                    >
                        📊 Export XLSX
                    </a>
                </div>
            @endif
        </div>

        <form method="GET" action="{{ route('rak.display.index') }}" data-kdkmp-ajax-filter class="flex flex-wrap items-end gap-2.5 pt-2 border-t border-slate-100">
            <input type="hidden" name="tab" value="stock-opname">

            <div class="flex-1 min-w-[200px]">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Produk / Barcode / Rak</label>
                <input type="text" name="q" value="{{ $opnameFilters['q'] ?? '' }}" placeholder="Ketik nama barang, SKU, barcode, atau rak..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Status Penataan Rak</label>
                <select name="rack_status" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Status</option>
                    <option value="arranged" @selected(($opnameFilters['rack_status'] ?? '') === 'arranged')>Sudah Disusun di Rak</option>
                    <option value="unarranged" @selected(($opnameFilters['rack_status'] ?? '') === 'unarranged')>Belum disusun di rak</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Filter Rak</label>
                <select name="rack_id" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Rak</option>
                    @foreach($racksForFilter as $rf)
                        <option value="{{ $rf['id'] }}" @selected((int) ($opnameFilters['rack_id'] ?? 0) === (int) $rf['id'])>{{ $rf['label'] }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Kategori</label>
                <select name="kategori" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Kategori</option>
                    @foreach($opnameCategories ?? [] as $kat)
                        <option value="{{ $kat }}" @selected(($opnameFilters['kategori'] ?? '') === $kat)>{{ $kat }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Baris</label>
                <select name="per_page" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    @foreach([10, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" @selected((int) $perPage === $pp)>{{ $pp }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-1.5">
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer transition">Filter</button>
                <a href="{{ route('rak.display.index', ['tab' => 'stock-opname']) }}" data-kdkmp-ajax-reset class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-600 transition">Reset</a>
            </div>
        </form>

        <div class="relative">
            <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-start justify-center pt-14 rounded-xl bg-white/65 backdrop-blur-[1px]">
                <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                    <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                    Memuat data...
                </div>
            </div>

            <div data-kdkmp-ajax-swap="table" class="space-y-3">
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-xs text-left simkop-table">
                        <thead>
                            <tr>
                                <th class="px-3 py-3 text-center w-10">No</th>
                                <th class="px-3 py-3 min-w-[170px]">Lokasi Rak</th>
                                <th class="px-3 py-3 min-w-[220px]">Identitas &amp; Foto Barang</th>
                                <th class="px-3 py-3 min-w-[150px]">Kemasan &amp; Harga Jual</th>
                                <th class="px-3 py-3 text-right min-w-[115px]">Stok Sistem</th>
                                <th class="px-3 py-3 text-center min-w-[125px]">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded bg-amber-300 text-amber-950 font-bold text-[10px] uppercase">Stok Fisik</span>
                                </th>
                                <th class="px-3 py-3 text-center min-w-[110px]">Selisih</th>
                                <th class="px-3 py-3 text-center min-w-[165px]">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($opnameProducts as $idx => $product)
                                @php
                                    $rowNo = ($opnameProducts->firstItem() ?? 1) + $idx;
                                    $rackItems = $product->relationLoaded('rackItems') ? $product->rackItems : collect();
                                    $hasRack = $rackItems->isNotEmpty();
                                    $unitName = $product->unit?->nama ?? 'Pcs';
                                    $sysStock = (float) ($product->stok_jual ?? 0);
                                    $gudangStock = (float) ($product->stok_gudang ?? 0);
                                    $saveUrl = route('rak.display.opname.store', $product);
                                    $historyUrl = route('riwayat-barang.index', ['q' => $product->sku ?: $product->nama]);
                                @endphp
                                <tr
                                    x-init="registerSystem({{ $product->id }}, {{ $sysStock }})"
                                    :class="rowClass({{ $product->id }}, {{ $sysStock }})"
                                    class="align-top transition"
                                >
                                    <td class="px-3 py-3 text-center font-semibold text-slate-400">{{ $rowNo }}</td>
                                    <td class="px-3 py-3">
                                        @if($hasRack)
                                            <div class="space-y-1">
                                                @foreach($rackItems as $ri)
                                                    <div class="rounded-lg bg-slate-50 border border-slate-200 px-2 py-1 text-[10.5px]">
                                                        <div class="font-bold text-slate-800">{{ $ri->rack?->name ?? 'Rak' }}</div>
                                                        <div class="text-[10px] text-slate-500">Sisi {{ $ri->side }} &bull; Tkt {{ $ri->level_number }}</div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-100 border border-amber-200 text-amber-800 text-[10.5px] font-bold">
                                                Belum disusun di rak
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="flex items-start gap-2.5">
                                            @if($product->thumbnail_url)
                                                <button type="button" @click="window.openLightbox(@js($product->thumbnail_url), @js(strtoupper($product->nama)))"
                                                    class="w-11 h-11 rounded-lg border border-slate-200 overflow-hidden bg-white flex-shrink-0 cursor-zoom-in">
                                                    <img src="{{ $product->thumbnail_url }}" alt="{{ $product->nama }}" class="w-full h-full object-contain">
                                                </button>
                                            @else
                                                <div class="w-11 h-11 rounded-lg bg-slate-100 flex items-center justify-center text-slate-300 flex-shrink-0">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                                </div>
                                            @endif
                                            <div class="min-w-0">
                                                <div class="font-extrabold text-slate-800 leading-snug">{{ strtoupper((string) $product->nama) }}</div>
                                                <div class="text-[11px] font-mono text-slate-500 mt-0.5">{{ $product->barcode ?: ($product->sku ?: '-') }}</div>
                                                <div class="text-[10px] text-slate-400 mt-0.5">{{ $product->kategori_display }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="font-semibold text-slate-700">{{ $unitName }}</div>
                                        @if(!empty($product->keterangan_kemasan))
                                            <div class="text-[10px] text-slate-500">{{ $product->keterangan_kemasan }}</div>
                                        @endif
                                        <div class="font-extrabold text-[#134E5E] mt-1 whitespace-nowrap">Rp {{ number_format((float) $product->harga_jual, 0, ',', '.') }}</div>
                                    </td>
                                    <td class="px-3 py-3 text-right whitespace-nowrap">
                                        <div class="font-extrabold text-sm"
                                             :class="getSystem({{ $product->id }}, {{ $sysStock }}) <= 0 ? 'text-rose-600' : 'text-slate-800'"
                                             x-text="getSystem({{ $product->id }}, {{ $sysStock }}).toLocaleString('id-ID', { maximumFractionDigits: 2 })">
                                        </div>
                                        <div class="text-[10px] text-slate-500">{{ $unitName }}</div>
                                        <div class="text-[10px] text-slate-400 mt-0.5">Gudang: {{ number_format($gudangStock, fmod($gudangStock, 1) !== 0.0 ? 2 : 0, ',', '.') }}</div>
                                    </td>
                                    <td class="px-3 py-3 bg-amber-50/40">
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            inputmode="decimal"
                                            data-opname-input
                                            placeholder="Fisik"
                                            :value="physicalMap[{{ $product->id }}] ?? ''"
                                            @input="physicalMap[{{ $product->id }}] = $event.target.value"
                                            @keydown.enter.prevent="focusNext($event.target)"
                                            class="w-24 mx-auto block rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm font-bold text-right bg-white focus:border-[#134E5E] focus:ring-2 focus:ring-[#134E5E]/15"
                                        >
                                    </td>
                                    <td class="px-3 py-3 text-center whitespace-nowrap">
                                        <span
                                            class="inline-block px-2 py-1 rounded-lg text-[11px] font-extrabold"
                                            :class="diffClass({{ $product->id }}, {{ $sysStock }})"
                                            x-text="diffLabel({{ $product->id }}, {{ $sysStock }})"
                                        ></span>
                                    </td>
                                    <td class="px-3 py-3 text-center whitespace-nowrap">
                                        <div class="inline-flex items-center justify-center gap-1.5">
                                            @if($canEditOpname)
                                                <button
                                                    type="button"
                                                    :disabled="!hasInput({{ $product->id }}) || savingMap[{{ $product->id }}]"
                                                    @click="saveRow({{ $product->id }}, @js($product->nama), {{ $sysStock }}, @js($saveUrl))"
                                                    class="px-2.5 py-1.5 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-40 disabled:cursor-not-allowed text-white text-[11px] font-bold transition cursor-pointer"
                                                >
                                                    <span x-show="!savingMap[{{ $product->id }}]">Simpan</span>
                                                    <span x-show="savingMap[{{ $product->id }}]" x-cloak>Menyimpan...</span>
                                                </button>
                                            @endif
                                            @if($canViewHistory)
                                                <a
                                                    href="{{ $historyUrl }}"
                                                    target="_blank"
                                                    title="Lihat Riwayat Barang"
                                                    class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-bold transition"
                                                >
                                                    Riwayat
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-4 py-10 text-center text-slate-400">
                                        Tidak ada produk aktif yang sesuai dengan filter pencarian.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{ $opnameProducts->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
window.rackStockOpname = function () {
    return {
        physicalMap: {},
        savingMap: {},
        systemMap: {},
        registerSystem(pid, val) {
            const k = String(pid);
            if (this.systemMap[k] === undefined) {
                this.systemMap[k] = Number(val || 0);
            }
        },
        getSystem(pid, fallback) {
            const k = String(pid);
            return this.systemMap[k] !== undefined ? Number(this.systemMap[k]) : Number(fallback || 0);
        },
        hasInput(pid) {
            const v = this.physicalMap[String(pid)];
            return v !== undefined && v !== null && String(v).trim() !== '';
        },
        getDiff(pid, fallbackSys) {
            if (!this.hasInput(pid)) return null;
            const fis = Number(this.physicalMap[String(pid)]);
            if (Number.isNaN(fis)) return null;
            const sys = this.getSystem(pid, fallbackSys);
            return Math.round((fis - sys) * 100) / 100;
        },
        diffLabel(pid, fallbackSys) {
            const d = this.getDiff(pid, fallbackSys);
            if (d === null) return '-';
            if (Math.abs(d) < 0.0001) return '0 (Cocok)';
            const s = Math.abs(d).toLocaleString('id-ID', { maximumFractionDigits: 2 });
            return d > 0 ? '+' + s : '-' + s;
        },
        diffClass(pid, fallbackSys) {
            const d = this.getDiff(pid, fallbackSys);
            if (d === null) return 'bg-slate-100 text-slate-500';
            if (Math.abs(d) < 0.0001) return 'bg-emerald-100 text-emerald-800';
            return d > 0 ? 'bg-sky-100 text-sky-800' : 'bg-rose-100 text-rose-700';
        },
        rowClass(pid, fallbackSys) {
            const d = this.getDiff(pid, fallbackSys);
            if (d === null) return 'hover:bg-slate-50/70';
            if (Math.abs(d) < 0.0001) return 'bg-emerald-50/40';
            return 'bg-amber-50/40';
        },
        focusNext(el) {
            const inputs = Array.from(this.$root.querySelectorAll('[data-opname-input]'));
            const idx = inputs.indexOf(el);
            if (idx >= 0 && idx < inputs.length - 1) {
                inputs[idx + 1].focus();
                inputs[idx + 1].select?.();
            }
        },
        escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        },
        async saveRow(pid, name, fallbackSys, saveUrl) {
            const key = String(pid);
            if (!this.hasInput(pid)) {
                window.showToast?.('warning', 'Isi angka Stok Fisik terlebih dahulu.');
                return;
            }
            const fis = Number(this.physicalMap[key]);
            if (Number.isNaN(fis) || fis < 0) {
                window.showToast?.('error', 'Stok Fisik harus berupa angka 0 atau lebih.');
                return;
            }
            const sys = this.getSystem(pid, fallbackSys);
            const diff = Math.round((fis - sys) * 100) / 100;
            const diffText = Math.abs(diff) < 0.0001 ? '0 (Cocok)' : (diff > 0 ? '+' + diff : String(diff));

            let note = 'Penyesuaian Stock Opname Rak / Display';
            if (window.Swal) {
                const res = await Swal.fire({
                    title: 'Simpan Penyesuaian Stock Opname?',
                    html: '<div class="text-left text-xs space-y-1.5 mt-1">' +
                        '<div>Produk: <strong>' + this.escapeHtml(name) + '</strong></div>' +
                        '<div>Stok Sistem (Jual): <strong>' + sys + '</strong> &rarr; Stok Fisik: <strong class="text-[#134E5E]">' + fis + '</strong></div>' +
                        '<div>Selisih: <strong>' + this.escapeHtml(diffText) + '</strong></div>' +
                        '<div class="text-[11px] text-slate-500 pt-1">Perubahan akan langsung memperbarui <code>stok_jual</code> dan tercatat di <strong>Riwayat Barang</strong>.</div>' +
                        '</div>',
                    input: 'text',
                    inputLabel: 'Catatan / Alasan Penyesuaian (Opsional)',
                    inputValue: note,
                    inputPlaceholder: 'Misal: Hasil hitung fisik rak pagi',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Simpan',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#134E5E',
                    reverseButtons: true,
                });
                if (!res.isConfirmed) return;
                note = String(res.value || note).trim();
            }

            this.savingMap[key] = true;
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const fd = new FormData();
                fd.append('_token', csrf);
                fd.append('stok_fisik', String(fis));
                fd.append('catatan', note);

                const resp = await fetch(saveUrl, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const json = await resp.json().catch(() => null);
                if (!resp.ok || !json || !json.ok) {
                    const firstErr = json?.errors ? Object.values(json.errors)[0]?.[0] : null;
                    window.showToast?.('error', firstErr || json?.message || 'Gagal menyimpan penyesuaian stok.');
                    return;
                }

                this.systemMap[key] = Number(json.stok_jual);
                delete this.physicalMap[key];
                window.showToast?.('success', json.message || 'Stock Opname berhasil disimpan.');
            } catch (e) {
                window.showToast?.('error', 'Terjadi kesalahan jaringan saat menyimpan Stock Opname.');
            } finally {
                delete this.savingMap[key];
            }
        }
    };
};
</script>
@endpush
