@extends('layouts.app')
@section('title', 'Infografis & Promo')

@section('content')
@php
    $canCreate = kdkmp_can('portal', 'can_create');
    $canEdit = kdkmp_can('portal', 'can_edit');
    $canDelete = kdkmp_can('portal', 'can_delete');
    $cats = \App\Models\PortalInfographic::CATEGORIES;
@endphp

<div x-data="{
    modalOpen: false,
    editMode: false,
    actionUrl: '{{ route('portal.infographics.store') }}',
    form: { title: '', category: 'panduan_layanan', description: '', sort_order: {{ $items->total() + 1 }}, status: 'draft' },
    openCreate() {
        this.editMode = false;
        this.actionUrl = '{{ route('portal.infographics.store') }}';
        this.form = { title: '', category: 'panduan_layanan', description: '', sort_order: {{ $items->total() + 1 }}, status: 'draft' };
        this.modalOpen = true;
    },
    openEdit(item) {
        this.editMode = true;
        this.actionUrl = window.appUrl(`/portal/infografis/${item.id}`);
        this.form = {
            title: item.title || '',
            category: item.category || 'panduan_layanan',
            description: item.description || '',
            sort_order: item.sort_order ?? 0,
            status: item.status || 'draft',
        };
        this.modalOpen = true;
    }
}" class="space-y-5">
    @include('portal.admin._header', [
        'pageTitle' => 'Infografis & Promo Gerai',
        'pageSubtitle' => 'Poster panduan layanan (Pupuk, LPG 3 Kg) & promo gerai tersimpan di Telegram Cloud (kompres <= 1 MB).',
    ])

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-1.5 text-xs">
                <a href="{{ route('portal.infographics.index') }}" class="px-3 py-1.5 rounded-xl font-bold border {{ $category === '' ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-600 border-slate-200' }}">Semua</a>
                @foreach($cats as $k => $lbl)
                    <a href="{{ route('portal.infographics.index', ['category' => $k]) }}" class="px-3 py-1.5 rounded-xl font-bold border {{ $category === $k ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-600 border-slate-200' }}">{{ $lbl }}</a>
                @endforeach
            </div>
            @if($canCreate)
                <button type="button" @click="openCreate()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">+ Tambah Infografis / Promo</button>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-y border-slate-200 text-slate-600">
                        <th class="px-3 py-2.5 text-left w-24">Poster</th>
                        <th class="px-3 py-2.5 text-left">Judul &amp; Kategori</th>
                        <th class="px-3 py-2.5 text-left w-28">Ukuran (TG)</th>
                        <th class="px-3 py-2.5 text-center w-32">Status</th>
                        <th class="px-3 py-2.5 text-right w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($items as $item)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3 py-2.5">
                                <img src="{{ route('portal.media', $item->file_id) }}" alt="{{ $item->title }}"
                                     @click="window.openLightbox?.(@js(route('portal.media', $item->file_id)), @js($item->title))"
                                     class="h-14 w-14 object-cover rounded-lg border border-slate-200 cursor-zoom-in">
                            </td>
                            <td class="px-3 py-2.5">
                                <span class="px-2 py-0.5 rounded bg-sky-50 text-sky-800 text-[10px] font-bold">{{ $cats[$item->category] ?? $item->category }}</span>
                                <div class="font-bold text-slate-900 mt-1">{{ $item->title }}</div>
                                @if($item->description)<div class="text-[11px] text-slate-500 line-clamp-2">{{ $item->description }}</div>@endif
                            </td>
                            <td class="px-3 py-2.5 font-mono text-[11px] text-slate-600">
                                {{ app(\App\Services\StorageDiagnosticService::class)->formatBytes($item->file_size) }}
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                @if($canEdit)
                                    <form action="{{ route('portal.infographics.toggle', $item) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 rounded-full text-[10px] font-extrabold cursor-pointer {{ $item->isPublished() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                            {{ $item->isPublished() ? '● PUBLISHED' : '○ DRAFT' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold {{ $item->isPublished() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">{{ strtoupper($item->status) }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                <div class="inline-flex items-center gap-1">
                                    @if($canEdit)
                                        <button type="button" @click="openEdit(@js($item))" class="w-7 h-7 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white inline-flex items-center justify-center cursor-pointer" title="Edit">
                                            <x-action-icon name="edit" />
                                        </button>
                                    @endif
                                    @if($canDelete)
                                        <form action="{{ route('portal.infographics.destroy', $item) }}" method="POST" data-confirm="Hapus infografis ini dari portal dan Telegram Cloud?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="w-7 h-7 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white inline-flex items-center justify-center cursor-pointer" title="Hapus">
                                                <x-action-icon name="delete" />
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada infografis atau promo.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links('vendor.pagination.simkopdes') }}
    </div>

    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 overflow-y-auto">
        <div @click.outside="modalOpen = false" class="bg-white rounded-2xl max-w-lg w-full p-5 shadow-2xl space-y-4">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit Infografis / Promo' : 'Tambah Infografis / Promo'"></h3>
                <button type="button" @click="modalOpen = false" class="w-7 h-7 rounded-lg bg-slate-100 text-xs font-bold cursor-pointer">✕</button>
            </div>
            <form :action="actionUrl" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>
                <div><label class="block font-bold mb-1">Judul *</label><input type="text" name="title" x-model="form.title" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block font-bold mb-1">Kategori *</label>
                        <select name="category" x-model="form.category" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            @foreach($cats as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach
                        </select>
                    </div>
                    <div><label class="block font-bold mb-1">Urutan</label><input type="number" name="sort_order" x-model="form.sort_order" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                </div>
                <div><label class="block font-bold mb-1">Keterangan (Opsional)</label><textarea name="description" x-model="form.description" rows="2" class="w-full rounded-xl border border-slate-300 p-2.5"></textarea></div>
                <div>
                    <label class="block font-bold mb-1">Gambar Poster (Rekomendasi 1200 × 900 px / Rasio 4:3 atau 1080 × 1080 px, kompres &le; 1 MB ke Telegram Cloud) <span x-show="!editMode">*</span></label>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" :required="!editMode" class="w-full rounded-xl border border-slate-300 p-2 text-xs">
                </div>
                <div>
                    <label class="block font-bold mb-1">Status</label>
                    <select name="status" x-model="form.status" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="draft">Draft</option>
                        <option value="published">Published</option>
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modalOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
