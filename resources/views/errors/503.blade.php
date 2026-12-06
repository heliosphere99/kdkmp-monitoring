@extends('errors.layout')
@section('code', '503')
@section('title', 'Mode Pemeliharaan Sistem')
@section('message', $message ?? kdkmp_setting('maintenance_message', 'Sistem sedang dalam pemeliharaan berkala oleh Manajer Gerai.'))
@section('actions')
    <a href="{{ route('login') }}" class="px-5 py-2.5 rounded-xl border border-slate-200 text-slate-700 text-sm font-semibold hover:bg-slate-50 transition">Login Manajer</a>
@endsection
