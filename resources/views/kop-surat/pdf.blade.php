@extends('layouts.print-a4')
@section('title', 'Preview Surat Resmi - Kop Surat Otomatis')
@section('back_url', route('kop-surat.index'))
@section('doc_heading', 'Preview Cetak Surat Resmi (Kop Surat Otomatis)')

@section('a4_content')
    <x-kop-surat-print
        :identitas="$identitas ?? []"
        :logos="$logos ?? []"
        :layout="$layout ?? []"
    />

    <table class="w-full text-[11px] text-slate-800 mb-4">
        <tbody>
            <tr>
                <td class="w-16 py-0.5 text-slate-600">Nomor</td>
                <td class="py-0.5 font-semibold">: {{ $letter['nomor_surat'] }}</td>
                <td class="py-0.5 text-right text-slate-700">{{ $identitas['kabupaten_kota'] ?? kdkmp_kabupaten_kota() }}, {{ $letter['tanggal_surat'] }}</td>
            </tr>
            <tr>
                <td class="py-0.5 text-slate-600">Perihal</td>
                <td colspan="2" class="py-0.5">: <strong class="text-slate-900">{{ $letter['perihal'] }}</strong></td>
            </tr>
        </tbody>
    </table>

    <div class="text-[11px] text-slate-800 my-4 leading-relaxed">
        Kepada Yth.<br>
        <strong class="text-slate-900">{{ $letter['kepada'] }}</strong><br>
        Di Tempat
    </div>

    <div class="text-[11px] text-slate-800 whitespace-pre-line text-justify leading-relaxed my-5">{{ $letter['isi_surat'] }}</div>

    <div class="mt-10 grid grid-cols-12 text-[11px]">
        <div class="col-span-7"></div>
        <div class="col-span-5 text-center">
            <div class="text-slate-600">Hormat kami,</div>
            <div class="font-bold mt-0.5" style="color: {{ $layout['accent_color'] ?? '#134E5E' }}">{{ $letter['jabatan_ttd'] }}</div>
            <div class="h-16"></div>
            <div class="font-bold underline text-slate-900">{{ $letter['nama_ttd'] }}</div>
        </div>
    </div>
@endsection
