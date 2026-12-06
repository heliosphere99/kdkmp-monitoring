@php
    $tabs = [
        'identitas' => 'Identitas & Medsos',
        'waktu' => 'Zona Waktu, Umur & Prefix',
        'wa' => 'Template Pesan WA',
        'logo' => '3 Slot Logo & Galeri',
        'akses' => 'Matriks Hak Akses',
        'peta' => 'Peta, Geofencing & Jam',
        'jadwal' => 'Jadwal Buka & Off Karyawan',
        'integrasi' => 'Telegram & SMTP',
        'sistem' => 'Sesi, Maintenance & Backup',
    ];
@endphp
@foreach($tabs as $k => $l)
    <a href="{{ route('pengaturan.index', ['tab' => $k]) }}"
       class="py-3 text-sm font-semibold border-b-2 transition whitespace-nowrap {{ ($tab ?? '') === $k ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-[#134E5E]' }}">
        {{ $l }}
    </a>
@endforeach

@if(auth()->user()?->isManager())
    <a href="{{ route('pengaturan.storage-telegram.index') }}"
       class="py-3 text-sm font-semibold border-b-2 transition whitespace-nowrap inline-flex items-center gap-1.5 {{ request()->routeIs('pengaturan.storage-telegram.*') ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-[#134E5E]' }}">
        <span>Cek Storage &amp; Telegram</span>
    </a>
    <a href="{{ route('pengaturan.update-app.index') }}"
       class="py-3 text-sm font-semibold border-b-2 transition whitespace-nowrap inline-flex items-center gap-1.5 {{ request()->routeIs('pengaturan.update-app.*') ? 'border-[#16A34A] text-[#134E5E]' : 'border-transparent text-slate-500 hover:text-[#134E5E]' }}">
        <span>Update App (.zip)</span>
    </a>
@endif
