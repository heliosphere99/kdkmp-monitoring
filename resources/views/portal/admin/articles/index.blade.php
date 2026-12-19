@extends('layouts.app')
@section('title', 'Artikel Publik')

@section('content')
@php
    $canCreate = kdkmp_can('portal', 'can_create');
    $canEdit = kdkmp_can('portal', 'can_edit');
    $canDelete = kdkmp_can('portal', 'can_delete');
    $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
    $portalEnabled = kdkmp_setting('enable_public_portal', '0') === '1';
@endphp

<div class="space-y-5">
    @include('portal.admin._header', [
        'pageTitle' => 'Artikel & Berita Publik Koperasi',
        'pageSubtitle' => 'Artikel terpisah dari Catatan Internal; dilengkapi CKEditor 5 Superbuild, KaTeX LaTeX, & lampiran foto Telegram Cloud.',
    ])

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <form method="GET" action="{{ route('portal.articles.index') }}" class="flex flex-wrap items-center gap-2 text-xs p-2.5 rounded-2xl bg-slate-50/80 border border-slate-200/70">
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari judul atau ringkasan artikel..." class="w-full sm:w-56 rounded-xl border border-slate-200 bg-white px-3 py-2 focus:border-[#134E5E] focus:outline-none">
                <select name="status" class="rounded-xl border border-slate-200 bg-white px-3 py-2 font-medium">
                    <option value="">Semua Status</option>
                    <option value="published" @selected($status === 'published')>Published</option>
                    <option value="draft" @selected($status === 'draft')>Draft</option>
                </select>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer transition">Filter</button>
                @if($q !== '' || $status !== '')
                    <a href="{{ route('portal.articles.index') }}" class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 font-semibold transition">Reset</a>
                @endif
            </form>

            @if($canCreate)
                <a href="{{ route('portal.articles.create') }}" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs self-start sm:self-auto shrink-0 transition">
                    + Tulis Artikel Baru
                </a>
            @endif
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3.5 py-3 text-left w-24">Sampul</th>
                        <th class="px-3.5 py-3 text-left">Judul Artikel &amp; Slug</th>
                        <th class="px-3.5 py-3 text-center w-24">Pembaca</th>
                        <th class="px-3.5 py-3 text-center w-32">Status</th>
                        <th class="px-3.5 py-3 text-center w-32">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($articles as $art)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3 py-2.5">
                                @if($art->thumbnail_file_id)
                                    <img src="{{ route('portal.media', $art->thumbnail_file_id) }}" class="h-12 w-20 object-cover rounded-lg border border-slate-200">
                                @else
                                    <div class="h-12 w-20 rounded-lg bg-slate-100 text-slate-400 text-[10px] flex items-center justify-center font-bold">Tanpa Foto</div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="font-bold text-slate-900">{{ $art->title }}</div>
                                <div class="text-[10px] font-mono text-slate-500">/artikel/{{ $art->slug }}</div>
                                @if($art->excerpt)<div class="text-[11px] text-slate-600 line-clamp-1 mt-0.5">{{ $art->excerpt }}</div>@endif
                                <div class="text-[10px] text-slate-400 mt-0.5">
                                    Oleh: {{ $art->creator?->name ?? 'Admin' }} &bull; Diubah: {{ $art->updated_at?->copy()->setTimezone($tz)->format('d/m/Y H:i') }} WIB
                                </div>
                            </td>
                            <td class="px-3 py-2.5 text-center font-mono font-bold text-slate-700">{{ number_format($art->views_count) }}</td>
                            <td class="px-3 py-2.5 text-center">
                                @if($canEdit)
                                    <form action="{{ route('portal.articles.toggle', $art) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 rounded-full text-[10px] font-extrabold cursor-pointer {{ $art->isPublished() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                            {{ $art->isPublished() ? '● PUBLISHED' : '○ DRAFT' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold {{ $art->isPublished() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">{{ strtoupper($art->status) }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                <div class="inline-flex items-center gap-1">
                                    @if($portalEnabled && $art->isPublished())
                                        <a href="{{ route('portal.public.article.show', $art->slug) }}" target="_blank" title="Lihat di Publik" class="w-7 h-7 rounded-lg bg-sky-50 hover:bg-sky-600 text-sky-700 hover:text-white inline-flex items-center justify-center">
                                            <x-action-icon name="eye" />
                                        </a>
                                    @endif
                                    @if($canEdit)
                                        <a href="{{ route('portal.articles.edit', $art) }}" title="Edit Artikel" class="w-7 h-7 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white inline-flex items-center justify-center">
                                            <x-action-icon name="edit" />
                                        </a>
                                    @endif
                                    @if($canDelete)
                                        <form action="{{ route('portal.articles.destroy', $art) }}" method="POST" data-confirm="Hapus artikel ini beserta seluruh gambar di Telegram Cloud?">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="Hapus Artikel" class="w-7 h-7 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white inline-flex items-center justify-center cursor-pointer">
                                                <x-action-icon name="delete" />
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada artikel publik.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $articles->links('vendor.pagination.simkopdes') }}
    </div>
</div>
@endsection
