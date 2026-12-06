<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Struk Penjualan {{ $sale->no_nota }} - {{ $geraiName }}</title>
    @if($logoUrl)
        <link rel="icon" href="{{ $logoUrl }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @media print {
            body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .receipt-paper-thermal {
                width: 80mm !important;
                max-width: 100% !important;
                border: none !important;
                box-shadow: none !important;
                margin: 0 auto !important;
                padding: 3mm !important;
            }
            .receipt-paper-a4 {
                width: 100% !important;
                border: none !important;
                box-shadow: none !important;
                margin: 0 !important;
                padding: 10mm 12mm !important;
            }
        }
    </style>
</head>
<body
    class="bg-slate-200/80 text-slate-800 antialiased min-h-screen"
    x-data="{
        formatMode: 'thermal',
        waPhone: @js($waPhone),
        waText: @js($waText),
        copied: false,
        get cleanPhone() {
            let p = (this.waPhone || '').replace(/\D+/g, '');
            if (p.startsWith('0')) p = '62' + p.slice(1);
            return p;
        },
        get waLink() {
            const base = this.cleanPhone ? `https://wa.me/${this.cleanPhone}` : 'https://wa.me/';
            return `${base}?text=${encodeURIComponent(this.waText)}`;
        },
        copyText() {
            if (navigator.clipboard) {
                navigator.clipboard.writeText(this.waText).then(() => {
                    this.copied = true;
                    setTimeout(() => this.copied = false, 2000);
                });
            }
        }
    }"
