@extends('layouts.app')

@section('title', 'Arsip Surat Masuk & Keluar')

@section('subtabs')
    <a href="{{ route('surat.index', ['tab' => 'masuk']) }}"
       class="py-3 text-sm font-semibold border-b-2 transition inline-flex items-center gap-2 {{ $tab === 'masuk' ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-slate-700' }}">
        <span>📥 Surat Masuk</span>
        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $tab === 'masuk' ? 'bg-[#134E5E] text-white' : 'bg-slate-100 text-slate-600' }}">{{ number_format($counts['masuk']) }}</span>
        @if(($counts['perlu_tindak_lanjut'] ?? 0) > 0)
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">{{ $counts['perlu_tindak_lanjut'] }} perlu tindak lanjut</span>
        @endif
    </a>
    <a href="{{ route('surat.index', ['tab' => 'keluar']) }}"
       class="py-3 text-sm font-semibold border-b-2 transition inline-flex items-center gap-2 {{ $tab === 'keluar' ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-slate-700' }}">
        <span>📤 Surat Keluar</span>
        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $tab === 'keluar' ? 'bg-[#134E5E] text-white' : 'bg-slate-100 text-slate-600' }}">{{ number_format($counts['keluar']) }}</span>
    </a>
@endsection

@section('content')
@php
    $isMasuk = $tab === 'masuk';
    $canCreate = kdkmp_can('surat', 'can_create');
    $canEdit = kdkmp_can('surat', 'can_edit');
    $canDelete = kdkmp_can('surat', 'can_delete');
    $canExport = kdkmp_can('surat', 'can_export');
    $tz = kdkmp_setting('timezone', 'Asia/Jakarta');
    $todayStr = now($tz)->toDateString();
    $oldLetterForm = $errors->any() ? [
        'mode' => old('edit_id') ? 'edit' : 'create',
        'update_url' => old('edit_update_url', ''),
        'type' => old('type', $tab),
        'agenda_number' => old('edit_agenda', ''),
        'letter_number' => old('letter_number', ''),
        'letter_date' => old('letter_date', $todayStr),
        'received_or_sent_date' => old('received_or_sent_date', $todayStr),
        'sender_or_recipient' => old('sender_or_recipient', ''),
        'subject' => old('subject', ''),
        'category' => old('category', 'Biasa'),
        'follow_up_status' => old('follow_up_status', 'Perlu Tindak Lanjut'),
        'disposition_notes' => old('disposition_notes', ''),
    ] : null;
@endphp

<div
    data-kdkmp-ajax-root
    data-kdkmp-partial-zone="surat-index"
    x-data="letterArchiveManager({
        tab: @js($tab),
        storeUrl: @js(route('surat.store')),
        todayStr: @js($todayStr),
        nextAgenda: @js($isMasuk ? $nextAgendaMasuk : $nextAgendaKeluar),
        oldForm: @js($oldLetterForm),
    })"
    class="space-y-4"
