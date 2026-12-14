@extends('layouts.app')
@section('title', 'Kritik & Saran Masuk')

@section('content')
@php
    $canEdit = kdkmp_can('portal', 'can_edit');
    $canDelete = kdkmp_can('portal', 'can_delete');
    $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
@endphp

<div class="space-y-5">
    @include('portal.admin._header', [
        'pageTitle' => 'Kotak Masuk Kritik & Saran Publik',
        'pageSubtitle' => 'Pesan dari warga melalui form anti-spam 5 lapis (tanpa nomor WhatsApp). Belum dibaca: '.$unreadCount.' pesan.',
    ])

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex flex-wrap gap-1.5">
                <a href="{{ route('portal.feedbacks.index') }}" class="px-3 py-1.5 rounded-xl font-bold border {{ $category === '' && !$unreadOnly ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-600 border-slate-200' }}">Semua</a>
                <a href="{{ route('portal.feedbacks.index', ['unread' => '1']) }}" class="px-3 py-1.5 rounded-xl font-bold border {{ $unreadOnly ? 'bg-amber-600 text-white border-amber-600' : 'bg-amber-50 text-amber-800 border-amber-200' }}">Belum Dibaca ({{ $unreadCount }})</a>
                @foreach(\App\Models\PortalFeedback::CATEGORIES as $cat)
                    <a href="{{ route('portal.feedbacks.index', ['category' => $cat]) }}" class="px-3 py-1.5 rounded-xl font-bold border {{ $category === $cat ? 'bg-[#134E5E] text-white border-[#134E5E]' : 'bg-slate-50 text-slate-600 border-slate-200' }}">{{ $cat }}</a>
                @endforeach
            </div>
        </div>

        <div class="space-y-3">
            @forelse($feedbacks as $fb)
                <div class="rounded-2xl border p-4 {{ $fb->is_read ? 'border-slate-200 bg-white' : 'border-amber-300 bg-amber-50/40' }}">
                    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $fb->category === 'Kritik' ? 'bg-rose-100 text-rose-800' : ($fb->category === 'Saran' ? 'bg-emerald-100 text-emerald-800' : 'bg-sky-100 text-sky-800') }}">
                                    {{ strtoupper($fb->category) }}
                                </span>
                                @if(!$fb->is_read)
                                    <span class="px-2 py-0.5 rounded-full bg-amber-400 text-slate-900 text-[10px] font-extrabold">BARU</span>
                                @endif
                                <strong class="text-sm text-slate-900">{{ $fb->name }}</strong>
                                <span class="text-xs text-slate-500">&lt;{{ $fb->email }}&gt;</span>
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5">
                                Dikirim: {{ $fb->created_at?->copy()->setTimezone($tz)->format('d/m/Y H:i') }} WIB &bull; IP: {{ $fb->ip_address ?: '-' }}
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            @if($canEdit && !$fb->is_read)
                                <form action="{{ route('portal.feedbacks.read', $fb) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-[11px] font-bold cursor-pointer">
                                        ✓ Tandai Dibaca
                                    </button>
                                </form>
                            @endif
                            @if($canDelete)
                                <form action="{{ route('portal.feedbacks.destroy', $fb) }}" method="POST" data-confirm="Hapus kritik/saran ini?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white text-[11px] font-bold cursor-pointer">
                                        Hapus
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <p class="mt-2.5 text-xs sm:text-sm text-slate-700 leading-relaxed whitespace-pre-line">{{ $fb->message }}</p>

                    @if($fb->is_read)
                        <div class="mt-2 pt-2 border-t border-slate-100 text-[10px] text-slate-500">
                            Dibaca oleh <strong>{{ $fb->reader?->name ?? 'Admin' }}</strong> pada {{ $fb->read_at?->copy()->setTimezone($tz)->format('d/m/Y H:i') }} WIB
                        </div>
                    @endif
                </div>
            @empty
                <div class="p-8 text-center text-xs text-slate-400 border border-dashed border-slate-300 rounded-2xl">
                    Belum ada pesan kritik atau saran masuk.
                </div>
            @endforelse
        </div>

        {{ $feedbacks->links('vendor.pagination.simkopdes') }}
    </div>
</div>
@endsection
