<?php

use App\Services\AccessControlService;
use App\Services\DynamicConfigService;
use Carbon\Carbon;

if (! function_exists('rupiah')) {
    function rupiah(float|int|string|null $amount): string
    {
        return 'Rp '.number_format((float) ($amount ?? 0), 0, ',', '.');
    }
}

if (! function_exists('kdkmp_setting')) {
    function kdkmp_setting(string $key, mixed $default = null): mixed
    {
        return app(DynamicConfigService::class)->get($key, $default);
    }
}

if (! function_exists('kdkmp_logo')) {
    function kdkmp_logo(string $key = 'logo_utama'): ?string
    {
        return app(DynamicConfigService::class)->assetFromSetting($key);
    }
}

if (! function_exists('kdkmp_can')) {
    function kdkmp_can(string $moduleKey, string $ability = 'can_view'): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        return app(AccessControlService::class)->can($user, $moduleKey, $ability);
    }
}

if (! function_exists('kdkmp_tz_label')) {
    function kdkmp_tz_label(): string
    {
        return app(DynamicConfigService::class)->timezoneLabel();
    }
}

if (! function_exists('kdkmp_alamat_lengkap')) {
    function kdkmp_alamat_lengkap(): string
    {
        $parts = array_filter([
            kdkmp_setting('alamat_gerai'),
            kdkmp_setting('gerai_kelurahan_nama') ? 'Desa/Kel. '.kdkmp_setting('gerai_kelurahan_nama') : null,
            kdkmp_setting('gerai_kecamatan_nama') ? 'Kec. '.kdkmp_setting('gerai_kecamatan_nama') : null,
            kdkmp_setting('gerai_kabupaten_nama'),
            kdkmp_setting('gerai_provinsi_nama'),
        ]);

        return implode(', ', $parts);
    }
}

if (! function_exists('format_tanggal_id')) {
    function format_tanggal_id(mixed $date, bool $withTime = false): string
    {
        if (! $date) {
            return '-';
        }
        $c = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);
        $tz = kdkmp_setting('timezone', 'Asia/Jakarta');
        $c->setTimezone($tz);
        $bulan = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];
        $str = $c->day.' '.($bulan[$c->month] ?? $c->format('M')).' '.$c->year;
        if ($withTime) {
            $str .= ' '.$c->format('H:i').' '.kdkmp_tz_label();
        }
        return $str;
    }
}
