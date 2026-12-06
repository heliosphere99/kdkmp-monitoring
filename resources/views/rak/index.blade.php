@extends('layouts.app')

@section('title', 'Manajemen Master Rak')

@section('content')
<div x-data class="space-y-5">
    <!-- Header -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-emerald-50 text-[#134E5E] text-[11px] font-bold mb-1.5">
                <span class="w-2 h-2 rounded-full bg-[#16A34A]"></span>
                Stock Opname Helper
            </div>
            <h1 class="text-xl font-extrabold text-[#134E5E]">Manajemen Master Rak</h1>
            <p class="text-xs text-slate-500 mt-0.5">Kelola daftar rak gondola / dinding, sisi aktif (1 sisi atau 2 sisi), jumlah tingkatan, detail lokasi, serta foto rak lokal.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('rak.display.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-[#134E5E] text-[#134E5E] hover:bg-[#134E5E]/5 text-xs font-bold transition">
                <span>📋 Susunan Barang Display &amp; SO</span>
            </a>
            @if(kdkmp_can('rak', 'can_create'))
                <button type="button" @click="$dispatch('open-rack-modal')" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#134E5E] hover:bg-[#0f3d4c] text-white text-xs font-bold shadow-xs transition">
                    <span>+ Tambah Rak</span>
                </button>
            @endif
        </div>
    </div>

    <!-- Filter & Search -->
    <form method="GET" action="{{ route('rak.index') }}" class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-5">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Kode / Nama Rak / Lokasi</label>
                <input type="text" name="q" value="{{ $q }}" placeholder="Ketik RAK-01, Gondola, Sembako..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-[#134E5E] focus:ring-0">
            </div>
            <div class="md:col-span-3">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Urutkan Berdasarkan</label>
                <select name="sort" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white">
                    <option value="code" @selected($sort === 'code')>Kode Rak</option>
                    <option value="name" @selected($sort === 'name')>Nama Rak</option>
                    <option value="levels" @selected($sort === 'levels')>Jumlah Tingkatan</option>
                    <option value="items_count" @selected($sort === 'items_count')>Jumlah Barang Display</option>
                    <option value="created_at" @selected($sort === 'created_at')>Tanggal Dibuat</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Arah</label>
                <select name="dir" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white">
                    <option value="asc" @selected($dir === 'asc')>A - Z / Kecil - Besar</option>
                    <option value="desc" @selected($dir === 'desc')>Z - A / Besar - Kecil</option>
                </select>
            </div>
            <div class="md:col-span-2 flex gap-2">
                <button type="submit" class="flex-1 px-3.5 py-2 rounded-xl bg-[#134E5E] text-white text-xs font-bold">Filter</button>
                <a href="{{ route('rak.index') }}" class="px-3 py-2 rounded-xl border border-slate-300 text-slate-600 text-xs font-bold hover:bg-slate-50">Reset</a>
            </div>
        </div>
    </form>

    <!-- Table Master Rak -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3 text-center w-12">No</th>
                        <th class="px-4 py-3 w-20">Foto Rak</th>
                        <th class="px-4 py-3">Kode &amp; Nama Rak</th>
                        <th class="px-4 py-3">Sisi Aktif</th>
                        <th class="px-4 py-3 text-center">Tingkatan</th>
                        <th class="px-4 py-3">Detail Lokasi</th>
                        <th class="px-4 py-3 text-center">Barang Display</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($racks as $index => $rack)
                        @php
                            $rowNo = ($racks->firstItem() ?? 1) + $index;
                            $payload = [
                                'id' => $rack->id,
                                'code' => $rack->code,
                                'name' => $rack->name,
                                'has_side_a' => $rack->has_side_a,
                                'has_side_b' => $rack->has_side_b,
                                'levels' => $rack->levels,
                                'location_detail' => $rack->location_detail,
                                'is_active' => $rack->is_active,
                                'photo_path' => $rack->photo_path,
                                'photo_url' => $rack->photo_url,
                                'update_url' => route('rak.update', $rack),
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-4 py-3 text-center font-semibold text-slate-500">{{ $rowNo }}</td>
                            <td class="px-4 py-3">
                                @if($rack->photo_url)
                                    <button
                                        type="button"
                                        @click="window.openLightbox(@js($rack->photo_url), @js($rack->code.' — '.$rack->name))"
                                        class="w-12 h-12 rounded-xl border border-slate-200 overflow-hidden bg-slate-50 hover:ring-2 hover:ring-[#134E5E] transition cursor-zoom-in block"
                                    >
                                        <img src="{{ $rack->photo_url }}" alt="{{ $rack->name }}" class="w-full h-full object-cover">
                                    </button>
                                @else
                                    <div class="w-12 h-12 rounded-xl border border-dashed border-slate-200 bg-slate-50 flex items-center justify-center text-[10px] text-slate-400">
                                        No Foto
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-mono text-[11px] font-bold">{{ $rack->code }}</span>
                                <div class="font-extrabold text-slate-800 mt-1">{{ $rack->name }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @if($rack->has_side_a && $rack->has_side_b)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-bold">
                                        2 Sisi: Sisi A &amp; B
                                    </span>
                                @elseif($rack->has_side_a)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold">
                                        1 Sisi: Sisi A
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[11px] font-bold">
                                        1 Sisi: Sisi B
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 font-bold text-[11px]">
                                    {{ $rack->levels }} Tingkat
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-600 max-w-xs">
                                {{ $rack->location_detail ?: '-' }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <a href="{{ route('rak.display.index', ['rack_id' => $rack->id]) }}" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#134E5E]/10 hover:bg-[#134E5E]/20 text-[#134E5E] font-bold text-[11px] transition">
                                    <span>{{ $rack->items_count }} item</span>
                                    <span>→</span>
                                </a>
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if($rack->is_active)
                                    <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-bold">Aktif</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 text-[10px] font-bold">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    @if(kdkmp_can('rak', 'can_edit'))
                                        <button type="button" @click="$dispatch('open-rack-modal', @js($payload))" class="px-2.5 py-1.5 rounded-lg bg-amber-50 text-amber-700 hover:bg-amber-100 font-bold text-[11px] transition">
                                            Edit
                                        </button>
                                    @endif
                                    @if(kdkmp_can('rak', 'can_delete'))
                                        <form action="{{ route('rak.destroy', $rack) }}" method="POST" class="inline" data-confirm="Hapus rak {{ $rack->code }} ({{ $rack->name }}) beserta seluruh susunan barang di dalamnya?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 font-bold text-[11px] transition">
                                                Hapus
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-10 text-center text-slate-400">
                                Belum ada data rak display. Klik <strong>+ Tambah Rak</strong> untuk mulai menambahkan rak toko.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="px-4 py-3 border-t border-slate-100">
            {{ $racks->links('vendor.pagination.simkopdes') }}
        </div>
    </div>

    @include('rak.partials.rack-form-modal', ['nextCode' => $nextCode])
</div>
@endsection
