            <!-- Section Terpadu: Buku Tamu & Kunjungan Operasional (Akses Publik di Home) -->
            <section class="bg-white/95 backdrop-blur-xs rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
                <!-- Header Section & Ringkasan KPI -->
                <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div>
                        <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full bg-[#0F4C5C]/10 text-[#0F4C5C] text-[10px] font-extrabold uppercase tracking-wider mb-1.5">
                            Buku Tamu Digital &bull; Wajib Login
                        </div>
                        <h2 class="text-lg sm:text-xl font-extrabold text-[#0F4C5C]">Buku Tamu &amp; Kunjungan Operasional</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Pencatatan kedatangan mitra, pendamping, instansi, dan tamu gerai lengkap dengan dokumentasi foto terkompresi.</p>
                        @guest
                            <p class="text-[11px] font-semibold text-amber-700 mt-1">Silakan login terlebih dahulu untuk mengisi Buku Tamu.</p>
                        @endguest
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @auth
                            <a href="{{ route('buku-tamu.print', array_filter(request()->except(['page', 'per_page']), fn($v) => $v !== null && $v !== '')) }}" target="_blank"
                               class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl border border-[#0F4C5C] text-[#0F4C5C] hover:bg-[#0F4C5C]/5 text-xs font-bold transition">
                                <span>🖨 Cetak / Export Rekap A4</span>
                            </a>
                            <button type="button" @click="createOpen = true"
                                    class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-[#16A34A] hover:bg-[#15803d] text-white text-xs font-extrabold shadow-xs transition cursor-pointer">
                                <span>+ Isi Buku Tamu</span>
                            </button>
                        @else
                            <a href="{{ route('login') }}"
                               class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-[#0F4C5C] hover:bg-[#0b3a47] text-white text-xs font-extrabold shadow-xs transition">
                                <span>Login untuk Isi Buku Tamu</span>
                            </a>
                        @endauth
                    </div>
                </div>

                <!-- Ringkasan Cepat + Filter Pencarian -->
                <div class="px-5 sm:px-6 py-4 bg-slate-50/70 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="flex flex-wrap gap-2.5 text-xs">
                        <div class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-2xs">
                            <span class="text-slate-500">Tamu Hari Ini:</span>
                            <strong class="text-[#0F4C5C] ml-1">{{ number_format($stats['today_count'] ?? 0) }}</strong>
                        </div>
                        <div class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-2xs">
                            <span class="text-slate-500">Tamu Bulan Ini:</span>
                            <strong class="text-[#0F4C5C] ml-1">{{ number_format($stats['month_count'] ?? 0) }}</strong>
                        </div>
                        <div class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-2xs">
                            <span class="text-slate-500">Total Dokumentasi:</span>
                            <strong class="text-[#16A34A] ml-1">{{ number_format($stats['total_photos'] ?? 0) }} foto</strong>
                        </div>
                    </div>

                    <form method="GET" action="{{ $guestbookSearchUrl ?? route('home') }}" class="flex flex-wrap items-center gap-2 text-xs">
                        <input type="text" name="q" value="{{ $filters['q'] ?? '' }}"
                               placeholder="Cari nama, instansi, tujuan..."
                               class="w-48 sm:w-56 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs focus:border-[#0F4C5C] focus:outline-none">
                        <input type="date" name="visit_date" value="{{ $filters['visit_date'] ?? '' }}"
                               class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs focus:border-[#0F4C5C] focus:outline-none">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0F4C5C] hover:bg-[#0b3a47] text-white font-bold cursor-pointer">
                            Cari
                        </button>
                        @if(!empty($filters['q']) || !empty($filters['visit_date']))
                            <a href="{{ $guestbookSearchUrl ?? route('home') }}" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-slate-600 font-semibold hover:bg-slate-50">
                                Reset
                            </a>
                        @endif
                    </form>
                </div>

                <!-- Tabel Rekap Kunjungan Terbaru -->
                <div class="overflow-x-auto">
                    <table class="w-full text-xs simkop-table">
                        <thead>
                            <tr>
                                <th class="px-4 py-3 text-center w-12">No</th>
                                <th class="px-4 py-3 text-left">Waktu (WIB)</th>
                                <th class="px-4 py-3 text-left">Nama &amp; Jabatan</th>
                                <th class="px-4 py-3 text-left">Instansi</th>
                                <th class="px-4 py-3 text-left">Tujuan Kunjungan</th>
                                <th class="px-4 py-3 text-left">Penerima</th>
                                <th class="px-4 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($guestBooks as $idx => $gb)
                                @php
                                    $rowNo = ($guestBooks->firstItem() ?? 1) + $idx;
                                    $photoUrls = collect((array) ($gb->photos ?? []))->map(function ($p) {
                                        if (! is_array($p)) return null;
                                        $fid = $p['file_id'] ?? ($p['telegram_file_id'] ?? null);
                                        if ($fid) {
                                            return ['url' => route('buku-tamu.foto', $fid), 'size' => (int) ($p['file_size'] ?? 0)];
                                        }
                                        if (! empty($p['local_path'])) {
                                            return ['url' => asset($p['local_path']), 'size' => (int) ($p['file_size'] ?? 0)];
                                        }
                                        return null;
                                    })->filter()->values()->all();

                                    $detailPayload = [
                                        'id' => $gb->id,
                                        'visit_date' => $gb->visit_date?->format('Y-m-d') ?? '',
                                        'visit_date_fmt' => $gb->visit_date?->format('d/m/Y') ?? '-',
                                        'visit_time' => substr((string) $gb->visit_time, 0, 5),
                                        'guest_name' => $gb->guest_name,
                                        'institution' => $gb->institution ?: '-',
                                        'raw_institution' => $gb->institution ?: '',
                                        'position' => $gb->position ?: '-',
                                        'raw_position' => $gb->position ?: '',
                                        'phone' => $gb->phone ?: '-',
                                        'raw_phone' => $gb->phone ?: '',
                                        'purpose' => $gb->purpose,
                                        'host_received_by' => $gb->host_received_by ?: '-',
                                        'raw_host' => $gb->host_received_by ?: '',
                                        'notes' => $gb->notes ?: '-',
                                        'raw_notes' => $gb->notes ?: '',
                                        'photos' => $photoUrls,
                                        'update_url' => route('buku-tamu.update', $gb),
                                    ];
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-4 py-3 text-center text-slate-400 font-semibold">{{ $rowNo }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-bold text-slate-800">{{ $gb->visit_date?->format('d/m/Y') }}</div>
                                        <div class="text-[11px] font-mono text-slate-500">{{ substr((string) $gb->visit_time, 0, 5) }} WIB</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-slate-800">{{ $gb->guest_name }}</div>
                                        @if($gb->position)
                                            <div class="text-[11px] text-slate-500">{{ $gb->position }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if($gb->institution)
                                            <span class="px-2.5 py-0.5 rounded-full bg-teal-50 border border-teal-200 text-[#0F4C5C] text-[11px] font-semibold">
                                                {{ $gb->institution }}
                                            </span>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-slate-600 max-w-xs">
                                        <div class="line-clamp-2">{{ $gb->purpose }}</div>
                                        @if(count($photoUrls) > 0)
                                            <span class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded bg-sky-50 text-sky-700 text-[10px] font-bold">
                                                📷 {{ count($photoUrls) }} foto
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-slate-700 font-medium whitespace-nowrap">{{ $gb->host_received_by ?: '-' }}</td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" @click="openDetail(@js($detailPayload))"
                                                    title="Lihat Detail Kunjungan" aria-label="Lihat Detail Kunjungan"
                                                    class="w-8 h-8 rounded-lg bg-[#0F4C5C]/10 hover:bg-[#0F4C5C]/20 text-[#0F4C5C] inline-flex items-center justify-center transition cursor-pointer">
                                                <x-action-icon name="detail" />
                                            </button>
                                            @auth
                                                <button type="button" @click="openEdit(@js($detailPayload))"
                                                        title="Edit Kunjungan" aria-label="Edit Kunjungan"
                                                        class="w-8 h-8 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-700 inline-flex items-center justify-center transition cursor-pointer">
                                                    <x-action-icon name="edit" />
                                                </button>
                                                <form action="{{ route('buku-tamu.destroy', $gb) }}" method="POST" class="inline"
                                                      data-confirm="Hapus catatan buku tamu atas nama {{ $gb->guest_name }} beserta seluruh fotonya di Telegram?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" title="Hapus Kunjungan" aria-label="Hapus Kunjungan"
                                                            class="w-8 h-8 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white inline-flex items-center justify-center transition cursor-pointer">
                                                        <x-action-icon name="delete" />
                                                    </button>
                                                </form>
                                            @endauth
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-10 text-center text-slate-400">
                                        @auth
                                            Belum ada data kunjungan tercatat. Klik tombol <strong>+ Isi Buku Tamu</strong> di atas untuk mencatat kunjungan baru.
                                        @else
                                            Belum ada data kunjungan tercatat. Silakan <strong>login terlebih dahulu</strong> untuk mengisi Buku Tamu.
                                        @endauth
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if(method_exists($guestBooks, 'links'))
                    <div class="px-5 py-3 border-t border-slate-100">
                        {{ $guestBooks->links('vendor.pagination.simkopdes') }}
                    </div>
                @endif
            </section>
