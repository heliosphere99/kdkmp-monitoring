@extends('layouts.app')
@section('title', 'Profil, Tentang & Struktur')

@section('content')
@php
    $canCreate = kdkmp_can('portal', 'can_create');
    $canEdit = kdkmp_can('portal', 'can_edit');
    $canDelete = kdkmp_can('portal', 'can_delete');
@endphp

<div x-data="{
    structModalOpen: false,
    editMode: false,
    actionUrl: '{{ route('portal.about.structure.store') }}',
    form: { name: '', position: '', group_type: 'pengurus', sort_order: 1, is_active: true },
    openCreate(group = 'pengurus') {
        this.editMode = false;
        this.actionUrl = '{{ route('portal.about.structure.store') }}';
        this.form = { name: '', position: '', group_type: group, sort_order: 1, is_active: true };
        this.structModalOpen = true;
    },
    openEdit(item) {
        this.editMode = true;
        this.actionUrl = window.appUrl(`/portal/tentang-struktur/struktur/${item.id}`);
        this.form = {
            name: item.name || '',
            position: item.position || '',
            group_type: item.group_type || 'pengurus',
            sort_order: item.sort_order ?? 1,
            is_active: Boolean(item.is_active),
        };
        this.structModalOpen = true;
    }
}" class="space-y-5">
    @include('portal.admin._header', [
        'pageTitle' => 'Profil, Tentang & Struktur Koperasi',
        'pageSubtitle' => 'Atur sejarah koperasi, visi misi, saklar kelompok struktur (Pengawas/Pengurus/Karyawan SDM), serta daftar pengurus. NIB & NPWP tidak pernah ditampilkan ke publik.',
    ])

    <!-- Form Profil, Sejarah, Visi Misi & 3 Saklar Kelompok Struktur -->
    <form action="{{ route('portal.about.profile.save') }}" method="POST" id="form-portal-about-profile" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4 text-xs">
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100">
            <h2 class="text-sm font-extrabold text-[#134E5E]">Profil Koperasi, Visi &amp; Misi, serta Saklar Tampil Struktur</h2>
            <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold">Privasi Aman: NIB &amp; NPWP Disembunyikan dari Publik</span>
        </div>

        <div>
            <label class="block font-bold mb-1">Tagline / Slogan Koperasi (Beranda Publik)</label>
            <input type="text" name="portal_tagline" value="{{ old('portal_tagline', $settings['portal_tagline'] ?? '') }}"
                   placeholder="Melayani Warga & Mitra Koperasi dengan Transparan"
                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block font-bold mb-1">Profil &amp; Sejarah Singkat Koperasi (Tampil di /tentang)</label>
            <textarea id="kdkmp-about-ckeditor" name="portal_history_html" rows="8" class="w-full rounded-xl border border-slate-300 p-3 text-sm">{{ old('portal_history_html', $settings['portal_history_html'] ?? '') }}</textarea>
        </div>

        <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold mb-1">Visi Koperasi</label>
                <textarea name="portal_vision" rows="4" placeholder="Tuliskan visi resmi koperasi..." class="w-full rounded-xl border border-slate-300 p-3 text-xs">{{ old('portal_vision', $settings['portal_vision'] ?? '') }}</textarea>
            </div>
            <div>
                <label class="block font-bold mb-1">Misi Koperasi (Pisahkan tiap poin dengan baris baru / Enter — otomatis tampil bernomor rapi)</label>
                <textarea name="portal_mission" rows="5" placeholder="Menyediakan kebutuhan pokok sehari-hari...&#10;Berperan aktif sebagai mitra offtaker..." class="w-full rounded-xl border border-slate-300 p-3 text-xs">{{ old('portal_mission', $settings['portal_mission'] ?? '') }}</textarea>
            </div>
        </div>

        <!-- 3 Saklar Toggle On/Off Kelompok Struktur -->
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
            <div class="font-extrabold text-[#134E5E]">Saklar Tampil Kelompok Struktur di Halaman Publik (/tentang)</div>
            <div class="grid sm:grid-cols-3 gap-3">
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-white border border-slate-200 cursor-pointer font-bold">
                    <input type="checkbox" name="portal_show_pengawas" value="1" @checked(($settings['portal_show_pengawas'] ?? '1') === '1')>
                    <span>Tampilkan Kelompok Pengawas</span>
                </label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-white border border-slate-200 cursor-pointer font-bold">
                    <input type="checkbox" name="portal_show_pengurus" value="1" @checked(($settings['portal_show_pengurus'] ?? '1') === '1')>
                    <span>Tampilkan Kelompok Pengurus</span>
                </label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-white border border-slate-200 cursor-pointer font-bold">
                    <input type="checkbox" name="portal_show_karyawan" value="1" @checked(($settings['portal_show_karyawan'] ?? '1') === '1')>
                    <span>Tampilkan Kelompok Karyawan (SDM)</span>
                </label>
            </div>
        </div>

        @if($canEdit)
            <div class="flex justify-end">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer">
                    💾 Simpan Profil &amp; Pengaturan Struktur
                </button>
            </div>
        @endif
    </form>

    <!-- Daftar Pengawas & Pengurus (CRUD Manual) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-extrabold text-[#134E5E]">Struktur Pengawas &amp; Pengurus Koperasi</h2>
                <p class="text-[11px] text-slate-500">Ditampilkan dalam bentuk daftar rapi (tanpa bagan rumit). Foto opsional disimpan ke Telegram Cloud (&le; 1 MB).</p>
            </div>
            @if($canCreate)
                <div class="flex gap-2">
                    <button type="button" @click="openCreate('pengawas')" class="px-3.5 py-2 rounded-xl bg-amber-600 text-white text-xs font-bold cursor-pointer">+ Pengawas</button>
                    <button type="button" @click="openCreate('pengurus')" class="px-3.5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold cursor-pointer">+ Pengurus</button>
                </div>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-y border-slate-200 text-slate-600">
                        <th class="px-3 py-2 text-left w-16">Urut</th>
                        <th class="px-3 py-2 text-left w-28">Kelompok</th>
                        <th class="px-3 py-2 text-left">Nama &amp; Foto</th>
                        <th class="px-3 py-2 text-left">Jabatan</th>
                        <th class="px-3 py-2 text-center w-24">Status</th>
                        <th class="px-3 py-2 text-right w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($structures as $st)
                        <tr>
                            <td class="px-3 py-2 font-mono font-bold">#{{ $st->sort_order }}</td>
                            <td class="px-3 py-2">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $st->group_type === 'pengawas' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800' }}">
                                    {{ strtoupper($st->group_type) }}
                                </span>
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-2">
                                    @if($st->photo_file_id)
                                        <img src="{{ route('portal.media', $st->photo_file_id) }}" class="w-8 h-8 rounded-full object-cover border border-slate-200">
                                    @else
                                        <div class="w-8 h-8 rounded-full bg-slate-100 text-slate-700 font-bold flex items-center justify-center">{{ mb_strtoupper(mb_substr($st->name, 0, 1)) }}</div>
                                    @endif
                                    <span class="font-bold text-slate-900">{{ $st->name }}</span>
                                </div>
                            </td>
                            <td class="px-3 py-2 text-slate-700">{{ $st->position }}</td>
                            <td class="px-3 py-2 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $st->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                    {{ $st->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-3 py-2 text-right">
                                <div class="inline-flex items-center gap-1">
                                    @if($canEdit)
                                        <button type="button" @click="openEdit(@js($st))" class="w-7 h-7 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E] text-[#134E5E] hover:text-white inline-flex items-center justify-center cursor-pointer" title="Edit">
                                            <x-action-icon name="edit" />
                                        </button>
                                    @endif
                                    @if($canDelete)
                                        <form action="{{ route('portal.about.structure.destroy', $st) }}" method="POST" data-confirm="Hapus anggota struktur ini?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="w-7 h-7 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white inline-flex items-center justify-center cursor-pointer" title="Hapus">
                                                <x-action-icon name="delete" />
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Belum ada data Pengawas / Pengurus.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Kelompok Karyawan (Otomatis dari SDM / employees + Proxy Aman pas_foto) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-3">
        @if($canEdit)
            <form id="form-employee-portal-order" action="{{ route('portal.about.employee-order') }}" method="POST" class="hidden">
                @csrf
            </form>
        @endif
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="text-sm font-extrabold text-[#134E5E]">Kelompok Karyawan (Diambil Otomatis dari Data SDM / Pegawai Aktif)</h2>
                <p class="text-[11px] text-slate-500">Klik tombol status untuk memilih pegawai mana saja yang ditampilkan pada halaman publik <code>/tentang</code> (hanya Nama, Jabatan, &amp; Pas Foto melalui proxy aman; NIK &amp; KTP tetap rahasia). Atur nomor <strong>Urutan Publik</strong> (angka kecil tampil lebih dulu, khusus halaman publik saja).</p>
            </div>
            @if($canEdit && $employees->isNotEmpty())
                <button type="submit" form="form-employee-portal-order" class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shrink-0 cursor-pointer self-start sm:self-auto">
                    Simpan Urutan Publik
                </button>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-y border-slate-200 text-slate-600">
                        <th class="px-3 py-2 text-center w-28">Urutan Publik</th>
                        <th class="px-3 py-2 text-left">No Pegawai</th>
                        <th class="px-3 py-2 text-left">Nama Lengkap</th>
                        <th class="px-3 py-2 text-left">Jabatan</th>
                        <th class="px-3 py-2 text-center">Tampil di Portal Publik</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($employees as $emp)
                        <tr>
                            <td class="px-3 py-2 text-center">
                                @if($canEdit)
                                    <input
                                        type="number"
                                        form="form-employee-portal-order"
                                        name="orders[{{ $emp->id }}]"
                                        min="0"
                                        max="9999"
                                        value="{{ (int) ($emp->public_portal_sort_order ?? 0) }}"
                                        title="Urutan tampil di halaman publik /tentang (1, 2, 3...; 0 = otomatis di akhir)"
                                        class="w-20 rounded-lg border border-slate-300 px-2 py-1 text-center text-xs font-bold text-slate-800"
                                    >
                                @else
                                    <span class="font-mono font-bold text-slate-700">{{ (int) ($emp->public_portal_sort_order ?? 0) ?: '-' }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 font-mono text-slate-600">{{ $emp->no_pegawai }}</td>
                            <td class="px-3 py-2 font-bold text-slate-900">{{ $emp->nama_lengkap }}</td>
                            <td class="px-3 py-2 text-slate-700">{{ $emp->jabatan }}</td>
                            <td class="px-3 py-2 text-center">
                                @if($canEdit)
                                    <form action="{{ route('portal.about.employee-toggle', $emp) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-3 py-1 rounded-full text-[10px] font-extrabold cursor-pointer {{ $emp->show_on_public_portal ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-slate-200 text-slate-600 hover:bg-slate-300' }}">
                                            {{ $emp->show_on_public_portal ? '✓ TAMPIL DI PUBLIK' : '✗ DISEMBUNYIKAN' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="px-3 py-1 rounded-full text-[10px] font-extrabold {{ $emp->show_on_public_portal ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $emp->show_on_public_portal ? 'TAMPIL' : 'TERSEMBUNYI' }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada pegawai aktif di modul SDM.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Pengawas / Pengurus -->
    <div x-show="structModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 overflow-y-auto">
        <div @click.outside="structModalOpen = false" class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl space-y-4">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-[#134E5E]" x-text="editMode ? 'Edit Anggota Struktur' : 'Tambah Anggota Struktur'"></h3>
                <button type="button" @click="structModalOpen = false" class="w-7 h-7 rounded-lg bg-slate-100 text-xs font-bold cursor-pointer">✕</button>
            </div>
            <form :action="actionUrl" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <template x-if="editMode"><input type="hidden" name="_method" value="PUT"></template>
                <div>
                    <label class="block font-bold mb-1">Kelompok *</label>
                    <select name="group_type" x-model="form.group_type" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="pengawas">Pengawas</option>
                        <option value="pengurus">Pengurus</option>
                    </select>
                </div>
                <div><label class="block font-bold mb-1">Nama Lengkap *</label><input type="text" name="name" x-model="form.name" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Jabatan *</label><input type="text" name="position" x-model="form.position" required placeholder="Contoh: Ketua Pengurus / Ketua Pengawas" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="block font-bold mb-1">Urutan</label><input type="number" name="sort_order" x-model="form.sort_order" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                    <div class="flex items-end pb-2">
                        <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" x-model="form.is_active">
                            <span>Aktif Ditampilkan</span>
                        </label>
                    </div>
                </div>
                <div>
                    <label class="block font-bold mb-1">Foto Profil (Opsional, Rekomendasi 400 × 400 px / Rasio 1:1 Persegi, kompres &le; 1 MB ke Telegram Cloud)</label>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="w-full rounded-xl border border-slate-300 p-2 text-xs">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="structModalOpen = false" class="px-4 py-2 rounded-xl border border-slate-200 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#134E5E] text-white font-bold cursor-pointer">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.ckeditor.com/ckeditor5/41.4.2/super-build/ckeditor.js"></script>
<script>
document.addEventListener('DOMContentLoaded', async function () {
    const el = document.getElementById('kdkmp-about-ckeditor');
    const Creator = window.CKEDITOR?.ClassicEditor || window.ClassicEditor;
    if (!el || !Creator) return;
    try {
        const instance = await Creator.create(el, {
            toolbar: {
                items: ['undo', 'redo', '|', 'heading', '|', 'bold', 'italic', 'underline', '|', 'alignment', 'bulletedList', 'numberedList', 'link', 'insertTable', 'blockQuote', '|', 'sourceEditing'],
                shouldNotGroupWhenFull: true,
            },
            removePlugins: [
                'AIAssistant', 'CKBox', 'CKFinder', 'EasyImage', 'ExportPdf', 'ExportWord',
                'RealTimeCollaborativeComments', 'RealTimeCollaborativeTrackChanges', 'RealTimeCollaborativeRevisionHistory',
                'PresenceList', 'Comments', 'TrackChanges', 'TrackChangesData', 'RevisionHistory',
                'Pagination', 'WProofreader', 'MathType', 'SlashCommand', 'Template', 'DocumentOutline',
                'FormatPainter', 'TableOfContents', 'PasteFromOfficeEnhanced', 'CaseChange', 'MultiLevelList',
            ],
        });
        document.getElementById('form-portal-about-profile')?.addEventListener('submit', () => {
            el.value = instance.getData();
        });
    } catch (e) {}
});
</script>
@endpush
