@extends('layouts.app')
@section('title', 'Penjualan & Setoran Agrinas')

@section('subtabs')
    @php
        $tabs = [
            'penjualan' => 'Penjualan & Penyaluran Pupuk',
            'riwayat-konsumen' => 'Riwayat Pembelian Customer',
            'penjualan-barang' => 'Penjualan Barang (Terlaris)',
            'statistik' => 'Statistik Penjualan',
            'tutup-shift' => 'Rekonsiliasi Tutup Shift',
            'setoran-agrinas' => 'Bukti Transfer Rekening Agrinas',
        ];
    @endphp
    @foreach($tabs as $key => $label)
        <a
            href="{{ route('penjualan.index', ['tab' => $key]) }}"
            class="py-3 text-sm font-semibold border-b-2 whitespace-nowrap transition {{ $tab === $key ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-slate-700' }}"
        >
            {{ $label }}
        </a>
    @endforeach
@endsection

@section('content')
    @if($tab === 'penjualan')
        @include('penjualan.partials.transaksi')
    @elseif($tab === 'riwayat-konsumen')
        @include('penjualan.partials.riwayat-konsumen')
    @elseif($tab === 'penjualan-barang')
        @include('penjualan.partials.penjualan-barang')
    @elseif($tab === 'statistik')
        @include('penjualan.partials.statistik')
    @elseif($tab === 'tutup-shift')
        @include('penjualan.partials.shift')
    @elseif($tab === 'setoran-agrinas')
        @include('penjualan.partials.setoran-agrinas')
    @endif

    @include('penjualan.partials.wa-report-modal')
@endsection

@push('scripts')
@php
    $tzLabel = kdkmp_tz_label();
    $tzName = kdkmp_setting('timezone', 'Asia/Jakarta');
    $openModalAwal = (float) ($activeShiftModalAwal ?? 0);
    $openedAtStr = $activeOpenShift
        ? format_tanggal_id($activeOpenShift->opened_at ?? $activeOpenShift->created_at, true)
        : 'Awal Sesi Transaksi';
    $shiftSummaryJs = [
        'kasir' => auth()->user()?->name ?? '-',
        'tzLabel' => $tzLabel,
        'openedAt' => $openedAtStr,
        'modalAwal' => $openModalAwal,
        'notaCount' => (int) ($pendingShiftSummary['count'] ?? 0),
        'totalSistem' => (float) ($pendingShiftSummary['total'] ?? 0),
        'tunaiSistem' => (float) ($pendingShiftSummary['tunai'] ?? 0),
        'nonTunaiSistem' => (float) ($pendingShiftSummary['non_tunai'] ?? 0),
    ];
