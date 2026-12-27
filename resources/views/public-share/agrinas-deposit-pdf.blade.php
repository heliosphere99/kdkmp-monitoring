@extends('layouts.print-a4')
@section('title', 'Bukti Setoran Agrinas (Publik) - ' . $transfer->displayNomorSetoran())
@section('back_url', $publicUrl)
@section('doc_heading', 'Bukti Setoran Agrinas — ' . $transfer->displayNomorSetoran())

@section('a4_content')
    @include('penjualan.partials.agrinas-deposit-pdf-body')
@endsection
