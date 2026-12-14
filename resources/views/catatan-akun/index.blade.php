@extends('layouts.app')
@section('title', 'Catatan & Akun')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">
    <style>
        .kdkmp-rich-note {
            font-size: 13.5px;
            line-height: 1.75;
            color: #1e293b;
        }
        .kdkmp-rich-note h1, .kdkmp-rich-note h2, .kdkmp-rich-note h3, .kdkmp-rich-note h4 {
            font-weight: 800;
            color: #134E5E;
            margin: 0.9em 0 0.4em;
            line-height: 1.3;
        }
        .kdkmp-rich-note h1 { font-size: 1.3rem; }
        .kdkmp-rich-note h2 { font-size: 1.12rem; }
        .kdkmp-rich-note h3 { font-size: 1rem; }
        .kdkmp-rich-note p { margin: 0.45em 0; }
        .kdkmp-rich-note ul { list-style: disc; padding-left: 1.4rem; margin: 0.5em 0; }
        .kdkmp-rich-note ol { list-style: decimal; padding-left: 1.4rem; margin: 0.5em 0; }
        .kdkmp-rich-note blockquote {
            border-left: 4px solid #134E5E;
            background: #f8fafc;
            padding: 0.5rem 0.9rem;
            margin: 0.7em 0;
            color: #475569;
            border-radius: 0.5rem;
        }
        .kdkmp-rich-note pre {
            background: #0f172a;
            color: #e2e8f0;
            padding: 0.85rem 1rem;
            border-radius: 0.75rem;
            overflow-x: auto;
            font-size: 12px;
            margin: 0.7em 0;
        }
        .kdkmp-rich-note code {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.9em;
        }
        .kdkmp-rich-note table {
            width: 100%;
            border-collapse: collapse;
            margin: 0.75em 0;
            font-size: 12px;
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
            padding: 0.45rem 0;
        }
        .kdkmp-rich-note img {
            max-width: 100%;
            height: auto;
            border-radius: 0.65rem;
            border: 1px solid #e2e8f0;
            margin: 0.5rem auto;
            display: block;
        }
    </style>
@endpush

@section('content')
@php
    $canCreate = kdkmp_can('catatan_akun', 'can_create');
    $canEdit = kdkmp_can('catatan_akun', 'can_edit');
    $canDelete = kdkmp_can('catatan_akun', 'can_delete');
    $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
@endphp

