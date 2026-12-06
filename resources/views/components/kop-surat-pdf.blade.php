@php
    $kopIdentitas = $identitas ?? [];
    $kopLogos = $logos ?? [];
    $kopLayout = $layout ?? [];

    $logoSize = max(40, min(96, (int) ($kopLayout['logo_size'] ?? 60)));
    $accent = $kopLayout['accent_color'] ?? '#134E5E';
    $isCenter = ($kopLayout['alignment'] ?? 'center') === 'center';
    $borderStyle = $kopLayout['border_style'] ?? 'double';
    $logoKiriUri = $kopLogos['kiri_data_uri'] ?? ($logoKiri ?? null);
    $logoKananUri = ! array_key_exists('show_logo_kanan', $kopLayout) || ! empty($kopLayout['show_logo_kanan'])
        ? ($kopLogos['kanan_data_uri'] ?? ($logoKanan ?? null))
        : null;
    $textAlign = $isCenter ? 'center' : 'left';

    $kopHeaderText = $kopIdentitas['kop_header'] ?? ($kopHeader ?? kdkmp_setting('kop_surat_header'));
    $geraiNameText = $kopIdentitas['gerai_name'] ?? ($geraiName ?? kdkmp_setting('gerai_name'));
    $badanHukumText = $kopIdentitas['badan_hukum'] ?? kdkmp_setting('badan_hukum');
    $alamatText = $kopIdentitas['alamat_lengkap'] ?? ($alamat ?? kdkmp_alamat_lengkap());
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
        'solid' => "border-bottom: 2.5px solid {$accent}; padding-bottom: 8px; margin-bottom: 12px;",
        'modern' => "border-bottom: 2.5px solid {$accent}; padding-bottom: 6px; margin-bottom: 2px;",
        default => "border-bottom: 3.5px double {$accent}; padding-bottom: 8px; margin-bottom: 12px;",
    };
@endphp

<div style="{{ $borderCss }}">
    <table style="width:100%; border-collapse:collapse;">
        <tr>
            @if(!empty($logoKiriUri))
                <td style="width:{{ $logoSize + 12 }}px; vertical-align:middle; text-align:left;">
                    <img src="{{ $logoKiriUri }}" style="max-width:{{ $logoSize }}px; max-height:{{ $logoSize }}px; width:auto; height:auto;">
                </td>
            @endif
            <td style="text-align:{{ $textAlign }}; vertical-align:middle; padding:0 6px;">
                <div style="font-size:13px; font-weight:bold; color:{{ $accent }}; text-transform:uppercase; line-height:1.25;">
                    {{ $kopHeaderText ?: $geraiNameText }}
                </div>
                @if(!empty($geraiNameText) && strcasecmp((string) $geraiNameText, (string) $kopHeaderText) !== 0)
                    <div style="font-size:10px; font-weight:bold; color:#0f172a; margin-top:2px;">
                        {{ $geraiNameText }}
                    </div>
                @endif
                @if((!array_key_exists('show_badan_hukum', $kopLayout) || !empty($kopLayout['show_badan_hukum'])) && !empty($badanHukumText))
                    <div style="font-size:8.5px; font-weight:bold; color:#475569; margin-top:2px;">
                        Badan Hukum: {{ $badanHukumText }}
                    </div>
                @endif
                @if(!empty($alamatText))
                    <div style="font-size:8.5px; color:#334155; margin-top:2px;">
                        {{ $alamatText }}
                    </div>
                @endif
                @if(!empty($contactParts))
                    <div style="font-size:8px; color:#64748b; margin-top:2px;">
                        {{ implode('  •  ', $contactParts) }}
                    </div>
                @endif
            </td>
            @if(!empty($logoKananUri))
                <td style="width:{{ $logoSize + 12 }}px; vertical-align:middle; text-align:right;">
                    <img src="{{ $logoKananUri }}" style="max-width:{{ $logoSize }}px; max-height:{{ $logoSize }}px; width:auto; height:auto;">
                </td>
            @elseif($isCenter && !empty($logoKiriUri))
                <td style="width:{{ $logoSize + 12 }}px;"></td>
            @endif
        </tr>
    </table>
</div>
@if($borderStyle === 'modern')
    <div style="border-bottom: 1px solid #16A34A; margin-bottom: 12px;"></div>
@endif
