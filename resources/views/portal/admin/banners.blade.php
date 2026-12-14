@extends('layouts.app')
@section('title', 'Banner Beranda')

@section('content')
@php
    $canCreate = kdkmp_can('portal', 'can_create');
    $canEdit = kdkmp_can('portal', 'can_edit');
    $canDelete = kdkmp_can('portal', 'can_delete');
@endphp

<div x-data="{
    modalOpen: false,
    editMode: false,
    actionUrl: '{{ route('portal.banners.store') }}',
    form: { title: '', subtitle: '', link_url: '', sort_order: {{ $banners->count() + 1 }}, status: 'draft' },
    openCreate() {
        this.editMode = false;
        this.actionUrl = '{{ route('portal.banners.store') }}';
        this.form = { title: '', subtitle: '', link_url: '', sort_order: {{ $banners->count() + 1 }}, status: 'draft' };
        this.modalOpen = true;
    },
    openEdit(item) {
        this.editMode = true;
        this.actionUrl = window.appUrl(`/portal/banner/${item.id}`);
        this.form = {
            title: item.title || '',
            subtitle: item.subtitle || '',
            link_url: item.link_url || '',
            sort_order: item.sort_order ?? 0,
            status: item.status || 'draft',
        };
        this.modalOpen = true;
    }
}" class="space-y-5">
    @include('portal.admin._header', [
        'pageTitle' => 'Banner Beranda Portal Publik',
        'pageSubtitle' => 'Banner slider disimpan di disk hosting (public/uploads/banners/) agar tampil instan di halaman depan.',
    ])

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs text-slate-600">
                Panduan Ukuran Standar: <strong class="text-[#134E5E]">1440 × 480 px (Rasio 3:1)</strong> &bull; Format JPG/PNG/WEBP &bull; Otomatis dikompres &le; 1 MB.
            </div>
            @if($canCreate)
                <button type="button" @click="openCreate()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">
                    + Tambah Banner
                </button>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-y border-slate-200 text-slate-600">
                        <th class="px-3 py-2.5 text-left w-12">Urutan</th>
                        <th class="px-3 py-2.5 text-left w-48">Pratinjau</th>
                        <th class="px-3 py-2.5 text-left">Judul &amp; Subjudul Overlay</th>
                        <th class="px-3 py-2.5 text-center w-32">Status</th>
                        <th class="px-3 py-2.5 text-right w-32">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($banners as $b)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3 py-2.5 font-mono font-bold text-slate-700">#{{ $b->sort_order }}</td>
                            <td class="px-3 py-2.5">
                                <img src="{{ asset($b->image_path) }}" alt="Banner"
                                     @click="window.openLightbox?.(@js(asset($b->image_path)), @js($b->title ?: 'Banner Beranda'))"
                                     class="h-14 w-40 object-cover rounded-lg border border-slate-200 cursor-zoom-in">
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="font-bold text-slate-900">{{ $b->title ?: '(Tanpa judul overlay)' }}</div>
                                @if($b->subtitle)<div class="text-[11px] text-slate-500">{{ $b->subtitle }}</div>@endif
                                @if($b->link_url)<div class="text-[10px] text-sky-700 truncate max-w-xs">{{ $b->link_url }}</div>@endif
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                @if($canEdit)
                                    <form action="{{ route('portal.banners.toggle', $b) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 rounded-full text-[10px] font-extrabold cursor-pointer transition {{ $b->isPublished() ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-slate-200 text-slate-700 hover:bg-slate-300' }}">
                                            {{ $b->isPublished() ? '● PUBLISHED' : '○ DRAFT' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold {{ $b->isPublished() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                        {{ strtoupper($b->status) }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                <div class="inline-flex items-center gap-1">
                                    @if($canEdit)
                                        <button type="button" @click="openEdit(@js($b))" class="w-7 h-7 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white inline-flex items-center justify-center cursor-pointer" title="Edit">
                                            <x-action-icon name="edit" />
                                        </button>
                                    @endif
                                    @if($canDelete)
                                        <form action="{{ route('portal.banners.destroy', $b) }}" method="POST" data-confirm="Hapus banner ini beserta file gambarnya dari server?">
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
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada banner beranda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Tambah/Edit Banner -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 overflow-y-auto">
        <div @click.outside="modalOpen = false" class="bg-white rounded-2xl max-w-lg w-full p-5 shadow-2xl space-y-4">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit Banner Beranda' : 'Tambah Banner Beranda'"></h3>
                <button type="button" @click="modalOpen = false" class="w-7 h-7 rounded-lg bg-slate-100 text-xs font-bold cursor-pointer">✕</button>
            </div>
            <form :action="actionUrl" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="rounded-xl bg-teal-50 border border-teal-200 px-3 py-2 text-[11px] text-[#134E5E]">
                    <strong>Panduan Ukuran:</strong> Rekomendasi <strong>1440 × 480 px (Rasio 3:1)</strong>, format JPG/PNG/WEBP, maks. 1 MB (otomatis dikompres PHP GD bila lebih besar).
                </div>

                <div>
                    <label class="block font-bold mb-1">Gambar Banner <span x-show="!editMode">*</span></label>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" :required="!editMode" class="w-full rounded-xl border border-slate-300 p-2 text-xs">
                </div>
                <div>
                    <label class="block font-bold mb-1">Judul Overlay (Opsional)</label>
                    <input type="text" name="title" x-model="form.title" placeholder="Contoh: Belanja Sembako Harga Koperasi" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold mb-1">Subjudul Overlay (Opsional)</label>
                    <input type="text" name="subtitle" x-model="form.subtitle" placeholder="Contoh: Tersedia beras, minyak goreng, pupuk & LPG resmi" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div class="col-span-2">
                        <label class="block font-bold mb-1">Tautan URL (Opsional)</label>
                        <input type="url" name="link_url" x-model="form.link_url" placeholder="https://..." class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Urutan</label>
                        <input type="number" name="sort_order" x-model="form.sort_order" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div>
                    <label class="block font-bold mb-1">Status Publikasi</label>
                    <select name="status" x-model="form.status" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="draft">Draft (Disembunyikan)</option>
                        <option value="published">Published (Tampil di Beranda)</option>
                    </select>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modalOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer">Simpan Banner</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
