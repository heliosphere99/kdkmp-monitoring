@extends('layouts.print-a4')
@section('title', 'Berita Acara Kejadian (Publik) - ' . $incident->kode_laporan)
@section('back_url', $publicUrl)
@section('doc_heading', 'Berita Acara Kejadian / Kerusakan — ' . $incident->kode_laporan)

@section('a4_content')
    @include('sarpras.partials.incident-pdf-body')
@endsection
