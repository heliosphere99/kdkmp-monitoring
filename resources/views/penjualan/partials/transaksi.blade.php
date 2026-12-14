@php
    $productsList = $products->map(fn($p) => [
        'id' => (string) $p->id,
        'nama' => $p->nama,
        'sku' => $p->sku,
        'barcode' => $p->barcode ?? '',
        'sumber' => $p->sumber_barang,
        'satuan' => $p->unit?->nama ?? '',
        'harga_jual' => (float) $p->harga_jual,
        'stok_jual' => (int) round((float) $p->stok_jual),
        'is_pupuk' => (bool) $p->is_pupuk_subsidi,
        'is_gas' => (bool) $p->is_gas_lpg,
        'thumb' => $p->thumbnail_url,
    ])->values();
    $productsMap = $productsList->keyBy('id');

    $customersList = $customers->map(fn($c) => [
        'id' => (string) $c->id,
        'nama' => $c->nama_lengkap,
        'wilayah' => $c->asal_wilayah,
        'rt_rw' => $c->rt_rw_label,
        'no_wa' => $c->no_whatsapp ?: '',
        'nik_masked' => $c->nik_masked ?: '-',
        'is_petani' => (bool) $c->is_petani_erdkk,
        'is_anggota' => (bool) $c->is_anggota_koperasi,
        'poktan' => $c->nama_poktan ?: '-',
        'kuota' => (int) round((float) ($c->kuota_pupuk_kg ?? 0)),
    ])->values();
    $customersMap = $customersList->keyBy('id');

    $pmMap = $paymentMethods->mapWithKeys(fn($pm) => [$pm->id => ['id' => $pm->id, 'nama' => $pm->nama, 'tipe' => $pm->tipe]]);
    $firstProd = $productsList->first();
    $geraiTitle = kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan');
    $geraiAlamat = kdkmp_alamat_lengkap() ?: kdkmp_setting('alamat_gerai');
    $geraiTelp = kdkmp_setting('telepon_wa');
    $tz = kdkmp_setting('timezone', 'Asia/Jakarta');
@endphp

