@extends('layouts.print-a4')
@section('title', 'Buku Panduan & SOP Penggunaan Aplikasi')
@section('back_url', route('panduan.index'))
@section('doc_heading', 'Cetak Buku Panduan & SOP Penggunaan Aplikasi (A4)')

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-slate-900">
            BUKU PANDUAN &amp; SOP PENGGUNAAN APLIKASI {{ strtoupper($geraiName) }} (v{{ kdkmp_app_version() }})
        </div>
        <div class="text-[11px] text-slate-600 mt-0.5">
            Dicetak: {{ $printedAt }} oleh <strong>{{ $printedBy }}</strong>
        </div>
    </div>

    {{-- Kotak Peringatan Emas Anti-Selisih POS --}}
    <div class="mb-4 rounded-xl border-2 border-rose-600 bg-rose-50/70 p-3 text-[10px] text-rose-950 break-inside-avoid">
        <div class="font-black text-rose-800 uppercase text-[11px] mb-1">
            ATURAN EMAS ANTI-SELISIH: HARUS SESUAI APLIKASI POS UTAMA &amp; HARGA PADA HARI ITU
        </div>
        <ul class="list-disc pl-4 space-y-0.5">
            <li><strong>Harga Produk Harian:</strong> Sebelum input penjualan, pastikan harga jual &amp; beli di <em>Master Produk</em> sama persis dengan harga aplikasi POS utama / aplikasi eksternal (iPubers, Pertamina) pada hari transaksi tersebut.</li>
            <li><strong>Qty, Tanggal &amp; Kanal Bayar:</strong> Wajib sama dengan nota POS utama pada tanggal yang sama agar rekap omzet harian dan rekonsiliasi 3-arah Setoran Agrinas (1 shift = 1 struk, kanal default tunai, tanpa Total Kas) cocok Rp 0 selisih.</li>
            <li><strong>Koreksi Selisih:</strong> Gunakan tombol <em>Edit / Koreksi Penjualan</em> (ikon pensil di tab Penjualan) atau ubah langsung Harga Satuan saat input manual / Scan Struk AI (tanpa menimpa harga master).</li>
        </ul>
    </div>

    {{-- Daftar Bab Panduan --}}
    <div class="space-y-4">
        @foreach($sections as $sec)
            <div class="border border-slate-300 rounded-xl p-3">
                <div class="flex items-center justify-between gap-2 pb-1.5 mb-2 border-b border-slate-200">
                    <div class="text-[11.5px] font-extrabold text-[#134E5E] uppercase">
                        BAB {{ $sec['no'] }}. {{ $sec['title'] }}
                    </div>
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[8.5px] font-bold uppercase">{{ $sec['badge'] }}</span>
                </div>
                <p class="text-[9.5px] text-slate-600 mb-2">{{ $sec['summary'] }}</p>
                <div class="space-y-1.5 text-[9.5px]">
                    @foreach($sec['steps'] as $sIdx => $step)
                        <div class="break-inside-avoid">
                            <span class="font-bold text-slate-900">{{ $sec['no'] }}.{{ $sIdx + 1 }} {{ $step['judul'] }}:</span>
                            <span class="text-slate-700">{{ $step['detail'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            @if($sec['id'] === 'kecerdasan-buatan-ai' && !empty($turnstileGuide))
                <div class="border border-amber-400 bg-amber-50/40 rounded-xl p-3 break-inside-avoid">
                    <div class="flex items-center justify-between gap-2 pb-1.5 mb-2 border-b border-amber-200">
                        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase">
                            {{ $turnstileGuide['title'] }}
                        </div>
                        <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-900 text-[8.5px] font-bold uppercase">{{ $turnstileGuide['badge'] }}</span>
                    </div>
                    <p class="text-[9.5px] text-slate-600 mb-2">{{ $turnstileGuide['summary'] }}</p>
                    <div class="space-y-2 text-[9.5px]">
                        @foreach($turnstileGuide['groups'] as $grp)
                            <div class="break-inside-avoid">
                                <div class="font-extrabold text-slate-900 mb-0.5">{{ $grp['no'] }}. {{ $grp['judul'] }}</div>
                                <ul class="list-disc pl-4 space-y-0.5 text-slate-700">
                                    @foreach($grp['items'] as $it)
                                        <li>
                                            <strong>{{ $it['label'] }}:</strong> {{ $it['text'] }}
                                            @if(!empty($it['link_url']))
                                                <span class="font-mono text-[9px] text-[#134E5E]">({{ $it['link_label'] ?? $it['link_url'] }})</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach
    </div>

    {{-- Peta Alur & Relasi Antar-Modul --}}
    <div class="mt-4 break-inside-avoid">
        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase mb-1.5">
            Peta Alur &amp; Relasi Antar-Modul
        </div>
        <table class="w-full border-collapse text-[9.5px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1 text-left w-48">Alur Relasi</th>
                    <th class="border border-slate-300 px-2 py-1 text-left w-40">Modul / Service Terkait</th>
                    <th class="border border-slate-300 px-2 py-1 text-left">Ringkasan Keterkaitan &amp; Aturan</th>
                </tr>
            </thead>
            <tbody>
                @foreach(($moduleRelations ?? []) as $idx => $rel)
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                        <td class="border border-slate-300 px-2 py-1 font-bold text-[#134E5E] align-top">{{ $rel['alur'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 font-mono text-[8.5px] text-slate-600 align-top">{{ $rel['komponen'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-slate-700 align-top">{{ $rel['keterangan'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Checklist Harian Anti-Selisih --}}
    <div class="mt-4 break-inside-avoid">
        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase mb-1.5">
            Checklist Harian Anti-Selisih (Pagi s/d Tutup Gerai)
        </div>
        <table class="w-full border-collapse text-[9.5px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1 text-left w-32">Tahapan</th>
                    <th class="border border-slate-300 px-2 py-1 text-left">Tindakan Wajib Petugas</th>
                    <th class="border border-slate-300 px-2 py-1 text-left w-36">Target Verifikasi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($dailyChecklist as $idx => $row)
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                        <td class="border border-slate-300 px-2 py-1 font-bold text-slate-900">{{ $row['waktu'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-slate-700">{{ $row['cek'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 font-bold text-emerald-800">{{ $row['target'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Lampiran Standar Ukuran, Format & Resolusi Foto Semua Modul --}}
    <div class="mt-4">
        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase mb-1.5">
            Lampiran Standar Ukuran, Format &amp; Resolusi Foto Semua Modul
        </div>
        <table class="w-full border-collapse text-[8.5px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-1.5 py-1 text-left w-[24%]">Modul / Menu</th>
                    <th class="border border-slate-300 px-1.5 py-1 text-left w-[14%]">Jml. Maks.</th>
                    <th class="border border-slate-300 px-1.5 py-1 text-left w-[16%]">Batas Ukuran</th>
                    <th class="border border-slate-300 px-1.5 py-1 text-left w-[15%]">Format</th>
                    <th class="border border-slate-300 px-1.5 py-1 text-left w-[17%]">Resolusi / Rasio</th>
                    <th class="border border-slate-300 px-1.5 py-1 text-left">Penyimpanan</th>
                </tr>
            </thead>
            <tbody>
                @foreach(($photoSpecs ?? []) as $idx => $ps)
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}" style="break-inside: avoid;">
                        <td class="border border-slate-300 px-1.5 py-1 font-bold text-slate-900 align-top">
                            {{ $ps['slot'] }}
                            <div class="text-[7.5px] font-mono font-normal text-slate-500">{{ $ps['menu'] }}</div>
                        </td>
                        <td class="border border-slate-300 px-1.5 py-1 align-top">{{ $ps['maks'] ?? '-' }}</td>
                        <td class="border border-slate-300 px-1.5 py-1 align-top">{{ $ps['batas'] ?? '-' }}</td>
                        <td class="border border-slate-300 px-1.5 py-1 font-mono align-top">{{ $ps['format'] ?? '-' }}</td>
                        <td class="border border-slate-300 px-1.5 py-1 align-top">
                            <div class="font-mono font-bold text-[#134E5E]">{{ $ps['ukuran'] }}</div>
                            <div>{{ $ps['rasio'] }}</div>
                        </td>
                        <td class="border border-slate-300 px-1.5 py-1 text-slate-700 align-top">{{ $ps['lokasi'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="mt-1.5 text-[8.5px] text-slate-600 italic">
            Tips Upload &amp; Cetak: Gunakan pencahayaan cukup, hindari screenshot buram/terpotong, dan sesuaikan ukuran file agar upload ke Telegram Cloud lebih cepat &amp; aman di hosting.
        </div>
    </div>

    {{-- Pembagian Tugas per Jabatan --}}
    <div class="mt-4 break-inside-avoid">
        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase mb-1.5">
            Ringkasan Tanggung Jawab per Jabatan
        </div>
        <table class="w-full border-collapse text-[9.5px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1 text-left w-32">Jabatan</th>
                    <th class="border border-slate-300 px-2 py-1 text-left">Fokus &amp; Tugas Pokok Harian</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rolePlaybooks as $idx => $rp)
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                        <td class="border border-slate-300 px-2 py-1 font-bold align-top text-slate-900">{{ $rp['role'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 align-top">
                            <div class="font-semibold text-[#134E5E] mb-0.5">{{ $rp['fokus'] }}</div>
                            <ul class="list-disc pl-4 space-y-0.5 text-slate-700">
                                @foreach($rp['tugas'] as $t)
                                    <li>{{ $t }}</li>
                                @endforeach
                            </ul>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Solusi Masalah Umum --}}
    <div class="mt-4 break-inside-avoid">
        <div class="text-[11px] font-extrabold text-[#134E5E] uppercase mb-1.5">
            Panduan Troubleshooting Cepat
        </div>
        <table class="w-full border-collapse text-[9.5px]">
            <thead>
                <tr class="bg-[#134E5E] text-white">
                    <th class="border border-slate-300 px-2 py-1 text-left w-2/5">Kendala</th>
                    <th class="border border-slate-300 px-2 py-1 text-left">Langkah Penyelesaian</th>
                </tr>
            </thead>
            <tbody>
                @foreach($troubleshooting as $idx => $ts)
                    <tr class="{{ $idx % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                        <td class="border border-slate-300 px-2 py-1 font-bold text-rose-800 align-top">{{ $ts['masalah'] }}</td>
                        <td class="border border-slate-300 px-2 py-1 text-slate-700 align-top">{{ $ts['solusi'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Blok Pengesahan dengan Kabupaten/Kota dari Pengaturan --}}
    <div class="grid grid-cols-2 gap-8 mt-8 text-[11px] text-center break-inside-avoid">
        <div>
            <div>Disiapkan / Dicetak Oleh,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-900">{{ $printedBy }}</div>
        </div>
        <div>
            <div>{{ $kabupatenKota }}, {{ $printedDateOnly }}</div>
            <div>Mengetahui &amp; Menyetujui, Manajer KDKMP</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-900">{{ $managerName }}</div>
        </div>
    </div>
@endsection
