@extends('layouts.print-a4')
@section('title', 'Berita Acara Kejadian - ' . $incident->kode_laporan)
@section('back_url', route('sarpras.index', ['tab' => 'kejadian']))
@section('doc_heading', 'Berita Acara Kejadian / Kerusakan — ' . $incident->kode_laporan)

@section('a4_content')
    @include('sarpras.partials.incident-pdf-body')
@endsection
