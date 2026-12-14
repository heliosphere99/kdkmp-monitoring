@extends('layouts.print-a4')
@section('title', ($noteAccount->isAccount() ? 'Kartu Akun: ' : 'Catatan: ') . $noteAccount->title)
@section('back_url', route('catatan-akun.index'))
@section('doc_heading', $noteAccount->isAccount() ? 'Cetak Kartu Akun Portal Resmi (A4)' : 'Cetak Dokumen Catatan & Rumus (A4)')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">
    <style>
        .kdkmp-rich-note {
            font-size: 12.5px;
            line-height: 1.72;
            color: #1e293b;
        }
        .kdkmp-rich-note h1, .kdkmp-rich-note h2, .kdkmp-rich-note h3, .kdkmp-rich-note h4 {
            font-weight: 800;
            color: #134E5E;
            margin: 0.85em 0 0.35em;
            line-height: 1.3;
        }
        .kdkmp-rich-note h1 { font-size: 1.22rem; }
        .kdkmp-rich-note h2 { font-size: 1.06rem; }
        .kdkmp-rich-note h3 { font-size: 0.96rem; }
        .kdkmp-rich-note p { margin: 0.4em 0; }
        .kdkmp-rich-note ul { list-style: disc; padding-left: 1.35rem; margin: 0.45em 0; }
        .kdkmp-rich-note ol { list-style: decimal; padding-left: 1.35rem; margin: 0.45em 0; }
        .kdkmp-rich-note blockquote {
            border-left: 4px solid #134E5E;
            background: #f8fafc;
            padding: 0.45rem 0.85rem;
            margin: 0.65em 0;
            color: #475569;
            border-radius: 0.4rem;
        }
        .kdkmp-rich-note pre {
            background: #0f172a;
            color: #e2e8f0;
            padding: 0.75rem 0.95rem;
            border-radius: 0.6rem;
            font-size: 11px;
            margin: 0.65em 0;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .kdkmp-rich-note code {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.88em;
        }
        .kdkmp-rich-note table {
            width: 100%;
            border-collapse: collapse;
            margin: 0.65em 0;
            font-size: 11px;
        }
        .kdkmp-rich-note th, .kdkmp-rich-note td {
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
            text-align: left;
        }
        .kdkmp-rich-note th {
            background: #134E5E;
            color: #fff;
            font-weight: 700;
        }
        .kdkmp-rich-note img {
            max-width: 100%;
            height: auto;
            border-radius: 0.5rem;
            border: 1px solid #e2e8f0;
            margin: 0.55rem auto;
            display: block;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .kdkmp-rich-note figure.image {
            margin: 0.6rem 0;
            text-align: center;
            break-inside: avoid;
        }
        .kdkmp-rich-note figure.image figcaption {
            font-size: 10px;
            color: #64748b;
            margin-top: 4px;
        }
        .kdkmp-rich-note hr {
            border: 0;
            border-top: 1.5px solid #cbd5e1;
            margin: 0.85rem 0;
        }
        .kdkmp-rich-note .katex-display {
            overflow-x: auto;
            padding: 0.35rem 0;
            break-inside: avoid;
        }
    </style>
@endpush

@section('toolbar_extra')
    @if($noteAccount->isAccount())
        <button
            type="button"
            id="btn-toggle-print-password"
            onclick="window.togglePrintPasswordState()"
            class="px-3 py-2 rounded-xl border text-xs font-bold cursor-pointer transition {{ $initialShowPassword ? 'bg-amber-100 border-amber-400 text-amber-900' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50' }}"
        >
            {{ $initialShowPassword ? '🙈 Sembunyikan Password' : '👁️ Tampilkan Password' }}
        </button>
    @endif
    <button
        type="button"
        onclick="if (window.opener) { window.close(); } else { window.location.href = '{{ route('catatan-akun.index') }}'; }"
        class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-600 cursor-pointer transition"
    >
        ✕ Tutup
    </button>
@endsection

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <!-- Judul Dokumen -->
    <div class="text-center mb-4">
        <div class="inline-block px-3 py-0.5 rounded-full text-[9.5px] font-black uppercase tracking-wider {{ $noteAccount->isAccount() ? 'bg-amber-100 text-amber-900 border border-amber-300' : 'bg-sky-100 text-sky-900 border border-sky-300' }}">
            {{ $noteAccount->isAccount() ? 'DOKUMEN KREDENSIAL AKUN PORTAL RESMI KDKMP' : 'DOKUMEN CATATAN & RUMUS OPERASIONAL KDKMP' }}
        </div>
        <h1 class="text-base font-black text-slate-900 mt-1.5">{{ $noteAccount->title }}</h1>
        @if($noteAccount->short_description)
            <p class="text-[11px] text-slate-600 mt-0.5 max-w-2xl mx-auto">{{ $noteAccount->short_description }}</p>
        @endif
        <div class="text-[10px] text-slate-500 mt-1">
            Dicetak: {{ $printedAt }} oleh <strong>{{ $printedBy }}</strong>
        </div>
    </div>

    <!-- Kotak Metadata -->
    <div class="grid grid-cols-3 gap-2 mb-4 text-[10px] border border-slate-300 rounded-xl bg-slate-50/70 p-2.5">
        <div>
            <div class="text-slate-500 font-semibold">Pembuat Data</div>
            <div class="font-bold text-slate-900">{{ $noteAccount->creator?->name ?? 'Sistem' }}</div>
        </div>
        <div>
            <div class="text-slate-500 font-semibold">Tanggal Buat (WIB)</div>
            <div class="font-bold text-slate-900">{{ $createdAtWib }}</div>
        </div>
        <div>
            <div class="text-slate-500 font-semibold">Terakhir Diubah (WIB)</div>
            <div class="font-bold text-slate-900">
                {{ $updatedAtWib }}
                @if($noteAccount->updater && $noteAccount->updater->id !== $noteAccount->creator?->id)
                    ({{ $noteAccount->updater->name }})
                @endif
            </div>
        </div>
    </div>

    @if($noteAccount->isAccount())
        <!-- Kartu Cetak Akun Portal Resmi -->
        <div class="rounded-2xl border-2 border-amber-300 bg-amber-50/30 p-4 space-y-3 mb-4">
            <table class="w-full border-collapse text-[11.5px]">
                <tbody>
                    <tr>
                        <th class="border border-slate-300 bg-slate-100 px-3 py-2 text-left w-48 font-bold text-slate-700">Nama Layanan / Portal</th>
                        <td class="border border-slate-300 bg-white px-3 py-2 font-extrabold text-slate-900">{{ $noteAccount->title }}</td>
                    </tr>
                    <tr>
                        <th class="border border-slate-300 bg-slate-100 px-3 py-2 text-left font-bold text-slate-700">URL / Keterangan</th>
                        <td class="border border-slate-300 bg-white px-3 py-2 text-slate-700">{{ $noteAccount->short_description ?: '-' }}</td>
                    </tr>
                    <tr>
                        <th class="border border-slate-300 bg-slate-100 px-3 py-2 text-left font-bold text-slate-700">Username / ID Login</th>
                        <td class="border border-slate-300 bg-white px-3 py-2 font-mono font-bold text-[#134E5E]">{{ $noteAccount->username ?: '-' }}</td>
                    </tr>
                    <tr>
                        <th class="border border-slate-300 bg-slate-100 px-3 py-2 text-left font-bold text-slate-700">Password Akses</th>
                        <td class="border border-slate-300 bg-white px-3 py-2">
                            <span id="print-account-password-value" class="font-mono font-extrabold text-sm tracking-wider text-slate-900">
                                {{ $initialShowPassword ? ($noteAccount->password ?: '(kosong)') : '••••••••' }}
                            </span>
                            <span id="print-account-password-badge" class="ml-2 px-2 py-0.5 rounded text-[9px] font-bold uppercase {{ $initialShowPassword ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-600' }}">
                                {{ $initialShowPassword ? 'TERBUKA / RAHASIA' : 'TERSENSOR' }}
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div class="rounded-xl border border-rose-200 bg-rose-50/70 px-3 py-2 text-[10px] text-rose-900">
                <strong>PERHATIAN KERAHASIAAN:</strong> Dokumen kredensial akun portal koperasi bersifat rahasia. Simpan di tempat terkunci dan jangan bagikan foto atau salinan dokumen yang menampilkan password terbuka kepada pihak yang tidak berwenang.
            </div>
        </div>
    @else
        <!-- Isi Catatan & Rumus KaTeX + Lampiran Gambar Telegram -->
        <div class="rounded-2xl border border-slate-300 bg-white p-4 mb-5">
            <div id="kdkmp-print-note-body" class="kdkmp-rich-note">
                @if(!empty($renderedContent))
                    {!! $renderedContent !!}
                @else
                    <p class="text-slate-400 italic">Catatan ini belum memiliki isi konten.</p>
                @endif
            </div>
        </div>
    @endif

    <!-- Blok Tanda Tangan Pengesahan -->
    <div class="mt-8 pt-2 grid grid-cols-2 gap-8 text-[11px] break-inside-avoid">
        <div class="text-center">
            @if(! $noteAccount->isAccount())
                <div class="text-slate-600">&nbsp;</div>
                <div class="font-bold text-slate-800 mt-0.5">Pembuat / Penyusun Catatan,</div>
                <div class="h-16"></div>
                <div class="font-extrabold text-slate-900 underline">{{ $noteAccount->creator?->name ?? $printedBy }}</div>
                <div class="text-[10px] text-slate-500">Petugas KDKMP</div>
            @endif
        </div>
        <div class="text-center">
            <div class="text-slate-700">{{ $kabupatenKota }}, {{ $printedDateOnly }}</div>
            <div class="font-bold text-slate-800 mt-0.5">Mengetahui / Mengesahkan,</div>
            <div class="h-16"></div>
            <div class="font-extrabold text-slate-900 underline">{{ $managerName }}</div>
            <div class="text-[10px] text-slate-500">Manajer KDKMP</div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const noteBody = document.getElementById('kdkmp-print-note-body');
            if (noteBody && typeof window.renderMathInElement === 'function') {
                window.renderMathInElement(noteBody, {
                    delimiters: [
                        { left: '$$', right: '$$', display: true },
                        { left: '$', right: '$', display: false },
                    ],
                    throwOnError: false,
                });
            }
        });

        @if($noteAccount->isAccount())
        (function () {
            let passwordVisible = {{ $initialShowPassword ? 'true' : 'false' }};
            let loadedPassword = @js($initialShowPassword ? (string) ($noteAccount->password ?: '(kosong)') : null);
            const revealUrl = @js(route('catatan-akun.reveal', $noteAccount));
            const csrfToken = @js(csrf_token());

            function applyPasswordDisplay() {
                const valEl = document.getElementById('print-account-password-value');
                const badgeEl = document.getElementById('print-account-password-badge');
                const btnEl = document.getElementById('btn-toggle-print-password');
                if (valEl) valEl.textContent = passwordVisible ? (loadedPassword || '(kosong)') : '••••••••';
                if (badgeEl) {
                    badgeEl.textContent = passwordVisible ? 'TERBUKA / RAHASIA' : 'TERSENSOR';
                    badgeEl.className = 'ml-2 px-2 py-0.5 rounded text-[9px] font-bold uppercase ' + (passwordVisible ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-600');
                }
                if (btnEl) {
                    btnEl.textContent = passwordVisible ? '🙈 Sembunyikan Password' : '👁️ Tampilkan Password';
                    btnEl.className = 'px-3 py-2 rounded-xl border text-xs font-bold cursor-pointer transition ' + (passwordVisible ? 'bg-amber-100 border-amber-400 text-amber-900' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50');
                }
            }

            window.togglePrintPasswordState = async function () {
                if (passwordVisible) {
                    passwordVisible = false;
                    applyPasswordDisplay();
                    return;
                }

                if (window.Swal?.fire) {
                    const res = await window.Swal.fire({
                        title: 'Tampilkan Password pada Dokumen Cetak?',
                        html: '<p class="text-sm text-slate-600">Password asli akan ditampilkan dan ikut tercetak ke kertas / PDF. Pastikan dokumen cetak disimpan di tempat aman.</p>',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Tampilkan Password',
                        cancelButtonText: 'Tetap Tersensor',
                        confirmButtonColor: '#d97706',
                        cancelButtonColor: '#64748b',
                    });
                    if (!res.isConfirmed) return;
                } else if (!confirm('Tampilkan password asli pada halaman cetak? Pastikan dokumen disimpan aman.')) {
                    return;
                }

                if (loadedPassword === null) {
                    try {
                        const resp = await fetch(revealUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({}),
                        });
                        const json = await resp.json();
                        if (!resp.ok || !json.ok) {
                            throw new Error(json.message || 'Gagal mengambil password.');
                        }
                        loadedPassword = json.password || '(kosong)';
                    } catch (err) {
                        if (window.Swal?.fire) {
                            window.Swal.fire('Gagal', err.message || 'Tidak dapat memuat password.', 'error');
                        } else {
                            alert(err.message || 'Tidak dapat memuat password.');
                        }
                        return;
                    }
                }

                passwordVisible = true;
                applyPasswordDisplay();
            };
        })();
        @endif
    </script>
@endpush
