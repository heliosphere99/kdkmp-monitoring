{{--
    Modal Tambah / Edit Rak (reusable).
    Buka dengan: $dispatch('open-rack-modal')            -> mode tambah
                 $dispatch('open-rack-modal', rackPayload) -> mode edit
    Variabel: $nextCode (string), $redirectTo (nullable string, contoh 'display')
--}}
@php
    $oldRackForm = ($errors->any() && old('form_type') === 'rack') ? [
        'id' => old('rack_edit_id'),
        'update_url' => old('rack_update_url'),
        'code' => old('code', ''),
        'name' => old('name', ''),
        'has_side_a' => (bool) old('has_side_a'),
        'has_side_b' => (bool) old('has_side_b'),
        'levels' => (int) old('levels', 4),
        'location_detail' => old('location_detail', ''),
        'is_active' => (bool) old('is_active', 1),
    ] : null;
@endphp
<div
    x-data="rackFormModal({
        storeUrl: @js(route('rak.store')),
        nextCode: @js($nextCode ?? ''),
        oldForm: @js($oldRackForm),
    })"
    @open-rack-modal.window="open($event.detail)"
    @keydown.escape.window="modalOpen && close()"
>
    <div
        x-show="modalOpen"
        x-cloak
        x-transition.opacity
        @click.self="close()"
        class="fixed inset-0 z-[70] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/55 backdrop-blur-xs"
    >
        <div class="bg-white w-full sm:max-w-2xl rounded-t-3xl sm:rounded-2xl shadow-2xl border border-slate-200 max-h-[94vh] overflow-y-auto">
            <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3 sticky top-0 bg-white z-10">
                <div>
                    <h3 class="text-base font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit Rak ' + form.code : 'Tambah Rak Baru'"></h3>
                    <p class="text-[11px] text-slate-500">Isi nama, pilih sisi yang dipakai, atur jumlah tingkat. Foto opsional.</p>
                </div>
                <button type="button" @click="close()" class="w-8 h-8 rounded-full hover:bg-slate-100 text-slate-500 font-bold">✕</button>
            </div>

            <form :action="formAction" method="POST" class="p-5 space-y-5">
                @csrf
                <input type="hidden" name="form_type" value="rack">
                <template x-if="editMode">
                    <div>
                        <input type="hidden" name="_method" value="PUT">
                        <input type="hidden" name="rack_edit_id" :value="form.id">
                        <input type="hidden" name="rack_update_url" :value="formAction">
                    </div>
                </template>
                @if(!empty($redirectTo))
                    <input type="hidden" name="redirect_to" value="{{ $redirectTo }}">
                @endif

                <!-- Langkah 1: Identitas -->
                <section class="space-y-3">
                    <div class="flex items-center gap-2 text-xs font-extrabold text-slate-700">
                        <span class="w-5 h-5 rounded-full bg-[#134E5E] text-white text-[10px] flex items-center justify-center">1</span>
                        Identitas Rak
                    </div>
                    <div class="grid sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Nama Rak <span class="text-rose-500">*</span></label>
                            <input type="text" name="name" x-model="form.name" x-ref="nameInput" required maxlength="120"
                                placeholder="Contoh: Gondola Tengah 1"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-[#134E5E] focus:ring-2 focus:ring-[#134E5E]/15">
                            <div class="flex flex-wrap gap-1.5 mt-1.5" x-show="!editMode">
                                <template x-for="s in nameSuggestions" :key="s">
                                    <button type="button" @click="form.name = s" class="px-2 py-0.5 rounded-full bg-slate-100 hover:bg-[#134E5E]/10 text-[10px] font-semibold text-slate-600" x-text="s"></button>
                                </template>
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Kode Rak</label>
                            <input type="text" name="code" x-model="form.code" :required="editMode" maxlength="32"
                                :placeholder="'Otomatis: ' + nextCode"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm font-mono uppercase focus:border-[#134E5E]">
                            <span class="text-[10px] text-slate-400" x-show="!editMode">Kosongkan = otomatis</span>
                        </div>
                    </div>
                </section>

                <!-- Langkah 2: Sisi -->
                <section class="space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-xs font-extrabold text-slate-700">
                            <span class="w-5 h-5 rounded-full bg-[#134E5E] text-white text-[10px] flex items-center justify-center">2</span>
                            Sisi Rak <span class="text-rose-500">*</span>
                        </div>
                        <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full"
                            :class="sidesCount() === 0 ? 'bg-rose-100 text-rose-700' : (sidesCount() === 2 ? 'bg-indigo-100 text-indigo-700' : 'bg-emerald-100 text-emerald-700')"
                            x-text="sidesCount() === 0 ? 'Pilih minimal 1 sisi' : sidesCount() + ' Sisi'"></span>
                    </div>
                    <input type="hidden" name="has_side_a" :value="form.has_side_a ? 1 : 0">
                    <input type="hidden" name="has_side_b" :value="form.has_side_b ? 1 : 0">
                    <div class="grid grid-cols-2 gap-2.5">
                        <button type="button" @click="form.has_side_a = !form.has_side_a"
                            class="relative text-left p-3 rounded-xl border-2 transition"
                            :class="form.has_side_a ? 'border-emerald-500 bg-emerald-50' : 'border-slate-200 hover:border-slate-300'">
                            <span class="absolute top-2 right-2 w-5 h-5 rounded-md border-2 flex items-center justify-center text-[11px] font-black"
                                :class="form.has_side_a ? 'bg-emerald-500 border-emerald-500 text-white' : 'border-slate-300 text-transparent'">✓</span>
                            <div class="text-sm font-extrabold text-slate-800">Sisi A</div>
                            <div class="text-[10px] text-slate-500">Sisi depan / menghadap pintu</div>
                        </button>
                        <button type="button" @click="form.has_side_b = !form.has_side_b"
                            class="relative text-left p-3 rounded-xl border-2 transition"
                            :class="form.has_side_b ? 'border-indigo-500 bg-indigo-50' : 'border-slate-200 hover:border-slate-300'">
                            <span class="absolute top-2 right-2 w-5 h-5 rounded-md border-2 flex items-center justify-center text-[11px] font-black"
                                :class="form.has_side_b ? 'bg-indigo-500 border-indigo-500 text-white' : 'border-slate-300 text-transparent'">✓</span>
                            <div class="text-sm font-extrabold text-slate-800">Sisi B</div>
                            <div class="text-[10px] text-slate-500">Sisi belakang (gondola tengah)</div>
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-1.5 text-[10px]">
                        <span class="text-slate-400 font-semibold py-0.5">Cepat:</span>
                        <button type="button" @click="form.has_side_a = true; form.has_side_b = false" class="px-2 py-0.5 rounded-full border border-slate-200 hover:bg-slate-50 font-semibold text-slate-600">Rak Dinding / Apotek (1 sisi)</button>
                        <button type="button" @click="form.has_side_a = true; form.has_side_b = true" class="px-2 py-0.5 rounded-full border border-slate-200 hover:bg-slate-50 font-semibold text-slate-600">Gondola Tengah (2 sisi)</button>
                    </div>
                </section>

                <!-- Langkah 3: Tingkat + Preview -->
                <section class="space-y-2.5">
                    <div class="flex items-center gap-2 text-xs font-extrabold text-slate-700">
                        <span class="w-5 h-5 rounded-full bg-[#134E5E] text-white text-[10px] flex items-center justify-center">3</span>
                        Jumlah Tingkat <span class="text-rose-500">*</span>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4 items-center">
                        <div>
                            <div class="inline-flex items-center rounded-xl border border-slate-300 overflow-hidden">
                                <button type="button" @click="form.levels = Math.max(1, Number(form.levels) - 1)" class="w-10 h-10 text-lg font-bold text-slate-600 hover:bg-slate-100">−</button>
                                <input type="number" name="levels" min="1" max="10" required x-model.number="form.levels"
                                    class="w-14 h-10 text-center text-base font-extrabold border-x border-slate-300 focus:outline-none">
                                <button type="button" @click="form.levels = Math.min(10, Number(form.levels) + 1)" class="w-10 h-10 text-lg font-bold text-slate-600 hover:bg-slate-100">+</button>
                            </div>
                            <div class="text-[10px] text-slate-400 mt-1">Tingkat 1 = paling bawah. Maks. 10 tingkat.</div>
                            <label class="inline-flex items-center gap-2 text-xs font-bold cursor-pointer mt-3">
                                <input type="hidden" name="is_active" :value="form.is_active ? 1 : 0">
                                <input type="checkbox" x-model="form.is_active" class="rounded text-[#134E5E]">
                                <span>Rak aktif dipakai display</span>
                            </label>
                        </div>
                        <!-- Preview Visual Rak -->
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                            <div class="text-[10px] font-bold text-slate-500 mb-1.5 text-center">Pratinjau Rak</div>
                            <div class="flex justify-center gap-2">
                                <template x-for="side in ['A','B']" :key="side">
                                    <div x-show="side === 'A' ? form.has_side_a : form.has_side_b" class="w-20">
                                        <div class="text-[9px] font-black text-center mb-0.5" :class="side === 'A' ? 'text-emerald-700' : 'text-indigo-700'" x-text="'Sisi ' + side"></div>
                                        <div class="border-x-2 border-t-2 border-slate-400 rounded-t-md">
                                            <template x-for="lvl in levelsDesc()" :key="side + lvl">
                                                <div class="h-4 border-b-2 border-slate-400 text-[8px] font-bold text-slate-400 flex items-center justify-center" x-text="'T' + lvl"></div>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                                <div x-show="sidesCount() === 0" class="text-[10px] text-rose-500 py-4">Belum ada sisi</div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Langkah 4: Lokasi & Foto -->
                <section class="space-y-3">
                    <div class="flex items-center gap-2 text-xs font-extrabold text-slate-700">
                        <span class="w-5 h-5 rounded-full bg-slate-400 text-white text-[10px] flex items-center justify-center">4</span>
                        Lokasi &amp; Foto <span class="text-[10px] font-semibold text-slate-400">(opsional)</span>
                    </div>
                    <textarea name="location_detail" rows="2" x-model="form.location_detail" maxlength="500"
                        placeholder="Contoh: Lorong tengah deretan kedua dari pintu masuk"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E]"></textarea>
                    <template x-if="uploaderKey">
                        <div>
                            <x-photo-uploader
                                name="photo_items"
                                :max-files="1"
                                initial-expr="form.photoItems"
                                label="Foto Rak (disimpan di hosting lokal)"
                                hint="Preview & putar ↺ 90° / ↻ 90° sebelum simpan."
                            />
                        </div>
                    </template>
                </section>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2 sticky bottom-0 bg-white pb-1">
                    <button type="button" @click="close()" class="px-4 py-2.5 rounded-xl border border-slate-300 text-slate-600 text-xs font-bold hover:bg-slate-50">Batal</button>
                    <button type="submit" :disabled="sidesCount() === 0 || !form.name.trim()"
                        class="px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold shadow-xs"
                        x-text="editMode ? 'Simpan Perubahan' : 'Simpan Rak'"></button>
                </div>
            </form>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
function rackFormModal(config) {
    const blank = () => ({
        id: null, code: '', name: '', has_side_a: true, has_side_b: false,
        levels: 4, location_detail: '', is_active: true, photoItems: [],
    });
    return {
        storeUrl: config.storeUrl,
        nextCode: config.nextCode,
        modalOpen: false,
        editMode: false,
        formAction: config.storeUrl,
        uploaderKey: 0,
        form: blank(),
        nameSuggestions: ['Gondola Tengah 1', 'Rak Sembako Dinding', 'Rak Apotek / Obat', 'Rak Minuman', 'Rak Kasir Depan'],
        init() {
            const old = config.oldForm;
            if (old) {
                this.$nextTick(() => {
                    if (old.id && old.update_url) {
                        this.open(old);
                    } else {
                        this.open(null);
                        this.$nextTick(() => Object.assign(this.form, {
                            code: old.code || '', name: old.name || '',
                            has_side_a: !!old.has_side_a, has_side_b: !!old.has_side_b,
                            levels: Number(old.levels || 4), location_detail: old.location_detail || '',
                            is_active: !!old.is_active,
                        }));
                    }
                });
            }
        },
        open(rack) {
            const isEdit = rack && typeof rack === 'object' && rack.id;
            this.editMode = !!isEdit;
            if (isEdit) {
                this.formAction = rack.update_url;
                this.form = {
                    id: rack.id,
                    code: rack.code || '',
                    name: rack.name || '',
                    has_side_a: !!rack.has_side_a,
                    has_side_b: !!rack.has_side_b,
                    levels: Number(rack.levels || 1),
                    location_detail: rack.location_detail || '',
                    is_active: rack.is_active === undefined ? true : !!rack.is_active,
                    photoItems: rack.photo_path ? [{ local_path: rack.photo_path, name: rack.code }] : [],
                };
            } else {
                this.formAction = this.storeUrl;
                this.form = blank();
            }
            // Re-render uploader agar foto awal sesuai rak yang diedit
            this.uploaderKey = 0;
            this.$nextTick(() => {
                this.uploaderKey = Date.now();
                this.modalOpen = true;
                this.$nextTick(() => this.$refs.nameInput?.focus());
            });
        },
        close() {
            this.modalOpen = false;
        },
        sidesCount() {
            return (this.form.has_side_a ? 1 : 0) + (this.form.has_side_b ? 1 : 0);
        },
        levelsDesc() {
            const n = Math.min(10, Math.max(1, Number(this.form.levels) || 1));
            return Array.from({ length: n }, (_, i) => n - i);
        },
    };
}
</script>
@endpush
@endonce
