@extends('layouts.app')
@section('title', 'Arsip Dokumen Koperasi')

@section('content')
<div
    data-kdkmp-partial-zone="dokumen-index"
    x-data="{
        modalOpen: false,
        viewerOpen: false,
        fileType: 'images',
        viewerTitle: '',
        viewerType: 'pdf',
        viewerPdfUrl: '',
        viewerPhotos: [],
        openViewer(title, type, pdfUrl, photos) {
            this.viewerTitle = title;
            this.viewerType = type;
            this.viewerPdfUrl = pdfUrl;
            this.viewerPhotos = photos || [];
            this.viewerOpen = true;
        }
    }"
    class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs"
>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Arsip Dokumen Penting Koperasi</h1>
            <p class="text-xs text-slate-500">Simpan legalitas, SK Pengurus, AHU, PKS Mitra, dan perizinan (PDF atau hingga 5 foto scan + rotasi 90°).</p>
        </div>
        @if(kdkmp_can('dokumen', 'can_create'))
            <button type="button" @click="modalOpen=true" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">+ Unggah Dokumen</button>
        @endif
    </div>

    <form method="GET" action="{{ route('dokumen.index') }}" class="grid sm:grid-cols-3 gap-3 mb-4">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari judul, kode, atau nomor dokumen..." class="sm:col-span-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
        <select name="kategori" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            <option value="">Semua Kategori</option>
            @foreach(\App\Models\CoopDocument::CATEGORIES as $cat)
                <option value="{{ $cat }}" @selected(request('kategori') === $cat)>{{ $cat }}</option>
            @endforeach
        </select>
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full text-xs simkop-table">
            <thead>
                <tr>
                    <x-sort-th column="judul" label="Judul & Kode Dokumen" />
                    <x-sort-th column="kategori" label="Kategori" />
                    <th class="px-3.5 py-3 text-left">Nomor Dokumen</th>
                    <x-sort-th column="tanggal_berlaku_sampai" label="Masa Berlaku" />
                    <th class="px-3.5 py-3 text-center">Pratinjau & Unduh</th>
                    <th class="px-3.5 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($documents as $doc)
                    @php
                        $pdfUrl = !empty($doc->pdf_file['local_path']) ? asset($doc->pdf_file['local_path']) : '';
                        $photoUrls = collect($doc->photos ?? [])->map(fn($p) => asset($p['local_path'] ?? ''))->filter()->values();
                        $expDays = $doc->tanggal_berlaku_sampai ? now()->diffInDays($doc->tanggal_berlaku_sampai, false) : null;
                    @endphp
                    <tr>
                        <td class="px-3.5 py-2.5"><div class="font-bold text-slate-800">{{ $doc->judul }}</div><div class="text-[10px] font-mono text-slate-500">{{ $doc->kode_dokumen }}</div></td>
                        <td class="px-3.5 py-2.5"><span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[10px] font-bold">{{ $doc->kategori }}</span></td>
                        <td class="px-3.5 py-2.5 font-mono">{{ $doc->nomor_dokumen ?: '-' }}</td>
                        <td class="px-3.5 py-2.5">
                            @if($doc->tanggal_berlaku_sampai)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $expDays <= 0 ? 'bg-rose-100 text-rose-800' : ($expDays <= 30 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-50 text-emerald-700') }}">
                                    s/d {{ $doc->tanggal_berlaku_sampai->format('d/m/Y') }}
                                </span>
                            @else
                                <span class="text-slate-400">Berlaku Tetap</span>
                            @endif
                        </td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" @click='openViewer(@json($doc->judul), @json($doc->file_type), @json($pdfUrl), @json($photoUrls))' title="Pratinjau Dokumen" aria-label="Pratinjau Dokumen" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="detail" /></button>
                                <a href="{{ route('dokumen.download', $doc) }}" title="Unduh Dokumen" aria-label="Unduh Dokumen" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition"><x-action-icon name="download" /></a>
                            </div>
                        </td>
                        <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                            <form action="{{ route('dokumen.destroy', $doc) }}" method="POST" data-confirm="Hapus dokumen {{ $doc->judul }}?">
                                @csrf @method('DELETE')
                                <button type="submit" title="Hapus Dokumen" aria-label="Hapus Dokumen" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-400">Belum ada dokumen arsip koperasi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $documents->links('vendor.pagination.simkopdes') }}

    <!-- Modal Upload Dokumen -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-6 my-8">
            <h3 class="font-extrabold text-base text-[#134E5E] mb-4">Unggah Arsip Dokumen Koperasi</h3>
            <form action="{{ route('dokumen.store') }}" method="POST" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <div class="grid sm:grid-cols-2 gap-3">
                    <div><label class="block text-xs font-bold mb-1">Judul Dokumen *</label><input type="text" name="judul" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                    <div><label class="block text-xs font-bold mb-1">Kategori *</label><select name="kategori" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">@foreach(\App\Models\CoopDocument::CATEGORIES as $cat)<option value="{{ $cat }}">{{ $cat }}</option>@endforeach</select></div>
                    <div><label class="block text-xs font-bold mb-1">Nomor Dokumen</label><input type="text" name="nomor_dokumen" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                    <div><label class="block text-xs font-bold mb-1">Tipe Berkas *</label><select name="file_type" x-model="fileType" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"><option value="images">Foto Scan (Maks. 5 Foto + Rotasi 90°)</option><option value="pdf">Berkas PDF (.pdf)</option></select></div>
                    <div><label class="block text-xs font-bold mb-1">Tanggal Terbit</label><input type="date" name="tanggal_terbit" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                    <div><label class="block text-xs font-bold mb-1">Berlaku Sampai (Opsional)</label><input type="date" name="tanggal_berlaku_sampai" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                </div>
                <div><label class="block text-xs font-bold mb-1">Keterangan</label><textarea name="keterangan" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></textarea></div>
                <div x-show="fileType === 'pdf'">
                    <label class="block text-xs font-bold mb-1">Upload File PDF *</label>
                    <input type="file" name="pdf_upload" accept="application/pdf" class="w-full text-xs border border-slate-300 rounded-xl p-2">
                </div>
                <div x-show="fileType === 'images'">
                    <x-photo-uploader name="photos" :max-files="5" label="Foto Scan Dokumen (Maks. 5 Foto)" />
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Simpan Arsip</button>
                </div>
            </form>
        </div>
    </div>

    <!-- In-App Viewer Modal -->
    <div x-show="viewerOpen" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/75">
        <div @click.outside="viewerOpen=false" class="bg-white rounded-3xl max-w-4xl w-full p-5 max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h4 class="font-extrabold text-sm text-[#134E5E]" x-text="viewerTitle"></h4>
                <button type="button" @click="viewerOpen=false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>
            <div class="mt-3 flex-1 overflow-y-auto">
                <template x-if="viewerType === 'pdf' && viewerPdfUrl">
                    <iframe :src="viewerPdfUrl" class="w-full h-[70vh] rounded-xl border"></iframe>
                </template>
                <template x-if="viewerType !== 'pdf'">
                    <div class="space-y-3">
                        <template x-for="(u, i) in viewerPhotos" :key="i">
                            <img :src="u" class="w-full rounded-xl border shadow-xs">
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
@endsection
