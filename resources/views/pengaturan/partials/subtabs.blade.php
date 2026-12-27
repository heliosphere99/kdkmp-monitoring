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
    @php $isActiveTab = ($tab ?? '') === $k; @endphp
    <a href="{{ route('pengaturan.index', ['tab' => $k]) }}"
       @if($isActiveTab) aria-current="page" data-active-tab="true" @endif
       class="py-3 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 {{ $isActiveTab ? 'border-[#16A34A] text-[#134E5E] font-bold' : 'border-transparent text-slate-500 hover:text-[#134E5E]' }}">
        {{ $l }}
    </a>
@endforeach

@if(auth()->user()?->isManager())
    @php
        $isGeminiTab = request()->routeIs('pengaturan.gemini-ai.*');
        $isStorageTab = request()->routeIs('pengaturan.storage-telegram.*');
        $isUpdateTab = request()->routeIs('pengaturan.update-app.*');
        $isResetTab = request()->routeIs('pengaturan.reset-data.*');
    @endphp
    <a href="{{ route('pengaturan.index', ['tab' => 'keamanan']) }}"
       @if(($tab ?? '') === 'keamanan') aria-current="page" data-active-tab="true" @endif
       class="py-3 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 inline-flex items-center gap-1.5 {{ ($tab ?? '') === 'keamanan' ? 'border-[#16A34A] text-[#134E5E] font-bold' : 'border-transparent text-slate-500 hover:text-[#134E5E]' }}">
        <span>Keamanan &amp; Anti-Bot</span>
    </a>
    <a href="{{ route('pengaturan.gemini-ai.index') }}"
       @if($isGeminiTab) aria-current="page" data-active-tab="true" @endif
       class="py-3 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 inline-flex items-center gap-1.5 {{ $isGeminiTab ? 'border-[#16A34A] text-[#134E5E] font-bold' : 'border-transparent text-slate-500 hover:text-[#134E5E]' }}">
        <span>Integrasi AI (Gemini)</span>
    </a>
    <a href="{{ route('pengaturan.storage-telegram.index') }}"
       @if($isStorageTab) aria-current="page" data-active-tab="true" @endif
       class="py-3 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 inline-flex items-center gap-1.5 {{ $isStorageTab ? 'border-[#16A34A] text-[#134E5E] font-bold' : 'border-transparent text-slate-500 hover:text-[#134E5E]' }}">
        <span>Cek Storage &amp; Telegram</span>
    </a>
    <a href="{{ route('pengaturan.update-app.index') }}"
       @if($isUpdateTab) aria-current="page" data-active-tab="true" @endif
       class="py-3 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 inline-flex items-center gap-1.5 {{ $isUpdateTab ? 'border-[#16A34A] text-[#134E5E] font-bold' : 'border-transparent text-slate-500 hover:text-[#134E5E]' }}">
        <span>Update App (.zip)</span>
    </a>
    <a href="{{ route('pengaturan.reset-data.index') }}"
       @if($isResetTab) aria-current="page" data-active-tab="true" @endif
       class="py-3 text-sm font-semibold border-b-2 transition whitespace-nowrap shrink-0 inline-flex items-center gap-1.5 {{ $isResetTab ? 'border-red-600 text-red-700 font-bold' : 'border-transparent text-rose-600 hover:text-red-700' }}">
        <span>Reset Data</span>
    </a>
@endif
