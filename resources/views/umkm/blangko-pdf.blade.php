@extends('layouts.print-a4')
@section('title', 'Blangko Pendaftaran UMKM')
@section('back_url', route('umkm.index', ['tab' => 'data']))
@section('doc_heading', 'Blangko Pendaftaran UMKM Desa (A4 Portrait — 1 Halaman Siap Cetak)')

@section('a4_content')
    <div class="text-[10.5px] leading-snug text-slate-900">
        <x-kop-surat-print
            :identitas="$identitas ?? []"
            :logos="$logos ?? []"
            :layout="$layout ?? []"
        />

        <div class="text-center mb-3 pb-1.5 border-b border-slate-300">
            <div class="text-[13px] font-black tracking-wide uppercase text-slate-900">
                FORMULIR / BLANGKO PENDAFTARAN UMKM DESA
            </div>
            <div class="text-[9.5px] text-slate-600 mt-0.5">
                Isi dengan huruf kapital yang jelas. Lingkari / beri tanda centang (&check;) pada pilihan yang sesuai.
            </div>
        </div>

        {{-- A. Identitas Pemilik --}}
        <div class="mb-3">
            <div class="bg-[#134E5E] text-white font-bold uppercase text-[9.5px] tracking-wide px-2.5 py-1 mb-1.5">
                A. Identitas Pemilik Usaha
            </div>
            <table class="w-full border-collapse text-[10px]">
                <tbody>
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 w-[30%] font-semibold bg-slate-50">Nama Lengkap Pemilik</td>
                        <td class="border border-slate-400 px-2 py-1.5 h-7"></td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 font-semibold bg-slate-50">NIK (16 Digit KTP)</td>
                        <td class="border border-slate-400 px-2 py-1">
                            <div class="grid grid-cols-16 gap-0.5 w-full max-w-[330px]">
                                @for($i = 0; $i < 16; $i++)
                                    <span class="border border-slate-500 h-5 inline-block"></span>
                                @endfor
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 font-semibold bg-slate-50">No. WhatsApp / HP Aktif</td>
                        <td class="border border-slate-400 px-2 py-1.5 h-7"></td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 font-semibold bg-slate-50 align-top">Alamat Tempat Tinggal / Usaha</td>
                        <td class="border border-slate-400 px-2 py-1.5 h-11"></td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 font-semibold bg-slate-50">RT / RW &amp; Dusun / Desa</td>
                        <td class="border border-slate-400 px-2 py-1.5 h-7">
                            RT: ............ &nbsp;/&nbsp; RW: ............ &nbsp;&nbsp;&nbsp; Dusun/Desa: ......................................................
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- B. Profil Usaha & Jenis Produk --}}
        <div class="mb-3">
            <div class="bg-[#134E5E] text-white font-bold uppercase text-[9.5px] tracking-wide px-2.5 py-1 mb-1.5">
                B. Profil Usaha &amp; Kategori Produk
            </div>
            <table class="w-full border-collapse text-[10px]">
                <tbody>
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 w-[30%] font-semibold bg-slate-50">Nama Usaha / Merk</td>
                        <td class="border border-slate-400 px-2 py-1.5 h-7"></td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 font-semibold bg-slate-50 align-top">Jenis / Kategori Usaha</td>
                        <td class="border border-slate-400 px-2 py-1.5">
                            <div class="grid grid-cols-2 gap-x-3 gap-y-1">
                                @forelse($classifications as $cls)
                                    <div class="flex items-center gap-1.5">
                                        <span class="inline-block w-3 h-3 border border-slate-600 shrink-0"></span>
                                        <span>{{ $cls->name }}</span>
                                    </div>
                                @empty
                                    <div class="col-span-2 text-slate-500">...................................................................................................</div>
                                @endforelse
                                <div class="flex items-center gap-1.5">
                                    <span class="inline-block w-3 h-3 border border-slate-600 shrink-0"></span>
                                    <span>Lainnya: ........................................</span>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 font-semibold bg-slate-50 align-top">Produk Utama yang Dijual</td>
                        <td class="border border-slate-400 px-2 py-1.5 h-11"></td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 font-semibold bg-slate-50">Kapasitas Produksi / Bulan</td>
                        <td class="border border-slate-400 px-2 py-1.5 h-7"></td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 font-semibold bg-slate-50">Tahun Berdiri &amp; Jml. Pekerja</td>
                        <td class="border border-slate-400 px-2 py-1.5 h-7">
                            Tahun: .............. &nbsp;&nbsp;&nbsp;&nbsp; Jumlah Tenaga Kerja: .............. orang
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- C. Legalitas Usaha --}}
        <div class="mb-3">
            <div class="bg-[#134E5E] text-white font-bold uppercase text-[9.5px] tracking-wide px-2.5 py-1 mb-1.5">
                C. Kelengkapan Legalitas Usaha
            </div>
            <table class="w-full border-collapse text-[10px]">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border border-slate-400 px-2 py-1 text-left w-[26%]">Jenis Dokumen</th>
                        <th class="border border-slate-400 px-2 py-1 text-center w-[34%]">Status (Centang Satu)</th>
                        <th class="border border-slate-400 px-2 py-1 text-left">Nomor Dokumen (Jika Ada)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach(['NIB (Nomor Induk Berusaha)', 'Sertifikat Halal', 'PIRT / BPOM'] as $docLabel)
                        <tr>
                            <td class="border border-slate-400 px-2 py-1.5 font-semibold">{{ $docLabel }}</td>
                            <td class="border border-slate-400 px-2 py-1.5 text-center">
                                <span class="inline-flex items-center gap-1 mr-2"><span class="w-2.5 h-2.5 border border-slate-600 inline-block"></span>Punya</span>
                                <span class="inline-flex items-center gap-1 mr-2"><span class="w-2.5 h-2.5 border border-slate-600 inline-block"></span>Proses</span>
                                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 border border-slate-600 inline-block"></span>Belum</span>
                            </td>
                            <td class="border border-slate-400 px-2 py-1.5"></td>
                        </tr>
                    @endforeach
                    <tr>
                        <td class="border border-slate-400 px-2 py-1.5 font-semibold">NPWP Usaha / Pribadi</td>
                        <td class="border border-slate-400 px-2 py-1.5 text-center">
                            <span class="inline-flex items-center gap-1 mr-4"><span class="w-2.5 h-2.5 border border-slate-600 inline-block"></span>Ya</span>
                            <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 border border-slate-600 inline-block"></span>Tidak</span>
                        </td>
                        <td class="border border-slate-400 px-2 py-1.5"></td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- D. Catatan / Kebutuhan Pembinaan --}}
        <div class="mb-4">
            <div class="bg-[#134E5E] text-white font-bold uppercase text-[9.5px] tracking-wide px-2.5 py-1 mb-1.5">
                D. Catatan Tambahan / Kendala Usaha
            </div>
            <div class="border border-slate-400 h-14 px-2 py-1.5"></div>
        </div>

        {{-- Pernyataan & Tanda Tangan --}}
        <p class="text-[9.5px] text-slate-700 mb-3 italic">
            Dengan ini saya menyatakan bahwa data yang diisikan pada formulir ini adalah benar dan bersedia diverifikasi oleh petugas Koperasi Desa/Kelurahan Merah Putih untuk keperluan pendataan dan kemitraan UMKM.
        </p>

        <div class="grid grid-cols-2 gap-8 text-center text-[10px] mt-4">
            <div>
                <div class="mb-14">Mengetahui / Petugas Pendata,</div>
                <div class="font-bold underline">( ...................................................... )</div>
                <div class="text-[9px] text-slate-500 mt-0.5">Pengelola / Petugas KDKMP</div>
            </div>
            <div>
                <div class="mb-1">{{ $kabupatenKota }}, {{ $printedDateOnly }}</div>
                <div class="mb-12">Pemohon / Pemilik UMKM,</div>
                <div class="font-bold underline">( ...................................................... )</div>
                <div class="text-[9px] text-slate-500 mt-0.5">Nama Jelas &amp; Tanda Tangan</div>
            </div>
        </div>

        <div class="mt-5 pt-2 border-t border-slate-200 flex items-center justify-between text-[8.5px] text-slate-400">
            <span>{{ kdkmp_app_branding() }} &bull; Blangko Pendataan UMKM</span>
            <span>Dicetak: {{ $printedAt }}</span>
        </div>
    </div>
@endsection