>
    <!-- Header Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-emerald-50 text-[#134E5E] text-[11px] font-bold mb-1.5">
                <span class="w-2 h-2 rounded-full bg-[#16A34A]"></span>
                Arsip Telegram Cloud (Tanpa Beban Disk Hosting)
            </div>
            <h1 class="text-xl font-extrabold text-[#134E5E]">
                {{ $isMasuk ? 'Buku Agenda & Arsip Surat Masuk' : 'Buku Agenda & Arsip Surat Keluar' }}
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Scan PDF CamScanner diunggah langsung ke Telegram Cloud (maks. 2 file PDF, maks. 5 MB/file) dengan penomoran agenda otomatis.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($canExport)
                @php $cleanSuratQuery = array_filter(request()->except(['page', 'per_page']), fn($v) => $v !== null && $v !== ''); @endphp
                <a href="{{ route('surat.print', $cleanSuratQuery) }}" target="_blank"
                   data-kdkmp-ajax-export-link
                   data-base-url="{{ route('surat.print') }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-xs transition">
                    <span>🖨 Cetak Buku Agenda A4</span>
                </a>
                <a href="{{ route('surat.excel', $cleanSuratQuery) }}"
                   data-kdkmp-ajax-export-link
                   data-base-url="{{ route('surat.excel') }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition">
                    <span>📊 Export Excel (.xlsx)</span>
                </a>
            @endif
            @if($canCreate)
                <button type="button" @click="openCreate()"
                    class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] text-white text-xs font-bold shadow-xs transition">
                    <span>+ Catat {{ $isMasuk ? 'Surat Masuk' : 'Surat Keluar' }}</span>
                </button>
            @endif
        </div>
    </div>

    @if(! $telegramConfigured)
        <div class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
            <div>
                <strong>Konfigurasi Telegram belum lengkap:</strong> Bot Token &amp; Chat ID diperlukan sebelum mengunggah lampiran scan PDF ke Telegram Cloud. Pencatatan data agenda surat tetap bisa dilakukan.
            </div>
            @if(kdkmp_can('pengaturan', 'can_view'))
                <a href="{{ route('pengaturan.index', ['tab' => 'telegram']) }}" class="px-3 py-1.5 rounded-lg bg-amber-600 text-white font-bold text-[11px] hover:bg-amber-700">Atur Telegram →</a>
            @endif
        </div>
    @endif

    <!-- Filter Panel (Standard DateRangePicker + Anti-Overflow + AJAX) -->
    <form method="GET" action="{{ route('surat.index') }}" data-kdkmp-ajax-filter class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <div class="{{ $isMasuk ? 'lg:col-span-3' : 'lg:col-span-4' }} min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Surat</label>
                <input type="text" name="q" value="{{ $filters['q'] }}"
                       placeholder="No. surat, agenda, perihal, instansi..."
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E] focus:outline-none">
            </div>
            <div class="lg:col-span-3 min-w-0">
                <x-daterangepicker
                    :start-date="$filters['start_date']"
                    :end-date="$filters['end_date']"
                    :allow-empty="true"
                    :ajax="true"
                    :compact="true"
                    label="Rentang Tanggal Surat"
                />
            </div>
            <div class="{{ $isMasuk ? 'lg:col-span-2' : 'lg:col-span-3' }} min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Kategori / Sifat Surat</label>
                <select name="category" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white">
                    <option value="">Semua Kategori</option>
                    @foreach(\App\Models\Letter::CATEGORIES as $cat)
                        <option value="{{ $cat }}" @selected($filters['category'] === $cat)>{{ $cat }}</option>
                    @endforeach
                </select>
            </div>
            @if($isMasuk)
                <div class="lg:col-span-2 min-w-0">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Status Tindak Lanjut</label>
                    <select name="follow_up_status" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white">
                        <option value="">Semua Status</option>
                        @foreach(\App\Models\Letter::FOLLOW_UP_STATUSES as $st)
                            <option value="{{ $st }}" @selected($filters['follow_up_status'] === $st)>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="lg:col-span-2 flex items-center gap-2 min-w-0">
                <button type="submit" class="flex-1 px-3 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer transition whitespace-nowrap">Filter</button>
                <a href="{{ route('surat.index', ['tab' => $tab]) }}" data-kdkmp-ajax-reset data-reset-start="" data-reset-end=""
                   class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-slate-600 text-xs font-bold hover:bg-slate-50 transition whitespace-nowrap shrink-0">Reset</a>
            </div>
        </div>
    </form>

    <!-- Tabel Agenda Surat (AJAX Swap Area) -->
    <div class="relative bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div data-kdkmp-ajax-spinner class="hidden absolute inset-0 z-20 items-center justify-center bg-white/60 backdrop-blur-[1px]">
            <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-xs font-bold text-[#134E5E]">
                <span class="w-3.5 h-3.5 rounded-full border-2 border-[#134E5E] border-t-transparent animate-spin"></span>
                Memuat data...
            </div>
        </div>
        <div data-kdkmp-ajax-swap="table" class="transition-opacity duration-150">
            <div class="overflow-x-auto">
                <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3.5 py-3 text-center w-10">No</th>
                        <x-sort-th column="agenda_number" label="No. Agenda" />
                        <x-sort-th column="letter_number" label="No. Surat & Tgl" />
                        <x-sort-th column="received_or_sent_date" :label="$isMasuk ? 'Tgl Diterima' : 'Tgl Dikirim'" />
                        <x-sort-th column="sender_or_recipient" :label="$isMasuk ? 'Instansi Pengirim' : 'Instansi Tujuan'" />
                        <th class="px-3.5 py-3 text-left">Perihal &amp; Disposisi</th>
                        <x-sort-th column="category" label="Kategori" />
                        @if($isMasuk)
                            <x-sort-th column="follow_up_status" label="Tindak Lanjut" />
                        @endif
                        <th class="px-3.5 py-3 text-center">Scan PDF</th>
                        <th class="px-3.5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($letters as $idx => $letter)
                        @php
                            $rowNo = ($letters->firstItem() ?? 1) + $idx;
                            $atts = collect($letter->attachments ?? [])->map(fn ($att) => [
                                'telegram_file_id' => $att['telegram_file_id'] ?? '',
                                'file_name' => $att['file_name'] ?? 'dokumen.pdf',
                                'file_size' => (int) ($att['file_size'] ?? 0),
                                'view_url' => ! empty($att['telegram_file_id']) ? route('surat.media.view', $att['telegram_file_id']) : '',
                                'download_url' => ! empty($att['telegram_file_id']) ? route('surat.media.download', $att['telegram_file_id']) : '',
                            ])->filter(fn ($a) => $a['telegram_file_id'] !== '')->values();

                            $catBadge = match ($letter->category) {
                                'Penting / Segera' => 'bg-rose-100 text-rose-700 border-rose-200',
                                'Undangan' => 'bg-indigo-100 text-indigo-700 border-indigo-200',
                                'PKS / Perjanjian' => 'bg-amber-100 text-amber-800 border-amber-200',
                                'Laporan / Permohonan' => 'bg-sky-100 text-sky-700 border-sky-200',
                                default => 'bg-slate-100 text-slate-700 border-slate-200',
                            };

                            $statusBadge = match ($letter->follow_up_status) {
                                'Perlu Tindak Lanjut' => 'bg-amber-100 text-amber-800 border-amber-200',
                                'Sudah Ditindaklanjuti' => 'bg-emerald-100 text-emerald-700 border-emerald-200',
                                default => 'bg-slate-100 text-slate-600 border-slate-200',
                            };

                            $editPayload = [
                                'id' => $letter->id,
                                'type' => $letter->type,
                                'agenda_number' => $letter->agenda_number,
                                'letter_number' => $letter->letter_number,
                                'letter_date' => $letter->letter_date?->format('Y-m-d') ?? '',
                                'received_or_sent_date' => $letter->received_or_sent_date?->format('Y-m-d') ?? '',
                                'sender_or_recipient' => $letter->sender_or_recipient,
                                'subject' => $letter->subject,
                                'category' => $letter->category,
                                'follow_up_status' => $letter->follow_up_status ?? 'Perlu Tindak Lanjut',
                                'disposition_notes' => $letter->disposition_notes ?? '',
                                'attachments' => $atts,
                                'update_url' => route('surat.update', $letter),
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/70 align-top">
                            <td class="px-3.5 py-3 text-center font-semibold text-slate-400">{{ $rowNo }}</td>
                            <td class="px-3.5 py-3 whitespace-nowrap">
                                <span class="inline-block px-2 py-0.5 rounded-md bg-[#134E5E]/10 text-[#134E5E] font-mono text-[11px] font-bold">
                                    {{ $letter->agenda_number }}
                                </span>
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="font-bold text-slate-800">{{ $letter->letter_number }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">Tgl Surat: {{ $letter->letter_date?->format('d/m/Y') ?? '-' }}</div>
                            </td>
                            <td class="px-3.5 py-3 whitespace-nowrap text-slate-700">
                                {{ $letter->received_or_sent_date?->format('d/m/Y') ?? '-' }}
                            </td>
                            <td class="px-3.5 py-3 font-semibold text-slate-800">{{ $letter->sender_or_recipient }}</td>
                            <td class="px-3.5 py-3 max-w-xs">
                                <div class="font-bold text-slate-800 leading-snug">{{ $letter->subject }}</div>
                                @if($letter->disposition_notes)
                                    <div class="text-[11px] text-slate-500 mt-1 italic">“{{ $letter->disposition_notes }}”</div>
                                @endif
                            </td>
                            <td class="px-3.5 py-3 whitespace-nowrap">
                                <span class="inline-block px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $catBadge }}">
                                    {{ $letter->category }}
                                </span>
                            </td>
                            @if($isMasuk)
                                <td class="px-3.5 py-3 whitespace-nowrap">
                                    <span class="inline-block px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $statusBadge }}">
                                        {{ $letter->follow_up_status ?: 'Arsip Saja' }}
                                    </span>
                                </td>
                            @endif
                            <td class="px-3.5 py-3 text-center whitespace-nowrap">
                                @if($atts->isNotEmpty())
                                    <button type="button"
                                            @click="openPdfViewer(@js($letter->agenda_number . ' — ' . $letter->subject), @js($atts))"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[11px] font-bold transition">
                                        <span>📄 Lihat Scan PDF</span>
                                        <span class="px-1.5 py-0.2 rounded-full bg-rose-600 text-white text-[9px]">{{ $atts->count() }}</span>
                                    </button>
                                @else
                                    <span class="text-[11px] text-slate-400">Tanpa PDF</span>
                                @endif
                            </td>
                            <td class="px-3.5 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    @if($canEdit)
                                        <button type="button" title="Edit Surat" @click="openEdit(@js($editPayload))"
                                            class="px-2.5 py-1.5 rounded-lg bg-amber-50 text-amber-700 hover:bg-amber-100 text-[11px] font-bold">
                                            Edit
                                        </button>
                                    @endif
                                    @if($canDelete)
                                        <form action="{{ route('surat.destroy', $letter) }}" method="POST" class="inline"
                                            data-kdkmp-ajax-delete-confirm="Hapus arsip surat {{ $letter->agenda_number }} ({{ $letter->letter_number }}) dari buku agenda?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 text-[11px] font-bold">
                                                Hapus
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isMasuk ? 10 : 9 }}" class="px-4 py-10 text-center text-slate-400">
                                Belum ada data {{ $isMasuk ? 'Surat Masuk' : 'Surat Keluar' }} yang sesuai filter. Klik <strong>+ Catat {{ $isMasuk ? 'Surat Masuk' : 'Surat Keluar' }}</strong> untuk mulai mengarsipkan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>

            <div class="px-4 py-3 border-t border-slate-100">
                {{ $letters->links('vendor.pagination.simkopdes') }}
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit Surat -->
    <div x-show="formOpen" x-cloak x-transition.opacity @click.self="formOpen = false" @keydown.escape.window="formOpen = false"
         class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-xs">
        <div class="bg-white w-full sm:max-w-2xl rounded-t-3xl sm:rounded-2xl shadow-2xl border border-slate-200 max-h-[94vh] overflow-y-auto">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
                <div>
                    <h3 class="text-base font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit Arsip ' + form.agenda_number : ('Catat ' + (form.type === 'keluar' ? 'Surat Keluar' : 'Surat Masuk'))"></h3>
                    <p class="text-[11px] text-slate-500">Lampiran scan PDF dikirim langsung ke Telegram Cloud tanpa disimpan di disk hosting cPanel.</p>
                </div>
                <button type="button" @click="formOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold">✕</button>
            </div>

            <form :action="formAction" method="POST" enctype="multipart/form-data" class="p-5 space-y-4">
                @csrf
                <template x-if="editMode">
                    <div>
                        <input type="hidden" name="_method" value="PUT">
                        <input type="hidden" name="edit_id" :value="form.id">
                        <input type="hidden" name="edit_agenda" :value="form.agenda_number">
                        <input type="hidden" name="edit_update_url" :value="formAction">
                    </div>
                </template>
                <input type="hidden" name="type" :value="form.type">

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">No. Agenda (Otomatis)</label>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-mono font-bold text-[#134E5E]"
                             x-text="editMode ? form.agenda_number : nextAgenda"></div>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Nomor Surat Asli <span class="text-rose-500">*</span></label>
                        <input type="text" name="letter_number" x-model="form.letter_number" required maxlength="120"
                               placeholder="Contoh: 005/PEMDES-LWT/XII/2026"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E]">
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Tanggal Surat <span class="text-rose-500">*</span></label>
                        <input type="date" name="letter_date" x-model="form.letter_date" required
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1" x-text="form.type === 'keluar' ? 'Tanggal Dikirim' : 'Tanggal Diterima'"></label>
                        <input type="date" name="received_or_sent_date" x-model="form.received_or_sent_date"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E]">
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">
                            <span x-text="form.type === 'keluar' ? 'Instansi Tujuan' : 'Instansi Pengirim'"></span> <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="sender_or_recipient" x-model="form.sender_or_recipient" required maxlength="200"
                               :placeholder="form.type === 'keluar' ? 'Contoh: Dinas Koperasi & UKM Kab. Tegal' : 'Contoh: Pemerintah Desa Lawatan / PT Agrinas'"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Kategori / Sifat Surat <span class="text-rose-500">*</span></label>
                        <select name="category" x-model="form.category" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white focus:border-[#134E5E]">
                            @foreach(\App\Models\Letter::CATEGORIES as $cat)
                                <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Perihal / Ringkasan Isi Surat <span class="text-rose-500">*</span></label>
                    <input type="text" name="subject" x-model="form.subject" required maxlength="255"
                           placeholder="Contoh: Undangan Rapat Koordinasi Pengawasan Gerai Desember 2026"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E]">
                </div>

                <div class="grid sm:grid-cols-2 gap-3" x-show="form.type === 'masuk'">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Status Tindak Lanjut</label>
                        <select name="follow_up_status" x-model="form.follow_up_status" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white focus:border-[#134E5E]">
                            @foreach(\App\Models\Letter::FOLLOW_UP_STATUSES as $st)
                                <option value="{{ $st }}">{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1" x-text="form.type === 'masuk' ? 'Catatan Disposisi Manajer / Keterangan' : 'Keterangan Tambahan'"></label>
                    <textarea name="disposition_notes" rows="2" x-model="form.disposition_notes" maxlength="2000"
                              placeholder="Opsional: instruksi disposisi atau catatan pengiriman..."
                              class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E]"></textarea>
                </div>

                <!-- Lampiran Existing (saat Edit) -->
                <div x-show="editMode && form.existingAttachments.length > 0" class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                    <div class="text-[11px] font-bold text-slate-700">Lampiran PDF Tersimpan di Telegram Cloud (hapus centang untuk melepas):</div>
                    <template x-for="att in form.existingAttachments" :key="att.telegram_file_id">
                        <label class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 text-xs cursor-pointer">
                            <span class="inline-flex items-center gap-2 min-w-0">
                                <input type="checkbox" name="existing_attachments[]" :value="att.telegram_file_id" x-model="form.keptAttachmentIds" class="rounded text-[#134E5E]">
                                <span class="font-semibold truncate" x-text="att.file_name"></span>
                            </span>
                            <span class="text-[10px] text-slate-400 flex-shrink-0" x-text="formatBytes(att.file_size)"></span>
                        </label>
                    </template>
                </div>

                <!-- Upload PDF Baru (Khusus Telegram Cloud) -->
                <div class="p-3.5 rounded-xl border border-dashed border-[#134E5E]/40 bg-[#134E5E]/[0.03] space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="text-xs font-bold text-[#134E5E]">Upload Scan Dokumen PDF (CamScanner → Telegram Cloud)</label>
                        <span class="text-[10px] font-semibold text-slate-500" x-text="'Maks. 2 file PDF total · Maks. 5 MB/file (Sisa slot: ' + remainingPdfSlots() + ')'"></span>
                    </div>
                    <input type="file" name="pdf_files[]" x-ref="pdfInput" accept=".pdf,application/pdf" multiple
                           @change="handlePdfPick($event)"
                           class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-[#134E5E] file:text-white hover:file:bg-[#0f3d4c] cursor-pointer">
                    <template x-if="pickedFiles.length > 0">
                        <div class="space-y-1 pt-1">
                            <template x-for="(pf, idx) in pickedFiles" :key="idx">
                                <div class="flex items-center justify-between px-2.5 py-1 rounded-lg bg-white border border-emerald-200 text-[11px]">
                                    <span class="font-semibold text-emerald-800 truncate">📄 <span x-text="pf.name"></span></span>
                                    <span class="text-slate-500 flex-shrink-0 ml-2" x-text="formatBytes(pf.size)"></span>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="formOpen = false" class="px-4 py-2 rounded-xl border border-slate-300 text-slate-600 text-xs font-bold hover:bg-slate-50">Batal</button>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] text-white text-xs font-bold shadow-xs"
                            x-text="editMode ? 'Simpan Perubahan' : 'Simpan & Arsipkan'"></button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal In-App PDF Viewer -->
    <div x-show="viewerOpen" x-cloak x-transition.opacity @click.self="viewerOpen = false" @keydown.escape.window="viewerOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/65 backdrop-blur-xs">
        <div class="bg-white w-full max-w-5xl rounded-2xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[92vh]">
            <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 bg-slate-50">
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-wide text-[#16A34A]">Pratinjau Aman PDF — Telegram Cloud Proxy</div>
                    <h3 class="text-sm font-extrabold text-[#134E5E] truncate" x-text="viewerTitle"></h3>
                </div>
                <div class="flex items-center gap-2">
                    <a :href="activePdf()?.download_url || '#'"
                       class="px-3 py-1.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold">⬇ Unduh PDF</a>
                    <a :href="activePdf()?.view_url || '#'" target="_blank"
                       class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold">↗ Tab Baru</a>
                    <button type="button" @click="viewerOpen = false" class="w-8 h-8 rounded-full hover:bg-slate-200 text-slate-600 font-bold">✕</button>
                </div>
            </div>

            <!-- Switcher Tab Lampiran (bila ada 2 file PDF) -->
            <div x-show="viewerFiles.length > 1" class="px-5 py-2 border-b border-slate-200 bg-white flex flex-wrap gap-2">
                <template x-for="(f, idx) in viewerFiles" :key="f.telegram_file_id">
                    <button type="button" @click="viewerIndex = idx"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold border transition"
                            :class="viewerIndex === idx ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'">
                        <span>📄 File <span x-text="idx + 1"></span>: <span x-text="f.file_name"></span></span>
                    </button>
                </template>
            </div>

            <div class="flex-1 bg-slate-100 p-2 sm:p-3 min-h-[70vh]">
                <template x-if="activePdf()">
                    <iframe :src="activePdf().view_url" class="w-full h-[70vh] rounded-xl border border-slate-300 bg-white" title="Pratinjau Scan PDF Surat"></iframe>
                </template>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function letterArchiveManager(config) {
    return {
        tab: config.tab || 'masuk',
        storeUrl: config.storeUrl,
        todayStr: config.todayStr,
        nextAgenda: config.nextAgenda,
        formOpen: false,
        editMode: false,
        formAction: config.storeUrl,
        pickedFiles: [],
        form: {
            id: null,
            type: config.tab || 'masuk',
            agenda_number: '',
            letter_number: '',
            letter_date: config.todayStr,
            received_or_sent_date: config.todayStr,
            sender_or_recipient: '',
            subject: '',
            category: 'Biasa',
            follow_up_status: 'Perlu Tindak Lanjut',
            disposition_notes: '',
            existingAttachments: [],
            keptAttachmentIds: [],
        },
        viewerOpen: false,
        viewerTitle: '',
        viewerFiles: [],
        viewerIndex: 0,

        init() {
            const old = config.oldForm;
            if (old) {
                this.$nextTick(() => {
                    this.editMode = old.mode === 'edit';
                    this.formAction = (this.editMode && old.update_url) ? old.update_url : this.storeUrl;
                    Object.assign(this.form, {
                        type: old.type || this.tab,
                        agenda_number: old.agenda_number || '',
                        letter_number: old.letter_number || '',
                        letter_date: old.letter_date || this.todayStr,
                        received_or_sent_date: old.received_or_sent_date || '',
                        sender_or_recipient: old.sender_or_recipient || '',
                        subject: old.subject || '',
                        category: old.category || 'Biasa',
                        follow_up_status: old.follow_up_status || 'Perlu Tindak Lanjut',
                        disposition_notes: old.disposition_notes || '',
                    });
                    this.formOpen = true;
                });
            }
        },
        openCreate() {
            this.editMode = false;
            this.formAction = this.storeUrl;
            this.pickedFiles = [];
            if (this.$refs.pdfInput) this.$refs.pdfInput.value = '';
            this.form = {
                id: null,
                type: this.tab,
                agenda_number: this.nextAgenda,
                letter_number: '',
                letter_date: this.todayStr,
                received_or_sent_date: this.todayStr,
                sender_or_recipient: '',
                subject: '',
                category: 'Biasa',
                follow_up_status: 'Perlu Tindak Lanjut',
                disposition_notes: '',
                existingAttachments: [],
                keptAttachmentIds: [],
            };
            this.formOpen = true;
        },
        openEdit(item) {
            this.editMode = true;
            this.formAction = item.update_url;
            this.pickedFiles = [];
            if (this.$refs.pdfInput) this.$refs.pdfInput.value = '';
            const atts = Array.isArray(item.attachments) ? item.attachments : [];
            this.form = {
                id: item.id,
                type: item.type,
                agenda_number: item.agenda_number,
                letter_number: item.letter_number || '',
                letter_date: item.letter_date || this.todayStr,
                received_or_sent_date: item.received_or_sent_date || '',
                sender_or_recipient: item.sender_or_recipient || '',
                subject: item.subject || '',
                category: item.category || 'Biasa',
                follow_up_status: item.follow_up_status || 'Perlu Tindak Lanjut',
                disposition_notes: item.disposition_notes || '',
                existingAttachments: atts,
                keptAttachmentIds: atts.map(a => a.telegram_file_id),
            };
            this.formOpen = true;
        },
        remainingPdfSlots() {
            const kept = this.editMode ? this.form.keptAttachmentIds.length : 0;
            return Math.max(0, 2 - kept);
        },
        handlePdfPick(event) {
            const files = Array.from(event.target.files || []);
            const maxSlots = this.remainingPdfSlots();
            const maxBytes = 5 * 1024 * 1024;
            if (files.length > maxSlots) {
                window.showToast && window.showToast('warning', `Maksimal ${maxSlots} file PDF baru lagi (batas 2 lampiran per surat).`);
                event.target.value = '';
                this.pickedFiles = [];
                return;
            }
            for (const f of files) {
                const isPdf = f.type === 'application/pdf' || f.name.toLowerCase().endsWith('.pdf');
                if (!isPdf) {
                    window.showToast && window.showToast('error', `File "${f.name}" harus berformat PDF.`);
                    event.target.value = '';
                    this.pickedFiles = [];
                    return;
                }
                if (f.size > maxBytes) {
                    window.showToast && window.showToast('error', `Ukuran file "${f.name}" melebihi batas 5 MB.`);
                    event.target.value = '';
                    this.pickedFiles = [];
                    return;
                }
            }
            this.pickedFiles = files.map(f => ({ name: f.name, size: f.size }));
        },
        openPdfViewer(title, files) {
            this.viewerTitle = title;
            this.viewerFiles = Array.isArray(files) ? files : [];
            this.viewerIndex = 0;
            this.viewerOpen = true;
        },
        activePdf() {
            return this.viewerFiles[this.viewerIndex] || null;
        },
        formatBytes(bytes) {
            const n = Number(bytes || 0);
            if (!n) return 'PDF';
            if (n >= 1024 * 1024) return (n / (1024 * 1024)).toFixed(2) + ' MB';
            return Math.max(1, Math.round(n / 1024)) + ' KB';
        },
    };
}
</script>
@endpush