>
    <!-- Toolbar Atas (Tidak Dicetak) -->
    <div class="no-print sticky top-0 z-40 bg-white/95 backdrop-blur border-b border-slate-200 shadow-xs">
        <div class="max-w-5xl mx-auto px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <a href="{{ route('penjualan.index', ['tab' => 'penjualan']) }}" class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700">
                    ← Kembali ke Penjualan
                </a>
                <div>
                    <div class="text-xs sm:text-sm font-extrabold text-[#134E5E]">Struk Penjualan — {{ $sale->no_nota }}</div>
                    <div class="text-[11px] text-slate-500">Cetak Struk Thermal / A4 atau kirim langsung ke WhatsApp (wa.me)</div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-xl border border-slate-200 bg-slate-100 p-0.5 text-xs font-bold">
                    <button type="button" @click="formatMode = 'thermal'" :class="formatMode === 'thermal' ? 'bg-white text-[#134E5E] shadow-2xs' : 'text-slate-600'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">
                        🧾 Struk 80mm
                    </button>
                    <button type="button" @click="formatMode = 'a4'" :class="formatMode === 'a4' ? 'bg-white text-[#134E5E] shadow-2xs' : 'text-slate-600'" class="px-3 py-1.5 rounded-lg cursor-pointer transition">
                        📄 Nota A4
                    </button>
                </div>
                <button type="button" onclick="window.print()" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold cursor-pointer">
                    🖨️ Cetak Struk
                </button>
            </div>
        </div>
    </div>

    <div class="max-w-5xl mx-auto px-4 py-6 grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Preview Struk -->
        <div class="lg:col-span-7 flex justify-center">
            <div
                :class="formatMode === 'thermal'
                    ? 'receipt-paper-thermal w-full max-w-[340px] p-5 font-mono text-[11.5px]'
                    : 'receipt-paper-a4 w-full max-w-[740px] p-8 text-xs'"
                class="bg-white rounded-xl shadow-xl border border-slate-200 text-slate-800 space-y-3"
            >
                <!-- Header Gerai -->
                <div class="text-center border-b-2 border-dashed border-slate-300 pb-3">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="Logo Gerai" class="h-12 w-12 mx-auto object-contain mb-1.5">
                    @endif
                    <div class="font-extrabold text-sm text-[#134E5E] uppercase">{{ $geraiName }}</div>
                    @if($kopHeader && strcasecmp($kopHeader, $geraiName) !== 0)
                        <div class="text-[10px] font-bold text-slate-600">{{ $kopHeader }}</div>
                    @endif
                    <div class="text-[10px] text-slate-500 mt-0.5">{{ $alamat }}</div>
                    @if($telepon)
                        <div class="text-[10px] text-slate-500">Telp/WA: {{ $telepon }}</div>
                    @endif
                </div>

                <!-- Info Transaksi -->
                <div class="border-b border-dashed border-slate-300 pb-2.5 space-y-1 text-[11px]">
                    <div class="flex justify-between gap-2"><span class="text-slate-500">No. Nota</span><strong class="text-right">{{ $sale->no_nota }}</strong></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Waktu</span><span class="text-right">{{ format_tanggal_id($sale->tanggal_transaksi, true) }}</span></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Kasir</span><span class="text-right">{{ $sale->cashier?->name ?? '-' }}</span></div>
                    <div class="flex justify-between gap-2"><span class="text-slate-500">Pembeli</span><span class="text-right font-semibold">{{ $sale->customer?->nama_lengkap ?? 'Pembeli Umum' }}</span></div>
                </div>

                <!-- Daftar Item -->
                <div class="border-b border-dashed border-slate-300 pb-2.5 space-y-2">
                    @foreach($sale->items as $it)
                        <div>
                            <div class="font-bold text-slate-800">{{ $it->product?->nama }}</div>
                            <div class="flex justify-between text-[11px] text-slate-600">
                                <span>{{ rtrim(rtrim(number_format((float) $it->qty, 2, ',', '.'), '0'), ',') }} {{ $it->product?->unit?->nama }} &times; {{ rupiah($it->harga_satuan) }}</span>
                                <strong class="text-slate-900">{{ rupiah($it->subtotal) }}</strong>
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Total & Pembayaran -->
                <div class="space-y-1 text-[11px] border-b border-dashed border-slate-300 pb-2.5">
                    <div class="flex justify-between text-xs font-extrabold text-[#134E5E]">
                        <span>TOTAL TAGIHAN</span>
                        <span>{{ rupiah($sale->total_grand) }}</span>
                    </div>
                    <div class="flex justify-between"><span class="text-slate-500">Pembayaran</span><strong>{{ $sale->paymentMethod?->nama ?? $sale->tipe_pembayaran }}</strong></div>
                    @if($sale->tipe_pembayaran === 'tunai')
                        <div class="flex justify-between"><span class="text-slate-500">Tunai Diterima</span><span>{{ rupiah($sale->uang_diterima) }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Kembalian</span><strong>{{ rupiah($sale->kembalian) }}</strong></div>
                    @endif
                    @if($sale->has_pupuk_subsidi)
                        <div class="mt-1.5 pt-1.5 border-t border-slate-200 text-[10.5px] text-emerald-800">
                            Pupuk e-RDKK: <strong>{{ $sale->musim_tanam }}</strong> ({{ $sale->status_pengambilan_pupuk }})
                            @if($sale->nama_pengambil) — {{ $sale->nama_pengambil }} @endif
                        </div>
                    @endif
                    @if($sale->catatan)
                        <div class="text-[10.5px] italic text-slate-500">Catatan: {{ $sale->catatan }}</div>
                    @endif
                </div>

                <!-- QR & Footer -->
                <div class="pt-1 flex items-center justify-between gap-3">
                    <div class="text-[10px] text-slate-500 leading-snug">
                        <div class="font-bold text-slate-700">Terima Kasih!</div>
                        <div>Simpan struk ini sebagai bukti transaksi resmi.</div>
                    </div>
                    @if($qrUri)
                        <img src="{{ $qrUri }}" alt="QR Nota" class="w-12 h-12 border border-slate-200 rounded p-0.5 flex-shrink-0">
                    @endif
                </div>
            </div>
        </div>

        <!-- Panel Kirim WhatsApp (wa.me) -->
        <div class="no-print lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-5 shadow-2xs space-y-4">
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-sm font-extrabold text-[#134E5E]">💬 Kirim Struk ke WhatsApp (wa.me)</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Nomor WhatsApp diambil otomatis dari data konsumen (jika ada) atau dapat diisi manual sebelum mengirim.</p>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Nomor WhatsApp Tujuan (Opsional)</label>
                <input type="text" x-model="waPhone" placeholder="Contoh: 081234567890 (kosongkan untuk pilih kontak di WA)"
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Preview Isi Pesan Struk</label>
                <textarea rows="12" x-model="waText" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-[11px] font-mono bg-slate-50 leading-relaxed"></textarea>
            </div>

            <div class="flex flex-wrap gap-2">
                <a :href="waLink" target="_blank" rel="noopener"
                   class="flex-1 text-center py-2.5 px-4 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold transition">
                    💬 Kirim via wa.me
                </a>
                <button type="button" @click="copyText()" class="px-4 py-2.5 rounded-xl border border-slate-300 hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer">
                    <span x-text="copied ? '✓ Tersalin' : '📋 Salin Teks'"></span>
                </button>
            </div>
        </div>
    </div>
</body>
</html>
