@extends('layouts.app')
@section('title', 'Profil Akun Saya')

@section('content')
@php
    $tz = (string) kdkmp_setting('timezone', 'Asia/Jakarta');
    $currentAvatar = $user->avatar_url;
@endphp

<div
    class="space-y-5"
    x-data="{
        previewUrl: @js($currentAvatar),
        hasNewFile: false,
        fileName: '',
        removeAvatar: false,
        onPickFile(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            this.fileName = file.name;
            this.hasNewFile = true;
            this.removeAvatar = false;
            const reader = new FileReader();
            reader.onload = (e) => { this.previewUrl = e.target?.result || null; };
            reader.readAsDataURL(file);
        },
        clearPreview() {
            this.previewUrl = @js($currentAvatar);
            this.hasNewFile = false;
            this.fileName = '';
            if (this.$refs.avatarInput) this.$refs.avatarInput.value = '';
        }
    }"
>
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-[#134E5E] to-[#1a687c] rounded-2xl p-5 sm:p-6 text-white shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-4 min-w-0">
            <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl bg-white/15 border-2 border-white/30 overflow-hidden flex items-center justify-center text-2xl sm:text-3xl font-extrabold shrink-0">
                <template x-if="previewUrl && !removeAvatar">
                    <img :src="previewUrl" alt="{{ $user->name }}" class="w-full h-full object-cover">
                </template>
                <template x-if="!previewUrl || removeAvatar">
                    <span>{{ $user->initials }}</span>
                </template>
            </div>
            <div class="min-w-0">
                <div class="inline-flex flex-wrap items-center gap-2 mb-1">
                    <span class="px-2.5 py-0.5 rounded-full bg-white/15 text-[10px] font-bold tracking-wide uppercase">Profil Akun</span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $user->is_active ? 'bg-emerald-400/25 text-emerald-100 border border-emerald-300/30' : 'bg-rose-400/25 text-rose-100 border border-rose-300/30' }}">
                        {{ $user->is_active ? 'Akun Aktif' : 'Non-Aktif' }}
                    </span>
                </div>
                <h1 class="text-xl sm:text-2xl font-extrabold truncate">{{ $user->name }}</h1>
                <p class="text-xs sm:text-sm text-white/80 truncate">
                    {{ $user->role_jabatan }}
                    @if($employee?->no_pegawai)
                        &bull; No. Pegawai: <span class="font-mono font-bold">{{ $employee->no_pegawai }}</span>
                    @endif
                </p>
            </div>
        </div>

        <a href="{{ route('dashboard') }}" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-bold transition shrink-0">
            ← Kembali ke Beranda
        </a>
    </div>

    <div class="grid lg:grid-cols-3 gap-5 items-start">
        <!-- Kolom Utama: Form Edit Profil & Foto -->
        <div class="lg:col-span-2 space-y-5">
            <form action="{{ route('profil.update') }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 sm:p-6 space-y-5">
                @csrf
                @method('PUT')

                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-base font-extrabold text-[#134E5E]">Informasi Profil &amp; Foto Akun</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Perbarui nama tampilan, username, email, nomor WhatsApp (jika terhubung data SDM), dan foto profil Anda.</p>
                </div>

                <!-- Upload Foto Profil -->
                <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 flex flex-col sm:flex-row sm:items-center gap-4">
                    <div class="w-20 h-20 rounded-full bg-[#134E5E] text-white text-2xl font-extrabold overflow-hidden flex items-center justify-center border-2 border-white shadow-sm shrink-0">
                        <template x-if="previewUrl && !removeAvatar">
                            <img :src="previewUrl" alt="Preview Avatar" class="w-full h-full object-cover">
                        </template>
                        <template x-if="!previewUrl || removeAvatar">
                            <span>{{ $user->initials }}</span>
                        </template>
                    </div>
                    <div class="flex-1 min-w-0 space-y-2 text-xs">
                        <div>
                            <div class="font-bold text-slate-800">Foto Profil (Avatar)</div>
                            <p class="text-[11px] text-slate-500">Format JPG, JPEG, PNG, atau WEBP. Maksimal <strong>2 MB</strong>. Foto lama otomatis dihapus saat diganti.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white font-bold cursor-pointer transition">
                                <span>Pilih Foto Baru</span>
                                <input x-ref="avatarInput" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="hidden" @change="onPickFile($event)">
                            </label>
                            <button type="button" x-show="hasNewFile" x-cloak @click="clearPreview()" class="px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold cursor-pointer">
                                Batal Pilih
                            </button>
                            @if($currentAvatar)
                                <button
                                    type="button"
                                    @click="removeAvatar = !removeAvatar; if (removeAvatar) clearPreview();"
                                    class="px-3 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold cursor-pointer"
                                    x-text="removeAvatar ? 'Urungkan Hapus' : 'Hapus Foto'"
                                >Hapus Foto</button>
                            @endif
                        </div>
                        <input type="hidden" name="remove_avatar" :value="removeAvatar ? '1' : '0'">
                        <div x-show="fileName" x-cloak class="text-[11px] font-mono text-emerald-700 truncate" x-text="'File dipilih: ' + fileName"></div>
                        <div x-show="removeAvatar" x-cloak class="text-[11px] font-semibold text-rose-600">Foto profil akan dihapus saat tombol Simpan ditekan.</div>
                        @error('avatar')
                            <p class="text-[11px] font-semibold text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <!-- Field Editable -->
                <div class="grid sm:grid-cols-2 gap-4 text-xs">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nama Lengkap <span class="text-rose-500">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="150"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#134E5E] focus:outline-none">
                        @error('name') <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p> @enderror
                        @if($employee)
                            <p class="text-[10px] text-slate-500 mt-1">Tersinkron otomatis ke data SDM (<code>employees.nama_lengkap</code>).</p>
                        @endif
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Username</label>
                        <input type="text" name="username" value="{{ old('username', $user->username) }}" maxlength="60" placeholder="mis. budi_kasir"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-mono focus:border-[#134E5E] focus:outline-none">
                        @error('username') <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Email Akun <span class="text-rose-500">*</span></label>
                        <input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="150"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#134E5E] focus:outline-none">
                        @error('email') <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p> @enderror
                        @if($employee)
                            <p class="text-[10px] text-slate-500 mt-1">Tersinkron otomatis ke data SDM (<code>employees.email</code>).</p>
                        @endif
                    </div>

                    @if($employee)
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">No. HP / WhatsApp</label>
                            <input type="text" name="no_whatsapp" value="{{ old('no_whatsapp', $employee->no_whatsapp) }}" maxlength="30" placeholder="0812xxxxxxxx"
                                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-mono focus:border-[#134E5E] focus:outline-none">
                            @error('no_whatsapp') <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p> @enderror
                            <p class="text-[10px] text-slate-500 mt-1">Disimpan langsung pada data SDM (<code>employees.no_whatsapp</code>).</p>
                        </div>
                    @endif
                </div>

                <!-- Field Read-Only (Terkunci UI & Backend) -->
                <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="text-xs font-extrabold text-slate-700">Data Kepegawaian &amp; Kewenangan Sistem</div>
                        <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 text-[10px] font-bold">Read-Only</span>
                    </div>
                    <div class="grid sm:grid-cols-3 gap-3 text-xs">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Jabatan / Role Sistem</label>
                            <input type="text" value="{{ $user->role_jabatan }}" readonly tabindex="-1"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-100 text-slate-600 px-3 py-2 font-bold cursor-not-allowed">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-500 mb-1">No. Pegawai</label>
                            <input type="text" value="{{ $employee?->no_pegawai ?? '-' }}" readonly tabindex="-1"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-100 text-slate-600 px-3 py-2 font-mono font-bold cursor-not-allowed">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Status Akun</label>
                            <input type="text" value="{{ $user->is_active ? 'Aktif' : 'Non-Aktif' }}" readonly tabindex="-1"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-100 text-slate-600 px-3 py-2 font-bold cursor-not-allowed">
                        </div>
                    </div>
                    <p class="text-[10.5px] text-slate-500">Perubahan jabatan, nomor pegawai, atau status aktif akun hanya dapat dilakukan oleh Manajer melalui menu SDM.</p>
                </div>

                <div class="pt-1 flex flex-wrap items-center justify-end gap-2">
                    <button type="submit" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-xs font-extrabold shadow-xs transition cursor-pointer">
                        Simpan Perubahan Profil
                    </button>
                </div>
            </form>

            @if($currentAvatar)
                <form action="{{ route('profil.avatar.destroy') }}" method="POST" data-confirm="Hapus foto profil akun Anda secara permanen?" class="hidden" id="delete-avatar-direct-form">
                    @csrf
                    @method('DELETE')
                </form>
            @endif
        </div>

        <!-- Kolom Kanan: Ganti Password & Info Sesi -->
        <div class="space-y-5">
            <form action="{{ route('profil.password.update') }}" method="POST" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4 text-xs">
                @csrf
                @method('PUT')

                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-base font-extrabold text-[#134E5E]">Ganti Password</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Otomatis merotasi token <em>Ingat saya</em> di perangkat lain demi keamanan.</p>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Password Lama <span class="text-rose-500">*</span></label>
                    <input type="password" name="current_password" required autocomplete="current-password"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                    @error('current_password') <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Password Baru <span class="text-rose-500">*</span></label>
                    <input type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                    @error('password') <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Konfirmasi Password Baru <span class="text-rose-500">*</span></label>
                    <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-[#134E5E] focus:outline-none">
                </div>

                <button type="submit" class="w-full py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-extrabold transition cursor-pointer">
                    Perbarui Password
                </button>
            </form>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-2.5 text-xs">
                <h3 class="text-sm font-extrabold text-[#134E5E]">Informasi Aktivitas Akun</h3>
                <div class="space-y-1.5 text-[11px] text-slate-600">
                    <div class="flex justify-between gap-2">
                        <span>Login terakhir</span>
                        <strong class="text-slate-800">{{ $user->last_login_at ? $user->last_login_at->copy()->timezone($tz)->format('d/m/Y H:i').' WIB' : '-' }}</strong>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span>IP terakhir</span>
                        <strong class="font-mono text-slate-800">{{ $user->last_ip ?: '-' }}</strong>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span>Perangkat</span>
                        <strong class="text-slate-800 truncate max-w-[160px]" title="{{ $user->last_device }}">{{ $user->last_device ?: '-' }}</strong>
                    </div>
                    @if($employee?->nik_masked)
                        <div class="flex justify-between gap-2 pt-1.5 border-t border-slate-100">
                            <span>NIK (Masked)</span>
                            <strong class="font-mono text-slate-800">{{ $employee->nik_masked }}</strong>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
