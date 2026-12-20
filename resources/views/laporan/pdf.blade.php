@extends('layouts.print-a4')
@section('title', 'Laporan ' . strtoupper($tab))
@section('back_url', route('laporan.index', ['tab' => $tab, 'start_date' => $startDate, 'end_date' => $endDate]))
@section('doc_heading', 'Laporan Terpadu — ' . strtoupper($tab))

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-[#134E5E]">
            @switch($tab)
                @case('keuangan') LAPORAN KEUANGAN &amp; ARUS KAS @break
                @case('peringkat') LAPORAN PERINGKAT KONSUMEN &amp; SHU @break
                @case('stok') LAPORAN STOK, BATCH KADALUWARSA, RETUR &amp; GAS LPG @break
                @case('pupuk') LAPORAN PENYALURAN PUPUK BERSUBSIDI e-RDKK @break
                @default LAPORAN {{ strtoupper($tab) }}
            @endswitch
        </div>
        <div class="text-[11px] text-slate-600 mt-0.5">
            Periode: <span class="font-semibold">{{ format_tanggal_id($startDate) }}</span> s/d <span class="font-semibold">{{ format_tanggal_id($endDate) }}</span>
            &bull; Dicetak: {{ $printedAt ?? '-' }}
        </div>
    </div>

    @if($tab === 'keuangan')
        <div class="grid grid-cols-3 gap-2 mb-4 text-[10px]">
            <div class="border border-slate-300 rounded p-2 bg-slate-50">
                <div class="text-slate-500">Total Omzet</div>
                <div class="text-xs font-black text-[#134E5E]">{{ rupiah($summary['omzet_total']) }}</div>
                <div class="text-slate-600">Tunai: {{ rupiah($summary['tunai']) }} &bull; Non-Tunai: {{ rupiah($summary['non_tunai']) }}</div>
            </div>
            <div class="border border-slate-300 rounded p-2 bg-slate-50">
                <div class="text-slate-500">Segmen Barang &amp; Setoran</div>
                <div class="font-bold text-slate-800">Agrinas Subsidi: {{ rupiah($summary['omzet_agrinas_subsidi'] ?? 0) }}</div>
                <div class="font-bold text-slate-700">Non-Sub: {{ rupiah($summary['omzet_agrinas_non_subsidi'] ?? 0) }} &bull; UMKM: {{ rupiah($summary['omzet_umkm']) }}</div>
                <div class="text-emerald-700 font-semibold">Setoran Agrinas: {{ rupiah($summary['setor_agrinas']) }}</div>
            </div>
            <div class="border border-emerald-300 rounded p-2 bg-emerald-50/60">
                <div class="text-emerald-800">Keuntungan &amp; Pengeluaran Ops</div>
                <div class="text-xs font-black text-[#16A34A]">Laba: {{ rupiah($summary['total_keuntungan']) }}</div>
                <div class="text-rose-700 font-semibold">Pengeluaran: {{ rupiah($summary['pengeluaran']) }}</div>
            </div>
        </div>

        @if($closedShifts->isNotEmpty())
            <div class="text-[11px] font-extrabold text-[#134E5E] mb-1.5">Ringkasan Close Shift Harian</div>
            <table class="w-full border-collapse text-[9.5px] mb-4">
                <thead>
                    <tr class="bg-[#134E5E] text-white">
                        <th class="border border-slate-300 px-2 py-1 text-left">Close Shift</th>
                        <th class="border border-slate-300 px-2 py-1 text-left">Tanggal</th>
                        <th class="border border-slate-300 px-2 py-1 text-right">Tunai</th>
                        <th class="border border-slate-300 px-2 py-1 text-right">Non-Tunai</th>
                        <th class="border border-slate-300 px-2 py-1 text-right">Keuntungan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($closedShifts as $sh)
                        <tr>
                            <td class="border border-slate-300 px-2 py-1 font-semibold">{{ $sh->shift_nama }}</td>
                            <td class="border border-slate-300 px-2 py-1">{{ format_tanggal_id($sh->tanggal) }}</td>
                            <td class="border border-slate-300 px-2 py-1 text-right">{{ rupiah($sh->total_tunai_sistem) }}</td>
                            <td class="border border-slate-300 px-2 py-1 text-right">{{ rupiah($sh->total_non_tunai_sistem) }}</td>
                            <td class="border border-slate-300 px-2 py-1 text-right font-bold text-[#16A34A]">{{ rupiah($sh->total_keuntungan) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if($nonTunaiSales->isNotEmpty())
            <div class="text-[11px] font-extrabold text-[#134E5E] mb-1.5">Tabel Khusus Transaksi Non-Tunai</div>
            <table class="w-full border-collapse text-[9.5px] mb-4">
                <thead>
                    <tr class="bg-sky-800 text-white">
                        <th class="border border-slate-300 px-2 py-1 text-left">Nota</th>
                        <th class="border border-slate-300 px-2 py-1 text-left">Tanggal</th>
                        <th class="border border-slate-300 px-2 py-1 text-left">Konsumen</th>
                        <th class="border border-slate-300 px-2 py-1 text-left">Metode Bayar</th>
                        <th class="border border-slate-300 px-2 py-1 text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($nonTunaiSales as $nt)
                        <tr>
                            <td class="border border-slate-300 px-2 py-1 font-mono font-bold">{{ $nt->no_nota }}</td>
                            <td class="border border-slate-300 px-2 py-1">{{ format_tanggal_id($nt->tanggal_transaksi, true) }}</td>
                            <td class="border border-slate-300 px-2 py-1">{{ $nt->customer?->nama_lengkap ?? 'Umum' }}</td>
                            <td class="border border-slate-300 px-2 py-1">{{ $nt->paymentMethod?->nama ?? 'Non-Tunai' }}</td>
                            <td class="border border-slate-300 px-2 py-1 text-right font-bold">{{ rupiah($nt->total_grand) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="text-[11px] font-extrabold text-[#134E5E] mb-1.5">Seluruh Transaksi Penjualan</div>
        <table class="w-full border-collapse text-[9.5px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1 text-left">Nota</th>
                    <th class="border border-slate-300 px-2 py-1 text-left">Tanggal</th>
                    <th class="border border-slate-300 px-2 py-1 text-left">Konsumen</th>
                    <th class="border border-slate-300 px-2 py-1 text-left">Metode</th>
                    <th class="border border-slate-300 px-2 py-1 text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sales as $s)
                    <tr>
                        <td class="border border-slate-300 px-2 py-1 font-mono font-bold">{{ $s->no_nota }}</td>
                        <td class="border border-slate-300 px-2 py-1">{{ format_tanggal_id($s->tanggal_transaksi, true) }}</td>
                        <td class="border border-slate-300 px-2 py-1">{{ $s->customer?->nama_lengkap ?? 'Umum' }}</td>
                        <td class="border border-slate-300 px-2 py-1">{{ $s->paymentMethod?->nama ?? '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-right font-bold">{{ rupiah($s->total_grand) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="border border-slate-300 px-3 py-4 text-center text-slate-400">Tidak ada transaksi penjualan.</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="text-[11px] font-extrabold text-[#134E5E] mt-4 mb-1.5">Daftar Seluruh Pengeluaran Operasional</div>
        <table class="w-full border-collapse text-[9.5px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1 text-left">Tanggal</th>
                    <th class="border border-slate-300 px-2 py-1 text-left">Kategori</th>
                    <th class="border border-slate-300 px-2 py-1 text-left">Uraian / Sumber</th>
                    <th class="border border-slate-300 px-2 py-1 text-left">Sumber Dana</th>
                    <th class="border border-slate-300 px-2 py-1 text-right">Nominal</th>
                </tr>
            </thead>
            <tbody>
                @forelse($expenses as $ex)
                    @php
                        $exMeta = ($expenseMetaById ?? [])[$ex->id] ?? $ex->buildDisplayMeta();
                        $exIsVoucher = in_array($ex->sumber_dana, ['voucher_agrinas', 'voucher_bantuan'], true);
                        $exSumberLabel = \App\Models\OperationalExpense::SUMBER_DANA_LABELS[$ex->sumber_dana ?? 'kas_gerai'] ?? 'Kas / Dana Gerai';
                    @endphp
                    <tr>
                        <td class="border border-slate-300 px-2 py-1">{{ format_tanggal_id($ex->tanggal, true) }}</td>
                        <td class="border border-slate-300 px-2 py-1">{{ $ex->category?->nama ?? '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1">
                            <strong>{{ $exMeta['title'] }}</strong> [{{ $exMeta['source_badge'] }}]
                            <div class="text-[8.5px] text-slate-500">{{ \Illuminate\Support\Str::limit($exMeta['subtext'], 90) }}</div>
                        </td>
                        <td class="border border-slate-300 px-2 py-1">{{ $exSumberLabel }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-right font-bold {{ $exIsVoucher ? 'text-purple-700' : 'text-rose-700' }}">
                            {{ $exIsVoucher ? 'Voucher (Rp 0)' : rupiah($ex->nominal) }}
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="border border-slate-300 px-3 py-4 text-center text-slate-400">Tidak ada pengeluaran operasional.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="bg-slate-100">
                    <td colspan="4" class="border border-slate-300 px-2 py-1.5 text-right font-bold">Total Pengeluaran Kas (Tidak Termasuk Voucher / Bantuan)</td>
                    <td class="border border-slate-300 px-2 py-1.5 text-right font-black text-rose-700">{{ rupiah($summary['pengeluaran']) }}</td>
                </tr>
            </tfoot>
        </table>
    @elseif($tab === 'peringkat')
        <table class="w-full border-collapse text-[10px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1.5 text-center w-10">Rank</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Nama Konsumen</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">RT / RW</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Wilayah</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-center">Frekuensi</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-right">Total Belanja</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Barang Favorit</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rankings as $i => $r)
                    <tr>
                        <td class="border border-slate-300 px-2 py-1 text-center font-bold">{{ $i + 1 }}</td>
                        <td class="border border-slate-300 px-2 py-1 font-semibold">{{ $r['nama'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 font-mono">{{ $r['rt_rw'] ?? '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1">{{ $r['wilayah'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-center">{{ $r['frekuensi'] }}x</td>
                        <td class="border border-slate-300 px-2 py-1 text-right font-bold">{{ rupiah($r['total_belanja']) }}</td>
                        <td class="border border-slate-300 px-2 py-1">{{ $r['favorit'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="border border-slate-300 px-3 py-4 text-center text-slate-400">Belum ada data peringkat konsumen.</td></tr>
                @endforelse
            </tbody>
        </table>
    @elseif($tab === 'stok')
        <table class="w-full border-collapse text-[10px] mb-4">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1.5 text-left">SKU</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Nama Produk</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-right">Stok Gudang</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-right">Stok Jual</th>
                </tr>
            </thead>
            <tbody>
                @foreach($products as $p)
                    <tr>
                        <td class="border border-slate-300 px-2 py-1 font-mono">{{ $p->sku }}</td>
                        <td class="border border-slate-300 px-2 py-1 font-semibold">{{ $p->nama }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-right">{{ $p->stok_gudang }} {{ $p->unit?->nama }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-right font-bold">{{ $p->stok_jual }} {{ $p->unit?->nama }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif($tab === 'pupuk')
        <table class="w-full border-collapse text-[10px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Tanggal</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Petani</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">NIK (Tersamar)</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Poktan</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-left">Musim</th>
                    <th class="border border-slate-300 px-2 py-1.5 text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pupukSales as $ps)
                    <tr>
                        <td class="border border-slate-300 px-2 py-1">{{ format_tanggal_id($ps->tanggal_transaksi) }}</td>
                        <td class="border border-slate-300 px-2 py-1 font-semibold">{{ $ps->customer?->nama_lengkap ?? '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1 font-mono">{{ $ps->customer?->nik_masked ?? '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1">{{ $ps->customer?->nama_poktan ?? '-' }}</td>
                        <td class="border border-slate-300 px-2 py-1">{{ $ps->musim_tanam }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-right font-bold">{{ rupiah($ps->total_grand) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="border border-slate-300 px-3 py-4 text-center text-slate-400">Belum ada data penyaluran pupuk pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <div class="mt-8 grid grid-cols-2 gap-8 text-[11px] text-center">
        <div>
            <div class="text-slate-600">Mengetahui, Pengawas / Ketua Koperasi</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ $identitas['nama_ketua'] ?? '( .................................. )' }}</div>
        </div>
        <div>
            <div class="text-slate-600">{{ kdkmp_tempat_tanggal_cetak() }}</div>
            <div class="text-slate-600">Manajer / Petugas Gerai,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-800">{{ auth()->user()?->name ?? 'Admin Gerai' }}</div>
        </div>
    </div>
@endsection
