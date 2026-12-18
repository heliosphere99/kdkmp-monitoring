@php
    $waSalesTplJson = ($waSalesTemplates ?? collect())->map(fn ($t) => [
        'id' => $t->id,
        'kode' => $t->kode,
        'nama' => $t->nama,
        'kategori' => $t->kategori,
        'isi' => $t->isi_template,
    ])->values();
    $waGeraiCfg = [
        'gerai' => kdkmp_setting('gerai_name', 'KDKMP Desa Lawatan'),
        'alamat' => kdkmp_alamat_lengkap() ?: kdkmp_setting('alamat_gerai', '-'),
        'telepon' => kdkmp_setting('telepon_wa', '-'),
    ];
@endphp

<div
    x-data="waSalesReportModal()"
    @open-wa-sales-report.window="openModal($event.detail)"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[75] flex items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-xs overflow-y-auto"
>
    <div @click.outside="open = false" class="bg-white rounded-3xl shadow-2xl max-w-2xl w-full p-5 sm:p-6 my-6 max-h-[92vh] overflow-y-auto border border-slate-200 space-y-4">
        <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
            <div>
                <h3 class="font-extrabold text-base text-[#134E5E]">💬 Kirim Laporan Penjualan via WhatsApp</h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Format laporan mengikuti template di <strong>Master Pengaturan → Template Pesan WA</strong> (total jumlah transaksi, nominal, &amp; list barang).
                </p>
            </div>
            <button type="button" @click="open = false" class="text-slate-400 hover:text-slate-700 font-bold text-lg px-1 cursor-pointer">✕</button>
        </div>

        <div class="grid sm:grid-cols-2 gap-3 text-xs">
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Pilih Template Laporan WA</label>
                <select x-model="selectedId" @change="renderMessage()" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                    <template x-for="t in templates" :key="t.id">
                        <option :value="String(t.id)" x-text="`${t.nama} (${t.kategori})`"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">No. WhatsApp Tujuan <span class="font-normal text-slate-400">(Opsional)</span></label>
                <input type="text" x-model="phone" placeholder="Contoh: 081234567890 (kosong = pilih grup/kontak di WA)"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
            </div>
        </div>

        <!-- Ringkasan Cepat Angka Laporan -->
        <div class="grid grid-cols-3 gap-2 text-xs">
            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                <div class="text-[10px] text-slate-500">Jumlah Transaksi</div>
                <div class="font-extrabold text-slate-800 mt-0.5" x-text="`${payload.total_transaksi || 0} Nota`"></div>
            </div>
            <div class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200">
                <div class="text-[10px] text-emerald-700 font-semibold">Total Nominal</div>
                <div class="font-extrabold text-emerald-800 mt-0.5" x-text="payload.total_nominal || 'Rp 0'"></div>
            </div>
            <div class="p-2.5 rounded-xl bg-sky-50 border border-sky-200">
                <div class="text-[10px] text-sky-700 font-semibold">Item Terjual</div>
                <div class="font-extrabold text-sky-800 mt-0.5" x-text="payload.total_qty_terjual || '0 unit'"></div>
            </div>
        </div>

        <div>
            <div class="flex items-center justify-between mb-1">
                <label class="block text-[11px] font-bold text-slate-700">Live Preview Pesan WhatsApp (Dapat Diedit Sebelum Dikirim)</label>
                @if(kdkmp_can('pengaturan', 'can_view'))
                    <a href="{{ route('pengaturan.index', ['tab' => 'wa']) }}" class="text-[11px] font-bold text-[#134E5E] hover:underline">
                        Atur Format Template →
                    </a>
                @endif
            </div>
            <textarea x-model="messageText" rows="12" class="w-full rounded-2xl border border-emerald-200 bg-[#DCF8C6]/35 p-3.5 text-xs font-sans leading-relaxed"></textarea>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-100">
            <button type="button" @click="open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">
                Tutup
            </button>
            <button type="button" @click="copyMessage()" class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer">
                📋 Salin Teks
            </button>
            <button type="button" @click="sendToWa()" class="px-5 py-2 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer">
                💬 Kirim via wa.me
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
const KDKMP_WA_SALES_CFG = {
    templates: @js($waSalesTplJson),
    gerai: @js($waGeraiCfg),
};

