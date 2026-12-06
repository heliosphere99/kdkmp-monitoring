@extends('errors.layout')
@section('code', '404')
@section('title', 'Halaman Tidak Ditemukan')
@section('message', 'Maaf, halaman atau data yang Anda cari tidak ditemukan atau telah dipindahkan.')
@section('actions')
    <a href="{{ route('dashboard') }}" class="px-5 py-2.5 rounded-xl bg-[#134E5E] text-white text-sm font-semibold hover:bg-[#0F3D4C] transition">Ke Beranda</a>
@endsection
