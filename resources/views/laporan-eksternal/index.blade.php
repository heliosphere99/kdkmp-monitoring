@extends('layouts.app')
@section('title', 'Laporan Eksternal')

@section('content')
<div
    data-kdkmp-partial-zone="laporan-eksternal"
    x-data="{
        modalOpen: {{ $errors->any() ? 'true' : 'false' }},
        detailOpen: false,
        detailData: null,
        editMode: false,
        actionUrl: '{{ route('laporan-eksternal.store') }}',
        form: {
            judul: @js(old('judul', '')),
            url: @js(old('url', '')),
            kategori: @js(old('kategori', 'Lainnya')),
            deskripsi: @js(old('deskripsi', '')),
            pic_nama: @js(old('pic_nama', '')),
            pic_wa: @js(old('pic_wa', '')),
            urutan: @js(old('urutan', 0)),
        },
        openAdd() {
            this.editMode = false;
            this.actionUrl = '{{ route('laporan-eksternal.store') }}';
            this.form = {
                judul: '',
                url: '',
                kategori: 'Lainnya',
                deskripsi: '',
                pic_nama: '',
                pic_wa: '',
                urutan: 0,
            };
            this.modalOpen = true;
        },
        openDetail(item) {
            this.detailData = item;
            this.detailOpen = true;
        },
        openEdit(item) {
            this.detailOpen = false;
            this.editMode = true;
            this.actionUrl = item.update_url;
            this.form = {
                judul: item.judul || '',
                url: item.url || '',
                kategori: item.kategori || 'Lainnya',
                deskripsi: item.deskripsi || '',
                pic_nama: item.pic_nama || '',
                pic_wa: item.pic_wa || '',
                urutan: item.urutan ?? 0,
            };
            this.modalOpen = true;
        },
        copyUrl(url) {
            if (navigator.clipboard && url) {
                navigator.clipboard.writeText(url).then(() => {
                    if (window.showToast) window.showToast('success', 'Link berhasil disalin!');
                }).catch(() => {});
            }
        }
    }"
    class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-5"
