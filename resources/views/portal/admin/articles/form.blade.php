@extends('layouts.app')
@section('title', ($mode === 'edit' ? 'Edit Artikel: '.$article->title : 'Tulis Artikel Baru'))

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">
    <style>
        .ck-editor__editable_inline { min-height: 360px; font-size: 14px; line-height: 1.75; }
        .kdkmp-rich-note { font-size: 13.5px; line-height: 1.75; color: #1e293b; }
        .kdkmp-rich-note h1, .kdkmp-rich-note h2, .kdkmp-rich-note h3 { font-weight: 800; color: #134E5E; margin: 0.9em 0 0.4em; }
        .kdkmp-rich-note ul { list-style: disc; padding-left: 1.4rem; }
        .kdkmp-rich-note ol { list-style: decimal; padding-left: 1.4rem; }
        .kdkmp-rich-note img { max-width: 100%; height: auto; border-radius: 0.65rem; margin: 0.5rem auto; display: block; }
    </style>
@endpush

@section('content')
@php
    $isEdit = $mode === 'edit';
    $actionUrl = $isEdit ? route('portal.articles.update', $article) : route('portal.articles.store');
@endphp

<div x-data="kdkmpPortalArticleForm()" class="space-y-5">
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <div class="text-xs text-slate-500 mb-1">
                <a href="{{ route('portal.articles.index') }}" @click.prevent="cancelAndCleanup($event.currentTarget.href)" class="font-bold text-[#134E5E] hover:underline">&larr; Kembali ke Artikel Publik</a>
            </div>
            <h1 class="text-xl font-extrabold text-slate-900">{{ $isEdit ? 'Edit Artikel Publik' : 'Tulis Artikel Publik Baru' }}</h1>
            <p class="text-xs text-slate-500">Gambar sampul &amp; gambar inline CKEditor otomatis dikompres &le; 1 MB ke Telegram Cloud.</p>
        </div>
        <a href="{{ route('portal.articles.index') }}" @click.prevent="cancelAndCleanup($event.currentTarget.href)" class="px-4 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 self-start sm:self-auto">&larr; Batal</a>
    </div>

    <form action="{{ $actionUrl }}" method="POST" enctype="multipart/form-data" @submit="syncBeforeSubmit()" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 sm:p-6 space-y-5 text-xs">
        @csrf
        @if($isEdit) @method('PUT') @endif
        <input type="hidden" name="attachments_json" :value="JSON.stringify(activeAttachments)">

        <div class="grid lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Judul Artikel *</label>
                <input type="text" name="title" value="{{ old('title', $article->title) }}" required placeholder="Contoh: Penyaluran Beras SPHP & Pupuk Subsidi Tahap IV" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                @error('title') <p class="text-rose-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Status Publikasi *</label>
                <select name="status" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    <option value="draft" @selected(old('status', $article->status) === 'draft')>Draft (Belum Tampil)</option>
                    <option value="published" @selected(old('status', $article->status) === 'published')>Published (Tampil di Publik)</option>
                </select>
            </div>
        </div>

        <div class="grid lg:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Ringkasan Singkat (Excerpt)</label>
                <textarea name="excerpt" rows="3" placeholder="Ringkasan pendek artikel untuk kartu beranda..." class="w-full rounded-xl border border-slate-300 p-3 text-xs">{{ old('excerpt', $article->excerpt) }}</textarea>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Foto Sampul / Thumbnail (Rekomendasi 1280 × 720 px, Rasio 16:9 &bull; Telegram Cloud &le; 1 MB)</label>
                <input type="file" name="thumbnail" accept="image/jpeg,image/png,image/webp" class="w-full rounded-xl border border-slate-300 p-2 text-xs">
                @if($article->thumbnail_file_id)
                    <div class="mt-2 flex items-center gap-2">
                        <img src="{{ route('portal.media', $article->thumbnail_file_id) }}" class="h-12 w-20 object-cover rounded-lg border border-slate-200">
                        <span class="text-[11px] text-slate-500">Thumbnail saat ini tersimpan di Telegram Cloud.</span>
                    </div>
                @endif
            </div>
        </div>

        <div class="space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <label class="font-extrabold text-slate-700 uppercase">Isi Artikel (CKEditor 5 + Gambar Telegram + KaTeX)</label>
                <div class="flex gap-2">
                    <button type="button" @click="toggleFullPreview()" class="px-3 py-1.5 rounded-xl border border-slate-300 font-bold cursor-pointer" x-text="fullPreviewOpen ? '✏️ Mode Editor' : '👁️ Preview KaTeX'"></button>
                    <button type="button" @click="openLatexHelper()" class="px-3 py-1.5 rounded-xl bg-sky-600 text-white font-bold cursor-pointer">∑ Sisipkan Rumus LaTeX</button>
                </div>
            </div>

            <div x-show="!fullPreviewOpen" class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-xl bg-teal-50/70 border border-teal-200 text-[11px] text-[#134E5E]">
                    <span>☁️ Unggah gambar via tombol foto toolbar / tempel langsung (rekomendasi lebar <strong>800&ndash;1200 px</strong>, kompres &le; 1 MB ke Telegram Cloud; hapus dari editor otomatis menghapus di Telegram).</span>
                    <span class="font-bold" x-text="`${activeAttachments.length} gambar inline`"></span>
                </div>
                <textarea id="kdkmp-article-ckeditor" name="content" rows="16" class="w-full rounded-xl border border-slate-300 p-3">{{ old('content', $article->content) }}</textarea>
            </div>

            <div x-show="fullPreviewOpen" x-cloak class="rounded-2xl border-2 border-sky-200 bg-slate-50 p-4">
                <div x-ref="fullPreviewBody" class="kdkmp-rich-note bg-white rounded-xl border border-slate-200 p-5 min-h-[240px]"></div>
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
            <a href="{{ route('portal.articles.index') }}" @click.prevent="cancelAndCleanup($event.currentTarget.href)" class="px-4 py-2.5 rounded-xl border border-slate-200 font-bold text-slate-600">Batal</a>
            <button type="submit" :disabled="uploadingImageCount > 0" class="px-6 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-60 text-white font-bold cursor-pointer">
                💾 {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Artikel' }}
            </button>
        </div>
    </form>

    <!-- Modal Helper LaTeX -->
    <div x-show="latexOpen" x-cloak class="fixed inset-0 z-[65] flex items-center justify-center p-4 bg-slate-900/60">
        <div @click.outside="latexOpen = false" class="bg-white rounded-2xl max-w-lg w-full p-5 shadow-2xl space-y-3 text-xs">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                <h4 class="text-sm font-extrabold text-[#134E5E]">∑ Sisipkan Rumus LaTeX</h4>
                <button type="button" @click="latexOpen = false" class="w-7 h-7 rounded-lg bg-slate-100 font-bold cursor-pointer">✕</button>
            </div>
            <div class="flex gap-2">
                <button type="button" @click="latexMode = 'inline'; renderLatexPreview()" :class="latexMode === 'inline' ? 'bg-[#134E5E] text-white' : 'bg-slate-100'" class="px-3 py-1 rounded-lg font-bold cursor-pointer">Inline ($...$)</button>
                <button type="button" @click="latexMode = 'block'; renderLatexPreview()" :class="latexMode === 'block' ? 'bg-[#134E5E] text-white' : 'bg-slate-100'" class="px-3 py-1 rounded-lg font-bold cursor-pointer">Blok ($$...$$)</button>
            </div>
            <textarea x-model="latexExpr" @input="renderLatexPreview()" rows="3" class="w-full rounded-xl border border-slate-300 p-2 font-mono"></textarea>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                <div x-ref="latexPreviewBox" class="min-h-[38px] flex items-center justify-center"></div>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" @click="latexOpen = false" class="px-3 py-1.5 rounded-xl border border-slate-200 cursor-pointer">Batal</button>
                <button type="button" @click="insertLatexIntoEditor()" class="px-4 py-1.5 rounded-xl bg-[#16A34A] text-white font-bold cursor-pointer">Sisipkan</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@php
    $oldAttRaw = old('attachments_json');
    $oldAttDec = is_string($oldAttRaw) && trim($oldAttRaw) !== '' ? json_decode($oldAttRaw, true) : null;
    $seedAttachments = is_array($oldAttDec)
        ? array_values(array_filter($oldAttDec, 'is_array'))
        : (is_array($article->attachments) ? array_values($article->attachments) : []);
@endphp
<script src="https://cdn.ckeditor.com/ckeditor5/41.4.2/super-build/ckeditor.js"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js"></script>
<script>
window.kdkmpPortalArticleForm = function () {
    let ckInstance = null;
    const csrfToken = () => document.querySelector('meta[name=csrf-token]')?.content || '';
    const initialAttachments = @js($seedAttachments).map(i => ({ ...i, is_new: Boolean(i.is_new) }));

    const commercialRemovePlugins = [
        'AIAssistant', 'CKBox', 'CKFinder', 'EasyImage', 'ExportPdf', 'ExportWord',
        'RealTimeCollaborativeComments', 'RealTimeCollaborativeTrackChanges', 'RealTimeCollaborativeRevisionHistory',
        'PresenceList', 'Comments', 'TrackChanges', 'TrackChangesData', 'RevisionHistory',
        'Pagination', 'WProofreader', 'MathType', 'SlashCommand', 'Template', 'DocumentOutline',
        'FormatPainter', 'TableOfContents', 'PasteFromOfficeEnhanced', 'CaseChange', 'MultiLevelList',
    ];

    return {
        articleId: @js($isEdit ? $article->id : null),
        activeAttachments: [...initialAttachments],
        uploadingImageCount: 0,
        formSubmitted: false,
        inFlightDeletes: new Set(),
        fullPreviewOpen: false,
        latexOpen: false,
        latexMode: 'block',
        latexExpr: '\\text{SHU Anggota} = \\frac{\\text{Belanja Anggota}}{\\text{Total Omzet}} \\times \\text{Alokasi SHU}',

        init() {
            const self = this;
            window.addEventListener('beforeunload', () => {
                if (self.formSubmitted) return;
                const unsaved = self.activeAttachments.filter(a => a.is_new && a.file_id);
                if (!unsaved.length || typeof navigator.sendBeacon !== 'function') return;
                const fd = new FormData();
                fd.append('_token', csrfToken());
                fd.append('items_json', JSON.stringify(unsaved));
                navigator.sendBeacon(window.appUrl('/portal/artikel/delete-image'), fd);
            });
            this.$nextTick(() => this.initCkEditor());
        },

        extractPortalIds(editor) {
            const ids = new Set();
            const html = editor ? editor.getData() : '';
            const rx = /\/portal\/media\/([A-Za-z0-9_-]+)/g;
            let m;
            while ((m = rx.exec(html)) !== null) ids.add(m[1]);
            return ids;
        },

        async syncDeletedEditorImages() {
            if (!ckInstance || this.uploadingImageCount > 0) return;
            const presentIds = this.extractPortalIds(ckInstance);
            const removed = this.activeAttachments.filter(a => a.file_id && !presentIds.has(a.file_id) && !this.inFlightDeletes.has(a.file_id));
            if (!removed.length) return;
            this.activeAttachments = this.activeAttachments.filter(a => presentIds.has(a.file_id));
            for (const item of removed) {
                this.inFlightDeletes.add(item.file_id);
                try {
                    await fetch(window.appUrl('/portal/artikel/delete-image'), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken(), 'Accept': 'application/json' },
                        body: JSON.stringify({ file_id: item.file_id, message_id: item.message_id || null, chat_id: item.chat_id || null, article_id: this.articleId }),
                    });
                } catch (e) {} finally { this.inFlightDeletes.delete(item.file_id); }
            }
        },

        async cancelAndCleanup(targetUrl) {
            this.formSubmitted = true;
            const unsaved = this.activeAttachments.filter(a => a.is_new && a.file_id);
            if (unsaved.length) {
                try {
                    await fetch(window.appUrl('/portal/artikel/delete-image'), {
                        method: 'POST', keepalive: true,
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken(), 'Accept': 'application/json' },
                        body: JSON.stringify({ items: unsaved }),
                    });
                } catch (e) {}
            }
            window.location.href = targetUrl;
        },

        async initCkEditor() {
            const el = document.getElementById('kdkmp-article-ckeditor');
            const Creator = window.CKEDITOR?.ClassicEditor || window.ClassicEditor;
            if (!el || !Creator || ckInstance) return;
            const self = this;

            class PortalArticleAdapter {
                constructor(loader) { this.loader = loader; this.controller = new AbortController(); }
                upload() {
                    return this.loader.file.then(async (file) => {
                        self.uploadingImageCount++;
                        try {
                            const fd = new FormData();
                            fd.append('upload', file);
                            const res = await fetch(window.appUrl('/portal/artikel/upload-image'), {
                                method: 'POST', headers: { 'X-CSRF-TOKEN': csrfToken(), 'Accept': 'application/json' },
                                body: fd, signal: this.controller.signal,
                            });
                            const json = await res.json().catch(() => ({}));
                            if (!res.ok || !json.url) throw new Error(json?.error?.message || 'Gagal upload gambar.');
                            const meta = { file_id: json.file_id, message_id: json.message_id || null, file_size: Number(json.file_size || 0), chat_id: json.chat_id || null, uploaded_at: json.uploaded_at || '', is_new: true };
                            self.activeAttachments = [...self.activeAttachments.filter(a => a.file_id !== meta.file_id), meta];
                            return { default: json.url };
                        } finally { self.uploadingImageCount = Math.max(0, self.uploadingImageCount - 1); }
                    });
                }
                abort() { this.controller.abort(); }
            }

            function PortalUploadPlugin(editor) {
                editor.plugins.get('FileRepository').createUploadAdapter = (loader) => new PortalArticleAdapter(loader);
            }

            try {
                ckInstance = await Creator.create(el, {
                    extraPlugins: [PortalUploadPlugin],
                    toolbar: {
                        items: [
                            'undo', 'redo', '|', 'findAndReplace', '|', 'heading', 'fontSize', 'fontFamily', '|',
                            'fontColor', 'fontBackgroundColor', 'highlight', '|',
                            'bold', 'italic', 'underline', 'strikethrough', 'removeFormat', '|',
                            'alignment', 'bulletedList', 'numberedList', 'todoList', 'outdent', 'indent', '|',
                            'link', 'uploadImage', 'insertTable', 'blockQuote', 'codeBlock', 'horizontalLine', '|', 'sourceEditing'
                        ],
                        shouldNotGroupWhenFull: true,
                    },
                    image: { toolbar: ['imageTextAlternative', 'toggleImageCaption', 'imageStyle:inline', 'imageStyle:block', 'imageStyle:side'] },
                    removePlugins: commercialRemovePlugins,
                });
                let timer = null;
                ckInstance.model.document.on('change:data', () => {
                    if (timer) clearTimeout(timer);
                    timer = setTimeout(() => self.syncDeletedEditorImages(), 350);
                });
            } catch (e) {}
        },

        syncBeforeSubmit() {
            this.formSubmitted = true;
            const el = document.getElementById('kdkmp-article-ckeditor');
            if (ckInstance && el) el.value = ckInstance.getData();
        },

        toggleFullPreview() {
            this.fullPreviewOpen = !this.fullPreviewOpen;
            if (this.fullPreviewOpen) {
                const html = ckInstance ? ckInstance.getData() : (document.getElementById('kdkmp-article-ckeditor')?.value || '');
                this.$nextTick(() => {
                    const body = this.$refs.fullPreviewBody;
                    if (!body) return;
                    body.innerHTML = html || '<p class="text-slate-400 italic">Artikel masih kosong.</p>';
                    window.renderMathInElement?.(body, {
                        delimiters: [{ left: '$$', right: '$$', display: true }, { left: '$', right: '$', display: false }],
                        throwOnError: false,
                    });
                });
            }
        },

        openLatexHelper() { this.latexOpen = true; this.$nextTick(() => this.renderLatexPreview()); },
        renderLatexPreview() {
            const box = this.$refs.latexPreviewBox;
            if (!box) return;
            const expr = (this.latexExpr || '').trim();
            if (window.katex && expr) {
                window.katex.render(expr, box, { displayMode: this.latexMode === 'block', throwOnError: false });
            } else { box.textContent = expr; }
        },
        insertLatexIntoEditor() {
            const expr = (this.latexExpr || '').trim();
            if (expr && ckInstance) {
                const wrapped = this.latexMode === 'block' ? `$$${expr}$$` : `$${expr}$`;
                ckInstance.model.change(w => w.insertText(wrapped + ' ', ckInstance.model.document.selection.getFirstPosition()));
            }
            this.latexOpen = false;
        }
    };
};
</script>
@endpush
