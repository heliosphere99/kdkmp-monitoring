@extends('layouts.app')
@section('title', ($mode === 'edit' ? 'Edit' : 'Tambah') . ' Catatan & Akun')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">
    <style>
        .ck-editor__editable_inline {
            min-height: 430px;
            font-size: 14px;
            line-height: 1.7;
        }
        .ck.ck-toolbar {
            border-top-left-radius: 0.75rem !important;
            border-top-right-radius: 0.75rem !important;
            background: #f8fafc !important;
        }
        .ck.ck-editor__main > .ck-editor__editable {
            border-bottom-left-radius: 0.75rem !important;
            border-bottom-right-radius: 0.75rem !important;
        }
        .kdkmp-rich-note {
            font-size: 14px;
            line-height: 1.75;
            color: #1e293b;
        }
        .kdkmp-rich-note h1, .kdkmp-rich-note h2, .kdkmp-rich-note h3, .kdkmp-rich-note h4 {
            font-weight: 800;
            color: #134E5E;
            margin: 0.9em 0 0.4em;
            line-height: 1.3;
        }
        .kdkmp-rich-note h1 { font-size: 1.35rem; }
        .kdkmp-rich-note h2 { font-size: 1.15rem; }
        .kdkmp-rich-note h3 { font-size: 1.02rem; }
        .kdkmp-rich-note p { margin: 0.45em 0; }
        .kdkmp-rich-note ul { list-style: disc; padding-left: 1.4rem; margin: 0.5em 0; }
        .kdkmp-rich-note ol { list-style: decimal; padding-left: 1.4rem; margin: 0.5em 0; }
        .kdkmp-rich-note blockquote {
            border-left: 4px solid #134E5E;
            background: #f8fafc;
            padding: 0.55rem 0.95rem;
            margin: 0.75em 0;
            color: #475569;
            border-radius: 0.5rem;
        }
        .kdkmp-rich-note pre {
            background: #0f172a;
            color: #e2e8f0;
            padding: 0.85rem 1rem;
            border-radius: 0.75rem;
            overflow-x: auto;
            font-size: 12.5px;
            margin: 0.75em 0;
        }
        .kdkmp-rich-note code {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.9em;
        }
        .kdkmp-rich-note table {
            width: 100%;
            border-collapse: collapse;
            margin: 0.75em 0;
            font-size: 12.5px;
        }
        .kdkmp-rich-note th, .kdkmp-rich-note td {
            border: 1px solid #cbd5e1;
            padding: 6px 10px;
            text-align: left;
        }
        .kdkmp-rich-note th {
            background: #134E5E;
            color: #fff;
            font-weight: 700;
        }
        .kdkmp-rich-note a {
            color: #0284c7;
            text-decoration: underline;
        }
        .kdkmp-rich-note hr {
            border: 0;
            border-top: 2px solid #e2e8f0;
            margin: 1rem 0;
        }
        .kdkmp-rich-note .katex-display {
            overflow-x: auto;
            overflow-y: hidden;
            padding: 0.5rem 0;
        }
    </style>
@endpush

@section('content')
@php
    $isEdit = $mode === 'edit';
    $actionUrl = $isEdit ? route('catatan-akun.update', $noteAccount) : route('catatan-akun.store');
@endphp

