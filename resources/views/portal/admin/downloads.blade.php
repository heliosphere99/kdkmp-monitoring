@extends('layouts.app')
@section('title', 'Pusat Unduhan Publik')

@section('content')
@php
    $canCreate = kdkmp_can('portal', 'can_create');
    $canEdit = kdkmp_can('portal', 'can_edit');
    $canDelete = kdkmp_can('portal', 'can_delete');
    $cats = \App\Models\PortalDownload::CATEGORIES;
@endphp

<div x-data="{
    modalOpen: false,
    editMode: false,
    actionUrl: '{{ route('portal.downloads.store') }}',
    form: { title: '', category: 'formulir', description: '', source_type: 'telegram', external_url: '', status: 'draft' },
    openCreate() {
        this.editMode = false;
        this.actionUrl = '{{ route('portal.downloads.store') }}';
        this.form = { title: '', category: 'formulir', description: '', source_type: 'telegram', external_url: '', status: 'draft' };
        this.modalOpen = true;
    },
    openEdit(item) {
        this.editMode = true;
        this.actionUrl = window.appUrl(`/portal/unduhan/${item.id}`);
        this.form = {
            title: item.title || '',
            category: item.category || 'formulir',
            description: item.description || '',
            source_type: item.source_type || 'telegram',
            external_url: item.external_url || '',
            status: item.status || 'draft',
        };
        this.modalOpen = true;
    }
}" class="space-y-5">
    @include('portal.admin._header', [
        'pageTitle' => 'Pusat Unduhan Warga & Mitra',
        'pageSubtitle' => 'Formulir UMKM, formulir anggota, & dokumen publik melalui Telegram Cloud (maks. 10 MB) atau tautan Google Drive.',
    ])

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex justify-end">
            @if($canCreate)
                <button type="button" @click="openCreate()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">+ Tambah Berkas Unduhan</button>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-y border-slate-200 text-slate-600">
                        <th class="px-3 py-2.5 text-left">Judul Dokumen</th>
                        <th class="px-3 py-2.5 text-left w-36">Sumber &amp; Berkas</th>
                        <th class="px-3 py-2.5 text-center w-24">Unduhan</th>
                        <th class="px-3 py-2.5 text-center w-32">Status</th>
                        <th class="px-3 py-2.5 text-right w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($items as $item)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3 py-2.5">
                                <span class="px-2 py-0.5 rounded bg-teal-50 text-[#134E5E] text-[10px] font-bold">{{ $cats[$item->category] ?? $item->category }}</span>
                                <div class="font-bold text-slate-900 mt-1">{{ $item->title }}</div>
                                @if($item->description)<div class="text-[11px] text-slate-500">{{ $item->description }}</div>@endif
                            </td>
                            <td class="px-3 py-2.5 text-[11px]">
                                @if($item->source_type === 'telegram')
                                    <div class="font-bold text-sky-800">Telegram Cloud</div>
                                    <div class="font-mono text-[10px] text-slate-500 truncate max-w-[170px]">{{ $item->file_name }}</div>
                                    <div class="text-[10px] text-slate-400">{{ app(\App\Services\StorageDiagnosticService::class)->formatBytes($item->file_size) }}</div>
                                @else
                                    <div class="font-bold text-amber-800">Tautan Eksternal</div>
                                    <a href="{{ $item->external_url }}" target="_blank" class="text-[10px] text-sky-700 underline truncate block max-w-[170px]">{{ $item->external_url }}</a>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-center font-mono font-bold text-slate-700">{{ number_format($item->download_count) }}</td>
                            <td class="px-3 py-2.5 text-center">
                                @if($canEdit)
                                    <form action="{{ route('portal.downloads.toggle', $item) }}" method="POST" class="inline">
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
                                        <form action="{{ route('portal.downloads.destroy', $item) }}" method="POST" data-confirm="Hapus dokumen ini?">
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
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada dokumen pusat unduhan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links('vendor.pagination.simkopdes') }}
    </div>

    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 overflow-y-auto">
        <div @click.outside="modalOpen = false" class="bg-white rounded-2xl max-w-lg w-full p-5 shadow-2xl space-y-4">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit Dokumen Unduhan' : 'Tambah Dokumen Unduhan'"></h3>
                <button type="button" @click="modalOpen = false" class="w-7 h-7 rounded-lg bg-slate-100 text-xs font-bold cursor-pointer">✕</button>
            </div>
            <form :action="actionUrl" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>
                <div><label class="block font-bold mb-1">Judul Dokumen *</label><input type="text" name="title" x-model="form.title" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div>
                    <label class="block font-bold mb-1">Kategori *</label>
                    <select name="category" x-model="form.category" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        @foreach($cats as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach
                    </select>
                </div>
                <div><label class="block font-bold mb-1">Keterangan Singkat</label><textarea name="description" x-model="form.description" rows="2" class="w-full rounded-xl border border-slate-300 p-2.5"></textarea></div>
                <div>
                    <label class="block font-bold mb-1">Sumber File *</label>
                    <select name="source_type" x-model="form.source_type" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="telegram">Upload File ke Telegram Cloud (Maks. 10 MB)</option>
                        <option value="external_url">Tautan Eksternal (Google Drive / URL Lainnya)</option>
                    </select>
                </div>
                <div x-show="form.source_type === 'telegram'">
                    <label class="block font-bold mb-1">Pilih Berkas (PDF / DOCX / XLSX / ZIP, Maks. 10 MB) <span x-show="!editMode">*</span></label>
                    <input type="file" name="file" class="w-full rounded-xl border border-slate-300 p-2 text-xs">
                </div>
                <div x-show="form.source_type === 'external_url'" x-cloak>
                    <label class="block font-bold mb-1">URL Eksternal (Google Drive, dll.) *</label>
                    <input type="url" name="external_url" x-model="form.external_url" placeholder="https://drive.google.com/..." class="w-full rounded-xl border border-slate-300 px-3 py-2">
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
