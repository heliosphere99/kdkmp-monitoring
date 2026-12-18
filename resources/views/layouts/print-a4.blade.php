@php
    $fontConfig = \App\Services\DynamicConfigService::resolveFontConfig(kdkmp_setting('google_font', 'Plus Jakarta Sans'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Preview Cetak A4') - {{ kdkmp_setting('app_name', 'KDKMP Monitoring') }}</title>
    @if(kdkmp_logo('logo_utama'))
        <link rel="icon" href="{{ kdkmp_logo('logo_utama') }}">
    @endif
    @if($fontConfig['is_google'] && $fontConfig['google_url'])
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="{{ $fontConfig['google_url'] }}" rel="stylesheet">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root { --kdkmp-font: {!! $fontConfig['stack'] !!}; }
        @page {
            @hasSection('a4_landscape')
            size: A4 landscape;
            @else
            size: A4 portrait;
            @endif
            margin: 10mm 12mm;
        }
        .a4-sheet {
            @hasSection('a4_landscape')
                width: 297mm;
                min-height: 210mm;
                padding: 12mm 14mm;
            @else
                width: 210mm;
                min-height: 297mm;
                padding: 14mm 16mm;
            @endif
            box-sizing: border-box;
        }
        @media print {
            html, body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .a4-stage {
                padding: 0 !important;
                margin: 0 !important;
                overflow: visible !important;
                background: #ffffff !important;
            }
            .a4-scaler {
                transform: none !important;
                width: 100% !important;
                height: auto !important;
                margin: 0 !important;
            }
            .a4-sheet {
                width: 100% !important;
                min-height: auto !important;
                padding: 0 !important;
                border: none !important;
                box-shadow: none !important;
                margin: 0 !important;
            }
            tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }
            thead {
                display: table-header-group;
            }
        }
    </style>
    @stack('styles')
</head>
<body
    class="bg-slate-200/80 text-slate-800 font-sans antialiased min-h-screen"
    x-data="{
        fitMode: 'fit',
        scale: 1,
        scaledHeight: null,
        showPhotos: true,
        updateScale() {
            const sheet = this.$refs.a4Sheet;
            if (!sheet) return;
            if (this.fitMode !== 'fit') {
                this.scale = 1;
                this.scaledHeight = null;
                return;
            }
            const avail = Math.max(280, window.innerWidth - 28);
            const targetPx = @hasSection('a4_landscape') 1122 @else 794 @endif; // ~297mm or ~210mm at 96dpi
            this.scale = Math.min(1, avail / targetPx);
            this.$nextTick(() => {
                this.scaledHeight = Math.ceil(sheet.offsetHeight * this.scale) + 'px';
            });
        },
        init() {
            this.$nextTick(() => this.updateScale());
            window.addEventListener('resize', () => this.updateScale());
        }
    }"
>
    <!-- Top Sticky Control Bar (Hidden when Printing) -->
    <div class="no-print sticky top-0 z-40 bg-white/95 backdrop-blur border-b border-slate-200 shadow-xs">
        <div class="max-w-6xl mx-auto px-3 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex items-center gap-2.5">
                <a href="@yield('back_url', route('laporan.index', ['tab' => 'sdm']))"
                   class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 transition">
                    ← Kembali
                </a>
                <div>
                    <div class="text-xs sm:text-sm font-extrabold text-[#134E5E]">@yield('doc_heading', 'Preview Cetak A4')</div>
                    <div class="text-[10px] sm:text-[11px] text-slate-500">Format standar A4 @hasSection('a4_landscape') Landscape @else Portrait @endif (Siap cetak PC, Tablet &amp; HP)</div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @yield('toolbar_extra')
                <button
                    type="button"
                    @click="fitMode = (fitMode === 'fit' ? 'full' : 'fit'); updateScale()"
                    class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer"
                >
                    <span x-text="fitMode === 'fit' ? '🔍 Ukuran Asli (100%)' : '📱 Fit Layar'"></span>
                </button>
                <button
                    type="button"
                    onclick="window.print()"
                    class="px-4 py-2 rounded-xl bg-[#134E5E] hover:bg-[#0F3D4C] text-white text-xs font-bold shadow-xs transition cursor-pointer"
                >
                    🖨️ Cetak / Simpan PDF (A4)
                </button>
            </div>
        </div>
    </div>

    <!-- A4 Stage -->
    <div class="a4-stage py-4 sm:py-8 px-3 overflow-x-auto">
        <div class="mx-auto flex justify-center" :style="fitMode === 'fit' && scale < 1 ? `height: ${scaledHeight}; overflow: hidden;` : ''">
            <div
                class="a4-scaler origin-top transition-transform duration-150"
                :style="fitMode === 'fit' && scale < 1 ? `transform: scale(${scale}); width: @hasSection('a4_landscape') 297mm @else 210mm @endif;` : ''"
            >
                <div x-ref="a4Sheet" class="a4-sheet bg-white shadow-xl border border-slate-300/70 rounded-xs mx-auto flex flex-col justify-between">
                    <div>
                        @yield('a4_content')
                    </div>

                    <div class="mt-8 pt-2.5 border-t border-slate-300 text-center text-[10px] text-slate-500 space-y-0.5">
                        @if((!isset($layout['show_footer']) || !empty($layout['show_footer'])) && !empty($identitas['kop_footer']))
                            <div>{{ $identitas['kop_footer'] }}</div>
                        @endif
                        <div class="text-[9.5px] text-slate-400">
                            Diterbitkan melalui <strong class="text-slate-600">{{ kdkmp_app_branding() }}</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @stack('scripts')
</body>
</html>
