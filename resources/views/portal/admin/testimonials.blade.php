@extends('layouts.app')
@section('title', 'Testimoni Warga & Mitra')

@section('content')
@php
    $canCreate = kdkmp_can('portal', 'can_create');
    $canEdit = kdkmp_can('portal', 'can_edit');
    $canDelete = kdkmp_can('portal', 'can_delete');
@endphp

<div x-data="{
    modalOpen: false,
    editMode: false,
    actionUrl: '{{ route('portal.testimonials.store') }}',
    form: { name: '', role_label: 'Warga Desa', quote: '', rating: 5, sort_order: {{ $items->total() + 1 }}, status: 'draft' },
    openCreate() {
        this.editMode = false;
        this.actionUrl = '{{ route('portal.testimonials.store') }}';
        this.form = { name: '', role_label: 'Warga Desa', quote: '', rating: 5, sort_order: {{ $items->total() + 1 }}, status: 'draft' };
        this.modalOpen = true;
    },
    openEdit(item) {
        this.editMode = true;
        this.actionUrl = window.appUrl(`/portal/testimoni/${item.id}`);
        this.form = {
            name: item.name || '',
            role_label: item.role_label || 'Warga Desa',
            quote: item.quote || '',
            rating: item.rating || 5,
            sort_order: item.sort_order ?? 0,
            status: item.status || 'draft',
        };
        this.modalOpen = true;
    }
}" class="space-y-5">
    @include('portal.admin._header', [
        'pageTitle' => 'Testimoni Warga & Mitra',
        'pageSubtitle' => 'Ulasan warga, anggota, & pelaku UMKM (foto opsional disimpan ke Telegram Cloud <= 1 MB).',
    ])

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex justify-end">
            @if($canCreate)
                <button type="button" @click="openCreate()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">+ Tambah Testimoni</button>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-y border-slate-200 text-slate-600">
                        <th class="px-3 py-2.5 text-left">Pemberi Testimoni</th>
                        <th class="px-3 py-2.5 text-left">Kutipan (Maks. 300 Karakter)</th>
                        <th class="px-3 py-2.5 text-center w-24">Rating</th>
                        <th class="px-3 py-2.5 text-center w-32">Status</th>
                        <th class="px-3 py-2.5 text-right w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($items as $item)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3 py-2.5">
                                <div class="flex items-center gap-2.5">
                                    @if($item->photo_file_id)
                                        <img src="{{ route('portal.media', $item->photo_file_id) }}" alt="{{ $item->name }}" class="w-9 h-9 rounded-full object-cover border border-slate-200 shrink-0">
                                    @else
                                        <div class="w-9 h-9 rounded-full bg-teal-100 text-[#134E5E] font-extrabold flex items-center justify-center shrink-0">
                                            {{ mb_strtoupper(mb_substr($item->name, 0, 1)) }}
                                        </div>
                                    @endif
                                    <div>
                                        <div class="font-bold text-slate-900">{{ $item->name }}</div>
                                        <div class="text-[10px] text-slate-500">{{ $item->role_label }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">"{{ $item->quote }}"</td>
                            <td class="px-3 py-2.5 text-center text-amber-500 font-bold">{{ str_repeat('★', $item->rating) }}</td>
                            <td class="px-3 py-2.5 text-center">
                                @if($canEdit)
                                    <form action="{{ route('portal.testimonials.toggle', $item) }}" method="POST" class="inline">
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
                                        <form action="{{ route('portal.testimonials.destroy', $item) }}" method="POST" data-confirm="Hapus testimoni ini?">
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
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada testimoni warga atau mitra.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links('vendor.pagination.simkopdes') }}
    </div>

    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 overflow-y-auto">
        <div @click.outside="modalOpen = false" class="bg-white rounded-2xl max-w-lg w-full p-5 shadow-2xl space-y-4">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit Testimoni' : 'Tambah Testimoni'"></h3>
                <button type="button" @click="modalOpen = false" class="w-7 h-7 rounded-lg bg-slate-100 text-xs font-bold cursor-pointer">✕</button>
            </div>
            <form :action="actionUrl" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="block font-bold mb-1">Nama Pemberi *</label><input type="text" name="name" x-model="form.name" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                    <div><label class="block font-bold mb-1">Peran / Keterangan *</label><input type="text" name="role_label" x-model="form.role_label" required placeholder="Warga Desa / Pelaku UMKM" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                </div>
                <div><label class="block font-bold mb-1">Testimoni (Maks. 300 karakter) *</label><textarea name="quote" x-model="form.quote" maxlength="300" rows="3" required class="w-full rounded-xl border border-slate-300 p-2.5"></textarea></div>
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block font-bold mb-1">Rating</label>
                        <select name="rating" x-model="form.rating" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="5">5 Bintang</option><option value="4">4 Bintang</option><option value="3">3 Bintang</option><option value="2">2 Bintang</option><option value="1">1 Bintang</option>
                        </select>
                    </div>
                    <div><label class="block font-bold mb-1">Urutan</label><input type="number" name="sort_order" x-model="form.sort_order" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                    <div>
                        <label class="block font-bold mb-1">Status</label>
                        <select name="status" x-model="form.status" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="draft">Draft</option><option value="published">Published</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block font-bold mb-1">Foto Profil (Opsional, Rekomendasi 400 × 400 px / Rasio 1:1 Persegi, kompres &le; 1 MB ke Telegram)</label>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="w-full rounded-xl border border-slate-300 p-2 text-xs">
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