<div x-data="kdkmpCatatanAkunForm()" class="space-y-5">
    <!-- Header Navigasi -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
                <a href="{{ route('catatan-akun.index') }}" class="font-bold text-[#134E5E] hover:underline">&larr; Kembali ke Catatan &amp; Akun</a>
                <span>/</span>
                <span>{{ $isEdit ? 'Edit Data' : 'Tambah Data Baru' }}</span>
            </div>
            <h1 class="text-xl font-extrabold text-slate-900">
                {{ $isEdit ? 'Edit Catatan / Akun Portal' : 'Tambah Catatan / Akun Portal Baru' }}
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Halaman penuh untuk menulis catatan panjang, tabel, rumus LaTeX (CKEditor 5 Community Toolbar Lengkap + KaTeX), atau menyimpan akun portal terenkripsi.
            </p>
        </div>

        <a href="{{ route('catatan-akun.index') }}"
           @click.prevent="cancelAndCleanup($event.currentTarget.href)"
           class="px-4 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition self-start sm:self-auto">
            &larr; Batal &amp; Kembali
        </a>
    </div>

    <form action="{{ $actionUrl }}" method="POST" @submit="syncBeforeSubmit()" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 sm:p-6 space-y-5">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif
        <input type="hidden" name="type" :value="type">
        <input type="hidden" name="attachments_json" :value="JSON.stringify(activeAttachments)">

        <!-- Pemilih Tipe: Catatan vs Akun -->
        <div>
            <label class="block text-xs font-extrabold text-slate-700 uppercase tracking-wide mb-2">1. Pilih Tipe Entri</label>
            <div class="grid sm:grid-cols-2 gap-3 p-1.5 rounded-2xl bg-slate-100 border border-slate-200">
                <button
                    type="button"
                    @click="switchType('catatan')"
                    :class="type === 'catatan' ? 'bg-white text-sky-900 shadow-xs border-sky-300 ring-1 ring-sky-200' : 'text-slate-600 hover:text-slate-800 border-transparent'"
                    class="py-3 px-4 rounded-xl border text-left transition cursor-pointer flex items-center gap-3"
                >
                    <span class="w-9 h-9 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center text-base shrink-0">📝</span>
                    <div>
                        <div class="text-xs sm:text-sm font-extrabold">Catatan &amp; Rumus (LaTeX)</div>
                        <div class="text-[11px] font-normal text-slate-500">Editor lengkap CKEditor 5 + rumus matematika KaTeX</div>
                    </div>
                </button>

                <button
                    type="button"
                    @click="switchType('akun')"
                    :class="type === 'akun' ? 'bg-white text-amber-900 shadow-xs border-amber-300 ring-1 ring-amber-200' : 'text-slate-600 hover:text-slate-800 border-transparent'"
                    class="py-3 px-4 rounded-xl border text-left transition cursor-pointer flex items-center gap-3"
                >
                    <span class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center text-base shrink-0">🔑</span>
                    <div>
                        <div class="text-xs sm:text-sm font-extrabold">Akun Portal Koperasi</div>
                        <div class="text-[11px] font-normal text-slate-500">Simpan username &amp; password portal terenkripsi AES</div>
                    </div>
                </button>
            </div>
        </div>

        <!-- Kolom Umum -->
        <div class="grid lg:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">
                    <span x-text="type === 'akun' ? 'Nama Layanan / Aplikasi Akun *' : 'Judul Catatan *'"></span>
                </label>
                <input
                    type="text"
                    name="title"
                    value="{{ old('title', $noteAccount->title) }}"
                    required
                    :placeholder="type === 'akun' ? 'Contoh: Akun Portal SIMKOPDES / Agriconnect / Merchant Apps' : 'Contoh: Rumus Hitung SHU, Margin & Penyusutan Stok'"
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#134E5E] focus:outline-none"
                >
                @error('title')
                    <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">
                    <span x-text="type === 'akun' ? 'Deskripsi / URL Login Portal / Keterangan (Opsional)' : 'Deskripsi Singkat (Opsional)'"></span>
                </label>
                <input
                    type="text"
                    name="short_description"
                    value="{{ old('short_description', $noteAccount->short_description) }}"
                    :placeholder="type === 'akun' ? 'Contoh: https://simkopdes.kemenkop.go.id — Login Admin Gerai' : 'Ringkasan singkat isi catatan agar mudah dicari...'"
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#134E5E] focus:outline-none"
                >
            </div>
        </div>

        <!-- Panel Khusus Akun -->
        <div x-show="type === 'akun'" x-cloak class="rounded-2xl border border-amber-200 bg-amber-50/50 p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-amber-200/70">
                <div class="text-xs font-extrabold text-amber-900">🔐 Kredensial Login Portal (Password Dienkripsi Otomatis di Database)</div>
                <button
                    type="button"
                    @click="generateStrongPassword()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-100 hover:bg-amber-200 border border-amber-300 text-amber-900 text-xs font-bold cursor-pointer transition shadow-2xs"
                >
                    ⚡ Generate Password Kuat
                </button>
            </div>

            <div class="grid md:grid-cols-2 gap-4 items-start">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Username / Email / ID Login *</label>
                    <input
                        type="text"
                        name="username"
                        value="{{ old('username', $noteAccount->username) }}"
                        :required="type === 'akun'"
                        placeholder="Contoh: kdkmp_lawatan / admin@koperasi.id"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-mono focus:border-[#134E5E] focus:outline-none"
                    >
                    @error('username')
                        <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">
                        Password {{ $isEdit ? '' : '*' }}
                    </label>
                    <div class="relative">
                        <input
                            :type="showPassword ? 'text' : 'password'"
                            name="password"
                            x-model="passwordVal"
                            :required="type === 'akun' && !isEditMode"
                            autocomplete="new-password"
                            placeholder="{{ $isEdit ? 'Biarkan kosong atau isi password baru...' : 'Masukkan password login portal...' }}"
                            class="w-full rounded-xl border border-slate-300 bg-white pl-3.5 pr-11 py-2.5 text-sm font-mono focus:border-[#134E5E] focus:outline-none"
                        >
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            :title="showPassword ? 'Sembunyikan Password' : 'Lihat Password'"
                            class="absolute right-2 top-1/2 -translate-y-1/2 w-8 h-7 rounded-lg hover:bg-slate-100 text-slate-600 inline-flex items-center justify-center cursor-pointer"
                        >
                            <svg x-show="!showPassword" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            <svg x-show="showPassword" x-cloak class="w-4 h-4 text-amber-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                        </button>
                    </div>
                    @if($isEdit)
                        <p class="text-[11px] text-slate-500 mt-1">Kosongkan jika tidak ingin mengubah password.</p>
                    @endif
                    @error('password')
                        <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Panel Khusus Catatan (Full-Width CKEditor 5 Community Superbuild + LaTeX KaTeX) -->
        <div x-show="type === 'catatan'" x-cloak class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <label class="block text-xs font-extrabold text-slate-700 uppercase tracking-wide">2. Isi Catatan &amp; Rumus (CKEditor 5 Toolbar Lengkap + LaTeX)</label>
                    <p class="text-[11px] text-slate-500">
                        Ketik rumus dengan <code class="px-1 rounded bg-slate-100 font-mono text-sky-800">$rumus$</code> (inline) atau <code class="px-1 rounded bg-slate-100 font-mono text-sky-800">$$rumus$$</code> (blok), lalu cek hasilnya lewat tombol Preview KaTeX.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="toggleFullPreview()"
                        class="px-3.5 py-2 rounded-xl border text-xs font-bold transition cursor-pointer"
                        :class="fullPreviewOpen ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                    >
                        <span x-text="fullPreviewOpen ? '✏️ Kembali ke Mode Editor' : '👁️ Preview Hasil & Rumus KaTeX'"></span>
                    </button>
                    <button
                        type="button"
                        @click="openLatexHelper()"
                        class="px-3.5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-extrabold shadow-2xs transition cursor-pointer"
                    >
                        ∑ Sisipkan Rumus LaTeX
                    </button>
                </div>
            </div>

            <!-- Editor Area -->
            <div x-show="!fullPreviewOpen" class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-xl bg-teal-50/70 border border-teal-200/80 text-[11px] text-[#134E5E]">
                    <div class="flex items-center gap-1.5">
                        <span>☁️</span>
                        <span>Tempel / unggah gambar langsung ke editor (otomatis dikompres &le; 1 MB ke <strong>Telegram Cloud</strong>; menghapus gambar dari editor otomatis menghapusnya di Telegram).</span>
                    </div>
                    <div class="flex items-center gap-2 shrink-0 font-bold">
                        <span x-show="uploadingImageCount > 0" x-cloak class="text-amber-700 animate-pulse">⏳ Mengunggah gambar...</span>
                        <span class="px-2 py-0.5 rounded-lg bg-white border border-teal-200" x-text="`${activeAttachments.length} gambar (${formatBytes(totalAttachmentBytes())})`"></span>
                    </div>
                </div>
                <textarea id="kdkmp-ckeditor-page" name="content" rows="16"
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">{{ old('content', $noteAccount->content) }}</textarea>
            </div>

            <!-- Preview Full Note + KaTeX -->
            <div x-show="fullPreviewOpen" x-cloak class="rounded-2xl border-2 border-sky-200 bg-slate-50/70 p-5 space-y-2">
                <div class="text-[11px] font-extrabold text-sky-800 uppercase tracking-wide pb-2 border-b border-sky-200">
                    Pratinjau Render Catatan &amp; Rumus Matematika (KaTeX)
                </div>
                <div x-ref="fullPreviewBody" class="kdkmp-rich-note bg-white rounded-xl border border-slate-200 p-5 min-h-[260px]"></div>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
            <a href="{{ route('catatan-akun.index') }}" @click.prevent="cancelAndCleanup($event.currentTarget.href)" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50">
                Batal
            </a>
            <button type="submit" :disabled="uploadingImageCount > 0" class="px-6 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-60 text-white text-xs sm:text-sm font-bold shadow-xs cursor-pointer transition">
                💾 {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Data' }}
            </button>
        </div>
    </form>

    <!-- Pop-up Helper Sisipkan Rumus LaTeX + Live Preview KaTeX -->
    <div x-show="latexOpen" x-cloak class="fixed inset-0 z-[65] flex items-center justify-center p-4 bg-slate-900/60">
        <div @click.outside="latexOpen = false" class="bg-white rounded-2xl max-w-xl w-full p-5 shadow-2xl space-y-3 border border-slate-200">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                <h4 class="text-sm font-extrabold text-[#134E5E]">∑ Sisipkan Rumus LaTeX (Live Preview KaTeX)</h4>
                <button type="button" @click="latexOpen = false" class="w-7 h-7 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold cursor-pointer">✕</button>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="font-bold text-slate-600">Mode:</span>
                <button type="button" @click="latexMode = 'inline'; renderLatexPreview()"
                    :class="latexMode === 'inline' ? 'bg-[#134E5E] text-white' : 'bg-slate-100 text-slate-700'"
                    class="px-3 py-1 rounded-lg font-bold cursor-pointer">Inline ($...$)</button>
                <button type="button" @click="latexMode = 'block'; renderLatexPreview()"
                    :class="latexMode === 'block' ? 'bg-[#134E5E] text-white' : 'bg-slate-100 text-slate-700'"
                    class="px-3 py-1 rounded-lg font-bold cursor-pointer">Blok Tengah ($$...$$)</button>
            </div>

            <div>
                <div class="text-[11px] font-bold text-slate-600 mb-1">Contoh Cepat Rumus Koperasi:</div>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" @click="latexExpr = '\\text{Margin (\\%)} = \\frac{\\text{Harga Jual} - \\text{HPP}}{\\text{Harga Jual}} \\times 100\\%'; latexMode = 'block'; renderLatexPreview()"
                        class="px-2 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 text-[10px] font-bold cursor-pointer">Margin %</button>
                    <button type="button" @click="latexExpr = '\\text{SHU Anggota} = \\frac{\\text{Transaksi Anggota}}{\\text{Total Omzet}} \\times \\text{Alokasi Jasa Usaha}'; latexMode = 'block'; renderLatexPreview()"
                        class="px-2 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[10px] font-bold cursor-pointer">SHU Anggota</button>
                    <button type="button" @click="latexExpr = '\\text{Selisih Kas} = \\text{Fisik Laci} - (\\text{Modal Awal} + \\text{Tunai Sistem})'; latexMode = 'block'; renderLatexPreview()"
                        class="px-2 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-[10px] font-bold cursor-pointer">Selisih Shift</button>
                    <button type="button" @click="latexExpr = 'E = mc^2'; latexMode = 'inline'; renderLatexPreview()"
                        class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold cursor-pointer">Inline Dasar</button>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Kode LaTeX (tanpa tanda $)</label>
                <textarea x-model="latexExpr" @input="renderLatexPreview()" rows="3"
                    placeholder="Contoh: \frac{\text{Laba}}{\text{Omzet}} \times 100\%"
                    class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono focus:border-[#134E5E] focus:outline-none"></textarea>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                <div class="text-[10px] font-bold text-slate-500 uppercase mb-1">Live Preview KaTeX:</div>
                <div x-ref="latexPreviewBox" class="min-h-[42px] overflow-x-auto text-sm text-slate-900 flex items-center justify-center"></div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="latexOpen = false" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold cursor-pointer">Batal</button>
                <button type="button" @click="insertLatexIntoEditor()" class="px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                    Sisipkan ke Editor
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@php
    $oldAttachmentsRaw = old('attachments_json');
    $oldAttachmentsDecoded = is_string($oldAttachmentsRaw) && trim($oldAttachmentsRaw) !== '' ? json_decode($oldAttachmentsRaw, true) : null;
    $seedAttachments = is_array($oldAttachmentsDecoded)
        ? array_values(array_filter($oldAttachmentsDecoded, 'is_array'))
        : (is_array($noteAccount->attachments) ? array_values($noteAccount->attachments) : []);
@endphp
<script src="https://cdn.ckeditor.com/ckeditor5/41.4.2/super-build/ckeditor.js"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js"></script>
<script>
window.kdkmpCatatanAkunForm = function () {
    let ckInstance = null;
    let ckBooting = false;

    const commercialRemovePlugins = [
        'AIAssistant',
        'CKBox',
        'CKFinder',
        'EasyImage',
        'ExportPdf',
        'ExportWord',
        'RealTimeCollaborativeComments',
        'RealTimeCollaborativeTrackChanges',
        'RealTimeCollaborativeRevisionHistory',
        'PresenceList',
        'Comments',
        'TrackChanges',
        'TrackChangesData',
        'RevisionHistory',
        'Pagination',
        'WProofreader',
        'MathType',
        'SlashCommand',
        'Template',
        'DocumentOutline',
        'FormatPainter',
        'TableOfContents',
        'PasteFromOfficeEnhanced',
        'CaseChange',
        'MultiLevelList',
    ];

    const fullToolbarItems = [
        'undo', 'redo', '|',
        'findAndReplace', 'selectAll', '|',
        'heading', 'fontSize', 'fontFamily', '|',
        'fontColor', 'fontBackgroundColor', 'highlight', '|',
        'bold', 'italic', 'underline', 'strikethrough', 'code', 'subscript', 'superscript', 'removeFormat', '|',
        'alignment', 'bulletedList', 'numberedList', 'todoList', 'outdent', 'indent', '|',
        'link', 'uploadImage', 'insertTable', 'blockQuote', 'codeBlock', 'horizontalLine', 'specialCharacters', '|',
        'sourceEditing'
    ];

    const csrfToken = () => document.querySelector('meta[name=csrf-token]')?.content || '';
    const initialAttachments = @js($seedAttachments)
        .map(item => ({ ...item, is_new: Boolean(item.is_new) }));
    window.activeNoteAttachments = [...initialAttachments];

    return {
        isEditMode: {{ $isEdit ? 'true' : 'false' }},
        noteId: @js($isEdit ? $noteAccount->id : null),
        type: @js($defaultType),
        showPassword: false,
        passwordVal: @js((string) old('password', '')),
        fullPreviewOpen: false,
        latexOpen: false,
        latexMode: 'block',
        latexExpr: '\\text{Margin (\\%)} = \\frac{\\text{Harga Jual} - \\text{HPP}}{\\text{Harga Jual}} \\times 100\\%',
        activeAttachments: [...initialAttachments],
        uploadingImageCount: 0,
        formSubmitted: false,
        inFlightDeletes: new Set(),

        init() {
            const self = this;
            window.addEventListener('beforeunload', () => {
                if (self.formSubmitted) return;
                const unsaved = self.activeAttachments.filter(a => a.is_new && a.file_id);
                if (!unsaved.length || typeof navigator.sendBeacon !== 'function') return;
                const fd = new FormData();
                fd.append('_token', csrfToken());
                fd.append('items_json', JSON.stringify(unsaved));
                navigator.sendBeacon(window.appUrl('/catatan-akun/delete-image'), fd);
            });

            this.$nextTick(() => {
                if (this.type === 'catatan') {
                    this.initCkEditor();
                }
            });
        },

        formatBytes(bytes) {
            const val = Math.max(0, Number(bytes || 0));
            if (val >= 1024 * 1024) return (val / (1024 * 1024)).toFixed(2).replace('.', ',') + ' MB';
            if (val >= 1024) return (val / 1024).toFixed(1).replace('.', ',') + ' KB';
            return val + ' B';
        },

        totalAttachmentBytes() {
            return this.activeAttachments.reduce((sum, item) => sum + Number(item.file_size || 0), 0);
        },

        extractEditorTelegramIds(editor) {
            const ids = new Set();
            const html = editor ? editor.getData() : '';
            const rx = /\/media\/telegram\/([A-Za-z0-9_-]+)/g;
            let m;
            while ((m = rx.exec(html)) !== null) {
                ids.add(m[1]);
            }

            if (editor?.model?.document) {
                try {
                    const range = editor.model.createRangeIn(editor.model.document.getRoot());
                    for (const value of range.getWalker({ ignoreElementEnd: true })) {
                        const item = value.item;
                        const src = item?.getAttribute?.('src') || '';
                        if (src) {
                            const mm = String(src).match(/\/media\/telegram\/([A-Za-z0-9_-]+)/);
                            if (mm && mm[1]) ids.add(mm[1]);
                        }
                    }
                } catch (e) {}
            }

            return ids;
        },

        async syncDeletedEditorImages() {
            if (!ckInstance || this.type !== 'catatan' || this.uploadingImageCount > 0) return;

            const presentIds = this.extractEditorTelegramIds(ckInstance);
            const removed = this.activeAttachments.filter(
                att => att.file_id && !presentIds.has(att.file_id) && !this.inFlightDeletes.has(att.file_id)
            );
            if (!removed.length) return;

            this.activeAttachments = this.activeAttachments.filter(att => presentIds.has(att.file_id));
            window.activeNoteAttachments = [...this.activeAttachments];

            for (const item of removed) {
                this.inFlightDeletes.add(item.file_id);
                try {
                    await fetch(window.appUrl('/catatan-akun/delete-image'), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken(),
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            file_id: item.file_id,
                            message_id: item.message_id || null,
                            chat_id: item.chat_id || null,
                            note_id: this.noteId,
                        }),
                    });
                } catch (e) {
                } finally {
                    this.inFlightDeletes.delete(item.file_id);
                }
            }
        },

        async cancelAndCleanup(targetUrl) {
            this.formSubmitted = true;
            const unsaved = this.activeAttachments.filter(a => a.is_new && a.file_id);
            if (unsaved.length) {
                try {
                    await fetch(window.appUrl('/catatan-akun/delete-image'), {
                        method: 'POST',
                        keepalive: true,
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken(),
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({ items: unsaved }),
                    });
                } catch (e) {}
            }
            window.location.href = targetUrl;
        },

        async initCkEditor() {
            const el = document.getElementById('kdkmp-ckeditor-page');
            if (!el || ckInstance || ckBooting) return;

            const Creator = window.CKEDITOR?.ClassicEditor || window.ClassicEditor;
            if (!Creator) return;

            const self = this;

            class KdkmpTelegramUploadAdapter {
                constructor(loader) {
                    this.loader = loader;
                    this.controller = new AbortController();
                }

                upload() {
                    return this.loader.file.then(async (file) => {
                        self.uploadingImageCount++;
                        try {
                            const formData = new FormData();
                            formData.append('upload', file);

                            const res = await fetch(window.appUrl('/catatan-akun/upload-image'), {
                                method: 'POST',
                                headers: {
                                    'X-CSRF-TOKEN': csrfToken(),
                                    'Accept': 'application/json',
                                },
                                body: formData,
                                signal: this.controller.signal,
                            });

                            const json = await res.json().catch(() => ({}));
                            if (!res.ok || !json.url) {
                                const msg = json?.error?.message || json?.message || 'Gagal mengunggah gambar ke Telegram Cloud.';
                                window.showToast?.('error', msg);
                                throw new Error(msg);
                            }

                            const meta = {
                                file_id: json.file_id,
                                message_id: json.message_id || null,
                                file_size: Number(json.file_size || 0),
                                chat_id: json.chat_id || null,
                                uploaded_at: json.uploaded_at || '',
                                is_new: true,
                            };
                            self.activeAttachments = [...self.activeAttachments.filter(a => a.file_id !== meta.file_id), meta];
                            window.activeNoteAttachments = [...self.activeAttachments];

                            return { default: json.url };
                        } finally {
                            self.uploadingImageCount = Math.max(0, self.uploadingImageCount - 1);
                        }
                    });
                }

                abort() {
                    this.controller.abort();
                }
            }

            function KdkmpTelegramUploadAdapterPlugin(editor) {
                editor.plugins.get('FileRepository').createUploadAdapter = (loader) => {
                    return new KdkmpTelegramUploadAdapter(loader);
                };
            }

            ckBooting = true;
            try {
                ckInstance = await Creator.create(el, {
                    extraPlugins: [KdkmpTelegramUploadAdapterPlugin],
                    toolbar: {
                        items: fullToolbarItems,
                        shouldNotGroupWhenFull: true,
                    },
                    heading: {
                        options: [
                            { model: 'paragraph', title: 'Paragraf', class: 'ck-heading_paragraph' },
                            { model: 'heading1', view: 'h1', title: 'Judul 1 (H1)', class: 'ck-heading_heading1' },
                            { model: 'heading2', view: 'h2', title: 'Judul 2 (H2)', class: 'ck-heading_heading2' },
                            { model: 'heading3', view: 'h3', title: 'Subjudul (H3)', class: 'ck-heading_heading3' },
                            { model: 'heading4', view: 'h4', title: 'Subjudul Kecil (H4)', class: 'ck-heading_heading4' },
                        ]
                    },
                    fontFamily: {
                        supportAllValues: true
                    },
                    fontSize: {
                        options: [10, 12, 14, 'default', 16, 18, 20, 24],
                        supportAllValues: true
                    },
                    htmlSupport: {
                        allow: [
                            { name: /.*/, attributes: true, classes: true, styles: true }
                        ]
                    },
                    image: {
                        toolbar: [
                            'imageTextAlternative',
                            'toggleImageCaption',
                            'imageStyle:inline',
                            'imageStyle:block',
                            'imageStyle:side'
                        ]
                    },
                    removePlugins: commercialRemovePlugins,
                });
            } catch (e) {
                try {
                    ckInstance = await Creator.create(el, {
                        extraPlugins: [KdkmpTelegramUploadAdapterPlugin],
                        toolbar: { shouldNotGroupWhenFull: true },
                        removePlugins: commercialRemovePlugins,
                    });
                } catch (err2) {
                    // Fallback aman ke textarea biasa bila CDN gagal dimuat
                }
            } finally {
                ckBooting = false;
            }

            if (ckInstance) {
                let deleteSyncTimer = null;
                ckInstance.model.document.on('change:data', () => {
                    if (deleteSyncTimer) clearTimeout(deleteSyncTimer);
                    deleteSyncTimer = setTimeout(() => {
                        self.syncDeletedEditorImages();
                    }, 350);
                });
            }
        },

        switchType(nextType) {
            this.type = nextType;
            this.fullPreviewOpen = false;
            if (nextType === 'catatan') {
                this.$nextTick(() => this.initCkEditor());
            }
        },

        syncBeforeSubmit() {
            this.formSubmitted = true;
            const el = document.getElementById('kdkmp-ckeditor-page');
            if (ckInstance && el && this.type === 'catatan') {
                el.value = ckInstance.getData();
            }
        },

        getCurrentHtml() {
            if (ckInstance) return ckInstance.getData();
            return document.getElementById('kdkmp-ckeditor-page')?.value || '';
        },

        toggleFullPreview() {
            this.fullPreviewOpen = !this.fullPreviewOpen;
            if (this.fullPreviewOpen) {
                const html = this.getCurrentHtml();
                this.$nextTick(() => {
                    const body = this.$refs.fullPreviewBody;
                    if (!body) return;
                    body.innerHTML = html || '<p class="text-slate-400 italic">Catatan masih kosong.</p>';
                    if (typeof window.renderMathInElement === 'function') {
                        window.renderMathInElement(body, {
                            delimiters: [
                                { left: '$$', right: '$$', display: true },
                                { left: '$', right: '$', display: false },
                            ],
                            throwOnError: false,
                        });
                    }
                });
            }
        },

        generateStrongPassword() {
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%&*';
            let out = '';
            const arr = new Uint32Array(16);
            if (window.crypto && window.crypto.getRandomValues) {
                window.crypto.getRandomValues(arr);
                for (let i = 0; i < 16; i++) out += chars[arr[i] % chars.length];
            } else {
                for (let i = 0; i < 16; i++) out += chars[Math.floor(Math.random() * chars.length)];
            }
            this.passwordVal = out;
            this.showPassword = true;
        },

        openLatexHelper() {
            this.latexOpen = true;
            this.$nextTick(() => this.renderLatexPreview());
        },

        renderLatexPreview() {
            const box = this.$refs.latexPreviewBox;
            if (!box) return;
            const expr = (this.latexExpr || '').trim();
            if (!expr) {
                box.innerHTML = '<span class="text-xs text-slate-400">Ketik rumus LaTeX di atas...</span>';
                return;
            }
            if (typeof window.katex !== 'undefined') {
                try {
                    window.katex.render(expr, box, {
                        displayMode: this.latexMode === 'block',
                        throwOnError: false,
                    });
                    return;
                } catch (e) {}
            }
            box.textContent = this.latexMode === 'block' ? `$$${expr}$$` : `$${expr}$`;
        },

        insertLatexIntoEditor() {
            const expr = (this.latexExpr || '').trim();
            if (!expr) {
                this.latexOpen = false;
                return;
            }
            const wrapped = this.latexMode === 'block' ? `$$${expr}$$` : `$${expr}$`;
            if (ckInstance) {
                ckInstance.model.change(writer => {
                    const insertPos = ckInstance.model.document.selection.getFirstPosition();
                    writer.insertText(wrapped + ' ', insertPos);
                });
                ckInstance.editing.view.focus();
            } else {
                const ta = document.getElementById('kdkmp-ckeditor-page');
                if (ta) {
                    ta.value = (ta.value ? ta.value + '\n' : '') + wrapped;
                }
            }
            this.latexOpen = false;
        },
    };
};
</script>
@endpush
