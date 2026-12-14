@php
    $canCreateRef = kdkmp_can('umkm', 'can_create');
    $canEditRef = kdkmp_can('umkm', 'can_edit');
    $canDeleteRef = kdkmp_can('umkm', 'can_delete');

    $refGroups = [
        [
            'type' => 'classifications',
            'title' => 'Klasifikasi / Sektor Usaha',
            'subtitle' => 'Pengelompokan sektor usaha UMKM desa (Kuliner, Herbal, Kriya, Jasa, dll.)',
            'items' => $classifications,
            'accent' => 'bg-emerald-50 border-emerald-200 text-[#134E5E]',
            'placeholder' => 'Contoh: Perikanan & Olahan Laut',
        ],
        [
            'type' => 'partnership_types',
            'title' => 'Jenis Kemitraan KDKMP',
            'subtitle' => 'Pola kemitraan antara pelaku UMKM dengan koperasi & gerai KDKMP',
            'items' => $partnershipTypes,
            'accent' => 'bg-sky-50 border-sky-200 text-sky-900',
            'placeholder' => 'Contoh: Mitra Reseller Produk KDKMP',
        ],
        [
            'type' => 'challenges',
            'title' => 'Kategori Kendala / Pembinaan',
            'subtitle' => 'Identifikasi kebutuhan pendampingan usaha, izin, kemasan, maupun modal',
            'items' => $challenges,
            'accent' => 'bg-amber-50 border-amber-200 text-amber-900',
            'placeholder' => 'Contoh: Digital Marketing & Foto Produk',
        ],
    ];
@endphp

<div x-data="kdkmpUmkmRefPage()" class="space-y-5">
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Kelola Master Klasifikasi &amp; Referensi UMKM</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Daftar referensi ini dipertahankan otomatis saat Reset Data Koperasi Baru (seperti Master Kategori Barang) agar koperasi baru tidak perlu mengisi ulang dari awal.
            </p>
        </div>
        <a href="{{ route('umkm.index', ['tab' => 'data']) }}"
           class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 shrink-0 transition">
            &larr; Kembali ke Data UMKM
        </a>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        @foreach($refGroups as $grp)
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col overflow-hidden">
                <div class="p-4 border-b border-slate-100 {{ $grp['accent'] }}">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-extrabold">{{ $grp['title'] }}</h2>
                        <span class="px-2 py-0.5 rounded-full bg-white/80 text-[11px] font-bold">
                            {{ $grp['items']->count() }} Item
                        </span>
                    </div>
                    <p class="text-[11px] opacity-80 mt-0.5">{{ $grp['subtitle'] }}</p>
                </div>

                @if($canCreateRef)
                    <form method="POST" action="{{ route('umkm.referensi.store', ['type' => $grp['type']]) }}" class="p-4 border-b border-slate-100 bg-slate-50/60 space-y-2">
                        @csrf
                        <input type="text" name="name" required placeholder="{{ $grp['placeholder'] }}"
                               class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                        <div class="flex gap-2">
                            <input type="text" name="description" placeholder="Keterangan singkat (opsional)"
                                   class="flex-1 rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs">
                            <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer shrink-0">
                                + Tambah
                            </button>
                        </div>
                    </form>
                @endif

                <div class="divide-y divide-slate-100 flex-1">
                    @forelse($grp['items'] as $item)
                        <div class="p-3.5 hover:bg-slate-50/70 flex items-start justify-between gap-2.5">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-xs font-bold text-slate-800">{{ $item->name }}</span>
                                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold {{ $item->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $item->is_active ? 'Aktif' : 'Non-Aktif' }}
                                    </span>
                                    <span class="px-1.5 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-semibold">
                                        {{ (int) ($item->umkms_count ?? 0) }} UMKM
                                    </span>
                                </div>
                                @if($item->description)
                                    <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">{{ $item->description }}</p>
                                @endif
                            </div>

                            <div class="flex items-center gap-1 shrink-0">
                                @if($canEditRef)
                                    @php
                                        $editRefPayload = [
                                            'id' => $item->id,
                                            'name' => $item->name,
                                            'description' => $item->description,
                                            'is_active' => (bool) $item->is_active,
                                        ];
                                    @endphp
                                    <button
                                        type="button"
                                        @click="openEditRef({{ \Illuminate\Support\Js::from($grp['type']) }}, {{ \Illuminate\Support\Js::from($grp['title']) }}, {{ \Illuminate\Support\Js::from($editRefPayload) }})"
                                        title="Edit Referensi"
                                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer"
                                    >
                                        <x-action-icon name="edit" />
                                    </button>
                                @endif

                                @if($canDeleteRef)
                                    <form method="POST" action="{{ route('umkm.referensi.destroy', ['type' => $grp['type'], 'id' => $item->id]) }}"
                                          @submit.prevent="confirmDeleteRef($el, {{ \Illuminate\Support\Js::from($item->name) }})">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="Hapus Referensi"
                                                class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 cursor-pointer">
                                            <x-action-icon name="delete" />
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-6 text-center text-xs text-slate-400">Belum ada item referensi.</div>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>

    <!-- Modal Edit Referensi -->
    <div x-show="editRefOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4" @keydown.escape.window="editRefOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden" @click.away="editRefOpen = false">
            <div class="px-5 py-3.5 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-extrabold text-[#134E5E]">Edit Item Referensi</h3>
                    <p class="text-[11px] text-slate-500" x-text="editRefTitle"></p>
                </div>
                <button type="button" @click="editRefOpen = false" class="p-1.5 rounded-lg hover:bg-slate-200 text-slate-500 cursor-pointer">&times;</button>
            </div>
            <form method="POST" :action="editRefAction()" class="p-5 space-y-3.5 text-xs">
                @csrf
                @method('PUT')
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Referensi <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" x-model="editRefName" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Keterangan (Opsional)</label>
                    <textarea name="description" x-model="editRefDescription" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></textarea>
                </div>
                <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                    <input type="checkbox" name="is_active" value="1" x-model="editRefActive" class="rounded border-slate-300 text-[#134E5E]">
                    <span class="font-semibold text-slate-700">Aktif (tampil di pilihan form UMKM)</span>
                </label>
                <div class="pt-2 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="editRefOpen = false" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-xs font-bold text-slate-700 cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
window.kdkmpUmkmRefPage = function () {
    return {
        editRefOpen: false,
        editRefType: '',
        editRefTitle: '',
        editRefId: null,
        editRefName: '',
        editRefDescription: '',
        editRefActive: true,
        openEditRef(type, title, item) {
            this.editRefType = type;
            this.editRefTitle = title;
            this.editRefId = item.id;
            this.editRefName = item.name || '';
            this.editRefDescription = item.description || '';
            this.editRefActive = Boolean(item.is_active);
            this.editRefOpen = true;
        },
        editRefAction() {
            return '{{ url('/umkm/referensi') }}/' + this.editRefType + '/' + this.editRefId;
        },
        confirmDeleteRef(formEl, label) {
            if (window.Swal) {
                window.Swal.fire({
                    title: 'Hapus Referensi?',
                    text: 'Data referensi "' + label + '" akan dihapus permanen jika belum dipakai UMKM.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Hapus',
                    cancelButtonText: 'Batal',
                }).then((r) => {
                    if (r.isConfirmed) formEl.submit();
                });
            } else if (confirm('Hapus referensi "' + label + '"?')) {
                formEl.submit();
            }
        }
    };
};
</script>
@endpush
