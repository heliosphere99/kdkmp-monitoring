<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instalasi Sistem - KDKMP Monitoring</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#F4F7F6] text-slate-800 py-8 px-4">
    <x-toast />

    <div class="max-w-3xl mx-auto">
        <div class="bg-gradient-to-r from-[#134E5E] to-[#0F3D4C] rounded-t-3xl p-6 sm:p-8 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <span class="px-3 py-1 rounded-full bg-white/15 text-xs font-semibold">Web Auto-Installer</span>
                    <h1 class="text-2xl font-extrabold mt-2">KDKMP Monitoring Desa Lawatan</h1>
                    <p class="text-sm text-emerald-100 mt-1">Wizard konfigurasi awal siap pakai (lokal & shared hosting cPanel)</p>
                </div>
                <div class="text-right hidden sm:block">
                    <div class="text-3xl font-extrabold">{{ $step }}/3</div>
                    <div class="text-xs text-white/75">Langkah Setup</div>
                </div>
            </div>

            <!-- Stepper -->
            <div class="grid grid-cols-3 gap-2 mt-6 text-xs font-semibold">
                <div class="px-3 py-2 rounded-xl {{ $step === 1 ? 'bg-white text-[#134E5E]' : ($step > 1 ? 'bg-emerald-500/30 text-white' : 'bg-white/10 text-white/70') }}">
                    1. Kesiapan Server
                </div>
                <div class="px-3 py-2 rounded-xl {{ $step === 2 ? 'bg-white text-[#134E5E]' : ($step > 2 ? 'bg-emerald-500/30 text-white' : 'bg-white/10 text-white/70') }}">
                    2. Database & Migrasi
                </div>
                <div class="px-3 py-2 rounded-xl {{ $step === 3 ? 'bg-white text-[#134E5E]' : 'bg-white/10 text-white/70' }}">
                    3. Akun Manajer Utama
                </div>
            </div>
        </div>

        <div class="bg-white rounded-b-3xl shadow-xl border border-slate-200/80 p-6 sm:p-8">
            @if($step === 1)
                <h2 class="text-lg font-bold text-slate-800">Langkah 1: Pengecekan Kesiapan Server</h2>
                <p class="text-sm text-slate-500 mt-1">Memastikan versi PHP, ekstensi wajib, dan izin tulis direktori siap digunakan.</p>

                <div class="mt-5 space-y-4">
                    <div class="p-4 rounded-2xl border {{ $checks['php_ok'] ? 'border-emerald-200 bg-emerald-50/50' : 'border-rose-200 bg-rose-50' }} flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-sm">Versi PHP Minimal 8.2+</div>
                            <div class="text-xs text-slate-500">Terdeteksi: PHP {{ $checks['php_version'] }}</div>
                        </div>
                        <span class="px-3 py-1 rounded-full text-xs font-bold {{ $checks['php_ok'] ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white' }}">
                            {{ $checks['php_ok'] ? 'OK' : 'GAGAL' }}
                        </span>
                    </div>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <div class="p-4 rounded-2xl border border-slate-200">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3">Ekstensi PHP</h3>
                            <div class="space-y-2 text-sm">
                                @foreach($checks['extensions'] as $ext)
                                    <div class="flex items-center justify-between">
                                        <span class="font-mono text-xs">{{ $ext['name'] }}</span>
                                        <span class="text-xs font-bold {{ $ext['ok'] ? 'text-emerald-600' : 'text-rose-600' }}">{{ $ext['ok'] ? '✓ Aktif' : '✕ Tidak Ada' }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="p-4 rounded-2xl border border-slate-200">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3">Izin Tulis Direktori</h3>
                            <div class="space-y-2 text-sm">
                                @foreach($checks['directories'] as $dir)
                                    <div class="flex items-center justify-between">
                                        <span class="font-mono text-xs">{{ $dir['name'] }}</span>
                                        <span class="text-xs font-bold {{ $dir['ok'] ? 'text-emerald-600' : 'text-rose-600' }}">{{ $dir['ok'] ? '✓ Writable' : '✕ Read-only' }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-6 flex justify-end">
                    @if($allPassed)
                        <a href="{{ route('install.index', ['step' => 2]) }}" class="px-6 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-sm font-semibold transition">
                            Lanjut ke Database →
                        </a>
                    @else
                        <span class="text-sm font-semibold text-rose-600">Perbaiki item yang gagal sebelum melanjutkan.</span>
                    @endif
                </div>

            @elseif($step === 2)
                <h2 class="text-lg font-bold text-slate-800">Langkah 2: Konfigurasi Database & Migrasi Otomatis</h2>
                <p class="text-sm text-slate-500 mt-1">Masukkan detail koneksi MySQL/MariaDB (atau SQLite untuk uji coba lokal), lalu sistem akan membuat tabel & mengisi data awal.</p>

                <form action="{{ route('install.database') }}" method="POST" class="mt-5 space-y-4" x-data="{ conn: '{{ old('db_connection', $envDb['connection']) }}' }">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Driver Database</label>
                        <select name="db_connection" x-model="conn" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-[#134E5E] focus:outline-none">
                            <option value="mysql">MySQL / MariaDB (Direkomendasikan untuk XAMPP & cPanel)</option>
                            <option value="sqlite">SQLite (File Lokal Cepat)</option>
                        </select>
                    </div>

                    <div x-show="conn === 'mysql'" class="grid sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Host Database</label>
                            <input type="text" name="db_host" value="{{ old('db_host', $envDb['host']) }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Port</label>
                            <input type="text" name="db_port" value="{{ old('db_port', $envDb['port']) }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Nama Database</label>
                            <input type="text" name="db_database" value="{{ old('db_database', $envDb['database']) }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Username Database</label>
                            <input type="text" name="db_username" value="{{ old('db_username', $envDb['username']) }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 mb-1">Password Database</label>
                            <input type="password" name="db_password" value="{{ old('db_password', $envDb['password']) }}" placeholder="(kosongkan jika tidak ada)" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                        </div>
                        <div class="sm:col-span-2 p-3 rounded-xl bg-amber-50 border border-amber-200">
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-amber-900 cursor-pointer">
                                <input type="checkbox" name="fresh_migrate" value="1" class="rounded border-amber-400 text-[#134E5E]">
                                <span>Reset / Timpa tabel lama jika database yang dipilih sudah terisi (<code>migrate:fresh</code>). Disarankan isi nama database baru (mis. <code>kdkmp_lawatan</code>) agar data lama tetap aman.</span>
                            </label>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">APP URL</label>
                        <input type="url" name="app_url" value="{{ old('app_url', url('/')) }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>

                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 grid sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2 text-xs font-bold text-[#134E5E]">
                            Konfigurasi Telegram Cloud Storage <span class="font-normal text-slate-500">(Opsional — dapat diatur belakangan di Master Pengaturan)</span>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">TELEGRAM_BOT_TOKEN</label>
                            <input type="text" name="telegram_bot_token" value="{{ old('telegram_bot_token') }}" placeholder="123456:AAH..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs font-mono bg-white">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">TELEGRAM_CHAT_ID</label>
                            <input type="text" name="telegram_chat_id" value="{{ old('telegram_chat_id') }}" placeholder="-100..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs font-mono bg-white">
                        </div>
                    </div>

                    <div class="pt-3 flex items-center justify-between">
                        <a href="{{ route('install.index', ['step' => 1]) }}" class="px-4 py-2.5 rounded-xl border border-slate-200 text-sm font-medium text-slate-700">← Kembali</a>
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-sm font-semibold transition">
                            Simpan, Migrasi & Seed →
                        </button>
                    </div>
                </form>

            @else
                <h2 class="text-lg font-bold text-slate-800">Langkah 3: Pembuatan Akun Manajer / Admin Utama</h2>
                <p class="text-sm text-slate-500 mt-1">Akun ini otomatis memiliki jabatan <strong>Manajer</strong> dengan hak akses penuh ke seluruh sistem. Setelah selesai, halaman <code>/install</code> akan dikunci otomatis.</p>

                <form action="{{ route('install.manager') }}" method="POST" class="mt-5 grid sm:grid-cols-2 gap-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Nama Lengkap *</label>
                        <input type="text" name="name" value="{{ old('name') }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Username *</label>
                        <input type="text" name="username" value="{{ old('username') }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Email *</label>
                        <input type="email" name="email" value="{{ old('email') }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">No. WhatsApp</label>
                        <input type="text" name="no_whatsapp" value="{{ old('no_whatsapp') }}" placeholder="08..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">No. Pegawai</label>
                        <input type="text" name="no_pegawai" value="{{ old('no_pegawai', 'KDKMP-001') }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">NIK (16 Digit - Opsional)</label>
                        <input type="text" name="nik" maxlength="16" value="{{ old('nik') }}" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Kata Sandi *</label>
                        <input type="password" name="password" required minlength="8" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Konfirmasi Kata Sandi *</label>
                        <input type="password" name="password_confirmation" required minlength="8" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    </div>

                    <div class="sm:col-span-2 pt-3 flex items-center justify-between">
                        <a href="{{ route('install.index', ['step' => 2]) }}" class="px-4 py-2.5 rounded-xl border border-slate-200 text-sm font-medium text-slate-700">← Kembali</a>
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#16A34A] hover:bg-emerald-700 text-white text-sm font-bold shadow-sm transition">
                            Selesaikan Instalasi & Kunci Sistem ✓
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</body>
</html>