document.addEventListener('alpine:init', () => {
    if (!window.Alpine) return;
    window.Alpine.data('waSalesReportModal', () => ({
        open: false,
        templates: KDKMP_WA_SALES_CFG.templates || [],
        selectedId: String((KDKMP_WA_SALES_CFG.templates || [])[0]?.id || ''),
        phone: '',
        payload: {},
        messageText: '',

        openModal(data) {
            this.payload = data || {};
            if (!this.selectedId && this.templates.length > 0) {
                this.selectedId = String(this.templates[0].id);
            }
            this.renderMessage();
            this.open = true;
        },

        renderMessage() {
            const tpl = this.templates.find(t => String(t.id) === String(this.selectedId)) || this.templates[0];
            if (!tpl) {
                this.messageText = `*LAPORAN PENJUALAN - ${KDKMP_WA_SALES_CFG.gerai.gerai}*\nTanggal: ${this.payload.tanggal || '-'}\nTotal Transaksi: ${this.payload.total_transaksi || 0} Nota\nTotal Nominal: ${this.payload.total_nominal || 'Rp 0'}\n\n*List Barang:*\n${this.payload.daftar_barang || '-'}`;
                return;
            }
            let txt = tpl.isi || '';
            const map = {
                '{NAMA_KDKMP}': KDKMP_WA_SALES_CFG.gerai.gerai || '-',
                '{ALAMAT_KDKMP}': KDKMP_WA_SALES_CFG.gerai.alamat || '-',
                '{TELEPON_WA}': KDKMP_WA_SALES_CFG.gerai.telepon || '-',
                '{NAMA_SHIFT}': this.payload.nama_shift || '-',
                '{PERIODE}': this.payload.periode || this.payload.tanggal || '-',
                '{TANGGAL}': this.payload.tanggal || '-',
                '{JAM_WIB}': this.payload.jam || '-',
                '{KASIR}': this.payload.kasir || '-',
                '{TOTAL_TRANSAKSI}': String(this.payload.total_transaksi ?? '0'),
                '{TOTAL_QTY_TERJUAL}': this.payload.total_qty_terjual || '0 unit',
                '{TOTAL_NOMINAL}': this.payload.total_nominal || 'Rp 0',
                '{TOTAL_TUNAI}': this.payload.total_tunai || 'Rp 0',
                '{TOTAL_NON_TUNAI}': this.payload.total_non_tunai || 'Rp 0',
                '{TOTAL_AGRINAS}': this.payload.total_agrinas || 'Rp 0',
                '{TOTAL_UMKM}': this.payload.total_umkm || 'Rp 0',
                '{TOTAL_KEUNTUNGAN}': this.payload.total_keuntungan || 'Rp 0',
                '{TUNAI_FISIK_LACI}': this.payload.tunai_fisik_laci || 'Rp 0',
                '{SELISIH_KAS}': this.payload.selisih_kas || 'Rp 0',
                '{RINCIAN_PEMBAYARAN}': this.payload.rincian_pembayaran || '-',
                '{NO_NOTA}': this.payload.no_nota || '-',
                '{PEMBELI}': this.payload.pembeli || 'Seluruh Konsumen Periode',
                '{METODE_BAYAR}': this.payload.metode_bayar || this.payload.rincian_pembayaran || '-',
                '{DAFTAR_BARANG}': this.payload.daftar_barang || '-',
                '{CATATAN}': this.payload.catatan || '-',
                '{NAMA_APLIKASI}': @js(kdkmp_setting('app_name', config('app.name', 'KDKMP Monitoring'))),
                '{VERSI_APLIKASI}': @js('v'.kdkmp_app_version()),
                '{APLIKASI_BRANDING}': @js(kdkmp_app_branding()),
            };
            Object.entries(map).forEach(([k, v]) => {
                txt = txt.split(k).join(String(v));
            });
            this.messageText = txt;
        },

        async copyMessage() {
            try {
                await navigator.clipboard.writeText(this.messageText || '');
                window.showToast?.('success', 'Laporan WhatsApp berhasil disalin!');
            } catch (e) {
                window.showToast?.('error', 'Gagal menyalin teks ke clipboard.');
            }
        },

        sendToWa() {
            let p = (this.phone || '').replace(/\D+/g, '');
            if (p.startsWith('0')) p = '62' + p.slice(1);
            const encoded = encodeURIComponent(this.messageText || '');
            const url = p ? `https://wa.me/${p}?text=${encoded}` : `https://wa.me/?text=${encoded}`;
            window.open(url, '_blank');
        }
    }));
});
</script>
@endpush
