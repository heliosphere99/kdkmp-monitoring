@extends('errors.layout')
@section('code', '403')
@section('title', 'Akses Dibatasi')
@section('message', $exception->getMessage() ?: 'Anda tidak memiliki hak akses untuk membuka halaman atau fitur ini. Hubungi Manajer Gerai apabila diperlukan.')
@section('actions')
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('dashboard') }}" class="px-5 py-2.5 rounded-xl bg-[#134E5E] text-white text-sm font-semibold hover:bg-[#0F3D4C] transition">Kembali</a>
@endsection