>
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-slate-100">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-lg font-extrabold text-slate-800">Daftar Link Laporan &amp; Aplikasi Eksternal</h1>
                <span class="px-2.5 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[11px] font-bold">
                    {{ $totalAll }} Tautan Aktif
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">
                Akses cepat portal resmi &amp; Google Sheet laporan eksternal (iPubers Pupuk, Pertamina Gas Subsidi, Laporan Agrinas, Kodim, dan instansi terkait) beserta kontak PIC.
            </p>
        </div>

        @if(kdkmp_can('laporan_eksternal', 'can_create'))
            <button
                type="button"
                @click="openAdd()"
                class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-extrabold shadow-xs transition cursor-pointer flex-shrink-0"
            >
                <span>+ Tambah Link Laporan</span>
            </button>
        @endif
    </div>

    <!-- Filter & Search -->
    <form method="GET" action="{{ route('laporan-eksternal.index') }}" class="flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[220px]">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Laporan / Link / PIC</label>
            <input
                type="text"
                name="q"
                value="{{ request('q') }}"
                placeholder="Cari judul (iPubers, Pertamina, Agrinas, Kodim), link, atau nama PIC..."
                class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs"
            >
        </div>
        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Kategori</label>
            <select name="kategori" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                <option value="">Semua Kategori</option>
                @foreach($categories as $kat)
                    <option value="{{ $kat }}" @selected(request('kategori') === $kat)>{{ $kat }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Filter</button>
        @if(request('q') || request('kategori'))
            <a href="{{ route('laporan-eksternal.index') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
        @endif
    </form>

    <!-- Tabel Daftar Laporan Eksternal -->
    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <th class="px-3 py-3 text-center w-12">No</th>
                    <x-sort-th column="judul" label="Judul Laporan" />
                    <th class="px-3.5 py-3 text-left">Link Laporan / Website</th>
                    <x-sort-th column="pic_nama" label="PIC & No. WA PIC (Opsional)" />
                    <th class="px-3.5 py-3 text-center w-36">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($reports as $idx => $rep)
                    @php
                        $payload = [
                            'id' => $rep->id,
                            'judul' => $rep->judul,
                            'url' => $rep->url,
                            'kategori' => $rep->kategori ?: 'Lainnya',
                            'deskripsi' => $rep->deskripsi ?: '',
                            'pic_nama' => $rep->pic_nama ?: '',
                            'pic_wa' => $rep->pic_wa ?: '',
                            'wa_url' => $rep->wa_url,
                            'urutan' => (int) $rep->urutan,
                            'creator_name' => $rep->creator?->name ?? 'Sistem',
                            'updated_at_fmt' => format_tanggal_id($rep->updated_at, true),
                            'update_url' => route('laporan-eksternal.update', $rep),
                        ];
                    @endphp
                    <tr class="hover:bg-slate-50/70 align-middle">
                        <td class="px-3 py-3 text-center font-semibold text-slate-500">
                            {{ $reports->firstItem() + $idx }}
                        </td>
                        <td class="px-3.5 py-3">
                            <div class="font-bold text-slate-800">{{ $rep->judul }}</div>
                            @if($rep->kategori)
                                <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-[#134E5E] border border-teal-100">
                                    {{ $rep->kategori }}
                                </span>
                            @endif
                        </td>
                        <td class="px-3.5 py-3">
                            <div class="flex items-center gap-1.5">
                                <a
                                    href="{{ $rep->url }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-mono text-[11px] text-[#134E5E] hover:underline truncate block max-w-[300px]"
                                    title="{{ $rep->url }}"
                                >
                                    {{ $rep->url }}
                                </a>
                                <button
                                    type="button"
                                    @click='copyUrl(@json($rep->url))'
                                    title="Salin Link"
                                    class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-slate-600 text-[10px] font-semibold flex-shrink-0 cursor-pointer"
                                >
                                    Salin
                                </button>
                            </div>
                        </td>
                        <td class="px-3.5 py-3 whitespace-nowrap">
                            @if($rep->pic_nama || $rep->pic_wa)
                                <div class="font-semibold text-slate-800">{{ $rep->pic_nama ?: 'Tanpa Nama PIC' }}</div>
                                @if($rep->pic_wa)
                                    <a
                                        href="{{ $rep->wa_url }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1 mt-0.5 px-2 py-0.5 rounded-full bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[10px] font-bold"
                                    >
                                        <span>💬 {{ $rep->pic_wa }}</span>
                                    </a>
                                @endif
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                        <td class="px-3.5 py-3 text-center whitespace-nowrap">
                            <div class="inline-flex items-center justify-center gap-1.5">
                                <a
                                    href="{{ $rep->url }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="Buka Link Laporan"
                                    aria-label="Buka Link Laporan"
                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#16A34A] hover:bg-emerald-700 text-white transition"
                                >
                                    <x-action-icon name="external" />
                                </a>
                                <button
                                    type="button"
                                    @click='openDetail(@json($payload))'
                                    title="Detail &amp; Deskripsi"
                                    aria-label="Detail"
                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"
                                >
                                    <x-action-icon name="detail" />
                                </button>
                                @if(kdkmp_can('laporan_eksternal', 'can_edit'))
                                    <button
                                        type="button"
                                        @click='openEdit(@json($payload))'
                                        title="Edit Laporan Eksternal"
                                        aria-label="Edit"
                                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition cursor-pointer"
                                    >
                                        <x-action-icon name="edit" />
                                    </button>
                                @endif
                                @if(kdkmp_can('laporan_eksternal', 'can_delete'))
                                    <form
                                        action="{{ route('laporan-eksternal.destroy', $rep) }}"
                                        method="POST"
                                        onsubmit="return confirm('Hapus link laporan eksternal ini?')"
                                        class="inline"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            title="Hapus Laporan Eksternal"
                                            aria-label="Hapus"
                                            class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"
                                        >
                                            <x-action-icon name="delete" />
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-slate-400">
                            Belum ada daftar link laporan eksternal pada filter yang dipilih.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $reports->links('vendor.pagination.simkopdes') }}

    <!-- Modal Detail Informasi Lengkap & Deskripsi -->
    <div
        x-show="detailOpen"
        x-cloak
        @keydown.escape.window="detailOpen = false"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs"
    >
        <div
            @click.outside="detailOpen = false"
            class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-xl overflow-hidden"
        >
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                <div>
                    <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="detailData?.judul || 'Detail Laporan Eksternal'"></h3>
                    <div class="flex items-center gap-2 mt-1 text-[11px] text-slate-500">
                        <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] font-bold" x-text="detailData?.kategori || '-'"></span>
                        <span>Diperbarui: <strong x-text="detailData?.updated_at_fmt || '-'"></strong></span>
                    </div>
                </div>
                <button type="button" @click="detailOpen = false" class="w-8 h-8 rounded-xl hover:bg-slate-200 text-slate-500 font-bold text-lg leading-none cursor-pointer">&times;</button>
            </div>

            <div class="p-5 space-y-4 text-xs">
                <!-- Link Website / GSheet -->
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wide">Link Laporan / Website</div>
                    <div class="flex items-center justify-between gap-2">
                        <a
                            :href="detailData?.url || '#'"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-mono text-xs text-[#134E5E] font-bold hover:underline break-all"
                            x-text="detailData?.url || '-'"
                        ></a>
                        <button
                            type="button"
                            @click="copyUrl(detailData?.url)"
                            class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-[11px] font-bold text-slate-700 flex-shrink-0 cursor-pointer"
                        >
                            Salin Link
                        </button>
                    </div>
                </div>

                <!-- Deskripsi Lengkap -->
                <div class="p-3.5 rounded-xl bg-white border border-slate-200 space-y-1.5">
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wide">Deskripsi &amp; Keterangan Penggunaan</div>
                    <div class="text-slate-700 leading-relaxed whitespace-pre-line" x-text="detailData?.deskripsi || 'Tidak ada deskripsi tambahan.'"></div>
                </div>

                <!-- PIC & Metadata -->
                <div class="grid sm:grid-cols-2 gap-3">
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                        <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wide">Penanggung Jawab (PIC)</div>
                        <div class="font-bold text-slate-800" x-text="detailData?.pic_nama || '-'"></div>
                        <template x-if="detailData?.wa_url">
                            <a
                                :href="detailData.wa_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1 mt-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold transition"
                            >
                                <span>💬 Chat WA:</span>
                                <span x-text="detailData.pic_wa"></span>
                            </a>
                        </template>
                    </div>
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                        <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wide">Informasi Sistem</div>
                        <div class="text-slate-600">Dibuat oleh: <strong class="text-slate-800" x-text="detailData?.creator_name || 'Sistem'"></strong></div>
                        <div class="text-slate-600">Urutan tampil: <strong class="text-slate-800" x-text="detailData?.urutan ?? 0"></strong></div>
                    </div>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50 flex flex-wrap items-center justify-between gap-2 text-xs">
                <a
                    :href="detailData?.url || '#'"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white font-extrabold transition"
                >
                    <x-action-icon name="external" />
                    <span>Buka Link</span>
                </a>
                <div class="flex items-center gap-2">
                    @if(kdkmp_can('laporan_eksternal', 'can_edit'))
                        <button type="button" @click="openEdit(detailData)" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer">
                            Edit
                        </button>
                    @endif
                    <button type="button" @click="detailOpen = false" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold cursor-pointer">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit Link Laporan Eksternal -->
    <div
        x-show="modalOpen"
        x-cloak
        @keydown.escape.window="modalOpen = false"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs"
    >
        <div
            @click.outside="modalOpen = false"
            class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-xl overflow-hidden"
        >
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit Link Laporan Eksternal' : 'Tambah Link Laporan Eksternal Baru'"></h3>
                <button type="button" @click="modalOpen = false" class="w-8 h-8 rounded-xl hover:bg-slate-200 text-slate-500 font-bold text-lg leading-none cursor-pointer">&times;</button>
            </div>

            <form :action="actionUrl" method="POST" class="p-5 space-y-4 text-xs">
                @csrf
                <template x-if="editMode">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Judul Laporan / Aplikasi *</label>
                    <input
                        type="text"
                        name="judul"
                        x-model="form.judul"
                        required
                        placeholder="Misal: Aplikasi iPubers Pupuk / GSheet Laporan Kodim"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"
                    >
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Link Laporan / Website *</label>
                        <input
                            type="url"
                            name="url"
                            x-model="form.url"
                            required
                            placeholder="https://docs.google.com/spreadsheets/d/..."
                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono"
                        >
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Kategori</label>
                        <select name="kategori" x-model="form.kategori" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                            @foreach($categories as $kat)
                                <option value="{{ $kat }}">{{ $kat }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Deskripsi</label>
                    <textarea
                        name="deskripsi"
                        x-model="form.deskripsi"
                        rows="3"
                        placeholder="Jelaskan kegunaan link ini (mis. untuk pelaporan gas subsidi Pertamina, pembelian pupuk, atau laporan Agrinas/Kodim)..."
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"
                    ></textarea>
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nama PIC (Opsional)</label>
                        <input
                            type="text"
                            name="pic_nama"
                            x-model="form.pic_nama"
                            placeholder="Misal: Pak Budi (Kodim)"
                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"
                        >
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">No. WA PIC (Opsional)</label>
                        <input
                            type="text"
                            name="pic_wa"
                            x-model="form.pic_wa"
                            placeholder="081234567890"
                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"
                        >
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Urutan Tampil</label>
                        <input
                            type="number"
                            name="urutan"
                            x-model="form.urutan"
                            min="0"
                            max="9999"
                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs text-center"
                        >
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="modalOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-extrabold cursor-pointer">
                        <span x-text="editMode ? 'Simpan Perubahan' : 'Simpan Link Laporan'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
