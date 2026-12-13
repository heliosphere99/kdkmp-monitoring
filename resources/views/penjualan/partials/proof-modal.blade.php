@php
    $canUploadProof = kdkmp_can('penjualan', 'can_create');
    $canDeleteProof = auth()->user()?->isManager() || kdkmp_can('penjualan', 'can_delete');
@endphp

<div
    x-data="{
        open: false,
        loading: false,
        deletingId: null,
        errorMsg: '',
        sale: null,
        appSource: 'iPubers',
        refNumber: '',
        canUpload: @js($canUploadProof),
        canDelete: @js($canDeleteProof),

        openModal(salePayload) {
            this.sale = JSON.parse(JSON.stringify(salePayload || {}));
            this.appSource = this.sale.external_app_source || 'iPubers';
            this.refNumber = this.sale.external_ref_number || '';
            this.errorMsg = '';
            this.loading = false;
            this.deletingId = null;
            this.open = true;
            if (this.$refs.proofFileInput) this.$refs.proofFileInput.value = '';
        },
        closeModal() {
            if (this.loading) return;
            this.open = false;
        },
        remainingSlots() {
            return Math.max(0, 5 - (this.sale?.proof_count || 0));
        },
        async submitUpload() {
            if (!this.sale?.upload_url) return;
            const files = this.$refs.proofFileInput?.files || [];
            if (files.length === 0 && (this.sale?.proof_count || 0) === 0) {
                this.errorMsg = 'Pilih minimal 1 file foto atau PDF untuk diunggah.';
                return;
            }
            if (files.length > this.remainingSlots() && this.remainingSlots() >= 0 && files.length > 0) {
                this.errorMsg = `Maksimal 5 file per transaksi. Sisa kuota unggah: ${this.remainingSlots()} file.`;
                return;
            }

            this.loading = true;
            this.errorMsg = '';

            try {
                const fd = new FormData();
                fd.append('external_app_source', this.appSource);
                fd.append('external_ref_number', this.refNumber || '');
                for (let i = 0; i < files.length; i++) {
                    fd.append('proof_files[]', files[i]);
                }

                const res = await fetch(this.sale.upload_url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    },
                    body: fd
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.errorMsg = json.message || 'Gagal mengunggah bukti transaksi.';
                    return;
                }
                this.sale = json.sale;
                this.appSource = json.sale.external_app_source || this.appSource;
                this.refNumber = json.sale.external_ref_number || '';
                if (this.$refs.proofFileInput) this.$refs.proofFileInput.value = '';
                window.dispatchEvent(new CustomEvent('sale-proof-updated', { detail: json.sale }));
                window.showToast?.('success', json.message || 'Bukti tersimpan ke Telegram Cloud.');
            } catch (e) {
                this.errorMsg = 'Terjadi kesalahan jaringan saat mengunggah bukti.';
            } finally {
                this.loading = false;
            }
        },
        async removeFile(file) {
            if (!this.sale?.delete_base_url || !file?.id) return;
            let confirmed = true;
            if (window.Swal?.fire) {
                const res = await window.Swal.fire({
                    title: 'Hapus File Bukti Ini?',
                    text: `${file.original_name} akan dihapus dari arsip penjualan dan Telegram Cloud.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Hapus',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#64748b',
                });
                confirmed = !!res.isConfirmed;
            }
            if (!confirmed) return;

            this.deletingId = file.id;
            this.errorMsg = '';
            try {
                const res = await fetch(`${this.sale.delete_base_url}/${encodeURIComponent(file.id)}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    }
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    this.errorMsg = json.message || 'Gagal menghapus file bukti.';
                    return;
                }
                this.sale = json.sale;
                window.dispatchEvent(new CustomEvent('sale-proof-updated', { detail: json.sale }));
                window.showToast?.('success', json.message || 'File bukti berhasil dihapus.');
            } catch (e) {
                this.errorMsg = 'Gagal menghapus file karena kesalahan jaringan.';
            } finally {
                this.deletingId = null;
            }
        }
    }"
    x-on:open-sale-proof-modal.window="openModal($event.detail)"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-3 sm:p-5 overflow-y-auto"