<div x-data="kdkmpCatatanAkunPage()" class="space-y-5">
    <!-- Header & CTA ke Halaman Tambah -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-teal-50 text-[#134E5E] border border-teal-200 text-[11px] font-bold mb-1">
                🔐 Brankas Catatan, Rumus &amp; Akun Portal Koperasi
            </div>
            <h1 class="text-xl font-extrabold text-slate-900">Catatan &amp; Akun</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Simpan rumus perhitungan operasional (CKEditor 5 + LaTeX KaTeX) serta kredensial akun portal koperasi (SIMKOPDES, Agriconnect, Pertamina, dll.) dengan enkripsi database.
            </p>
        </div>

        @if($canCreate)
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a
                    href="{{ route('catatan-akun.create', ['type' => 'catatan']) }}"
                    class="px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition inline-flex items-center gap-1.5"
                >
                    <span>+ Tambah Catatan</span>
                </a>
                <a
                    href="{{ route('catatan-akun.create', ['type' => 'akun']) }}"
                    class="px-4 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-xs transition inline-flex items-center gap-1.5"
                >
                    <span>+ Tambah Akun Portal</span>
                </a>
            </div>
        @endif
    </div>

    <!-- Tabs Tipe & Pencarian -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-3">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('catatan-akun.index', array_filter(['q' => $q])) }}"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold border transition {{ $type === '' ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100' }}"
                >
                    Semua <span class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] {{ $type === '' ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-700' }}">{{ $stats['all'] }}</span>
                </a>
                <a
                    href="{{ route('catatan-akun.index', array_filter(['type' => 'catatan', 'q' => $q])) }}"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold border transition {{ $type === 'catatan' ? 'bg-sky-600 text-white border-sky-600' : 'bg-sky-50/70 text-sky-800 border-sky-200 hover:bg-sky-100' }}"
                >
                    📝 Catatan &amp; Rumus <span class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] {{ $type === 'catatan' ? 'bg-white/20 text-white' : 'bg-sky-200/80 text-sky-900' }}">{{ $stats['catatan'] }}</span>
                </a>
                <a
                    href="{{ route('catatan-akun.index', array_filter(['type' => 'akun', 'q' => $q])) }}"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold border transition {{ $type === 'akun' ? 'bg-amber-600 text-white border-amber-600' : 'bg-amber-50/70 text-amber-800 border-amber-200 hover:bg-amber-100' }}"
                >
                    🔑 Akun Portal <span class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] {{ $type === 'akun' ? 'bg-white/20 text-white' : 'bg-amber-200/80 text-amber-900' }}">{{ $stats['akun'] }}</span>
                </a>
            </div>

            <form method="GET" action="{{ route('catatan-akun.index') }}" class="flex flex-wrap items-center gap-2">
                @if($type !== '')
                    <input type="hidden" name="type" value="{{ $type }}">
                @endif
                <input
                    type="text"
                    name="q"
                    value="{{ $q }}"
                    placeholder="Cari judul, deskripsi, username, pembuat..."
                    class="w-full sm:w-72 rounded-xl border border-slate-300 px-3.5 py-2 text-xs focus:border-[#134E5E] focus:outline-none"
                >
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Cari</button>
                @if($q !== '' || $type !== '')
                    <a href="{{ route('catatan-akun.index') }}" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
                @endif
            </form>
        </div>
    </div>

    <!-- Daftar Kartu Catatan & Akun -->
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
        @forelse($items as $item)
            @php
                $createdWib = $item->created_at ? format_tanggal_id($item->created_at->copy()->setTimezone($tz), true) : '-';
                $updatedWib = $item->updated_at ? format_tanggal_id($item->updated_at->copy()->setTimezone($tz), true) : '-';
                $firstUrl = null;
                if ($item->short_description && preg_match('#https?://[^\s<>"\']+#i', $item->short_description, $mUrl)) {
                    $firstUrl = $mUrl[0];
                }
            @endphp
            <div class="bg-white rounded-2xl border {{ $item->isAccount() ? 'border-amber-200/90' : 'border-sky-200/90' }} shadow-2xs p-4 flex flex-col justify-between gap-3">
                <div class="space-y-2.5">
                    <!-- Badge Tipe & Aksi Edit/Hapus -->
                    <div class="flex items-start justify-between gap-2">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $item->isAccount() ? 'bg-amber-100 text-amber-800 border border-amber-200' : 'bg-sky-100 text-sky-800 border border-sky-200' }}">
                            {{ $item->isAccount() ? '🔑 Akun' : '📝 Catatan' }}
                        </span>

                        <div class="flex items-center gap-1 shrink-0">
                            @if($item->isAccount())
                                <button
                                    type="button"
                                    @click="openPrintAccountDialog({{ $item->id }}, @js($item->title))"
                                    title="Cetak Kartu Akun (A4)"
                                    aria-label="Cetak"
                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-amber-50 hover:bg-amber-600 text-amber-800 hover:text-white transition cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
                                </button>
                            @else
                                <a
                                    href="{{ route('catatan-akun.print', $item) }}"
                                    target="_blank"
                                    title="Cetak Catatan Ber-Kop Resmi (A4)"
                                    aria-label="Cetak"
                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-sky-50 hover:bg-sky-600 text-sky-700 hover:text-white transition"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
                                </a>
                            @endif
                            @if($canEdit)
                                <a
                                    href="{{ route('catatan-akun.edit', $item) }}"
                                    title="Edit {{ $item->isAccount() ? 'Akun' : 'Catatan' }}"
                                    aria-label="Edit"
                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition"
                                >
                                    <x-action-icon name="edit" />
                                </a>
                            @endif
                            @if($canDelete)
                                <form action="{{ route('catatan-akun.destroy', $item) }}" method="POST" data-confirm="Hapus {{ $item->isAccount() ? 'Akun' : 'Catatan' }} '{{ $item->title }}'?">
                                    @csrf @method('DELETE')
                                    <button
                                        type="submit"
                                        title="Hapus"
                                        aria-label="Hapus"
                                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"
                                    >
                                        <x-action-icon name="delete" />
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <!-- Judul & Deskripsi Singkat -->
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 leading-snug">{{ $item->title }}</h3>
                        @if($item->short_description)
                            <p class="text-xs text-slate-600 mt-1 line-clamp-2 break-words">{{ $item->short_description }}</p>
                        @endif
                        @if($firstUrl)
                            <a href="{{ $firstUrl }}" target="_blank" rel="noopener noreferrer"
                               class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#134E5E] text-[10px] font-bold transition">
                                Buka Tautan Portal ↗
                            </a>
                        @endif
                    </div>

                    <!-- Panel Khusus Akun vs Tombol Baca Catatan -->
                    @if($item->isAccount())
                        <div class="rounded-xl border border-amber-200/80 bg-amber-50/50 p-3 space-y-2 text-xs">
                            <div>
                                <div class="text-[10px] font-bold text-slate-500 uppercase">Username / ID Login</div>
                                <div class="mt-0.5 flex items-center justify-between gap-2">
                                    <span class="font-mono font-bold text-slate-900 truncate">{{ $item->username ?: '-' }}</span>
                                    @if($item->username)
                                        <button
                                            type="button"
                                            @click="copyText(@js($item->username), 'Username berhasil disalin!')"
                                            class="px-2 py-1 rounded-lg bg-white hover:bg-amber-100 border border-amber-300 text-amber-900 text-[10px] font-bold shrink-0 cursor-pointer transition"
                                        >
                                            📋 Salin Username
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <div class="pt-1.5 border-t border-amber-200/60">
                                <div class="text-[10px] font-bold text-slate-500 uppercase">Password (Terenkripsi)</div>
                                <div class="mt-0.5 flex items-center justify-between gap-1.5">
                                    <span
                                        class="font-mono font-bold text-slate-900 truncate"
                                        x-text="revealedMap[{{ $item->id }}] ? revealedMap[{{ $item->id }}] : '••••••••'"
                                    >••••••••</span>

                                    <div class="flex items-center gap-1 shrink-0">
                                        <button
                                            type="button"
                                            @click="toggleRevealPassword({{ $item->id }})"
                                            :title="revealedMap[{{ $item->id }}] ? 'Sembunyikan Password' : 'Intip Password'"
                                            class="w-7 h-7 rounded-lg bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 inline-flex items-center justify-center cursor-pointer transition"
                                        >
                                            <svg x-show="!revealedMap[{{ $item->id }}]" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            <svg x-show="revealedMap[{{ $item->id }}]" x-cloak class="w-3.5 h-3.5 text-amber-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                                        </button>
                                        <button
                                            type="button"
                                            @click="copyAccountPassword({{ $item->id }})"
                                            class="px-2 py-1 rounded-lg bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-[10px] font-bold cursor-pointer transition"
                                        >
                                            🔑 Salin Password
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @else
                        @php
                            $attCount = is_array($item->attachments) ? count($item->attachments) : 0;
                        @endphp
                        <div class="pt-1 space-y-1.5">
                            @if($attCount > 0)
                                <div class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-teal-50 border border-teal-200 text-[10px] font-bold text-[#134E5E]">
                                    <span>🖼️ {{ $attCount }} gambar lampiran (Telegram Cloud)</span>
                                </div>
                            @endif
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    @click="openReadNote({{ $item->id }})"
                                    class="py-2 px-2.5 rounded-xl bg-sky-50 hover:bg-sky-600 text-sky-800 hover:text-white border border-sky-200 text-xs font-bold transition cursor-pointer flex items-center justify-center gap-1"
                                >
                                    <span>📖 Baca</span>
                                </button>
                                <a
                                    href="{{ route('catatan-akun.print', $item) }}"
                                    target="_blank"
                                    class="py-2 px-2.5 rounded-xl bg-slate-50 hover:bg-[#134E5E] text-slate-700 hover:text-white border border-slate-200 text-xs font-bold transition flex items-center justify-center gap-1"
                                >
                                    <span>🖨️ Cetak A4</span>
                                </a>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Footer Metadata -->
                <div class="pt-2.5 border-t border-slate-100 text-[10px] text-slate-500 space-y-0.5">
                    <div class="flex items-center justify-between gap-2">
                        <span>Pembuat: <strong class="text-slate-700">{{ $item->creator?->name ?? 'Sistem' }}</strong></span>
                        @if($item->updated_by && $item->updated_by !== $item->created_by)
                            <span>Ubah: <strong class="text-slate-700">{{ $item->updater?->name ?? '-' }}</strong></span>
                        @endif
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span>Buat: {{ $createdWib }}</span>
                        <span>Ubah: {{ $updatedWib }}</span>
                    </div>
                </div>
            </div>
        @empty
            <div class="md:col-span-2 xl:col-span-3 bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center space-y-2">
                <div class="text-2xl">🗂️</div>
                <div class="text-sm font-bold text-slate-700">Belum ada data Catatan atau Akun Portal</div>
                <p class="text-xs text-slate-500">Simpan rumus perhitungan operasional, SOP internal, maupun akun login portal penting koperasi di sini.</p>
                @if($canCreate)
                    <a href="{{ route('catatan-akun.create') }}" class="inline-block mt-2 px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">
                        + Tambah Catatan / Akun Pertama
                    </a>
                @endif
            </div>
        @endforelse
    </div>

    {{ $items->links('vendor.pagination.simkopdes') }}

    <!-- Modal Baca Catatan (Rendered HTML + KaTeX) -->
    <div x-show="readOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-xs overflow-y-auto">
        <div @click.outside="readOpen = false" class="bg-white rounded-3xl max-w-4xl w-full p-5 sm:p-6 my-6 shadow-2xl max-h-[90vh] flex flex-col overflow-hidden">
            <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                <div>
                    <span class="px-2.5 py-0.5 rounded-full bg-sky-100 text-sky-800 text-[10px] font-extrabold">📝 Catatan &amp; Rumus</span>
                    <h3 class="text-base sm:text-lg font-extrabold text-[#134E5E] mt-1" x-text="readItem?.title || '-'"></h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">
                        Pembuat: <strong x-text="readItem?.creator_name || '-'"></strong>
                        &bull; Diubah: <span x-text="readItem?.updated_at_wib || '-'"></span>
                    </p>
                </div>
                <button type="button" @click="readOpen = false" class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold cursor-pointer shrink-0">✕</button>
            </div>

            <div class="py-4 overflow-y-auto space-y-3 flex-1">
                <div x-show="readItem?.short_description" class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 text-xs text-slate-600" x-text="readItem?.short_description"></div>
                <div x-ref="readBody" class="kdkmp-rich-note"></div>
            </div>

            <div class="pt-3 border-t border-slate-100 flex flex-wrap justify-end gap-2">
                <a :href="readItem ? window.appUrl(`/catatan-akun/${readItem.id}/cetak`) : '#'" target="_blank" class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold">
                    🖨️ Cetak A4 Ber-Kop
                </a>
                @if($canEdit)
                    <a :href="readItem ? window.appUrl(`/catatan-akun/${readItem.id}/edit`) : '#'" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">
                        ✏️ Edit Catatan
                    </a>
                @endif
                <button type="button" @click="readOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js"></script>
<script>
window.kdkmpCatatanAkunPage = function () {
    const csrfToken = () => document.querySelector('meta[name=csrf-token]')?.content || '';

    return {
        revealedMap: {},
        readOpen: false,
        readItem: null,

        async openReadNote(id) {
            try {
                const res = await fetch(window.appUrl(`/catatan-akun/${id}/detail`), {
                    headers: { 'Accept': 'application/json' }
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    window.showToast?.('error', json.message || 'Gagal memuat catatan.');
                    return;
                }
                this.readItem = json.item;
                this.readOpen = true;
                this.$nextTick(() => {
                    const bodyEl = this.$refs.readBody;
                    if (!bodyEl) return;
                    bodyEl.innerHTML = json.item.content || '<p class="text-slate-400 italic">Catatan masih kosong.</p>';
                    if (typeof window.renderMathInElement === 'function') {
                        window.renderMathInElement(bodyEl, {
                            delimiters: [
                                { left: '$$', right: '$$', display: true },
                                { left: '$', right: '$', display: false },
                            ],
                            throwOnError: false,
                        });
                    }
                });
            } catch (e) {
                window.showToast?.('error', 'Gagal memuat catatan dari server.');
            }
        },

        async fetchRevealedPassword(id) {
            if (this.revealedMap[id]) return this.revealedMap[id];
            const res = await fetch(window.appUrl(`/catatan-akun/${id}/reveal`), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'Accept': 'application/json',
                },
                body: JSON.stringify({}),
            });
            const json = await res.json();
            if (!res.ok || !json.ok) {
                throw new Error(json.message || 'Gagal membuka password.');
            }
            return json.password || '';
        },

        async toggleRevealPassword(id) {
            if (this.revealedMap[id]) {
                delete this.revealedMap[id];
                this.revealedMap = { ...this.revealedMap };
                return;
            }
            try {
                const pwd = await this.fetchRevealedPassword(id);
                this.revealedMap = { ...this.revealedMap, [id]: pwd || '(kosong)' };
            } catch (e) {
                window.showToast?.('error', e.message || 'Gagal mengintip password.');
            }
        },

        async copyAccountPassword(id) {
            try {
                const pwd = await this.fetchRevealedPassword(id);
                await this.copyText(pwd, 'Password berhasil disalin ke clipboard!');
            } catch (e) {
                window.showToast?.('error', e.message || 'Gagal menyalin password.');
            }
        },

        async copyText(val, successMsg = 'Berhasil disalin!') {
            try {
                await navigator.clipboard.writeText(String(val ?? ''));
                window.showToast?.('success', successMsg);
            } catch (e) {
                window.showToast?.('error', 'Browser menolak akses clipboard.');
            }
        },

        async openPrintAccountDialog(id, title) {
            const maskedUrl = window.appUrl(`/catatan-akun/${id}/cetak`);
            const visibleUrl = window.appUrl(`/catatan-akun/${id}/cetak?show_password=1`);

            if (!window.Swal?.fire) {
                window.open(maskedUrl, '_blank', 'noopener');
                return;
            }

            const res = await window.Swal.fire({
                title: 'Cetak Kartu Akun Portal?',
                html: `<p class="text-xs text-slate-600">Pilih mode tampilan password untuk <strong>${String(title || '').replace(/[<>&"]/g, '')}</strong>:</p>`,
                icon: 'question',
                showDenyButton: true,
                showCancelButton: true,
                confirmButtonText: '🔒 Password Tersensor (••••••••)',
                denyButtonText: '👁️ Password Terlihat',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#134E5E',
                denyButtonColor: '#d97706',
                cancelButtonColor: '#64748b',
            });

            if (res.isConfirmed) {
                window.open(maskedUrl, '_blank', 'noopener');
                return;
            }

            if (res.isDenied) {
                const confirmVisible = await window.Swal.fire({
                    title: 'Konfirmasi Cetak Password Terlihat',
                    text: 'Password asli akan tampil dan tercetak pada dokumen fisik/PDF. Pastikan dokumen disimpan di tempat aman.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Lanjutkan Cetak',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#d97706',
                });
                if (confirmVisible.isConfirmed) {
                    window.open(visibleUrl, '_blank', 'noopener');
                }
            }
        },
    };
};
</script>
@endpush
