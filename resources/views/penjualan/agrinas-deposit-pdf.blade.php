@extends('layouts.print-a4')
@section('title', 'Bukti Setoran Agrinas - ' . $transfer->displayNomorSetoran())
@section('back_url', route('penjualan.index', ['tab' => 'setoran-agrinas']))
@section('doc_heading', 'Bukti Setoran Agrinas — ' . $transfer->displayNomorSetoran())

@section('a4_content')
    @include('penjualan.partials.agrinas-deposit-pdf-body')
@endsection
