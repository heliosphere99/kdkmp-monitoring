@extends('layouts.app')
@section('title', 'Kelola FAQ')

@section('content')
@php
    $canCreate = kdkmp_can('portal', 'can_create');
    $canEdit = kdkmp_can('portal', 'can_edit');
    $canDelete = kdkmp_can('portal', 'can_delete');
@endphp

<div x-data="{
    modalOpen: false,
    editMode: false,
    actionUrl: '{{ route('portal.faqs.store') }}',
    form: { question: '', answer: '', sort_order: {{ $faqs->count() + 1 }}, status: 'draft' },
    openCreate() {
        this.editMode = false;
        this.actionUrl = '{{ route('portal.faqs.store') }}';
        this.form = { question: '', answer: '', sort_order: {{ $faqs->count() + 1 }}, status: 'draft' };
        this.modalOpen = true;
    },
    openEdit(item) {
        this.editMode = true;
        this.actionUrl = window.appUrl(`/portal/faq/${item.id}`);
        this.form = {
            question: item.question || '',
            answer: item.answer || '',
            sort_order: item.sort_order ?? 1,
            status: item.status || 'draft',
        };
        this.modalOpen = true;
    }
}" class="space-y-5">
    @include('portal.admin._header', [
        'pageTitle' => 'Kelola FAQ (Pertanyaan Umum)',
        'pageSubtitle' => 'Pertanyaan yang sering diajukan warga & anggota; tampil sebagai akordeon interaktif di Beranda Publik.',
    ])

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex justify-end">
            @if($canCreate)
                <button type="button" @click="openCreate()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">+ Tambah FAQ</button>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-y border-slate-200 text-slate-600">
                        <th class="px-3 py-2.5 text-left w-16">Urut</th>
                        <th class="px-3 py-2.5 text-left">Pertanyaan &amp; Jawaban</th>
                        <th class="px-3 py-2.5 text-center w-32">Status</th>
                        <th class="px-3 py-2.5 text-right w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($faqs as $faq)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3 py-2.5 font-mono font-bold">#{{ $faq->sort_order }}</td>
                            <td class="px-3 py-2.5">
                                <div class="font-bold text-slate-900">{{ $faq->question }}</div>
                                <div class="text-[11px] text-slate-600 mt-0.5 line-clamp-2">{{ $faq->answer }}</div>
                            </td>
                            <td class="px-3 py-2.5 text-center">
                                @if($canEdit)
                                    <form action="{{ route('portal.faqs.toggle', $faq) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 rounded-full text-[10px] font-extrabold cursor-pointer {{ $faq->isPublished() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                            {{ $faq->isPublished() ? '● PUBLISHED' : '○ DRAFT' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold {{ $faq->isPublished() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">{{ strtoupper($faq->status) }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                <div class="inline-flex items-center gap-1">
                                    @if($canEdit)
                                        <button type="button" @click="openEdit(@js($faq))" class="w-7 h-7 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white inline-flex items-center justify-center cursor-pointer" title="Edit">
                                            <x-action-icon name="edit" />
                                        </button>
                                    @endif
                                    @if($canDelete)
                                        <form action="{{ route('portal.faqs.destroy', $faq) }}" method="POST" data-confirm="Hapus FAQ ini?">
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
                        <tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">Belum ada data FAQ.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 overflow-y-auto">
        <div @click.outside="modalOpen = false" class="bg-white rounded-2xl max-w-lg w-full p-5 shadow-2xl space-y-4">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit FAQ' : 'Tambah FAQ Baru'"></h3>
                <button type="button" @click="modalOpen = false" class="w-7 h-7 rounded-lg bg-slate-100 text-xs font-bold cursor-pointer">✕</button>
            </div>
            <form :action="actionUrl" method="POST" class="space-y-3 text-xs">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>
                <div><label class="block font-bold mb-1">Pertanyaan *</label><input type="text" name="question" x-model="form.question" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Jawaban *</label><textarea name="answer" x-model="form.answer" rows="4" required class="w-full rounded-xl border border-slate-300 p-2.5"></textarea></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="block font-bold mb-1">Urutan</label><input type="number" name="sort_order" x-model="form.sort_order" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                    <div>
                        <label class="block font-bold mb-1">Status</label>
                        <select name="status" x-model="form.status" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="draft">Draft</option><option value="published">Published</option>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modalOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer">Simpan FAQ</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
