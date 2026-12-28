@extends('layouts.print-a4')
@section('title', 'Profil UMKM - '.$umkm->business_name)
@section('back_url', route('umkm.index', ['tab' => 'data']))
@section('doc_heading', 'Cetak Profil & Lampiran Foto UMKM (A4 Portrait)')

@section('a4_content')
    <style>
        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .umkm-photo-page {
                page-break-before: always;
                break-before: page;
            }
            .umkm-photo-card {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>

    @php
        $vStatus = $umkm->verification_status ?? 'approved';
        $statusLabel = match ($vStatus) {
            'pending' => 'Menunggu Verifikasi',
            'rejected' => 'Ditolak',
            default => 'Disetujui',
        };
        $statusCls = match ($vStatus) {
            'pending' => 'bg-amber-100 text-amber-900 border-amber-300',
            'rejected' => 'bg-rose-100 text-rose-800 border-rose-300',
            default => 'bg-emerald-100 text-emerald-800 border-emerald-300',
        };
        $kode = 'UMKM-'.str_pad((string) $umkm->id, 4, '0', STR_PAD_LEFT);
        $legalCheck = static fn (string $actual, string $expected): string => $actual === $expected
            ? '<span class="inline-flex items-center justify-center w-3 h-3 border border-slate-700 bg-[#134E5E] text-white text-[8px] font-bold leading-none">&#10003;</span>'
            : '<span class="inline-block w-3 h-3 border border-slate-500 bg-white"></span>';
    @endphp

    {{-- HALAMAN 1: PROFIL & FORMULIR DATA UMKM TERISI --}}
    <div class="text-[10.5px] leading-snug text-slate-900">
        <x-kop-surat-print
            :identitas="$identitas ?? []"
            :logos="$logos ?? []"
            :layout="$layout ?? []"
        />

        <div class="text-center mb-3 pb-2 border-b border-slate-300">
            <div class="text-[13px] font-black tracking-wide uppercase text-slate-900">
                PROFIL &amp; FORMULIR PENDAFTARAN UMKM
            </div>
            <div class="mt-1 inline-flex flex-wrap items-center justify-center gap-2 text-[9.5px]">
                <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-300 font-mono font-bold text-slate-700">{{ $kode }}</span>
                <span class="px-2 py-0.5 rounded border font-bold {{ $statusCls }}">Status: {{ $statusLabel }}</span>
                @if($umkm->supplier)
                    <span class="px-2 py-0.5 rounded bg-indigo-50 border border-indigo-200 font-bold text-indigo-800">Penyalur: {{ $umkm->supplier->kode }}</span>
                @endif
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
                        <td class="border border-slate-400 px-2.5 py-1.5 w-[30%] font-semibold bg-slate-50">Nama Lengkap Pemilik</td>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-bold text-slate-900">{{ $umkm->owner_name ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50">NIK (16 Digit KTP)</td>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-mono">{{ $umkm->nik ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50">No. WhatsApp / HP Aktif</td>
                        <td class="border border-slate-400 px-2.5 py-1.5">{{ $umkm->whatsapp ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50 align-top">Alamat Lengkap &amp; RT/RW</td>
                        <td class="border border-slate-400 px-2.5 py-1.5">{{ $umkm->address_detail ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50">Wilayah Administrasi</td>
                        <td class="border border-slate-400 px-2.5 py-1.5">{{ $umkm->full_region_label }}</td>
                    </tr>
                    @if($umkm->maps_url)
                        <tr>
                            <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50">Tautan Google Maps</td>
                            <td class="border border-slate-400 px-2.5 py-1.5 font-mono text-[9px] break-all text-[#134E5E]">{{ $umkm->maps_url }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>

        {{-- B. Profil Usaha --}}
        <div class="mb-3">
            <div class="bg-[#134E5E] text-white font-bold uppercase text-[9.5px] tracking-wide px-2.5 py-1 mb-1.5">
                B. Profil Usaha &amp; Produk
            </div>
            <table class="w-full border-collapse text-[10px]">
                <tbody>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 w-[30%] font-semibold bg-slate-50">Nama Usaha / Merk</td>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-bold text-slate-900">{{ $umkm->business_name }}</td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50">Klasifikasi / Sektor Usaha</td>
                        <td class="border border-slate-400 px-2.5 py-1.5">{{ $umkm->classification?->name ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50">Jenis Kemitraan</td>
                        <td class="border border-slate-400 px-2.5 py-1.5">{{ $umkm->partnershipType?->name ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50">Tantangan / Kendala Utama</td>
                        <td class="border border-slate-400 px-2.5 py-1.5">{{ $umkm->challenge?->name ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50 align-top">Produk Utama</td>
                        <td class="border border-slate-400 px-2.5 py-1.5 whitespace-pre-line">{{ $umkm->main_products ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50">Kapasitas Produksi</td>
                        <td class="border border-slate-400 px-2.5 py-1.5">{{ $umkm->production_capacity ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold bg-slate-50">Tahun Berdiri &amp; Tenaga Kerja</td>
                        <td class="border border-slate-400 px-2.5 py-1.5">
                            Tahun Berdiri: <strong>{{ $umkm->established_year ?: '-' }}</strong>
                            &nbsp;&nbsp;|&nbsp;&nbsp;
                            Jumlah Pekerja: <strong>{{ number_format((int) ($umkm->employees_count ?? 1)) }} orang</strong>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- C. Status Legalitas --}}
        <div class="mb-3">
            <div class="bg-[#134E5E] text-white font-bold uppercase text-[9.5px] tracking-wide px-2.5 py-1 mb-1.5">
                C. Kelengkapan Legalitas Usaha
            </div>
            <table class="w-full border-collapse text-[10px]">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border border-slate-400 px-2.5 py-1 text-left w-[28%]">Jenis Dokumen</th>
                        <th class="border border-slate-400 px-2.5 py-1 text-center w-[36%]">Status</th>
                        <th class="border border-slate-400 px-2.5 py-1 text-left">Nomor Dokumen</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach([
                        ['label' => 'NIB (Nomor Induk Berusaha)', 'status' => $umkm->nib_status ?? 'belum', 'number' => $umkm->nib_number],
                        ['label' => 'Sertifikat Halal', 'status' => $umkm->halal_status ?? 'belum', 'number' => $umkm->halal_number],
                        ['label' => 'PIRT / BPOM', 'status' => $umkm->pirt_bpom_status ?? 'belum', 'number' => $umkm->pirt_bpom_number],
                    ] as $leg)
                        <tr>
                            <td class="border border-slate-400 px-2.5 py-1.5 font-semibold">{{ $leg['label'] }}</td>
                            <td class="border border-slate-400 px-2.5 py-1.5 text-center">
                                <span class="inline-flex items-center gap-1 mr-2.5">{!! $legalCheck($leg['status'], 'punya') !!} Punya</span>
                                <span class="inline-flex items-center gap-1 mr-2.5">{!! $legalCheck($leg['status'], 'proses') !!} Proses</span>
                                <span class="inline-flex items-center gap-1">{!! $legalCheck($leg['status'], 'belum') !!} Belum</span>
                            </td>
                            <td class="border border-slate-400 px-2.5 py-1.5 font-mono">{{ $leg['number'] ?: '-' }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td class="border border-slate-400 px-2.5 py-1.5 font-semibold">NPWP Usaha / Pribadi</td>
                        <td class="border border-slate-400 px-2.5 py-1.5 text-center">
                            <span class="inline-flex items-center gap-1 mr-4">{!! $legalCheck($umkm->has_npwp ? 'ya' : 'tidak', 'ya') !!} Ya</span>
                            <span class="inline-flex items-center gap-1">{!! $legalCheck($umkm->has_npwp ? 'ya' : 'tidak', 'tidak') !!} Tidak</span>
                        </td>
                        <td class="border border-slate-400 px-2.5 py-1.5 text-slate-500">{{ $umkm->has_npwp ? 'Terdaftar' : '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- D. Catatan (Jika Ada) --}}
        @if(!empty($umkm->notes))
            <div class="mb-3">
                <div class="bg-[#134E5E] text-white font-bold uppercase text-[9.5px] tracking-wide px-2.5 py-1 mb-1.5">
                    D. Catatan / Keterangan Tambahan
                </div>
                <div class="border border-slate-400 px-2.5 py-2 text-[10px] whitespace-pre-line bg-slate-50/40">{{ $umkm->notes }}</div>
            </div>
        @endif

        {{-- Tanggal & Tanda Tangan --}}
        <div class="grid grid-cols-2 gap-8 text-center text-[10px] mt-5">
            <div>
                <div class="mb-14">Mengetahui / Petugas Verifikasi,</div>
                <div class="font-bold underline">( {{ $signerName }} )</div>
                <div class="text-[9px] text-slate-500 mt-0.5">Petugas / Manajer KDKMP</div>
            </div>
            <div>
                <div class="mb-1">{{ $printedPlaceDate }}</div>
                <div class="mb-12">Pemilik / Pemohon UMKM,</div>
                <div class="font-bold underline">( {{ $umkm->owner_name ?: '......................................' }} )</div>
                <div class="text-[9px] text-slate-500 mt-0.5">{{ $umkm->business_name }}</div>
            </div>
        </div>

        <div class="mt-5 pt-2 border-t border-slate-200 flex items-center justify-between text-[8.5px] text-slate-400">
            <span>{{ kdkmp_app_branding() }} &bull; Profil UMKM {{ $kode }}</span>
            <span>Dicetak: {{ $printedAt }}@if(count($photos) > 0) &bull; Lampiran Foto: {{ count($photos) }} berkas (Halaman 2)@endif</span>
        </div>
    </div>

    {{-- HALAMAN 2: LAMPIRAN FOTO BUKTI USAHA (Hanya dirender jika ada foto) --}}
    @if(count($photos) > 0)
        <div class="umkm-photo-page mt-8 pt-4 border-t border-dashed border-slate-300 print:mt-0 print:pt-0 print:border-0 text-[10.5px] text-slate-900">
            <x-kop-surat-print
                :identitas="$identitas ?? []"
                :logos="$logos ?? []"
                :layout="$layout ?? []"
            />

            <div class="text-center mb-3 pb-1.5 border-b border-slate-300">
                <div class="text-[12.5px] font-black tracking-wide uppercase text-slate-900">
                    LAMPIRAN FOTO BUKTI USAHA
                </div>
                <div class="text-[9.5px] text-slate-600 mt-0.5">
                    <strong>{{ $umkm->business_name }}</strong> ({{ $kode }}) &bull; Pemilik: {{ $umkm->owner_name }} &bull; {{ count($photos) }} foto
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3.5">
                @foreach($photos as $ph)
                    <div class="umkm-photo-card rounded-lg border border-slate-300 bg-white overflow-hidden">
                        <div class="bg-slate-100 h-[215px] flex items-center justify-center overflow-hidden">
                            <img
                                src="{{ $ph['url'] }}"
                                alt="Foto {{ $ph['no'] }} - {{ $umkm->business_name }}"
                                class="w-full h-full object-cover"
                            >
                        </div>
                        <div class="px-2.5 py-1.5 border-t border-slate-200 flex items-center justify-between gap-2 text-[9px]">
                            <span class="font-bold text-slate-800 truncate">Foto {{ $ph['no'] }}: {{ $ph['original_name'] }}</span>
                            @if($ph['size_kb'] > 0)
                                <span class="text-slate-500 font-mono shrink-0">{{ $ph['size_kb'] }} KB</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 pt-2 border-t border-slate-200 flex items-center justify-between text-[8.5px] text-slate-400">
                <span>{{ kdkmp_app_branding() }} &bull; Lampiran Foto {{ $kode }}</span>
                <span>Dicetak: {{ $printedAt }}</span>
            </div>
        </div>
    @endif
@endsection
