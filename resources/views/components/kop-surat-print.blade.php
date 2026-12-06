@php
    $kopIdentitas = $identitas ?? [];
    $kopLogos = $logos ?? [];
    $kopLayout = $layout ?? [];

    $logoSize = max(40, min(96, (int) ($kopLayout['logo_size'] ?? 64)));
    $accent = $kopLayout['accent_color'] ?? '#134E5E';
    $isCenter = ($kopLayout['alignment'] ?? 'center') === 'center';
    $borderStyle = $kopLayout['border_style'] ?? 'double';
    $logoKiriUrl = $kopLogos['kiri_url'] ?? (kdkmp_logo('logo_kop_kiri') ?: kdkmp_logo('logo_utama'));
    $logoKananUrl = ! array_key_exists('show_logo_kanan', $kopLayout) || ! empty($kopLayout['show_logo_kanan'])
        ? ($kopLogos['kanan_url'] ?? kdkmp_logo('logo_kop_kanan'))
        : null;

    $kopHeaderText = $kopIdentitas['kop_header'] ?? kdkmp_setting('kop_surat_header');
    $geraiNameText = $kopIdentitas['gerai_name'] ?? kdkmp_setting('gerai_name');
    $badanHukumText = $kopIdentitas['badan_hukum'] ?? kdkmp_setting('badan_hukum');
    $alamatText = $kopIdentitas['alamat_lengkap'] ?? kdkmp_alamat_lengkap();
    $teleponText = $kopIdentitas['telepon_wa'] ?? kdkmp_setting('telepon_wa');
    $emailText = $kopIdentitas['email'] ?? kdkmp_setting('smtp_from_email');
    $websiteText = $kopIdentitas['website'] ?? kdkmp_setting('social_website');

    $contactParts = [];
    if ((! array_key_exists('show_telepon', $kopLayout) || ! empty($kopLayout['show_telepon'])) && ! empty($teleponText)) {
        $contactParts[] = 'Telp/WA: ' . $teleponText;
    }
    if (! array_key_exists('show_website', $kopLayout) || ! empty($kopLayout['show_website'])) {
        if (! empty($emailText)) {
            $contactParts[] = 'Email: ' . $emailText;
        }
        if (! empty($websiteText)) {
            $contactParts[] = 'Web: ' . $websiteText;
        }
    }

    $borderCss = match ($borderStyle) {
        'solid' => "border-bottom: 3px solid {$accent}; padding-bottom: 10px; margin-bottom: 14px;",
        'modern' => "border-bottom: 3px solid {$accent}; padding-bottom: 8px; margin-bottom: 3px;",
        default => "border-bottom: 4px double {$accent}; padding-bottom: 10px; margin-bottom: 14px;",
    };
@endphp

<div style="{{ $borderCss }}">
    <div class="flex items-center gap-3.5">
        @if(!empty($logoKiriUrl))
            <div class="flex-shrink-0 flex items-center justify-center" style="width:{{ $logoSize }}px; height:{{ $logoSize }}px;">
                <img src="{{ $logoKiriUrl }}" alt="Logo Kiri" class="max-w-full max-h-full object-contain">
            </div>
        @endif

        <div class="flex-1 min-w-0 {{ $isCenter ? 'text-center' : 'text-left' }}">
            <div class="font-extrabold uppercase leading-snug text-[15px] tracking-wide" style="color:{{ $accent }};">
                {{ $kopHeaderText ?: $geraiNameText }}
            </div>
            @if(!empty($geraiNameText) && strcasecmp((string) $geraiNameText, (string) $kopHeaderText) !== 0)
                <div class="text-xs font-bold text-slate-900 mt-0.5">{{ $geraiNameText }}</div>
            @endif
            @if((!array_key_exists('show_badan_hukum', $kopLayout) || !empty($kopLayout['show_badan_hukum'])) && !empty($badanHukumText))
                <div class="text-[10.5px] font-semibold text-slate-600 mt-0.5">
                    Badan Hukum: {{ $badanHukumText }}
                </div>
            @endif
            @if(!empty($alamatText))
                <div class="text-[10.5px] text-slate-700 mt-0.5">{{ $alamatText }}</div>
            @endif
            @if(!empty($contactParts))
                <div class="text-[10px] text-slate-500 mt-0.5">{{ implode('  •  ', $contactParts) }}</div>
            @endif
        </div>

        @if(!empty($logoKananUrl))
            <div class="flex-shrink-0 flex items-center justify-center" style="width:{{ $logoSize }}px; height:{{ $logoSize }}px;">
                <img src="{{ $logoKananUrl }}" alt="Logo Kanan" class="max-w-full max-h-full object-contain">
            </div>
        @elseif($isCenter && !empty($logoKiriUrl))
            <div class="flex-shrink-0" style="width:{{ $logoSize }}px;"></div>
        @endif
    </div>
</div>
@if($borderStyle === 'modern')
    <div style="border-bottom: 1.5px solid #16A34A; margin-bottom: 14px;"></div>
@endif
