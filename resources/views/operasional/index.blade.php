@extends('layouts.app')
@section('title', 'Operasional & Kemitraan')

@section('subtabs')
    <a href="{{ route('operasional.index', ['tab' => 'pengeluaran']) }}" class="py-3 text-sm font-semibold border-b-2 transition {{ $tab === 'pengeluaran' ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500' }}">
        Pengeluaran Operasional Gerai
    </a>
    <a href="{{ route('operasional.index', ['tab' => 'kunjungan']) }}" class="py-3 text-sm font-semibold border-b-2 transition {{ $tab === 'kunjungan' ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500' }}">
        Buku Log Kunjungan & Kemitraan Manajer
    </a>
@endsection

@section('content')
@if($tab === 'pengeluaran')
    @php
        $tz = kdkmp_setting('timezone', 'Asia/Jakarta');
    @endphp
    <div
        data-kdkmp-partial-zone="operasional-pengeluaran"
        x-data="{
            modalOpen: false,
            editMode: false,
            formKey: 1,
            detailOpen: false,
            detailData: {},
            actionUrl: '{{ route('operasional.pengeluaran.store') }}',
            categoriesMap: @js($categories->mapWithKeys(fn($c) => [(string) $c->id => strtolower($c->nama)])),
            form: {
                tanggal: '{{ now($tz)->format('Y-m-d\TH:i') }}',
                expense_category_id: '{{ $categories->first()?->id ?? '' }}',
                sumber_dana: 'kas_gerai',
                nominal: '',
                id_pelanggan: '',
                kode_voucher: '',
                reimburse_status: 'belum',
                reimburse_at: '{{ now($tz)->format('Y-m-d\TH:i') }}',
                penanggung_jawab: @js(auth()->user()->name),
                keterangan: '',
                photos: [],
                reimburse_photos: []
            },
            get isUtilityCategory() {
                const name = this.categoriesMap[String(this.form.expense_category_id)] || '';
                return name.includes('wifi') || name.includes('internet') || name.includes('listrik') || name.includes('air');
            },
            openAdd() {
                this.editMode = false;
                this.actionUrl = '{{ route('operasional.pengeluaran.store') }}';
                this.form = {
                    tanggal: '{{ now($tz)->format('Y-m-d\TH:i') }}',
                    expense_category_id: '{{ $categories->first()?->id ?? '' }}',
                    sumber_dana: 'kas_gerai',
                    nominal: '',
                    id_pelanggan: '',
                    kode_voucher: '',
                    reimburse_status: 'belum',
                    reimburse_at: '{{ now($tz)->format('Y-m-d\TH:i') }}',
                    penanggung_jawab: @js(auth()->user()->name),
                    keterangan: '',
                    photos: [],
                    reimburse_photos: []
                };
                this.formKey++;
                this.modalOpen = true;
            },
            openEdit(ex) {
                this.editMode = true;
                this.actionUrl = window.appUrl(`/operasional/pengeluaran/${ex.id}`);
                this.form = {
                    tanggal: ex.tanggal_input || '',
                    expense_category_id: String(ex.expense_category_id || ''),
                    sumber_dana: ex.sumber_dana || 'kas_gerai',
                    nominal: ex.nominal_raw,
                    id_pelanggan: ex.id_pelanggan || '',
                    kode_voucher: ex.kode_voucher || '',
                    reimburse_status: ex.reimburse_status || 'belum',
                    reimburse_at: ex.reimburse_at_input || '{{ now($tz)->format('Y-m-d\TH:i') }}',
                    penanggung_jawab: ex.penanggung_jawab || '',
                    keterangan: ex.keterangan || '',
                    photos: ex.photos_raw || [],
                    reimburse_photos: ex.reimburse_photos_raw || []
                };
                this.formKey++;
                this.modalOpen = true;
            },
            openDetail(d) {
                this.detailData = d;
                this.detailOpen = true;
            }
        }"
        class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs"
    >
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Pengeluaran Operasional Gerai</h1>
                <p class="text-xs text-slate-500">Mendukung Voucher/Token Agrinas (WiFi/Listrik), No. ID Pelanggan, Pembayaran Sementara (Reimburse), serta bukti nota &amp; reimburse maks. 2 foto (simpan Telegram).</p>
            </div>
            @if(kdkmp_can('operasional', 'can_create'))
                <button type="button" @click="openAdd()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">+ Catat Pengeluaran</button>
            @endif
        </div>

        <form method="GET" action="{{ route('operasional.index') }}" class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3 mb-4">
            <input type="hidden" name="tab" value="pengeluaran">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari keterangan, PJ, ID Pelanggan, voucher..." class="lg:col-span-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
            <select name="category_id" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <option value="">Semua Kategori</option>
                @foreach($categories as $c)<option value="{{ $c->id }}" @selected((string) request('category_id') === (string) $c->id)>{{ $c->nama }}</option>@endforeach
            </select>
            <select name="sumber_dana" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <option value="">Semua Sumber Dana</option>
                @foreach(\App\Models\OperationalExpense::SUMBER_DANA_LABELS as $sdKey => $sdLabel)
                    <option value="{{ $sdKey }}" @selected(request('sumber_dana') === $sdKey)>{{ $sdLabel }}</option>
                @endforeach
            </select>
            <select name="reimburse_status" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <option value="">Semua Status Reimburse</option>
                <option value="belum" @selected(request('reimburse_status') === 'belum')>Belum Reimburse</option>
                <option value="sudah" @selected(request('reimburse_status') === 'sudah')>Sudah Reimburse</option>
            </select>
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <x-sort-th column="tanggal" label="Tanggal" />
                        <th class="px-3.5 py-3 text-left">Kategori, ID Pelanggan &amp; Keterangan</th>
                        <th class="px-3.5 py-3 text-left">Sumber &amp; Reimburse</th>
                        <x-sort-th column="nominal" label="Nominal" />
                        <x-sort-th column="penanggung_jawab" label="Penanggung Jawab" />
                        <th class="px-3.5 py-3 text-center">Bukti (Nota / Reimburse)</th>
                        <th class="px-3.5 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($expenses as $ex)
                        @php
                            $sumberLabel = \App\Models\OperationalExpense::SUMBER_DANA_LABELS[$ex->sumber_dana ?? 'kas_gerai'] ?? 'Kas / Dana Gerai';
                            $notaTelegramCount = collect($ex->photos ?? [])->filter(fn($ph) => !empty($ph['telegram_file_id']))->count();
                            $reimbTelegramCount = collect($ex->reimburse_photos ?? [])->filter(fn($ph) => !empty($ph['telegram_file_id']))->count();
                            $exPayload = [
                                'id' => $ex->id,
                                'tanggal_label' => format_tanggal_id($ex->tanggal, true),
                                'tanggal_input' => $ex->tanggal ? $ex->tanggal->setTimezone($tz)->format('Y-m-d\TH:i') : '',
                                'expense_category_id' => $ex->expense_category_id,
                                'kategori' => $ex->category?->nama ?? '-',
                                'sumber_dana' => $ex->sumber_dana ?: 'kas_gerai',
                                'sumber_label' => $sumberLabel,
                                'nominal_raw' => (float) $ex->nominal,
                                'nominal_rp' => $ex->isZeroVoucher() ? 'Voucher (Rp 0)' : rupiah($ex->nominal),
                                'is_auto_synced' => $ex->isAutoSynced(),
                                'auto_badge' => $ex->autoSourceBadge(),
                                'auto_manage_url' => $ex->isAutoSynced() ? route('sarpras.index', ['tab' => $ex->autoSourceTab()]) : '',
                                'id_pelanggan' => $ex->id_pelanggan ?: '',
                                'kode_voucher' => $ex->kode_voucher ?: '',
                                'reimburse_status' => $ex->reimburse_status,
                                'reimburse_at_label' => $ex->reimburse_at ? format_tanggal_id($ex->reimburse_at, true) : '-',
                                'reimburse_at_input' => $ex->reimburse_at ? $ex->reimburse_at->setTimezone($tz)->format('Y-m-d\TH:i') : '',
                                'penanggung_jawab' => $ex->penanggung_jawab,
                                'keterangan' => $ex->keterangan,
                                'creator' => $ex->creator?->name ?? '-',
                                'photos_raw' => $ex->photos ?? [],
                                'photos' => collect($ex->photos ?? [])->map(fn($ph) => !empty($ph['local_path']) ? asset($ph['local_path']) : '')->filter()->values()->all(),
                                'nota_tg_count' => $notaTelegramCount,
                                'reimburse_photos_raw' => $ex->reimburse_photos ?? [],
                                'reimburse_photos' => collect($ex->reimburse_photos ?? [])->map(fn($ph) => !empty($ph['local_path']) ? asset($ph['local_path']) : '')->filter()->values()->all(),
                                'reimb_tg_count' => $reimbTelegramCount,
                            ];
                        @endphp
                        <tr>
                            <td class="px-3.5 py-2.5 whitespace-nowrap">{{ format_tanggal_id($ex->tanggal, true) }}</td>
                            <td class="px-3.5 py-2.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-bold text-[#134E5E]">{{ $ex->category?->nama }}</span>
                                    @if($ex->isAutoSynced())
                                        <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 text-[10px] font-extrabold border border-indigo-200">{{ $ex->autoSourceBadge() }}</span>
                                    @endif
                                </div>
                                <div class="text-slate-600 mt-0.5">{{ $ex->keterangan }}</div>
                                <div class="flex flex-wrap gap-1 mt-1">
                                    @if($ex->id_pelanggan)
                                        <span class="px-2 py-0.5 rounded bg-sky-50 border border-sky-200 text-sky-800 text-[10px] font-mono font-bold">ID Pelanggan: {{ $ex->id_pelanggan }}</span>
                                    @endif
                                    @if($ex->kode_voucher)
                                        <span class="px-2 py-0.5 rounded bg-purple-50 border border-purple-200 text-purple-800 text-[10px] font-mono font-bold">Token/Voucher: {{ $ex->kode_voucher }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                @if($ex->sumber_dana === 'voucher_agrinas')
                                    <span class="px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 text-[10px] font-bold">🎟️ Voucher Agrinas</span>
                                @elseif($ex->sumber_dana === 'voucher_bantuan')
                                    <span class="px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 text-[10px] font-bold">🎟️ Voucher / Bantuan</span>
                                @elseif($ex->sumber_dana === 'dana_pribadi')
                                    <div class="space-y-1">
                                        <span class="inline-block px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">👤 Biaya Pribadi</span>
                                        <div>
                                            @if($ex->reimburse_status === 'sudah')
                                                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-bold">✓ Sudah Reimburse</span>
                                            @else
                                                <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-bold">⏳ Belum Reimburse</span>
                                            @endif
                                        </div>
                                    </div>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold">💵 Kas Gerai</span>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 font-extrabold {{ in_array($ex->sumber_dana, ['voucher_agrinas', 'voucher_bantuan'], true) ? 'text-purple-700' : 'text-rose-600' }}">
                                {{ $ex->isZeroVoucher() ? 'Voucher (Rp 0)' : rupiah($ex->nominal) }}
                            </td>
                            <td class="px-3.5 py-2.5">{{ $ex->penanggung_jawab }}</td>
                            <td class="px-3.5 py-2.5 text-center">
                                <div class="flex flex-col items-center gap-1">
                                    @if(!empty($ex->photos))
                                        <div class="flex justify-center gap-1">
                                            @foreach(array_slice($ex->photos, 0, 2) as $ph)
                                                @if(!empty($ph['local_path']))
                                                    <img src="{{ asset($ph['local_path']) }}" @click="window.openLightbox('{{ asset($ph['local_path']) }}', 'Nota {{ $ex->keterangan }}')" class="w-8 h-8 rounded object-cover border cursor-zoom-in">
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif
                                    @if(!empty($ex->reimburse_photos))
                                        <div class="flex justify-center gap-1">
                                            @foreach(array_slice($ex->reimburse_photos, 0, 2) as $ph)
                                                @if(!empty($ph['local_path']))
                                                    <img src="{{ asset($ph['local_path']) }}" @click="window.openLightbox('{{ asset($ph['local_path']) }}', 'Reimburse {{ $ex->keterangan }}')" class="w-7 h-7 rounded object-cover border border-emerald-400 cursor-zoom-in" title="Bukti Reimburse">
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif
                                    @if(empty($ex->photos) && empty($ex->reimburse_photos))
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <button type="button" @click='openDetail(@json($exPayload))' title="Detail Pengeluaran" aria-label="Detail Pengeluaran" class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 transition cursor-pointer"><x-action-icon name="detail" /></button>
                                    @if($ex->isAutoSynced())
                                        <a href="{{ route('sarpras.index', ['tab' => $ex->autoSourceTab()]) }}"
                                           title="Entri terkunci otomatis ({{ $ex->autoSourceBadge() }}). Kelola di SARPRAS &amp; Utilitas."
                                           class="inline-flex items-center gap-1 px-2 h-7 rounded-lg bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 text-indigo-800 text-[10px] font-extrabold transition">
                                            🔒 SARPRAS
                                        </a>
                                    @else
                                        @if(kdkmp_can('operasional', 'can_edit'))
                                            <button type="button" @click='openEdit(@json($exPayload))' title="Edit Pengeluaran" aria-label="Edit Pengeluaran" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                        @endif
                                        @if(kdkmp_can('operasional', 'can_delete'))
                                            <form action="{{ route('operasional.pengeluaran.destroy', $ex) }}" method="POST" data-confirm="Hapus catatan pengeluaran ini?">
                                                @csrf @method('DELETE')
                                                <button type="submit" title="Hapus Pengeluaran" aria-label="Hapus Pengeluaran" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-slate-400">Belum ada catatan pengeluaran.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $expenses->links('vendor.pagination.simkopdes') }}

        <!-- Modal Detail Pengeluaran -->
        <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
            <div @click.outside="detailOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-6 my-8 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div>
                        <h3 class="font-extrabold text-base text-[#134E5E]">Detail Pengeluaran Operasional</h3>
                        <p class="text-xs text-slate-500" x-text="detailData.tanggal_label"></p>
                    </div>
                    <button type="button" @click="detailOpen=false" class="text-slate-400 hover:text-slate-700">✕</button>
                </div>

                <div class="mt-4 space-y-4 text-xs">
                    <div class="grid sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                        <div>
                            <div class="text-slate-400 text-[11px]">Kategori Pengeluaran</div>
                            <div class="font-bold text-[#134E5E]" x-text="detailData.kategori"></div>
                        </div>
                        <div>
                            <div class="text-slate-400 text-[11px]">Sumber Dana / Bentuk</div>
                            <div class="font-bold text-slate-800" x-text="detailData.sumber_label"></div>
                        </div>
                        <div>
                            <div class="text-slate-400 text-[11px]">Nominal Biaya</div>
                            <div class="font-black text-sm text-rose-600" x-text="detailData.nominal_rp"></div>
                        </div>
                        <div>
                            <div class="text-slate-400 text-[11px]">Penanggung Jawab</div>
                            <div class="font-semibold text-slate-800" x-text="detailData.penanggung_jawab"></div>
                        </div>
                        <div x-show="detailData.id_pelanggan">
                            <div class="text-slate-400 text-[11px]">No. ID Pelanggan (WiFi / Internet / Listrik)</div>
                            <div class="font-mono font-bold text-sky-800" x-text="detailData.id_pelanggan"></div>
                        </div>
                        <div x-show="detailData.kode_voucher">
                            <div class="text-slate-400 text-[11px]">Token / Voucher Agrinas</div>
                            <div class="font-mono font-bold text-purple-800" x-text="detailData.kode_voucher"></div>
                        </div>
                        <div x-show="detailData.sumber_dana === 'dana_pribadi'" class="sm:col-span-2 p-2.5 rounded-xl bg-amber-50 border border-amber-200">
                            <div class="font-bold text-amber-900">
                                Status Reimburse:
                                <span x-text="detailData.reimburse_status === 'sudah' ? 'Sudah Reimburse' : 'Belum Reimburse'"></span>
                            </div>
                            <div x-show="detailData.reimburse_status === 'sudah'" class="text-[11px] text-amber-800 mt-0.5">
                                Waktu Reimburse: <strong x-text="detailData.reimburse_at_label"></strong>
                            </div>
                        </div>
                        <div class="sm:col-span-2">
                            <div class="text-slate-400 text-[11px]">Keterangan Lengkap</div>
                            <div class="font-medium text-slate-700 whitespace-pre-line" x-text="detailData.keterangan"></div>
                        </div>
                    </div>

                    <div x-show="(detailData.photos || []).length > 0">
                        <div class="flex items-center justify-between mb-2">
                            <div class="font-bold text-slate-700">Foto Bukti Nota Pengeluaran (Maks. 2)</div>
                            <span x-show="detailData.nota_tg_count > 0" class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 text-[10px] font-bold">☁️ Tersimpan di Telegram</span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <template x-for="(url, pIdx) in (detailData.photos || [])" :key="pIdx">
                                <img :src="url" @click="window.openLightbox(url, detailData.keterangan)" class="aspect-square w-full rounded-xl object-cover border border-slate-200 cursor-zoom-in">
                            </template>
                        </div>
                    </div>

                    <div x-show="(detailData.reimburse_photos || []).length > 0">
                        <div class="flex items-center justify-between mb-2">
                            <div class="font-bold text-emerald-800">Foto Bukti Reimburse (Maks. 2)</div>
                            <span x-show="detailData.reimb_tg_count > 0" class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 text-[10px] font-bold">☁️ Tersimpan di Telegram</span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <template x-for="(url, rIdx) in (detailData.reimburse_photos || [])" :key="rIdx">
                                <img :src="url" @click="window.openLightbox(url, 'Bukti Reimburse: ' + detailData.keterangan)" class="aspect-square w-full rounded-xl object-cover border border-emerald-300 cursor-zoom-in">
                            </template>
                        </div>
                    </div>
                </div>

                <div class="mt-5 pt-3 border-t border-slate-100 flex justify-between items-center gap-2">
                    <template x-if="detailData.is_auto_synced">
                        <a :href="detailData.auto_manage_url" class="px-3.5 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 text-indigo-800 text-xs font-bold transition">
                            🔒 Kelola dari SARPRAS &amp; Utilitas &rarr;
                        </a>
                    </template>
                    @if(kdkmp_can('operasional', 'can_edit'))
                        <button x-show="!detailData.is_auto_synced" type="button" @click="detailOpen=false; openEdit(detailData)" class="px-3.5 py-2 rounded-xl bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-xs font-bold transition cursor-pointer">
                            Edit / Update Reimburse
                        </button>
                    @else
                        <span x-show="!detailData.is_auto_synced"></span>
                    @endif
                    <button type="button" @click="detailOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Tutup</button>
                </div>
            </div>
        </div>

        <!-- Modal Add / Edit Pengeluaran -->
        <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
            <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-2xl w-full p-6 my-8 max-h-[92vh] overflow-y-auto">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Pengeluaran Operasional' : 'Catat Pengeluaran Operasional'"></h3>
                    <button type="button" @click="modalOpen=false" class="text-slate-400 hover:text-slate-700">✕</button>
                </div>
                <form :action="actionUrl" method="POST" class="mt-4 space-y-3.5">
                    @csrf
                    <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                    <!-- Bentuk / Sumber Dana Pengeluaran -->
                    <div>
                        <label class="block text-xs font-bold mb-1.5">Bentuk Pembayaran / Sumber Dana *</label>
                        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-2">
                            <label class="p-2.5 rounded-xl border cursor-pointer text-xs transition"
                                   :class="form.sumber_dana === 'kas_gerai' ? 'border-[#134E5E] bg-[#134E5E]/5 font-bold text-[#134E5E]' : 'border-slate-200 text-slate-700'">
                                <input type="radio" name="sumber_dana" value="kas_gerai" x-model="form.sumber_dana" class="mr-1.5">
                                💵 Kas / Dana Gerai
                            </label>
                            <label class="p-2.5 rounded-xl border cursor-pointer text-xs transition"
                                   :class="form.sumber_dana === 'voucher_agrinas' ? 'border-purple-600 bg-purple-50 font-bold text-purple-800' : 'border-slate-200 text-slate-700'">
                                <input type="radio" name="sumber_dana" value="voucher_agrinas" x-model="form.sumber_dana" class="mr-1.5">
                                🎟️ Voucher Agrinas
                            </label>
                            <label class="p-2.5 rounded-xl border cursor-pointer text-xs transition"
                                   :class="form.sumber_dana === 'voucher_bantuan' ? 'border-purple-600 bg-purple-50 font-bold text-purple-800' : 'border-slate-200 text-slate-700'">
                                <input type="radio" name="sumber_dana" value="voucher_bantuan" x-model="form.sumber_dana" class="mr-1.5">
                                🎁 Voucher / Bantuan
                            </label>
                            <label class="p-2.5 rounded-xl border cursor-pointer text-xs transition"
                                   :class="form.sumber_dana === 'dana_pribadi' ? 'border-amber-600 bg-amber-50 font-bold text-amber-800' : 'border-slate-200 text-slate-700'">
                                <input type="radio" name="sumber_dana" value="dana_pribadi" x-model="form.sumber_dana" class="mr-1.5">
                                👤 Biaya Pribadi
                            </label>
                        </div>
                    </div>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold mb-1">Tanggal *</label>
                            <input type="datetime-local" name="tanggal" x-model="form.tanggal" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-bold mb-1">Kategori *</label>
                            <select name="expense_category_id" x-model="form.expense_category_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                                @foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->nama }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold mb-1" x-text="(form.sumber_dana === 'voucher_agrinas' || form.sumber_dana === 'voucher_bantuan') ? 'Nilai Voucher (Rp — boleh 0)' : 'Nominal (Rp) *'"></label>
                            <input type="number" step="1" :min="(form.sumber_dana === 'voucher_agrinas' || form.sumber_dana === 'voucher_bantuan') ? 0 : 1" name="nominal" x-model="form.nominal" :required="form.sumber_dana !== 'voucher_agrinas' && form.sumber_dana !== 'voucher_bantuan'" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-bold mb-1">Penanggung Jawab *</label>
                            <input type="text" name="penanggung_jawab" x-model="form.penanggung_jawab" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        </div>
                    </div>

                    <!-- ID Pelanggan (WiFi / Internet / Token Listrik) & Kode Voucher Agrinas -->
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div :class="isUtilityCategory ? 'p-2.5 rounded-xl bg-sky-50/70 border border-sky-200' : ''">
                            <label class="block text-xs font-bold mb-1">
                                No. ID Pelanggan <span class="font-normal text-slate-500">(WiFi / Internet / PLN)</span>
                            </label>
                            <input type="text" name="id_pelanggan" x-model="form.id_pelanggan" placeholder="Mis. ID IndiHome / ID Meter PLN"
                                   class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-mono">
                        </div>
                        <div x-show="form.sumber_dana === 'voucher_agrinas' || form.sumber_dana === 'voucher_bantuan'" class="p-2.5 rounded-xl bg-purple-50/70 border border-purple-200">
                            <label class="block text-xs font-bold text-purple-900 mb-1">Kode Voucher / Token / Paket</label>
                            <input type="text" name="kode_voucher" x-model="form.kode_voucher" placeholder="Mis. Token Listrik / Kode Voucher WiFi"
                                   class="w-full rounded-xl border border-purple-300 bg-white px-3 py-2 text-xs font-mono">
                        </div>
                    </div>

                    <!-- Panel Pembayaran Sementara / Reimburse (Maks. 2 Foto Telegram) -->
                    <div x-show="form.sumber_dana === 'dana_pribadi'" class="p-3.5 rounded-2xl bg-amber-50/60 border border-amber-200 space-y-3">
                        <div class="grid sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-amber-900 mb-1">Status Reimburse</label>
                                <select name="reimburse_status" x-model="form.reimburse_status" class="w-full rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs font-semibold">
                                    <option value="belum">⏳ Belum Reimburse</option>
                                    <option value="sudah">✓ Sudah Reimburse</option>
                                </select>
                            </div>
                            <div x-show="form.reimburse_status === 'sudah'">
                                <label class="block text-xs font-bold text-amber-900 mb-1">Tanggal Reimburse</label>
                                <input type="datetime-local" name="reimburse_at" x-model="form.reimburse_at" class="w-full rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs">
                            </div>
                        </div>

                        <template x-if="modalOpen && formKey > 0">
                            <x-photo-uploader
                                name="reimburse_photos"
                                :max-files="2"
                                initial-expr="form.reimburse_photos"
                                label="Foto Bukti Reimburse (Maks. 2 Foto — Simpan Telegram)"
                                hint="Bukti transfer / serah terima reimburse (maks. 2 foto)."
                            />
                        </template>
                    </div>

                    <div>
                        <label class="block text-xs font-bold mb-1">Keterangan *</label>
                        <textarea name="keterangan" x-model="form.keterangan" rows="2" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></textarea>
                    </div>

                    <!-- Foto Nota Pengeluaran: Maks. 2 Foto Simpan Lokal & Telegram -->
                    <div class="pt-2 border-t border-slate-100">
                        <template x-if="modalOpen && formKey > 0">
                            <x-photo-uploader
                                name="photos"
                                :max-files="2"
                                initial-expr="form.photos"
                                label="Foto Nota Pengeluaran (Maks. 2 Foto — Simpan Telegram)"
                                hint="Mendukung kompresi otomatis, rotasi 90°, & backup otomatis ke Telegram."
                            />
                        </template>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs cursor-pointer">Batal</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">Simpan Pengeluaran</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@else
    <div
        data-kdkmp-partial-zone="operasional-kunjungan"
        x-data="{
            modalOpen: false,
            editMode: false,
            detailOpen: false,
            detailData: {},
            actionUrl: '{{ route('operasional.kunjungan.store') }}',
            form: {
                tanggal: '{{ now()->format('Y-m-d\TH:i') }}',
                tujuan: 'Balai Desa',
                nama_instansi: '',
                pic_nama: '',
                pic_hp: '',
                hasil_output: '',
                photos: []
            },
            openAdd() {
                this.editMode = false;
                this.actionUrl = '{{ route('operasional.kunjungan.store') }}';
                this.form = {
                    tanggal: '{{ now()->format('Y-m-d\TH:i') }}',
                    tujuan: 'Balai Desa',
                    nama_instansi: '',
                    pic_nama: '',
                    pic_hp: '',
                    hasil_output: '',
                    photos: []
                };
                this.modalOpen = true;
            },
            openEdit(v) {
                this.editMode = true;
                this.actionUrl = window.appUrl(`/operasional/kunjungan/${v.id}`);
                this.form = {
                    tanggal: v.tanggal_input || '',
                    tujuan: v.tujuan || 'Balai Desa',
                    nama_instansi: v.nama_instansi || '',
                    pic_nama: v.pic_nama || '',
                    pic_hp: v.pic_hp || '',
                    hasil_output: v.hasil_output || '',
                    photos: v.photos_raw || []
                };
                this.modalOpen = true;
            },
            openDetail(d) {
                this.detailData = d;
                this.detailOpen = true;
            }
        }"
        class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs"
    >
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Buku Log Kunjungan &amp; Kemitraan Manajer</h1>
                <p class="text-xs text-slate-500">Agenda koordinasi ke Balai Desa, UMKM mitra, Poktan, PT. Agrinas, Kodim/Koramil + kontak WA PIC.</p>
            </div>
            @if(kdkmp_can('operasional', 'can_create'))
                <button type="button" @click="openAdd()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">+ Catat Kunjungan</button>
            @endif
        </div>

        <form method="GET" action="{{ route('operasional.index') }}" class="grid sm:grid-cols-3 gap-3 mb-4">
            <input type="hidden" name="tab" value="kunjungan">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari instansi, PIC, atau hasil kunjungan..." class="sm:col-span-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
            <select name="tujuan" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <option value="">Semua Tujuan</option>
                @foreach(['Balai Desa','UMKM Mitra','Kelompok Tani','PT. Agrinas','Kodim/Koramil','Lainnya'] as $tj)
                    <option value="{{ $tj }}" @selected(request('tujuan') === $tj)>{{ $tj }}</option>
                @endforeach
            </select>
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <x-sort-th column="tanggal" label="Tanggal" />
                        <x-sort-th column="tujuan" label="Tujuan &amp; Instansi" />
                        <th class="px-3.5 py-3 text-left">PIC &amp; WhatsApp</th>
                        <th class="px-3.5 py-3 text-left">Hasil / Output</th>
                        <th class="px-3.5 py-3 text-center">Dokumentasi</th>
                        <th class="px-3.5 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($visits as $v)
                        @php
                            $vPayload = [
                                'id' => $v->id,
                                'tanggal_label' => format_tanggal_id($v->tanggal, true),
                                'tanggal_input' => $v->tanggal ? $v->tanggal->format('Y-m-d\TH:i') : '',
                                'tujuan' => $v->tujuan,
                                'nama_instansi' => $v->nama_instansi,
                                'pic_nama' => $v->pic_nama,
                                'pic_hp' => $v->pic_hp ?: '',
                                'pic_wa_url' => $v->pic_hp ? ('https://wa.me/' . preg_replace('/[^0-9]/', '', $v->pic_hp)) : '',
                                'hasil_output' => $v->hasil_output,
                                'creator' => $v->creator?->name ?? '-',
                                'photos_raw' => $v->photos ?? [],
                                'photos' => collect($v->photos ?? [])->map(fn($ph) => !empty($ph['local_path']) ? asset($ph['local_path']) : '')->filter()->values()->all(),
                            ];
                        @endphp
                        <tr>
                            <td class="px-3.5 py-2.5">{{ format_tanggal_id($v->tanggal, true) }}</td>
                            <td class="px-3.5 py-2.5"><span class="px-2 py-0.5 rounded bg-teal-50 text-[#134E5E] text-[10px] font-bold">{{ $v->tujuan }}</span><div class="font-bold mt-0.5">{{ $v->nama_instansi }}</div></td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-semibold">{{ $v->pic_nama }}</div>
                                @if($v->pic_hp)
                                    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $v->pic_hp) }}" target="_blank" class="text-[11px] text-emerald-600 font-bold hover:underline">💬 {{ $v->pic_hp }}</a>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 max-w-xs">{{ $v->hasil_output }}</td>
                            <td class="px-3.5 py-2.5 text-center">
                                @if(!empty($v->photos))
                                    <div class="flex justify-center gap-1">
                                        @foreach(array_slice($v->photos, 0, 3) as $ph)
                                            @if(!empty($ph['local_path']))
                                                <img src="{{ asset($ph['local_path']) }}" @click="window.openLightbox('{{ asset($ph['local_path']) }}', '{{ $v->nama_instansi }}')" class="w-8 h-8 rounded object-cover border cursor-zoom-in">
                                            @endif
                                        @endforeach
                                    </div>
                                @else - @endif
                            </td>
                            <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <button type="button" @click='openDetail(@json($vPayload))' title="Detail Kunjungan" aria-label="Detail Kunjungan" class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 transition cursor-pointer"><x-action-icon name="detail" /></button>
                                    @if(kdkmp_can('operasional', 'can_edit'))
                                        <button type="button" @click='openEdit(@json($vPayload))' title="Edit Kunjungan" aria-label="Edit Kunjungan" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer"><x-action-icon name="edit" /></button>
                                    @endif
                                    @if(kdkmp_can('operasional', 'can_delete'))
                                        <form action="{{ route('operasional.kunjungan.destroy', $v) }}" method="POST" data-confirm="Hapus log kunjungan ini?">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="Hapus Log Kunjungan" aria-label="Hapus Log Kunjungan" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer"><x-action-icon name="delete" /></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-slate-400">Belum ada log kunjungan kemitraan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $visits->links('vendor.pagination.simkopdes') }}

        <!-- Modal Detail Kunjungan -->
        <div x-show="detailOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
            <div @click.outside="detailOpen=false" class="bg-white rounded-3xl max-w-xl w-full p-6 my-8">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div>
                        <span class="px-2 py-0.5 rounded bg-teal-50 text-[#134E5E] text-[10px] font-bold" x-text="detailData.tujuan"></span>
                        <h3 class="font-extrabold text-base text-[#134E5E] mt-1" x-text="detailData.nama_instansi"></h3>
                        <p class="text-xs text-slate-500" x-text="detailData.tanggal_label"></p>
                    </div>
                    <button type="button" @click="detailOpen=false" class="text-slate-400 hover:text-slate-700">✕</button>
                </div>

                <div class="mt-4 space-y-4 text-xs">
                    <div class="grid sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-2xl border border-slate-100">
                        <div>
                            <div class="text-slate-400 text-[11px]">Nama PIC</div>
                            <div class="font-bold text-slate-800" x-text="detailData.pic_nama"></div>
                        </div>
                        <div>
                            <div class="text-slate-400 text-[11px]">No. HP / WhatsApp PIC</div>
                            <template x-if="detailData.pic_wa_url">
                                <a :href="detailData.pic_wa_url" target="_blank" class="font-bold text-emerald-700 hover:underline" x-text="'💬 ' + detailData.pic_hp"></a>
                            </template>
                            <template x-if="!detailData.pic_wa_url">
                                <div class="text-slate-500">-</div>
                            </template>
                        </div>
                        <div class="sm:col-span-2">
                            <div class="text-slate-400 text-[11px]">Dicatat Oleh</div>
                            <div class="font-semibold text-slate-700" x-text="detailData.creator"></div>
                        </div>
                        <div class="sm:col-span-2">
                            <div class="text-slate-400 text-[11px]">Hasil / Output Kunjungan</div>
                            <div class="font-medium text-slate-700 whitespace-pre-line" x-text="detailData.hasil_output"></div>
                        </div>
                    </div>

                    <div x-show="(detailData.photos || []).length > 0">
                        <div class="font-bold text-slate-700 mb-2">Foto Dokumentasi (Klik untuk perbesar)</div>
                        <div class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                            <template x-for="(url, pIdx) in (detailData.photos || [])" :key="pIdx">
                                <img :src="url" @click="window.openLightbox(url, detailData.nama_instansi)" class="aspect-square w-full rounded-xl object-cover border border-slate-200 cursor-zoom-in">
                            </template>
                        </div>
                    </div>
                </div>

                <div class="mt-5 pt-3 border-t border-slate-100 flex justify-between items-center gap-2">
                    @if(kdkmp_can('operasional', 'can_edit'))
                        <button type="button" @click="detailOpen=false; openEdit(detailData)" class="px-3.5 py-2 rounded-xl bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white text-xs font-bold transition cursor-pointer">
                            Edit Kunjungan
                        </button>
                    @else
                        <span></span>
                    @endif
                    <button type="button" @click="detailOpen=false" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Tutup</button>
                </div>
            </div>
        </div>

        <!-- Modal Add / Edit Kunjungan -->
        <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
            <div @click.outside="modalOpen=false" class="bg-white rounded-3xl max-w-xl w-full p-6 my-8">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit Log Kunjungan & Kemitraan' : 'Catat Log Kunjungan & Kemitraan'"></h3>
                    <button type="button" @click="modalOpen=false" class="text-slate-400 hover:text-slate-700">✕</button>
                </div>
                <form :action="actionUrl" method="POST" class="mt-4 space-y-3">
                    @csrf
                    <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="block text-xs font-bold mb-1">Tanggal *</label><input type="datetime-local" name="tanggal" x-model="form.tanggal" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                        <div><label class="block text-xs font-bold mb-1">Tujuan *</label><select name="tujuan" x-model="form.tujuan" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">@foreach(['Balai Desa','UMKM Mitra','Kelompok Tani','PT. Agrinas','Kodim/Koramil','Lainnya'] as $tj)<option value="{{ $tj }}">{{ $tj }}</option>@endforeach</select></div>
                        <div class="col-span-2"><label class="block text-xs font-bold mb-1">Nama Instansi / Mitra *</label><input type="text" name="nama_instansi" x-model="form.nama_instansi" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                        <div><label class="block text-xs font-bold mb-1">Nama PIC *</label><input type="text" name="pic_nama" x-model="form.pic_nama" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                        <div><label class="block text-xs font-bold mb-1">No. HP / WA PIC</label><input type="text" name="pic_hp" x-model="form.pic_hp" placeholder="628..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></div>
                    </div>
                    <div><label class="block text-xs font-bold mb-1">Hasil / Output Kunjungan *</label><textarea name="hasil_output" x-model="form.hasil_output" rows="2" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></textarea></div>
                    <template x-if="modalOpen">
                        <div x-data="photoUploader({ name: 'photos', maxFiles: 5, initial: form.photos })" class="pt-2 border-t border-slate-100">
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="text-xs font-bold text-slate-700">Foto Dokumentasi (Maks. 5)</label>
                                <span class="text-xs text-slate-500" x-text="`(${items.length}/5)`"></span>
                            </div>
                            <label class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-dashed border-[#134E5E]/50 bg-[#134E5E]/5 text-[#134E5E] text-xs font-semibold cursor-pointer">
                                <span>+ Pilih Foto Dokumentasi</span>
                                <input type="file" accept="image/*" multiple @change="handleFiles($event)" class="hidden">
                            </label>
                            <div x-show="items.length > 0" class="grid grid-cols-2 sm:grid-cols-5 gap-2 mt-2.5">
                                <template x-for="(item, idx) in items" :key="item.uid">
                                    <div class="rounded-xl border border-slate-200 overflow-hidden bg-white">
                                        <img :src="item.previewUrl" class="aspect-square w-full object-cover">
                                        <input type="hidden" :name="`photos[${idx}][data_url]`" :value="item.data_url">
                                        <input type="hidden" :name="`photos[${idx}][local_path]`" :value="item.local_path">
                                        <input type="hidden" :name="`photos[${idx}][telegram_file_id]`" :value="item.telegram_file_id">
                                        <input type="hidden" :name="`photos[${idx}][name]`" :value="item.name">
                                        <div class="flex justify-between p-1 bg-slate-50">
                                            <div class="flex gap-1">
                                                <button type="button" @click="rotateItem(idx, -90)" class="px-1.5 py-0.5 rounded bg-white border text-[10px]">↺90°</button>
                                                <button type="button" @click="rotateItem(idx, 90)" class="px-1.5 py-0.5 rounded bg-white border text-[10px]">↻90°</button>
                                            </div>
                                            <button type="button" @click="removeItem(idx)" class="text-rose-600 text-xs font-bold px-1">✕</button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="modalOpen=false" class="px-4 py-2 rounded-xl border text-xs">Batal</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
@endsection
