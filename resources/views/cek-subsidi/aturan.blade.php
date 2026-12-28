@extends('layouts.app')
@section('title', 'Aturan Kuota Komoditas Subsidi')

@section('content')
<div
    class="space-y-5"
    x-data="{
        modalOpen: false,
        editMode: false,
        productError: '',
        productOptions: @js($productOptions),
        actionUrl: @js(route('cek-subsidi.rules.store')),
        form: {
            product_id: '',
            product_label: '',
            nama_label: '',
            satuan_label: '',
            scope_mode: 'nik',
            limit_primary_qty: 1,
            limit_primary_period: 'harian',
            limit_secondary_qty: '',
            limit_secondary_period: '',
            external_notice: '',
            external_url: '',
            sort_order: 0,
            is_active: true,
        },
        openCreate() {
            this.editMode = false;
            this.productError = '';
            this.actionUrl = @js(route('cek-subsidi.rules.store'));
            this.form = {
                product_id: '',
                product_label: '',
                nama_label: '',
                satuan_label: '',
                scope_mode: 'nik',
                limit_primary_qty: 1,
                limit_primary_period: 'harian',
                limit_secondary_qty: '',
                limit_secondary_period: '',
                external_notice: '',
                external_url: '',
                sort_order: 0,
                is_active: true,
            };
            this.modalOpen = true;
        },
        openEdit(row, url) {
            this.editMode = true;
            this.productError = '';
            this.actionUrl = url;
            const pid = String(row.product_id || '');
            const matched = this.productOptions.find(opt => String(opt.code) === pid);
            this.form = {
                product_id: pid,
                product_label: matched ? matched.name : (row.product_label || ''),
                nama_label: row.nama_label || '',
                satuan_label: row.satuan_label || '',
                scope_mode: row.scope_mode || 'nik',
                limit_primary_qty: row.limit_primary_qty ?? '',
                limit_primary_period: row.limit_primary_period || 'harian',
                limit_secondary_qty: row.limit_secondary_qty ?? '',
                limit_secondary_period: row.limit_secondary_period || '',
                external_notice: row.external_notice || '',
                external_url: row.external_url || '',
                sort_order: row.sort_order ?? 0,
                is_active: Boolean(row.is_active),
            };
            this.modalOpen = true;
        },
        validateBeforeSubmit(event) {
            if (!this.form.product_id) {
                event.preventDefault();
                this.productError = 'Pilih produk komoditas subsidi terlebih dahulu.';
                return false;
            }
            this.productError = '';
            return true;
        }
    }"
