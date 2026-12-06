<?php

namespace App\Services;

/**
 * Generator barcode 1D standar Code 128B berbasis SVG (tanpa dependensi eksternal).
 */
class Barcode1DService
{
    /**
     * Pola lebar bar/spasi ISO/IEC 15417 Code 128 (indeks 0..106).
     */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    /**
     * Menghasilkan markup SVG barcode 1D (Code 128B) beserta teks human-readable di bawah garis.
     */
    public function toSvg(string $code, int $barHeight = 42, bool $showText = true): string
    {
        $clean = preg_replace('/[^\x20-\x7E]/', '', trim($code)) ?: 'KDKMP-000';
        $clean = substr($clean, 0, 40);

        // Start Code B = 104
        $values = [104];
        $checksum = 104;
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $val = ord($clean[$i]) - 32;
            $values[] = $val;
            $checksum += ($i + 1) * $val;
        }
        $values[] = $checksum % 103;
        $values[] = 106; // Stop

        $quiet = 8;
        $x = $quiet;
        $rects = '';

        foreach ($values as $v) {
            $pattern = self::PATTERNS[$v] ?? '';
            $pLen = strlen($pattern);
            for ($j = 0; $j < $pLen; $j++) {
                $w = (int) $pattern[$j];
                if ($j % 2 === 0) {
                    $rects .= "<rect x=\"{$x}\" y=\"2\" width=\"{$w}\" height=\"{$barHeight}\" fill=\"#0F172A\"/>";
                }
                $x += $w;
            }
        }

        $totalWidth = $x + $quiet;
        $textHeight = $showText ? 14 : 4;
        $totalHeight = $barHeight + $textHeight + 2;
        $escapedText = htmlspecialchars($clean, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $textEl = $showText
            ? '<text x="'.($totalWidth / 2).'" y="'.($barHeight + 13).'" text-anchor="middle" font-family="monospace" font-size="10" font-weight="700" fill="#0F172A">'.$escapedText.'</text>'
            : '';

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$totalWidth.' '.$totalHeight.'" width="100%" height="'.$totalHeight.'" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Barcode '.$escapedText.'">'
            .'<rect width="100%" height="100%" fill="#FFFFFF"/>'
            .$rects
            .$textEl
            .'</svg>';
    }

    /**
     * Menghasilkan data URI SVG untuk tag <img> agar aman di web preview dan cetak browser A4.
     */
    public function toSvgDataUri(string $code, int $barHeight = 42, bool $showText = true): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->toSvg($code, $barHeight, $showText));
    }
}