>
    <div @click.away="closeModal()" class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-3xl max-h-[90vh] flex flex-col overflow-hidden">
        <!-- Header -->
        <div class="px-5 py-4 bg-gradient-to-r from-[#134E5E] to-[#1D6A7B] text-white flex items-center justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-sm sm:text-base font-extrabold">Arsip Bukti Transaksi Aplikasi Luar</h3>
                    <span class="px-2 py-0.5 rounded-full bg-white/15 text-[11px] font-bold font-mono" x-text="`${sale?.proof_count ?? 0}/5 File`"></span>
                </div>
                <p class="text-[11px] text-teal-100 mt-0.5 truncate">
                    Nota: <strong class="font-mono" x-text="sale?.no_nota || '-'"></strong>
                    &bull; Konsumen: <strong x-text="sale?.konsumen || '-'"></strong>
                    &bull; <span x-text="sale?.tanggal || '-'"></span>
                </p>
            </div>
            <button type="button" @click="closeModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center text-white text-sm font-bold cursor-pointer shrink-0">✕</button>
        </div>

        <div class="p-5 overflow-y-auto space-y-5 flex-1 text-xs">
            <template x-if="errorMsg">
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-semibold flex items-start gap-2">
                    <span>⚠️</span>
                    <span x-text="errorMsg"></span>
                </div>
            </template>

            <!-- Upload Form -->
            <template x-if="canUpload">
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Sumber Aplikasi Luar *</label>
                            <select x-model="appSource" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                                @foreach(\App\Models\Sale::EXTERNAL_APP_SOURCES as $src)
                                    <option value="{{ $src }}">{{ $src }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">No. Referensi / Struk Luar (Opsional)</label>
                            <input type="text" x-model="refNumber" placeholder="Contoh: IPB-2026-0091 / Ref Pertamina" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                        </div>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                            <label class="block text-[11px] font-bold text-slate-700">Unggah File Bukti (Foto / PDF)</label>
                            <span class="text-[11px] font-semibold" :class="remainingSlots() > 0 ? 'text-emerald-700' : 'text-amber-700'" x-text="`Sisa kuota: ${remainingSlots()} dari 5 file`"></span>
                        </div>
                        <input
                            type="file"
                            x-ref="proofFileInput"
                            multiple
                            accept=".jpg,.jpeg,.png,.webp,.pdf"
                            :disabled="loading || remainingSlots() <= 0"
                            class="w-full rounded-xl border border-dashed border-[#134E5E]/50 bg-white px-3 py-2 text-xs file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:bg-[#134E5E]/10 file:text-[#134E5E] file:font-bold disabled:opacity-50"
                        >
                        <p class="text-[11px] text-slate-500 mt-1">
                            Maks. 5 file (Foto otomatis dikompres ≤ 2 MB, PDF maks. 5 MB) — tersimpan aman di Telegram Cloud.
                        </p>
                    </div>

                    <div class="flex justify-end">
                        <button type="button" @click="submitUpload()" :disabled="loading"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] disabled:opacity-50 text-white text-xs font-bold shadow-xs cursor-pointer">
                            <span x-show="!loading">☁️ Simpan &amp; Arsipkan ke Telegram Cloud</span>
                            <span x-show="loading">Mengompres &amp; mengunggah ke Telegram...</span>
                        </button>
                    </div>
                </div>
            </template>

            <!-- Daftar File Terarsip -->
            <div class="space-y-2.5">
                <div class="flex items-center justify-between">
                    <h4 class="text-xs font-extrabold text-slate-800">Daftar File Bukti Tersimpan di Telegram Cloud</h4>
                    <span x-show="sale?.external_ref_number" class="text-[11px] font-mono text-slate-500" x-text="`Ref: ${sale?.external_ref_number}`"></span>
                </div>

                <div x-show="!sale?.proof_files || sale.proof_files.length === 0" class="py-8 text-center rounded-2xl border border-dashed border-slate-200 text-slate-400">
                    Belum ada file bukti terarsip untuk transaksi ini.
                </div>

                <div x-show="sale?.proof_files && sale.proof_files.length > 0" class="grid sm:grid-cols-2 gap-3">
                    <template x-for="file in (sale?.proof_files || [])" :key="file.id">
                        <div class="p-3 rounded-xl border border-slate-200 bg-white flex items-center gap-3">
                            <template x-if="file.type === 'image'">
                                <img :src="file.stream_url" :alt="file.original_name"
                                    @click="window.openLightbox?.(file.stream_url, `${sale.no_nota} - ${file.original_name}`)"
                                    class="w-14 h-14 rounded-lg object-cover border border-slate-200 shrink-0 cursor-zoom-in bg-slate-100">
                            </template>
                            <template x-if="file.type !== 'image'">
                                <div class="w-14 h-14 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 flex flex-col items-center justify-center shrink-0 font-extrabold text-[10px]">
                                    <span class="text-base leading-none">📄</span>
                                    <span>PDF</span>
                                </div>
                            </template>

                            <div class="min-w-0 flex-1">
                                <div class="font-bold text-slate-800 truncate" x-text="file.original_name"></div>
                                <div class="text-[10px] text-slate-500 mt-0.5">
                                    <span class="font-semibold text-[#134E5E]" x-text="file.file_size_fmt"></span>
                                    &bull; <span x-text="file.uploaded_at"></span>
                                </div>
                                <div class="text-[10px] text-slate-400 truncate" x-text="`Oleh: ${file.uploaded_by || '-'}`"></div>
                            </div>

                            <!-- Icon-only File Actions -->
                            <div class="flex items-center gap-1 shrink-0">
                                <a :href="file.stream_url" target="_blank" title="Pratinjau File" aria-label="Pratinjau File"
                                    class="w-8 h-8 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 inline-flex items-center justify-center transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                </a>
                                <a :href="file.download_url" title="Unduh File" aria-label="Unduh File"
                                    class="w-8 h-8 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 inline-flex items-center justify-center transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                </a>
                                <button type="button" x-show="canDelete" @click="removeFile(file)" :disabled="deletingId === file.id"
                                    title="Hapus File dari Arsip & Telegram" aria-label="Hapus File"
                                    class="w-8 h-8 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 inline-flex items-center justify-center transition cursor-pointer disabled:opacity-40">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-end">
            <button type="button" @click="closeModal()" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold cursor-pointer">Tutup</button>
        </div>
    </div>
</div>