@endphp
<script>
    window.kdkmpShiftMeta = @js($shiftSummaryJs);

    window.kdkmpEscapeHtml = function (str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    };

    window.kdkmpFormatRupiah = function (num) {
        const val = Number(num || 0);
        return 'Rp ' + val.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
    };

    window.kdkmpNowWibString = function () {
        const tz = @js($tzName);
        const label = window.kdkmpShiftMeta?.tzLabel || 'WIB';
        try {
            return new Intl.DateTimeFormat('id-ID', {
                timeZone: tz,
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
            }).format(new Date()) + ' ' + label;
        } catch (e) {
            return new Date().toLocaleString('id-ID') + ' ' + label;
        }
    };

    window.confirmOpenShiftForm = function (formEl) {
        if (!formEl || formEl.dataset.submitting === '1') return;
        const tanggalInput = formEl.querySelector('[name="tanggal"]')?.value || '';
        const modalAwal = Number(formEl.querySelector('[name="modal_awal"]')?.value || 0);
        const kasir = window.kdkmpEscapeHtml(window.kdkmpShiftMeta?.kasir || '-');
        const waktuBuka = window.kdkmpEscapeHtml(window.kdkmpNowWibString());

        const html = `
            <div class="text-left text-xs space-y-3 mt-1">
                <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 space-y-1.5">
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Petugas Kasir:</span><strong class="text-slate-800">${kasir}</strong></div>
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Tanggal Operasional:</span><strong class="text-slate-800">${window.kdkmpEscapeHtml(tanggalInput || '-')}</strong></div>
                    <div class="flex justify-between gap-3"><span class="text-slate-500">Waktu Buka Shift:</span><strong class="text-[#134E5E]">${waktuBuka}</strong></div>
                    <div class="flex justify-between gap-3 pt-1 border-t border-slate-200"><span class="text-slate-600 font-semibold">Modal Awal / Kas Awal:</span><strong class="text-[#16A34A] text-sm">${window.kdkmpFormatRupiah(modalAwal)}</strong></div>
                </div>
                <div class="rounded-xl bg-amber-50 border border-amber-200 p-2.5 text-[11px] text-amber-900">
                    Pastikan uang tunai modal awal di laci kasir sudah sesuai sebelum membuka sesi penjualan.
                </div>
            </div>
        `;

        window.Swal.fire({
            title: 'Konfirmasi Buka Shift Kasir?',
            html: html,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Buka Shift Sekarang',
            cancelButtonText: 'Batal / Cek Lagi',
            confirmButtonColor: '#16A34A',
            cancelButtonColor: '#64748b',
            reverseButtons: true,
            allowOutsideClick: () => !window.Swal.isLoading?.(),
            preConfirm: () => {
                window.Swal.showLoading?.();
                formEl.dataset.submitting = '1';
                formEl.submit();
                return new Promise(() => {});
            }
        });
    };

    window.confirmCloseShiftForm = function (formEl) {
        if (!formEl || formEl.dataset.submitting === '1') return;
        const meta = window.kdkmpShiftMeta || {};
        const shiftNama = formEl.querySelector('[name="shift_nama"]')?.value || 'Shift Harian';
        const tanggalTutup = formEl.querySelector('[name="tanggal"]')?.value || '';
        const fisikAktual = Number(formEl.querySelector('[name="tunai_fisik_laci"]')?.value || 0);
        const catatanVal = (formEl.querySelector('[name="catatan"]')?.value || '').trim();

        const modalAwal = Number(meta.modalAwal || 0);
        const tunaiSistem = Number(meta.tunaiSistem || 0);
        const nonTunaiSistem = Number(meta.nonTunaiSistem || 0);
        const totalSistem = Number(meta.totalSistem || 0);
        const saldoSeharusnya = modalAwal + tunaiSistem;
        const selisih = fisikAktual - saldoSeharusnya;

        let selisihBadge = '';
        if (Math.abs(selisih) < 0.01) {
            selisihBadge = '<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">Cocok (Rp 0)</span>';
        } else if (selisih > 0) {
            selisihBadge = `<span class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 font-bold">Lebih +${window.kdkmpFormatRupiah(selisih)}</span>`;
        } else {
            selisihBadge = `<span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold">Kurang -${window.kdkmpFormatRupiah(Math.abs(selisih))}</span>`;
        }

        const catatanRow = catatanVal
            ? `<div class="pt-1.5 border-t border-slate-200"><span class="text-slate-500">Catatan:</span> <span class="text-slate-800 font-medium">${window.kdkmpEscapeHtml(catatanVal)}</span></div>`
            : '';

        const html = `
            <div class="text-left text-xs space-y-3 mt-1">
                <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 space-y-1.5">
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Nama Shift:</span><strong class="text-slate-800 text-right">${window.kdkmpEscapeHtml(shiftNama)}</strong></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Periode Shift:</span><strong class="text-slate-700 text-right">${window.kdkmpEscapeHtml(meta.openedAt || '-')} s/d ${window.kdkmpEscapeHtml(window.kdkmpNowWibString())}</strong></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Modal Awal:</span><strong class="text-slate-800">${window.kdkmpFormatRupiah(modalAwal)}</strong></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Penjualan Tunai (${meta.notaCount || 0} Nota Total):</span><strong class="text-emerald-700">${window.kdkmpFormatRupiah(tunaiSistem)}</strong></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Penjualan Non-Tunai / QRIS:</span><strong class="text-sky-700">${window.kdkmpFormatRupiah(nonTunaiSistem)}</strong></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Total Omzet Sistem:</span><strong class="text-[#134E5E]">${window.kdkmpFormatRupiah(totalSistem)}</strong></div>
                    <div class="flex justify-between gap-2 pt-1.5 border-t border-slate-200"><span class="text-slate-600 font-semibold">Saldo Kas Seharusnya:</span><strong class="text-slate-900">${window.kdkmpFormatRupiah(saldoSeharusnya)}</strong></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-600 font-semibold">Uang Fisik Aktual Laci:</span><strong class="text-[#134E5E] text-sm">${window.kdkmpFormatRupiah(fisikAktual)}</strong></div>
                    <div class="flex justify-between items-center gap-2"><span class="text-slate-600 font-semibold">Status Selisih:</span>${selisihBadge}</div>
                    ${catatanRow}
                </div>
                <div class="rounded-xl bg-rose-50 border border-rose-200 p-2.5 text-[11px] text-rose-900 font-medium">
                    Sesi shift yang sudah ditutup tidak dapat dibuka kembali untuk transaksi baru dan akan mengunci laporan penjualan shift ini.
                </div>
            </div>
        `;

        window.Swal.fire({
            title: 'Konfirmasi Tutup Shift Kasir?',
            html: html,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Tutup Shift Sekarang',
            cancelButtonText: 'Periksa Ulang',
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#64748b',
            reverseButtons: true,
            allowOutsideClick: () => !window.Swal.isLoading?.(),
            preConfirm: () => {
                window.Swal.showLoading?.();
                formEl.dataset.submitting = '1';
                formEl.submit();
                return new Promise(() => {});
            }
        });
    };
</script>
@endpush
