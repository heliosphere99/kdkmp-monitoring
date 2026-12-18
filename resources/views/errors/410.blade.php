@extends('errors.layout')
@section('code', '410')
@section('title', 'Tautan Dokumen Tidak Tersedia / Kedaluwarsa')
@section('message', 'Maaf, tautan dokumen publik yang Anda akses tidak valid, telah dicabut oleh pengelola, atau masa berlakunya sudah berakhir. Silakan hubungi pengelola gerai koperasi untuk meminta tautan terbaru.')
@section('actions')
    <a href="{{ url('/') }}" class="px-5 py-2.5 rounded-xl bg-[#134E5E] text-white text-sm font-semibold hover:bg-[#0F3D4C] transition">Kembali ke Beranda</a>
@endsection