<div
    x-data="{
        saleModal: false,
        editMode: false,
        formAction: '{{ route('penjualan.store') }}',
        formKey: 1,
        detailModal: false,
        detailData: null,
        detailWaPhone: '',
        quickCustModal: false,
        proofSectionOpen: false,
        hasOpenShift: {{ $activeOpenShift ? 'true' : 'false' }},
        productsList: @js($productsList),
        productsMap: @js($productsMap),
        customersList: @js($customersList),
        customersMap: @js($customersMap),
        pmMap: @js($pmMap),
        custOpen: false,
        custSearch: '',
        noNota: '{{ $nextNoNota }}',
        tanggalTransaksi: '{{ now($tz)->format('Y-m-d\TH:i') }}',
        customerId: '',
        paymentMethodId: '{{ $paymentMethods->first()?->id ?? '' }}',
        uangDiterima: '',
        musimTanam: 'MT 1',
        statusPengambilanPupuk: 'Diambil Langsung',
        namaPengambil: '',
        catatan: '',
        pupukPhotosInit: [],
        items: [{
            uid: 'row-1',
            product_id: '{{ $firstProd['id'] ?? '' }}',
            qty: 1,
            harga_satuan: {{ $firstProd['harga_jual'] ?? 0 }},
            prodOpen: false,
            prodSearch: ''
        }],
        quickCust: { nama_lengkap: '', asal_wilayah: 'Warga Desa', rt: '', rw: '', no_whatsapp: '', is_anggota_koperasi: false, is_petani_erdkk: false, nama_poktan: '' },
        padRtRw(val) {
            const digits = String(val || '').replace(/\D/g, '').slice(0, 3);
            if (!digits) return '';
            const num = parseInt(digits, 10);
            if (!num || num < 1) return '';
            return String(num).padStart(3, '0');
        },

        openCreateSale() {
            if (!this.hasOpenShift) {
                if (window.showToast) window.showToast('warning', 'Wajib melakukan Open Shift terlebih dahulu sebelum mencatat penjualan.');
                return;
            }
            this.editMode = false;
            this.formAction = '{{ route('penjualan.store') }}';
            this.noNota = '{{ $nextNoNota }}';
            this.tanggalTransaksi = '{{ now($tz)->format('Y-m-d\TH:i') }}';
            this.customerId = '';
            this.paymentMethodId = '{{ $paymentMethods->first()?->id ?? '' }}';
            this.uangDiterima = '';
            this.musimTanam = 'MT 1';
            this.statusPengambilanPupuk = 'Diambil Langsung';
            this.namaPengambil = '';
            this.catatan = '';
            this.pupukPhotosInit = [];
            this.proofSectionOpen = false;
            this.items = [{
                uid: 'row-' + Date.now(),
                product_id: '{{ $firstProd['id'] ?? '' }}',
                qty: 1,
                harga_satuan: {{ $firstProd['harga_jual'] ?? 0 }},
                prodOpen: false,
                prodSearch: ''
            }];
            this.formKey++;
            this.saleModal = true;
        },

        openEditSale(sale) {
            this.editMode = true;
            this.formAction = sale.update_url;
            this.noNota = sale.no_nota;
            this.tanggalTransaksi = sale.tanggal_input;
            this.customerId = sale.customer_id ? String(sale.customer_id) : '';
            this.paymentMethodId = sale.payment_method_id ? String(sale.payment_method_id) : '';
            this.uangDiterima = Number(sale.uang_diterima || 0);
            this.musimTanam = sale.musim_tanam || 'MT 1';
            this.statusPengambilanPupuk = sale.status_pengambilan_pupuk || 'Diambil Langsung';
            this.namaPengambil = sale.nama_pengambil || '';
            this.catatan = sale.catatan === '-' ? '' : (sale.catatan || '');
            this.pupukPhotosInit = sale.foto_penyerahan_raw || [];
            this.items = (sale.items || []).map((it, idx) => ({
                uid: 'edit-' + idx + '-' + Date.now(),
                product_id: String(it.product_id),
                qty: parseInt(it.qty_num || 1, 10),
                harga_satuan: Number(it.harga_satuan_num || 0),
                prodOpen: false,
                prodSearch: ''
            }));
            if (this.items.length === 0) this.addRow();
            this.formKey++;
            this.detailModal = false;
            this.saleModal = true;
        },

        openDetail(sale) {
            this.detailData = sale;
            this.detailWaPhone = sale.customer_wa || '';
            this.detailModal = true;
        },

        get detailWaLink() {
            if (!this.detailData) return '#';
            let p = (this.detailWaPhone || '').replace(/\D+/g, '');
            if (p.startsWith('0')) p = '62' + p.slice(1);
            const base = p ? `https://wa.me/${p}` : 'https://wa.me/';
            return `${base}?text=${encodeURIComponent(this.detailData.wa_text || '')}`;
        },

        get filteredCustomers() {
            const q = (this.custSearch || '').trim().toLowerCase();
            if (!q) return this.customersList;
            return this.customersList.filter(c =>
                c.nama.toLowerCase().includes(q) ||
                c.wilayah.toLowerCase().includes(q) ||
                c.poktan.toLowerCase().includes(q) ||
                c.no_wa.toLowerCase().includes(q) ||
                c.nik_masked.toLowerCase().includes(q)
            );
        },
        filteredProducts(qStr) {
            const q = (qStr || '').trim().toLowerCase();
            if (!q) return this.productsList;
            return this.productsList.filter(p =>
                p.nama.toLowerCase().includes(q) ||
                p.sku.toLowerCase().includes(q) ||
                p.barcode.toLowerCase().includes(q) ||
                p.sumber.toLowerCase().includes(q)
            );
        },
        selectedCustomerLabel() {
            if (!this.customerId || !this.customersMap[this.customerId]) return '-- Pembeli Umum --';
            const c = this.customersMap[this.customerId];
            return `${c.nama} (${c.wilayah})`;
        },
        selectedProductLabel(id) {
            const p = this.productsMap[id];
            if (!p) return '-- Pilih Produk --';
            return `[${p.sumber}] ${p.nama} (Stok: ${p.stok_jual} ${p.satuan})`;
        },
        selectProduct(row, p) {
            row.product_id = String(p.id);
            row.harga_satuan = Number(p.harga_jual || 0);
            row.prodOpen = false;
            row.prodSearch = '';
        },
        addRow() {
            const first = this.productsList[0] || { id: '', harga_jual: 0 };
            this.items.push({
                uid: 'row-' + Date.now() + '-' + Math.random().toString(36).slice(2, 6),
                product_id: String(first.id || ''),
                qty: 1,
                harga_satuan: Number(first.harga_jual || 0),
                prodOpen: false,
                prodSearch: ''
            });
        },
        sanitizeQty(row) {
            const v = parseInt(row.qty, 10);
            row.qty = isNaN(v) || v < 1 ? 1 : v;
        },
        rowUnitPrice(row) {
            if (this.editMode) {
                return Number(row.harga_satuan || 0);
            }
            return Number(this.productsMap[row.product_id]?.harga_jual || 0);
        },
        get totalAgrinas() {
            return this.items.reduce((sum, r) => {
                const p = this.productsMap[r.product_id];
                return sum + (p && p.sumber === 'AGRINAS' ? (Number(r.qty || 0) * this.rowUnitPrice(r)) : 0);
            }, 0);
        },
        get totalUmkm() {
            return this.items.reduce((sum, r) => {
                const p = this.productsMap[r.product_id];
                return sum + (p && p.sumber !== 'AGRINAS' ? (Number(r.qty || 0) * this.rowUnitPrice(r)) : 0);
            }, 0);
        },
        get totalGrand() { return this.totalAgrinas + this.totalUmkm; },
        get showPupukPanel() {
            const hasPupukItem = this.items.some(r => this.productsMap[r.product_id]?.is_pupuk);
            const custIsPetani = this.customerId && this.customersMap[this.customerId]?.is_petani;
            return hasPupukItem || custIsPetani;
        },
        get isTunai() {
            return this.pmMap[this.paymentMethodId]?.tipe === 'tunai';
        },
        formatRp(n) { return 'Rp ' + Number(n || 0).toLocaleString('id-ID'); },
        async saveQuickCustomer() {
            try {
                const res = await fetch('{{ route('master.konsumen.store') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(this.quickCust)
                });
                const json = await res.json();
                if (!res.ok) {
                    const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
                    window.showToast('error', firstErr || json.message || 'Gagal menambah konsumen.');
                    return;
                }
                const c = json.customer;
                const rtRwStr = (c.rt || c.rw) ? ('RT ' + (c.rt || '-') + ' / RW ' + (c.rw || '-')) : '-';
                const entry = {
                    id: String(c.id),
                    nama: c.nama_lengkap,
                    wilayah: c.asal_wilayah,
                    rt_rw: rtRwStr,
                    no_wa: c.no_whatsapp || '',
                    nik_masked: c.nik_masked || '-',
                    is_petani: !!c.is_petani_erdkk,
                    is_anggota: !!c.is_anggota_koperasi,
                    poktan: c.nama_poktan || '-',
                    kuota: Math.round(Number(c.kuota_pupuk_kg || 0))
                };
                this.customersMap[entry.id] = entry;
                this.customersList.unshift(entry);
                this.customerId = entry.id;
                this.quickCustModal = false;
                this.quickCust = { nama_lengkap: '', asal_wilayah: 'Warga Desa', rt: '', rw: '', no_whatsapp: '', is_anggota_koperasi: false, is_petani_erdkk: false, nama_poktan: '' };
                window.showToast('success', `Konsumen ${c.nama_lengkap} ditambahkan.`);
            } catch (e) { window.showToast('error', 'Terjadi kesalahan jaringan.'); }
        }
    }"
    class="space-y-4"
