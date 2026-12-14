@extends('layouts.print-a4')
@section('a4_landscape', '1')
@section('title', 'Rekap Profil & Kemitraan UMKM Desa')
@section('back_url', route('umkm.index', array_filter(request()->only(['q', 'classification_id', 'partnership_type_id', 'nib_status', 'halal_status']))))
@section('doc_heading', 'Cetak Rekapitulasi Profil & Kemitraan UMKM Desa (A4 Landscape)')

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <div class="text-center mb-4">
        <div class="text-sm font-black tracking-wide uppercase text-slate-900">
            REKAPITULASI PROFIL &amp; KEMITRAAN UMKM DESA
        </div>
        <div class="text-[11px] text-slate-600 mt-0.5">
            Dicetak: {{ $printedAt }} oleh <strong>{{ $printedBy }}</strong>
            @if(!empty($filters['q'])) &bull; Pencarian: "{{ $filters['q'] }}" @endif
        </div>
    </div>

    {{-- Ringkasan Statistik UMKM --}}
    <div class="grid grid-cols-5 gap-2 mb-4 text-center">
        <div class="rounded-lg border border-slate-300 bg-slate-50 px-2 py-2">
            <div class="text-sm font-black text-[#134E5E]">{{ number_format($summary['total'] ?? 0) }}</div>
            <div class="text-[9.5px] font-semibold text-slate-600">Total UMKM</div>
        </div>
        <div class="rounded-lg border border-emerald-200 bg-emerald-50/70 px-2 py-2">
            <div class="text-sm font-black text-emerald-700">{{ number_format($summary['nib_punya'] ?? 0) }}</div>
            <div class="text-[9.5px] font-semibold text-emerald-800">Punya NIB</div>
        </div>
        <div class="rounded-lg border border-teal-200 bg-teal-50/70 px-2 py-2">
            <div class="text-sm font-black text-[#134E5E]">{{ number_format($summary['halal_punya'] ?? 0) }}</div>
            <div class="text-[9.5px] font-semibold text-[#134E5E]">Bersertifikat Halal</div>
        </div>
        <div class="rounded-lg border border-sky-200 bg-sky-50/70 px-2 py-2">
            <div class="text-sm font-black text-sky-700">{{ number_format($summary['pirt_punya'] ?? 0) }}</div>
            <div class="text-[9.5px] font-semibold text-sky-800">PIRT / BPOM</div>
        </div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/70 px-2 py-2">
            <div class="text-sm font-black text-amber-700">{{ number_format($summary['npwp'] ?? 0) }}</div>
            <div class="text-[9.5px] font-semibold text-amber-800">Memiliki NPWP</div>
        </div>
    </div>

    {{-- Tabel Data UMKM --}}
    <table class="w-full border-collapse text-[10px]">
        <thead>
            <tr class="bg-[#134E5E] text-white">
                <th class="border border-slate-300 px-2 py-1.5 text-center w-8">No</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Nama Usaha &amp; Pemilik</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Klasifikasi &amp; Kemitraan</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Produk Utama &amp; Kapasitas</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Alamat &amp; Wilayah</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Legalitas Usaha</th>
                <th class="border border-slate-300 px-2 py-1.5 text-left">Kendala / Catatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($umkms as $i => $u)
                <tr class="{{ $i % 2 === 1 ? 'bg-slate-50/70' : '' }}">
                    <td class="border border-slate-300 px-2 py-1.5 text-center align-top">{{ $i + 1 }}</td>
                    <td class="border border-slate-300 px-2 py-1.5 align-top">
                        <div class="font-bold text-slate-900">{{ $u->business_name }}</div>
                        <div>Pemilik: {{ $u->owner_name }}</div>
                        @if($u->nik)<div class="font-mono text-[9px] text-slate-600">NIK: {{ $u->nik_masked }}</div>@endif
                        @if($u->whatsapp)<div class="text-[9px] text-emerald-700">WA: {{ $u->whatsapp }}</div>@endif
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5 align-top">
                        <div class="font-bold text-[#134E5E]">{{ $u->classification?->name ?? '-' }}</div>
                        <div>Mitra: {{ $u->partnershipType?->name ?? '-' }}</div>
                        <div class="text-[9px] text-slate-600">TK: {{ $u->employees_count }} org @if($u->established_year) ({{ $u->established_year }}) @endif</div>
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5 align-top">
                        <div>{{ $u->main_products }}</div>
                        @if($u->production_capacity)<div class="text-[9px] text-slate-500 mt-0.5">Kapasitas: {{ $u->production_capacity }}</div>@endif
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5 align-top">
                        <div>{{ $u->address_detail }}</div>
                        <div class="text-[9px] text-slate-500 mt-0.5">{{ $u->full_region_label }}</div>
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5 align-top space-y-0.5 text-[9px]">
                        <div>
                            NIB:
                            <span class="px-1 py-0.2 rounded font-bold {{ $u->nib_status === 'punya' ? 'bg-emerald-100 text-emerald-800' : ($u->nib_status === 'proses' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600') }}">{{ strtoupper($u->nib_status) }}</span>
                            @if($u->nib_number) <span class="font-mono">({{ $u->nib_number }})</span> @endif
                        </div>
                        <div>
                            Halal:
                            <span class="px-1 py-0.2 rounded font-bold {{ $u->halal_status === 'punya' ? 'bg-emerald-100 text-emerald-800' : ($u->halal_status === 'proses' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600') }}">{{ strtoupper($u->halal_status) }}</span>
                        </div>
                        <div>
                            PIRT:
                            <span class="px-1 py-0.2 rounded font-bold {{ $u->pirt_bpom_status === 'punya' ? 'bg-emerald-100 text-emerald-800' : ($u->pirt_bpom_status === 'proses' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600') }}">{{ strtoupper($u->pirt_bpom_status) }}</span>
                            &bull; NPWP: {{ $u->has_npwp ? 'Ya' : 'Belum' }}
                        </div>
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5 align-top">
                        <div class="font-semibold">{{ $u->challenge?->name ?? '-' }}</div>
                        @if($u->notes)<div class="text-[9px] text-slate-500 mt-0.5">{{ $u->notes }}</div>@endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="border border-slate-300 px-3 py-6 text-center text-slate-400">Tidak ada data UMKM pada filter yang dipilih.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- Blok Tanda Tangan dengan Kabupaten/Kota dari Pengaturan --}}
    <div class="grid grid-cols-2 gap-8 mt-8 text-[11px] text-center break-inside-avoid">
        <div>
            <div>Dicetak Oleh,</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-900">{{ $printedBy }}</div>
        </div>
        <div>
            <div>{{ $kabupatenKota }}, {{ $printedDateOnly }}</div>
            <div>Mengetahui, Manajer KDKMP</div>
            <div class="h-14"></div>
            <div class="font-bold underline text-slate-900">{{ $managerName }}</div>
        </div>
    </div>
@endsection
