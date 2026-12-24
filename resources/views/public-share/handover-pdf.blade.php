@extends('layouts.print-a4')
@section('title', 'BAST SARPRAS (Publik) - ' . $handover->nomor_dokumen)
@section('back_url', $publicUrl)
@section('doc_heading', 'Berita Acara Serah Terima SARPRAS — ' . $handover->nomor_dokumen)

@section('a4_content')
    @include('sarpras.partials.handover-pdf-body')
@endsection