>
    <!-- Banner Wajib Open Shift -->
    @if(!$activeOpenShift)
        <div class="rounded-2xl border border-rose-300 bg-rose-50 px-5 py-4 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 inline-flex items-center justify-center flex-shrink-0 text-base">🔒</span>
                <div class="text-xs text-rose-900">
                    <div class="font-extrabold text-rose-800 uppercase tracking-wide">Wajib Open Shift Terlebih Dahulu</div>
                    <p class="mt-0.5">Transaksi penjualan terkunci sebelum Anda melakukan <strong>Open Shift Harian</strong>. Klik tombol di kanan untuk membuka shift sekarang.</p>
                </div>
            </div>
            @if(kdkmp_can('penjualan', 'can_create'))
                <form action="{{ route('penjualan.shift.open') }}" method="POST" @submit.prevent="window.confirmOpenShiftForm($el)" class="flex flex-wrap items-end gap-2 flex-shrink-0">
                    @csrf
                    <input type="hidden" name="tanggal" value="{{ now($tz)->toDateString() }}">
                    <div>
                        <label class="block text-[10px] font-bold text-rose-800 mb-0.5">Modal Awal Kas (Rp)</label>
                        <input type="number" name="modal_awal" min="0" step="1000" value="0" placeholder="0" class="w-36 rounded-xl border border-rose-300 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-800">
                    </div>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition cursor-pointer">
                        🔓 Open Shift Hari Ini
                    </button>
                </form>
            @endif
        </div>
    @else
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2 text-emerald-900">
                <span class="w-2.5 h-2.5 rounded-full bg-[#16A34A] animate-pulse"></span>
                <span><strong>Shift Aktif:</strong> {{ $activeOpenShift->shift_nama }}</span>
                <span class="text-emerald-700">&bull; Dibuka oleh {{ $activeOpenShift->opener?->name ?? $activeOpenShift->user?->name }}</span>
            </div>
            <a href="{{ route('penjualan.index', ['tab' => 'tutup-shift']) }}" class="text-[#134E5E] font-bold hover:underline">Lihat Rekap / Tutup Shift &rarr;</a>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800">Penjualan Harian &amp; Penyaluran Pupuk e-RDKK</h1>
                <p class="text-xs text-slate-500">Rekap penjualan gerai, struk penjualan + kirim ke wa.me, dan koreksi data transaksi.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if(!empty($periodSalesWaPayload))
                    <button
                        type="button"
                        @click="$dispatch('open-wa-sales-report', @js($periodSalesWaPayload))"
                        class="px-3.5 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold shadow-2xs cursor-pointer transition inline-flex items-center gap-1.5"
                    >
                        <span>💬 Kirim Laporan WA</span>
                        <span class="px-1.5 py-0.5 rounded-full bg-white text-emerald-800 text-[10px] font-extrabold border border-emerald-200">
                            {{ $periodSalesWaPayload['total_transaksi'] }} Trx &bull; {{ $periodSalesWaPayload['total_nominal'] }}
                        </span>
                    </button>
                @endif
                @if(kdkmp_can('penjualan', 'can_create'))
                    <button
                        type="button"
                        @click="openCreateSale()"
                        :disabled="!hasOpenShift"
                        class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-bold shadow-xs cursor-pointer transition"
                    >
                        + Catat Transaksi Penjualan
                    </button>
                @endif
            </div>
        </div>

        <!-- Search & DateRangePicker Filter (Default Hari Ini) -->
        <form method="GET" action="{{ route('penjualan.index') }}" class="flex flex-wrap items-end gap-3 mb-4 pb-4 border-b border-slate-100">
            <input type="hidden" name="tab" value="penjualan">
            <div class="flex-1 min-w-[200px]">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Pencarian</label>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari No. Nota atau Nama Konsumen..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
            </div>

            <x-daterangepicker :start-date="$startDate" :end-date="$endDate" label="Periode Transaksi (Default Hari Ini)" />

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Segmen</label>
                <select name="status_konsumen" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Segmen</option>
                    <option value="anggota" @selected(($statusKonsumen ?? request('status_konsumen')) === 'anggota')>Anggota</option>
                    <option value="petani" @selected(($statusKonsumen ?? request('status_konsumen')) === 'petani')>Petani</option>
                    <option value="non_anggota" @selected(($statusKonsumen ?? request('status_konsumen')) === 'non_anggota')>Non-Anggota / Umum</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Wilayah</label>
                <select name="asal_wilayah" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Wilayah</option>
                    <option value="Warga Desa" @selected(($asalWilayah ?? request('asal_wilayah')) === 'Warga Desa')>Warga Desa</option>
                    <option value="Luar Desa" @selected(($asalWilayah ?? request('asal_wilayah')) === 'Luar Desa')>Luar Desa</option>
                    <option value="umum" @selected(($asalWilayah ?? request('asal_wilayah')) === 'umum')>Pembeli Umum</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Segmen Barang</label>
                <select name="segmen_barang" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Barang</option>
                    @foreach(\App\Models\Product::SEGMENTS as $segK => $segL)
                        <option value="{{ $segK }}" @selected(request('segmen_barang') === $segK)>{{ $segL }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Tipe Bayar</label>
                <select name="tipe_pembayaran" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Tipe</option>
                    <option value="tunai" @selected(request('tipe_pembayaran') === 'tunai')>Tunai</option>
                    <option value="non_tunai" @selected(request('tipe_pembayaran') === 'non_tunai')>Non-Tunai</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Metode Bayar</label>
                <select name="payment_method_id" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Metode</option>
                    @foreach($paymentMethods as $pm)
                        <option value="{{ $pm->id }}" @selected((string) request('payment_method_id') === (string) $pm->id)>{{ $pm->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis</label>
                <select name="pupuk" onchange="this.form.submit()" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                    <option value="">Semua Transaksi</option>
                    <option value="1" @selected(request('pupuk') === '1')>Pupuk e-RDKK</option>
                </select>
            </div>
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">Filter</button>
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-xs simkop-table">
                <thead>
                    <tr>
                        <th class="px-3 py-3 text-center w-10">No</th>
                        <x-sort-th column="no_nota" label="No. Nota" />
                        <x-sort-th column="tanggal_transaksi" label="Waktu" />
                        <th class="px-3.5 py-3 text-left">Konsumen</th>
                        <th class="px-3.5 py-3 text-right">Agrinas / UMKM</th>
                        <x-sort-th column="total_grand" label="Total & Bayar" />
                        <th class="px-3.5 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($sales as $i => $s)
                        @php
                            $waLines = [
                                "*STRUK PENJUALAN - {$geraiTitle}*",
                                $geraiAlamat,
                            ];
                            if ($geraiTelp) {
                                $waLines[] = "Telp/WA: {$geraiTelp}";
                            }
                            $waLines[] = '--------------------------------';
                            $waLines[] = "No. Nota : {$s->no_nota}";
                            $waLines[] = 'Tanggal  : ' . format_tanggal_id($s->tanggal_transaksi, true);
                            $waLines[] = 'Kasir    : ' . ($s->cashier?->name ?? '-');
                            $waLines[] = 'Pembeli  : ' . ($s->customer?->nama_lengkap ?? 'Pembeli Umum');
                            $waLines[] = '--------------------------------';
                            foreach ($s->items as $it) {
                                $qtyFmt = rtrim(rtrim(number_format((float) $it->qty, 2, ',', '.'), '0'), ',');
                                $waLines[] = "• {$it->product?->nama} ({$qtyFmt} {$it->product?->unit?->nama} x " . rupiah($it->harga_satuan) . ') = ' . rupiah($it->subtotal);
                            }
                            $waLines[] = '--------------------------------';
                            $waLines[] = '*TOTAL   : ' . rupiah($s->total_grand) . '*';
                            $waLines[] = 'Bayar    : ' . ($s->paymentMethod?->nama ?? $s->tipe_pembayaran);
                            if ($s->tipe_pembayaran === 'tunai') {
                                $waLines[] = 'Diterima : ' . rupiah($s->uang_diterima);
                                $waLines[] = 'Kembali  : ' . rupiah($s->kembalian);
                            }
                            if ($s->has_pupuk_subsidi) {
                                $waLines[] = "Pupuk e-RDKK: {$s->musim_tanam} ({$s->status_pengambilan_pupuk})";
                            }
                            $waLines[] = '--------------------------------';
                            $waLines[] = "Terima kasih telah berbelanja di {$geraiTitle}.";
                            $waTextStr = implode("\n", $waLines);

                            $rawCustWa = preg_replace('/\D+/', '', (string) ($s->customer?->no_whatsapp ?? ''));
                            if (str_starts_with($rawCustWa, '0')) {
                                $rawCustWa = '62' . substr($rawCustWa, 1);
                            }
                            $directWaUrl = $rawCustWa !== ''
                                ? "https://wa.me/{$rawCustWa}?text=" . rawurlencode($waTextStr)
                                : 'https://wa.me/?text=' . rawurlencode($waTextStr);

                            $salePayload = [
                                'id' => $s->id,
                                'no_nota' => $s->no_nota,
                                'tanggal_text' => format_tanggal_id($s->tanggal_transaksi, true),
                                'tanggal_input' => $s->tanggal_transaksi?->setTimezone($tz)->format('Y-m-d\TH:i') ?? now($tz)->format('Y-m-d\TH:i'),
                                'kasir' => $s->cashier?->name ?? '-',
                                'shift_nama' => $s->shiftReconciliation?->shift_nama ?? 'Belum Tutup Shift',
                                'customer_id' => $s->customer_id,
                                'customer_nama' => $s->customer?->nama_lengkap ?? 'Pembeli Umum',
                                'customer_wilayah' => $s->customer?->asal_wilayah ?? '-',
                                'customer_wa' => $s->customer?->no_whatsapp ?? '',
                                'customer_nik' => $s->customer?->nik_masked ?? '-',
                                'customer_poktan' => $s->customer?->nama_poktan ?? '-',
                                'payment_method_id' => $s->payment_method_id,
                                'payment_nama' => $s->paymentMethod?->nama ?? $s->tipe_pembayaran,
                                'tipe_pembayaran' => $s->tipe_pembayaran,
                                'total_agrinas' => rupiah($s->total_agrinas),
                                'total_umkm' => rupiah($s->total_umkm),
                                'total_grand' => rupiah($s->total_grand),
                                'uang_diterima' => (float) $s->uang_diterima,
                                'uang_diterima_rp' => rupiah($s->uang_diterima),
                                'kembalian_rp' => rupiah($s->kembalian),
                                'has_pupuk' => (bool) $s->has_pupuk_subsidi,
                                'musim_tanam' => $s->musim_tanam,
                                'status_pengambilan_pupuk' => $s->status_pengambilan_pupuk,
                                'nama_pengambil' => $s->nama_pengambil,
                                'catatan' => $s->catatan ?: '-',
                                'foto_penyerahan_raw' => $s->foto_penyerahan_pupuk ?? [],
                                'foto_penyerahan_urls' => collect($s->foto_penyerahan_pupuk ?? [])->map(fn($ph) => asset(is_array($ph) ? ($ph['local_path'] ?? '') : $ph))->filter()->values()->all(),
                                'struk_url' => route('penjualan.struk', $s),
                                'pdf_url' => route('penjualan.nota-pdf', $s),
                                'update_url' => route('penjualan.update', $s),
                                'wa_text' => $waTextStr,
                                'items_count' => $s->items->count(),
                                'items' => $s->items->map(fn($it) => [
                                    'product_id' => $it->product_id,
                                    'nama' => $it->product?->nama ?? '-',
                                    'sku' => $it->product?->sku ?? '-',
                                    'sumber' => $it->sumber_barang,
                                    'satuan' => $it->product?->unit?->nama ?? '',
                                    'qty_num' => (int) round((float) $it->qty),
                                    'qty_fmt' => rtrim(rtrim(number_format((float) $it->qty, 2, ',', '.'), '0'), ','),
                                    'harga_satuan_num' => (float) $it->harga_satuan,
                                    'harga_satuan_rp' => rupiah($it->harga_satuan),
                                    'subtotal_rp' => rupiah($it->subtotal),
                                    'thumb' => $it->product?->thumbnail_url ?: '',
                                ])->values()->all(),
                            ];
                            $proofFilesList = collect((array) ($s->proof_files ?? []))
                                ->filter(fn($f) => is_array($f) && !empty($f['file_id']))
                                ->map(function($f) use ($s) {
                                    $pid = (string) ($f['id'] ?? $f['file_id']);
                                    $bytes = (int) ($f['file_size'] ?? 0);
                                    return [
                                        'id' => $pid,
                                        'type' => $f['type'] ?? (($f['mime_type'] ?? '') === 'application/pdf' ? 'pdf' : 'image'),
                                        'original_name' => $f['original_name'] ?? 'bukti',
                                        'mime_type' => $f['mime_type'] ?? 'image/jpeg',
                                        'file_size' => $bytes,
                                        'file_size_fmt' => $bytes >= 1048576 ? number_format($bytes / 1048576, 2) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB',
                                        'uploaded_by' => $f['uploaded_by'] ?? '-',
                                        'uploaded_at' => !empty($f['uploaded_at']) ? format_tanggal_id($f['uploaded_at'], true) : '-',
                                        'stream_url' => route('penjualan.proof.stream', ['sale' => $s->id, 'proofId' => $pid]),
                                        'download_url' => route('penjualan.proof.stream', ['sale' => $s->id, 'proofId' => $pid, 'download' => 1]),
                                    ];
                                })->values()->all();
                            $saleProofPayload = [
                                'id' => $s->id,
                                'no_nota' => $s->no_nota,
                                'tanggal' => format_tanggal_id($s->tanggal_transaksi, true),
                                'konsumen' => $s->customer?->nama_lengkap ?? 'Pembeli Umum',
                                'external_app_source' => $s->external_app_source ?? '',
                                'external_ref_number' => $s->external_ref_number ?? '',
                                'proof_count' => count($proofFilesList),
                                'proof_files' => $proofFilesList,
                                'upload_url' => route('penjualan.proof.upload', $s),
                                'delete_base_url' => url("/penjualan/{$s->id}/bukti"),
                            ];
                        @endphp
                        <tr>
                            <td class="px-3 py-2.5 text-center">{{ $sales->firstItem() + $i }}</td>
                            <td class="px-3.5 py-2.5 font-mono">
                                <div class="font-bold text-[#134E5E]">{{ $s->no_nota }}</div>
                                <div class="flex flex-wrap items-center gap-1 mt-0.5 font-sans">
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold">{{ $s->items->count() }} Item</span>
                                    @if($s->has_pupuk_subsidi)
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold">🌾 Pupuk ({{ $s->musim_tanam }})</span>
                                    @endif
                                    @if(count($proofFilesList) > 0)
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">{{ count($proofFilesList) }}/5 {{ $s->external_app_source ?: 'Bukti' }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div>{{ format_tanggal_id($s->tanggal_transaksi, true) }}</div>
                                <div class="text-[11px] text-slate-500">Kasir: {{ $s->cashier?->name }}</div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-semibold">{{ $s->customer?->nama_lengkap ?? 'Pembeli Umum' }}</div>
                                @if($s->customer)
                                    <div class="text-[10px] text-slate-500">{{ $s->customer->asal_wilayah }}</div>
                                @endif
                            </td>
                            <td class="px-3.5 py-2.5 text-right text-[11px]">
                                <div>Agrinas: <strong>{{ rupiah($s->total_agrinas) }}</strong></div>
                                <div>UMKM: <strong>{{ rupiah($s->total_umkm) }}</strong></div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-extrabold text-[#134E5E]">{{ rupiah($s->total_grand) }}</div>
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $s->tipe_pembayaran === 'tunai' ? 'bg-emerald-50 text-emerald-700' : 'bg-sky-50 text-sky-700' }}">
                                    {{ $s->paymentMethod?->nama }}
                                </span>
                            </td>
                            <td class="px-2.5 py-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <button type="button" @click='openDetail(@json($salePayload))' title="Detail Transaksi" aria-label="Detail Transaksi"
                                            class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 transition cursor-pointer">
                                        <x-action-icon name="detail" />
                                    </button>
                                    <button type="button" @click='$dispatch("open-sale-proof-modal", @json($saleProofPayload))'
                                            title="{{ count($proofFilesList) > 0 ? 'Lihat / Kelola Bukti Aplikasi Luar (' . count($proofFilesList) . '/5)' : 'Upload Bukti Aplikasi Luar (iPubers / Pertamina / Lainnya)' }}"
                                            aria-label="Bukti Arsip Telegram"
                                            class="w-7 h-7 inline-flex items-center justify-center rounded-lg {{ count($proofFilesList) > 0 ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200' }} transition cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m5.699-9.941l-7.81 7.81a1.5 1.5 0 002.112 2.13"/></svg>
                                    </button>
                                    <a href="{{ route('penjualan.struk', $s) }}" target="_blank" title="Cetak Struk Penjualan" aria-label="Cetak Struk Penjualan"
                                       class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition">
                                        <x-action-icon name="pdf" />
                                    </a>
                                    <a href="{{ $directWaUrl }}" target="_blank" rel="noopener" title="Kirim Struk ke WhatsApp (wa.me)" aria-label="Kirim Struk ke WhatsApp"
                                       class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-50 hover:bg-[#16A34A] text-emerald-700 hover:text-white transition">
                                        <x-action-icon name="wa" />
                                    </a>
                                    @if(kdkmp_can('penjualan', 'can_edit'))
                                        <button type="button" @click='openEditSale(@json($salePayload))' title="Edit / Koreksi Penjualan" aria-label="Edit / Koreksi Penjualan"
                                                class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white transition cursor-pointer">
                                            <x-action-icon name="edit" />
                                        </button>
                                    @endif
                                    @if(kdkmp_can('penjualan', 'can_delete'))
                                        <form action="{{ route('penjualan.destroy', $s) }}" method="POST" class="inline" data-confirm="Hapus transaksi {{ $s->no_nota }} dan kembalikan stok jual?">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="Hapus Transaksi" aria-label="Hapus Transaksi"
                                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white transition cursor-pointer">
                                                <x-action-icon name="delete" />
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-slate-400">Belum ada transaksi penjualan pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $sales->links('vendor.pagination.simkopdes') }}
    </div>

    <!-- Modal Detail Transaksi Penjualan & Pupuk e-RDKK -->
    <div x-show="detailModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="detailModal = false" class="bg-white rounded-3xl max-w-3xl w-full p-6 my-8 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
            <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                <div>
                    <span class="px-2.5 py-0.5 rounded-full bg-teal-50 text-[#134E5E] text-[10px] font-bold">Detail Transaksi Penjualan</span>
                    <h3 class="font-extrabold text-base text-[#134E5E] mt-1 font-mono" x-text="detailData?.no_nota"></h3>
                    <p class="text-xs text-slate-500" x-text="(detailData?.tanggal_text || '') + ' • Kasir: ' + (detailData?.kasir || '-')"></p>
                </div>
                <button type="button" @click="detailModal = false" class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold cursor-pointer">✕</button>
            </div>

            <div class="grid sm:grid-cols-2 gap-3 text-xs">
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-1">
                    <div class="font-extrabold text-slate-700 text-[11px] uppercase">Konsumen &amp; Shift</div>
                    <div>Nama: <strong x-text="detailData?.customer_nama"></strong> (<span x-text="detailData?.customer_wilayah"></span>)</div>
                    <div>Shift: <strong x-text="detailData?.shift_nama"></strong></div>
                    <div x-show="detailData?.has_pupuk" class="pt-1 text-emerald-800">
                        🌾 Pupuk e-RDKK: <strong x-text="detailData?.musim_tanam"></strong> (<span x-text="detailData?.status_pengambilan_pupuk"></span>)
                        <span x-show="detailData?.nama_pengambil" x-text="' — Pengambil: ' + detailData?.nama_pengambil"></span>
                    </div>
                </div>
                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-1">
                    <div class="font-extrabold text-slate-700 text-[11px] uppercase">Pembayaran &amp; Omzet</div>
                    <div class="flex justify-between"><span>Agrinas:</span><strong x-text="detailData?.total_agrinas"></strong></div>
                    <div class="flex justify-between"><span>UMKM:</span><strong x-text="detailData?.total_umkm"></strong></div>
                    <div class="flex justify-between text-sm text-[#134E5E]"><span>Total Tagihan:</span><strong x-text="detailData?.total_grand"></strong></div>
                    <div class="flex justify-between">
                        <span x-text="'Metode (' + (detailData?.payment_nama || '-') + '):'"></span>
                        <span x-text="detailData?.uang_diterima_rp + (detailData?.tipe_pembayaran === 'tunai' ? ' (Kembali: ' + detailData?.kembalian_rp + ')' : '')"></span>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                        <tr>
                            <th class="px-3 py-2 text-left font-bold">Barang</th>
                            <th class="px-3 py-2 text-center font-bold">Sumber</th>
                            <th class="px-3 py-2 text-center font-bold">Qty</th>
                            <th class="px-3 py-2 text-right font-bold">Harga</th>
                            <th class="px-3 py-2 text-right font-bold">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(it, idx) in (detailData?.items || [])" :key="idx">
                            <tr>
                                <td class="px-3 py-2">
                                    <div class="flex items-center gap-2">
                                        <template x-if="it.thumb">
                                            <img :src="it.thumb" class="w-7 h-7 rounded object-cover border">
                                        </template>
                                        <div>
                                            <div class="font-bold text-slate-800" x-text="it.nama"></div>
                                            <div class="text-[10px] font-mono text-slate-400" x-text="it.sku"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-2 text-center"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100" x-text="it.sumber"></span></td>
                                <td class="px-3 py-2 text-center font-bold" x-text="`${it.qty_fmt} ${it.satuan}`"></td>
                                <td class="px-3 py-2 text-right" x-text="it.harga_satuan_rp"></td>
                                <td class="px-3 py-2 text-right font-extrabold text-[#134E5E]" x-text="it.subtotal_rp"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div x-show="detailData?.catatan && detailData.catatan !== '-'" class="text-xs italic text-slate-600 bg-slate-50 px-3 py-2 rounded-xl border border-slate-200">
                Catatan: <span x-text="detailData?.catatan"></span>
            </div>

            <template x-if="detailData?.foto_penyerahan_urls && detailData.foto_penyerahan_urls.length > 0">
                <div class="space-y-1.5">
                    <div class="text-xs font-bold text-slate-700">Foto Bukti Penyerahan Pupuk:</div>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="(url, uIdx) in detailData.foto_penyerahan_urls" :key="uIdx">
                            <img :src="url" @click="window.openLightbox(url, detailData.no_nota)" class="w-16 h-16 rounded-xl object-cover border cursor-zoom-in">
                        </template>
                    </div>
                </div>
            </template>

            <!-- Kirim Struk via WhatsApp + Cetak + Edit -->
            <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <input type="text" x-model="detailWaPhone" placeholder="No. WA tujuan (opsional)..." class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-mono w-44">
                    <a :href="detailWaLink" target="_blank" rel="noopener" class="px-3.5 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold transition">
                        💬 Kirim ke wa.me
                    </a>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if(kdkmp_can('penjualan', 'can_edit'))
                        <button type="button" @click="openEditSale(detailData)" class="px-3.5 py-2 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-800 text-xs font-bold cursor-pointer">
                            ✏️ Edit / Koreksi
                        </button>
                    @endif
                    <a :href="detailData?.struk_url || '#'" target="_blank" class="px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold">
                        🖨️ Cetak Struk
                    </a>
                    <a :href="detailData?.pdf_url || '#'" target="_blank" class="px-3 py-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-xs font-bold text-slate-700">
                        📄 Nota PDF
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Input / Edit Penjualan -->
    <div x-show="saleModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 overflow-y-auto">
        <div @click.outside="saleModal=false" class="bg-white rounded-3xl max-w-4xl w-full p-6 my-8 max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-extrabold text-base text-[#134E5E]" x-text="editMode ? 'Edit & Koreksi Transaksi Penjualan' : 'Catat Transaksi Penjualan Baru'"></h3>
                    <p x-show="editMode" class="text-[11px] text-amber-700 mt-0.5">Mode Rekap Koreksi: seluruh data transaksi (nota, tanggal, konsumen, metode bayar, qty, maupun harga satuan) dapat dikoreksi.</p>
                </div>
                <button type="button" @click="saleModal=false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>

            <form :action="formAction" method="POST" enctype="multipart/form-data" class="mt-4 space-y-4">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">No. Nota *</label>
                        <input type="text" name="no_nota" x-model="noNota" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono uppercase">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Tanggal &amp; Jam ({{ kdkmp_tz_label() }}) *</label>
                        <input type="datetime-local" name="tanggal_transaksi" x-model="tanggalTransaksi" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>

                    <!-- Select2 Konsumen / Anggota -->
                    <div class="relative" @click.outside="custOpen = false">
                        <label class="block text-xs font-bold mb-1">Konsumen / Anggota (Select2)</label>
                        <input type="hidden" name="customer_id" x-model="customerId">
                        <div class="flex gap-1.5">
                            <div
                                @click="custOpen = !custOpen; if (custOpen) { custSearch = ''; $nextTick(() => $refs.custSearchBox?.focus()); }"
                                class="flex-1 min-w-0 rounded-xl border bg-white px-3 py-2 text-xs flex items-center justify-between gap-1.5 cursor-pointer select-none transition"
                                :class="custOpen ? 'border-[#134E5E] ring-2 ring-[#134E5E]/15' : 'border-slate-300 hover:border-slate-400'"
                            >
                                <span class="truncate font-medium" :class="customerId ? 'text-slate-800' : 'text-slate-500'" x-text="selectedCustomerLabel()"></span>
                                <div class="flex items-center gap-1 flex-shrink-0">
                                    <button type="button" x-show="customerId" @click.stop="customerId = ''" class="text-slate-400 hover:text-rose-600 font-bold px-0.5" title="Reset ke Pembeli Umum">×</button>
                                    <svg class="w-3.5 h-3.5 text-slate-400" :class="{'rotate-180': custOpen}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </div>
                            </div>
                            <button type="button" @click="quickCustModal = true" title="Tambah Konsumen Cepat" class="px-2.5 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold flex-shrink-0">+ Baru</button>
                        </div>

                        <div x-show="custOpen" x-cloak class="absolute left-0 right-0 mt-1 z-[75] bg-white rounded-xl border border-slate-200 shadow-xl overflow-hidden">
                            <div class="p-2 border-b border-slate-100 bg-slate-50">
                                <input x-ref="custSearchBox" type="text" x-model="custSearch" placeholder="🔍 Cari nama, WA, Poktan, NIK..." class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none">
                            </div>
                            <div class="max-h-56 overflow-y-auto py-1">
                                <button type="button" @click="customerId = ''; custOpen = false" class="w-full text-left px-3 py-2 text-xs hover:bg-[#134E5E] hover:text-white transition" :class="!customerId ? 'bg-[#134E5E]/10 text-[#134E5E] font-bold' : 'text-slate-600'">
                                    -- Pembeli Umum --
                                </button>
                                <template x-for="c in filteredCustomers" :key="c.id">
                                    <button type="button" @click="customerId = c.id; custOpen = false" class="w-full text-left px-3 py-2 text-xs hover:bg-[#134E5E] hover:text-white transition flex items-center justify-between gap-2" :class="customerId === c.id ? 'bg-[#134E5E]/10 text-[#134E5E] font-bold' : 'text-slate-700'">
                                        <div class="min-w-0">
                                            <div class="truncate font-semibold" x-text="c.nama"></div>
                                            <div class="text-[10px] opacity-75 truncate" x-text="`${c.wilayah}${c.is_anggota ? ' • Anggota' : ''}${c.is_petani ? ' • Petani: ' + c.poktan : ''}`"></div>
                                        </div>
                                        <span class="text-[10px] font-mono opacity-60 flex-shrink-0" x-text="c.no_wa"></span>
                                    </button>
                                </template>
                                <div x-show="filteredCustomers.length === 0" class="px-3 py-3 text-xs text-slate-400 text-center">Konsumen tidak ditemukan.</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Item Penjualan -->
                <div class="space-y-2 pt-2 border-t border-slate-100">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-bold text-slate-700">Keranjang Item Penjualan *</label>
                        <button type="button" @click="addRow()" class="px-3 py-1 rounded-lg bg-[#134E5E]/10 text-[#134E5E] text-xs font-bold">+ Tambah Item</button>
                    </div>
                    <template x-for="(row, rIdx) in items" :key="row.uid">
                        <div class="grid sm:grid-cols-12 gap-2 items-end p-3 rounded-2xl bg-slate-50 border border-slate-200">
                            <div class="sm:col-span-5 relative" @click.outside="row.prodOpen = false">
                                <label class="block text-[11px] font-bold mb-1">Produk (Stok Jual — Select2)</label>
                                <input type="hidden" :name="`items[${rIdx}][product_id]`" x-model="row.product_id">
                                <div
                                    @click="row.prodOpen = !row.prodOpen; if (row.prodOpen) { row.prodSearch = ''; $nextTick(() => $el.nextElementSibling?.querySelector('input')?.focus()); }"
                                    class="w-full rounded-xl border bg-white px-3 py-2 text-xs flex items-center justify-between gap-2 cursor-pointer select-none transition"
                                    :class="row.prodOpen ? 'border-[#134E5E] ring-2 ring-[#134E5E]/15' : 'border-slate-300 hover:border-slate-400'"
                                >
                                    <span class="truncate font-medium text-slate-800" x-text="selectedProductLabel(row.product_id)"></span>
                                    <svg class="w-3.5 h-3.5 text-slate-400 flex-shrink-0" :class="{'rotate-180': row.prodOpen}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </div>

                                <div x-show="row.prodOpen" x-cloak class="absolute left-0 right-0 mt-1 z-[75] bg-white rounded-xl border border-slate-200 shadow-xl overflow-hidden">
                                    <div class="p-2 border-b border-slate-100 bg-slate-50">
                                        <input type="text" x-model="row.prodSearch" placeholder="🔍 Cari nama produk, SKU, barcode..." class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs focus:border-[#134E5E] focus:outline-none">
                                    </div>
                                    <div class="max-h-56 overflow-y-auto py-1">
                                        <template x-for="p in filteredProducts(row.prodSearch)" :key="p.id">
                                            <button type="button" @click="selectProduct(row, p)" class="w-full text-left px-3 py-2 text-xs hover:bg-[#134E5E] hover:text-white transition flex items-center justify-between gap-2" :class="row.product_id === p.id ? 'bg-[#134E5E]/10 text-[#134E5E] font-bold' : 'text-slate-700'">
                                                <div class="flex items-center gap-2 min-w-0">
                                                    <template x-if="p.thumb">
                                                        <img :src="p.thumb" class="w-7 h-7 rounded object-cover flex-shrink-0 border border-slate-200">
                                                    </template>
                                                    <div class="min-w-0">
                                                        <div class="truncate font-semibold" x-text="p.nama"></div>
                                                        <div class="text-[10px] opacity-75" x-text="`${p.sumber} • ${p.sku} • Stok: ${p.stok_jual} ${p.satuan}`"></div>
                                                    </div>
                                                </div>
                                                <span class="text-[11px] font-bold flex-shrink-0" x-text="formatRp(p.harga_jual)"></span>
                                            </button>
                                        </template>
                                        <div x-show="filteredProducts(row.prodSearch).length === 0" class="px-3 py-3 text-xs text-slate-400 text-center">Produk tidak ditemukan.</div>
                                    </div>
                                </div>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold mb-1">Qty (Bulat)</label>
                                <input
                                    type="number"
                                    step="1"
                                    min="1"
                                    inputmode="numeric"
                                    :name="`items[${rIdx}][qty]`"
                                    x-model.number="row.qty"
                                    @change="sanitizeQty(row)"
                                    required
                                    class="w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs font-bold text-center"
                                >
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold mb-1" x-text="editMode ? 'Harga Satuan (Edit)' : 'Harga Jual 🔒'"></label>
                                <template x-if="editMode">
                                    <input type="number" step="1" min="0" :name="`items[${rIdx}][harga_satuan]`" x-model.number="row.harga_satuan" required
                                           class="w-full rounded-xl border border-amber-300 bg-white px-2.5 py-2 text-xs font-bold text-slate-800">
                                </template>
                                <template x-if="!editMode">
                                    <div>
                                        <input type="hidden" :name="`items[${rIdx}][harga_satuan]`" :value="productsMap[row.product_id]?.harga_jual || 0">
                                        <div class="w-full rounded-xl border border-slate-200 bg-slate-100 px-2.5 py-2 text-xs font-bold text-slate-700 cursor-not-allowed select-none truncate" x-text="formatRp(productsMap[row.product_id]?.harga_jual || 0)"></div>
                                    </div>
                                </template>
                            </div>

                            <div class="sm:col-span-2 text-right pb-2 font-bold text-xs text-[#134E5E]" x-text="formatRp((row.qty || 0) * rowUnitPrice(row))"></div>
                            <div class="sm:col-span-1 text-right">
                                <button type="button" x-show="items.length > 1" @click="items.splice(rIdx, 1)" class="p-2 text-rose-600 font-bold">✕</button>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Summary Agrinas vs UMKM & Payment -->
                <div class="grid sm:grid-cols-3 gap-3 p-4 rounded-2xl bg-[#134E5E]/5 border border-[#134E5E]/20 text-xs">
                    <div>
                        <span class="text-slate-500">Subtotal Agrinas/Subsidi:</span>
                        <div class="text-sm font-extrabold text-[#134E5E]" x-text="formatRp(totalAgrinas)"></div>
                    </div>
                    <div>
                        <span class="text-slate-500">Subtotal UMKM Non-POS:</span>
                        <div class="text-sm font-extrabold text-amber-700" x-text="formatRp(totalUmkm)"></div>
                    </div>
                    <div>
                        <span class="text-slate-500">Total Tagihan:</span>
                        <div class="text-lg font-black text-slate-900" x-text="formatRp(totalGrand)"></div>
                    </div>
                </div>

                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Kanal Pembayaran *</label>
                        <select name="payment_method_id" x-model="paymentMethodId" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            @foreach($paymentMethods as $pm)
                                <option value="{{ $pm->id }}">{{ $pm->nama }} ({{ $pm->tipe === 'tunai' ? 'Tunai' : 'Non-Tunai' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div x-show="isTunai">
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-bold">Uang Tunai Diterima (Rp)</label>
                            <button type="button" @click="uangDiterima = totalGrand" class="text-[10px] font-bold text-[#134E5E] hover:underline cursor-pointer">Uang Pas</button>
                        </div>
                        <input type="number" name="uang_diterima" x-model="uangDiterima" min="0" placeholder="Kosong = otomatis uang pas" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <p x-show="uangDiterima !== '' && Number(uangDiterima) < totalGrand" class="text-[11px] font-bold text-rose-600 mt-1">
                            Nominal tunai kurang dari total tagihan!
                        </p>
                    </div>
                    <div x-show="isTunai">
                        <label class="block text-xs font-bold mb-1">Kembalian</label>
                        <div class="px-3 py-2 rounded-xl bg-slate-100 text-sm font-bold text-slate-700" x-text="formatRp(uangDiterima === '' ? 0 : Math.max(0, Number(uangDiterima || 0) - totalGrand))"></div>
                    </div>
                </div>

                <!-- PANEL KONDISIONAL PENEBUSAN PUPUK e-RDKK -->
                <div x-show="showPupukPanel" class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 space-y-3">
                    <div class="flex items-center justify-between">
                        <h4 class="text-xs font-extrabold text-emerald-900 uppercase tracking-wider">🌾 Panel Penebusan Pupuk Bersubsidi (e-RDKK)</h4>
                        <template x-if="customerId && customersMap[customerId]">
                            <span class="text-[11px] font-semibold text-emerald-800" x-text="`NIK: ${customersMap[customerId].nik_masked} | Poktan: ${customersMap[customerId].poktan}`"></span>
                        </template>
                    </div>

                    <div class="grid sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold mb-1">Musim Tanam</label>
                            <select name="musim_tanam" x-model="musimTanam" class="w-full rounded-xl border border-emerald-300 bg-white px-3 py-2 text-xs">
                                <option value="MT 1">MT 1</option>
                                <option value="MT 2">MT 2</option>
                                <option value="MT 3">MT 3</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold mb-1">Status Pengambilan</label>
                            <select name="status_pengambilan_pupuk" x-model="statusPengambilanPupuk" class="w-full rounded-xl border border-emerald-300 bg-white px-3 py-2 text-xs">
                                <option value="Diambil Langsung">Diambil Langsung</option>
                                <option value="Diwakilkan">Diwakilkan</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold mb-1">Nama Pengambil (Jika Diwakilkan)</label>
                            <input type="text" name="nama_pengambil" x-model="namaPengambil" placeholder="Opsional" class="w-full rounded-xl border border-emerald-300 bg-white px-3 py-2 text-xs">
                        </div>
                    </div>

                    <template x-if="saleModal && formKey > 0">
                        <x-photo-uploader name="foto_penyerahan_pupuk" :max-files="5" initial-expr="pupukPhotosInit" label="Foto Bukti Penyerahan Pupuk (Opsional 0–5 Foto)" />
                    </template>
                </div>

                <div>
                    <label class="block text-xs font-bold mb-1">Catatan Transaksi</label>
                    <input type="text" name="catatan" x-model="catatan" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>

                <!-- Kolapsibel Opsional: Lampirkan Bukti Aplikasi Luar (POS) -->
                <div x-show="!editMode" class="rounded-2xl border border-slate-200 bg-slate-50/70 overflow-hidden">
                    <button type="button" @click="proofSectionOpen = !proofSectionOpen"
                        class="w-full px-4 py-2.5 flex items-center justify-between text-xs font-bold text-[#134E5E] hover:bg-slate-100/70 transition cursor-pointer">
                        <span>📎 Lampirkan Bukti Aplikasi Luar (iPubers / Pertamina / Lainnya) <span class="font-normal text-slate-500">(Opsional)</span></span>
                        <svg class="w-4 h-4 transition-transform" :class="proofSectionOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="proofSectionOpen" x-cloak class="p-4 pt-2 border-t border-slate-200 space-y-3 bg-white">
                        <div class="grid sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Sumber Aplikasi Luar</label>
                                <select name="external_app_source" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                                    <option value="">-- Pilih Sumber Aplikasi (Opsional) --</option>
                                    @foreach(\App\Models\Sale::EXTERNAL_APP_SOURCES as $src)
                                        <option value="{{ $src }}">{{ $src }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">No. Referensi / Struk Luar</label>
                                <input type="text" name="external_ref_number" placeholder="Contoh: IPB-001 / Ref Pertamina" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Pilih File Bukti (Foto JPG/PNG/WEBP atau PDF)</label>
                            <input type="file" name="proof_files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf"
                                class="w-full rounded-xl border border-dashed border-[#134E5E]/50 bg-slate-50 px-3 py-2 text-xs file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:bg-[#134E5E]/10 file:text-[#134E5E] file:font-bold">
                            <p class="text-[10px] text-slate-500 mt-1">Maks. 5 file (Foto otomatis dikompres ≤ 2 MB, PDF maks. 5 MB) — langsung diarsipkan ke Telegram Cloud.</p>
                        </div>
                    </div>
                </div>

                <div class="pt-3 flex justify-end gap-2">
                    <button type="button" @click="saleModal=false" class="px-4 py-2 rounded-xl border text-xs cursor-pointer">Batal</button>
                    <button type="submit"
                            :disabled="!editMode && isTunai && uangDiterima !== '' && Number(uangDiterima) < totalGrand"
                            class="px-6 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-bold cursor-pointer"
                            x-text="editMode ? 'Simpan Koreksi Transaksi' : 'Simpan Transaksi Penjualan'"></button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Cepat + Tambah Konsumen -->
    <div x-show="quickCustModal" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/60">
        <div @click.outside="quickCustModal=false" class="bg-white rounded-2xl max-w-md w-full p-5 space-y-3">
            <h4 class="font-bold text-sm text-[#134E5E]">+ Tambah Konsumen Cepat</h4>
            <div>
                <label class="block text-xs font-bold mb-1">Nama Lengkap *</label>
                <input type="text" x-model="quickCust.nama_lengkap" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block text-xs font-bold mb-1">Asal Wilayah</label>
                    <select x-model="quickCust.asal_wilayah" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                        <option value="Warga Desa">Warga Desa</option>
                        <option value="Luar Desa">Luar Desa</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">No. WhatsApp</label>
                    <input type="text" x-model="quickCust.no_whatsapp" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block text-xs font-bold mb-1">
                        RT (3 Digit) <span x-show="quickCust.asal_wilayah === 'Warga Desa'" class="text-rose-600">*</span>
                    </label>
                    <input type="text" maxlength="3" inputmode="numeric"
                           x-model="quickCust.rt"
                           @blur="quickCust.rt = padRtRw(quickCust.rt)"
                           placeholder="001"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">
                        RW (3 Digit) <span x-show="quickCust.asal_wilayah === 'Warga Desa'" class="text-rose-600">*</span>
                    </label>
                    <input type="text" maxlength="3" inputmode="numeric"
                           x-model="quickCust.rw"
                           @blur="quickCust.rw = padRtRw(quickCust.rw)"
                           placeholder="005"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
                </div>
            </div>
            <div class="flex gap-4 text-xs">
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" x-model="quickCust.is_anggota_koperasi"> Anggota Koperasi</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" x-model="quickCust.is_petani_erdkk"> Petani e-RDKK</label>
            </div>
            <div x-show="quickCust.is_petani_erdkk">
                <label class="block text-xs font-bold mb-1">Nama Poktan</label>
                <input type="text" x-model="quickCust.nama_poktan" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="quickCustModal=false" class="px-3 py-1.5 rounded-lg border text-xs">Batal</button>
                <button type="button" @click="saveQuickCustomer()" class="px-4 py-1.5 rounded-lg bg-[#134E5E] text-white text-xs font-bold">Simpan Konsumen</button>
            </div>
        </div>
    </div>

    @include('penjualan.partials.proof-modal')
</div>
