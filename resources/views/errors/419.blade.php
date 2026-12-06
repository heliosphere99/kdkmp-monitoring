@extends('errors.layout')
@section('code', '419')
@section('title', 'Sesi Telah Berakhir')
@section('message', 'Sesi keamanan formulir Anda telah kedaluwarsa karena terlalu lama tidak aktif. Silakan muat ulang atau masuk kembali.')
@section('actions')
    <a href="{{ route('login') }}" class="px-5 py-2.5 rounded-xl bg-[#134E5E] text-white text-sm font-semibold hover:bg-[#0F3D4C] transition">Masuk Ulang</a>
@endsection