>
    <!-- Header -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full bg-amber-50 border border-amber-200 text-amber-900 text-[11px] font-bold">
                    Khusus Manajer &amp; Asisten Manajer
                </span>
                <span class="px-2.5 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-slate-600 text-[11px] font-semibold">
                    Khusus Barang Subsidi &middot; Non-Pupuk
                </span>
            </div>
            <h1 class="text-xl font-extrabold text-[#134E5E]">Master Aturan Kuota Komoditas Subsidi</h1>
            <p class="text-xs text-slate-600">Kelola batas kuota, periode reset (1 atau 2 lapis), acuan (<code>NIK</code>, <code>KK</code>, atau <code>NIK + KK</code>), serta catatan pengingat web eksternal. Hanya produk berstatus <strong>Subsidi</strong> (non-pupuk) yang dapat dipilih.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('cek-subsidi.index') }}" class="px-4 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition">
                &larr; Kembali ke Cek Kuota
            </a>
            <button type="button" @click="openCreate()" class="px-4 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-extrabold cursor-pointer transition">
                + Tambah Aturan
            </button>
        </div>
    </div>

    @if($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3.5 text-xs text-rose-800 space-y-1">
            <div class="font-extrabold">Gagal menyimpan aturan kuota:</div>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Tabel Daftar Aturan -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-left">Komoditas / Produk</th>
                        <th class="px-4 py-3 text-center">Acuan</th>
                        <th class="px-4 py-3 text-left">Batas &amp; Periode</th>
                        <th class="px-4 py-3 text-left">Pengingat Web Eksternal</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-2.5 py-3 text-center w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($rules as $rule)
                        @php
                            $unitKode = $rule->product?->unit?->kode ?? 'Unit';
                            $rowPayload = [
                                'product_id' => $rule->product_id,
                                'product_label' => $rule->product
                                    ? "{$rule->product->nama} — {$rule->product->sku} ({$unitKode})"
                                    : '',
                                'nama_label' => $rule->nama_label,
                                'satuan_label' => $rule->satuan_label,
                                'scope_mode' => $rule->scope_mode,
                                'limit_primary_qty' => $rule->limit_primary_qty !== null ? (float) $rule->limit_primary_qty : '',
                                'limit_primary_period' => $rule->limit_primary_period,
                                'limit_secondary_qty' => $rule->limit_secondary_qty !== null ? (float) $rule->limit_secondary_qty : '',
                                'limit_secondary_period' => $rule->limit_secondary_period,
                                'external_notice' => $rule->external_notice,
                                'external_url' => $rule->external_url,
                                'sort_order' => $rule->sort_order,
                                'is_active' => (bool) $rule->is_active,
                            ];
                            $scopeCls = match ($rule->scope_mode) {
                                'kk' => 'bg-indigo-100 text-indigo-800',
                                'kombinasi' => 'bg-amber-100 text-amber-900',
                                default => 'bg-sky-100 text-sky-800',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $rule->display_name }}</div>
                                <div class="text-[10.5px] text-slate-500 font-mono">
                                    SKU: {{ $rule->product?->sku ?? '-' }} &middot; Satuan: {{ $rule->display_unit }}
                                </div>
                                @php
                                    $prodWarnReason = null;
                                    if (! $rule->product) {
                                        $prodWarnReason = 'Produk tidak ditemukan';
                                    } elseif ($rule->product->is_pupuk_subsidi) {
                                        $prodWarnReason = 'Produk berubah ke Pupuk — tidak tampil di Cek Kuota';
                                    } elseif (! $rule->product->is_subsidi) {
                                        $prodWarnReason = 'Produk Non-Subsidi — tidak tampil di Cek Kuota';
                                    } elseif (! $rule->product->is_active) {
                                        $prodWarnReason = 'Produk Nonaktif — tidak tampil di Cek Kuota';
                                    }
                                @endphp
                                @if($prodWarnReason)
                                    <span class="mt-1 inline-flex items-center px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-amber-800 text-[10px] font-bold">
                                        ! {{ $prodWarnReason }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $scopeCls }}">{{ $rule->scope_label }}</span>
                            </td>
                            <td class="px-4 py-3 font-semibold text-slate-800">{{ $rule->limit_summary }}</td>
                            <td class="px-4 py-3 max-w-xs">
                                @if($rule->external_notice)
                                    <div class="text-slate-700">{{ $rule->external_notice }}</div>
                                @endif
                                @if($rule->external_url)
                                    <a href="{{ $rule->external_url }}" target="_blank" rel="noopener noreferrer" class="text-[11px] text-[#134E5E] underline break-all">{{ $rule->external_url }}</a>
                                @endif
                                @if(! $rule->external_notice && ! $rule->external_url)
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $rule->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                    {{ $rule->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-2.5 py-3 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-1">
                                    <button
                                        type="button"
                                        @click="openEdit(@js($rowPayload), @js(route('cek-subsidi.rules.update', $rule)))"
                                        title="Edit Aturan"
                                        aria-label="Edit Aturan {{ $rule->display_name }}"
                                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"
                                    ><x-action-icon name="edit" /></button>
                                    <form method="POST" action="{{ route('cek-subsidi.rules.toggle', $rule) }}" class="inline-flex">
                                        @csrf
                                        @if($rule->is_active)
                                            <button
                                                type="submit"
                                                title="Nonaktifkan Aturan"
                                                aria-label="Nonaktifkan Aturan {{ $rule->display_name }}"
                                                class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-amber-50 hover:bg-amber-500 text-amber-700 hover:text-white border border-amber-200 transition cursor-pointer"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5.636 5.636a9 9 0 1012.728 0M12 3v9"/>
                                                </svg>
                                            </button>
                                        @else
                                            <button
                                                type="submit"
                                                title="Aktifkan Aturan"
                                                aria-label="Aktifkan Aturan {{ $rule->display_name }}"
                                                class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border border-emerald-200 transition cursor-pointer"
                                            ><x-action-icon name="check" /></button>
                                        @endif
                                    </form>
                                    <form method="POST" action="{{ route('cek-subsidi.rules.destroy', $rule) }}" data-confirm="Hapus aturan kuota ini? Histori transaksi penjualan tetap aman." class="inline-flex">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            title="Hapus Aturan"
                                            aria-label="Hapus Aturan {{ $rule->display_name }}"
                                            class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"
                                        ><x-action-icon name="delete" /></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-500">
                                Belum ada aturan kuota subsidi. Klik <strong>+ Tambah Aturan</strong> untuk menambahkan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Tambah / Edit Aturan -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4" @keydown.escape.window="modalOpen = false">
        <div @click.outside="modalOpen = false" class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-base font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit Aturan Kuota Subsidi' : 'Tambah Aturan Kuota Subsidi'"></h2>
                <button type="button" @click="modalOpen = false" class="w-8 h-8 rounded-lg hover:bg-slate-100 text-slate-500 font-bold cursor-pointer">✕</button>
            </div>

            <form method="POST" :action="actionUrl" @submit="validateBeforeSubmit($event)" class="p-5 overflow-y-auto space-y-4 text-xs">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-2 gap-3.5">
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Produk Komoditas Subsidi (Non-Pupuk) <span class="text-rose-500">*</span></label>
                        <x-select2-wilayah
                            codeModel="form.product_id"
                            nameModel="form.product_label"
                            codeInput="product_id"
                            nameInput=""
                            optionsExpr="productOptions"
                            placeholder="-- Cari & Pilih Barang Subsidi (Nama / SKU) --"
                            search-placeholder="Cari nama barang atau SKU..."
                            triggerClass="min-h-[38px] px-3 py-2 text-sm"
                            onChange="productError = ''"
                        />
                        <p x-show="productError" x-cloak x-text="productError" class="text-[11px] font-bold text-rose-600 mt-1"></p>
                        <p class="text-[10.5px] text-slate-500 mt-1">Hanya menampilkan produk aktif berstatus <strong>Subsidi</strong> (barang non-subsidi dan pupuk bersubsidi otomatis dikecualikan).</p>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Label Tampilan (Opsional)</label>
                        <input type="text" name="nama_label" x-model="form.nama_label" maxlength="120" placeholder="Kosong = ikuti nama produk" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Satuan Tampilan (Opsional)</label>
                        <input type="text" name="satuan_label" x-model="form.satuan_label" maxlength="40" placeholder="tabung / pcs / liter / kg" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Mode Acuan <span class="text-rose-500">*</span></label>
                        <select name="scope_mode" x-model="form.scope_mode" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            @foreach(\App\Models\SubsidyRule::SCOPE_MODES as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Urutan Tampil</label>
                        <input type="number" name="sort_order" x-model="form.sort_order" min="0" max="999" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-3.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Batas Lapis 1 (Qty) <span class="text-rose-500">*</span></label>
                        <input type="number" step="0.01" min="0.01" name="limit_primary_qty" x-model="form.limit_primary_qty" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Periode Lapis 1 <span class="text-rose-500">*</span></label>
                        <select name="limit_primary_period" x-model="form.limit_primary_period" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                            @foreach(\App\Models\SubsidyRule::PERIODS as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Batas Lapis 2 (Opsional)</label>
                        <input type="number" step="0.01" min="0.01" name="limit_secondary_qty" x-model="form.limit_secondary_qty" placeholder="Contoh: 4" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Periode Lapis 2 (Opsional)</label>
                        <select name="limit_secondary_period" x-model="form.limit_secondary_period" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                            <option value="">-- Tidak Ada --</option>
                            @foreach(\App\Models\SubsidyRule::PERIODS as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Catatan Pengingat Eksternal (Opsional)</label>
                        <textarea name="external_notice" x-model="form.external_notice" rows="2" maxlength="500" placeholder="mis. Pastikan kuota juga masih tersedia di web MAP/MyPertamina." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Tautan Web Eksternal (Opsional)</label>
                        <input type="url" name="external_url" x-model="form.external_url" maxlength="255" placeholder="https://..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono">
                    </div>
                </div>

                <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded border-slate-300 text-[#16A34A]">
                    <span>Aktifkan aturan ini di halaman Cek Kuota</span>
                </label>

                <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="modalOpen = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-slate-700 font-bold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white font-extrabold cursor-pointer">Simpan Aturan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
