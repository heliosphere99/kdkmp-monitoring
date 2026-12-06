@extends('errors.layout')
@section('code', '500')
@section('title', 'Gangguan Server Internal')
@section('message', 'Terjadi kesalahan internal saat memproses permintaan Anda. Silakan coba beberapa saat lagi atau hubungi Manajer Teknis.')
@section('actions')
    <a href="{{ route('dashboard') }}" class="px-5 py-2.5 rounded-xl bg-[#134E5E] text-white text-sm font-semibold hover:bg-[#0F3D4C] transition">Muat Ulang Beranda</a>
@endsection
