@extends('layouts.admin')

@section('title', 'Laporan Selisih Stok')
@section('page_title', 'Audit & Analisis Selisih Stok')

@section('content')

<x-pos.page
    title="Audit &amp; Analisis Selisih Stok"
    subtitle="Deteksi potensi kebocoran, susut, tumpah, atau selisih pencatatan kasir per shift"
    :back="route('web.stok-shift.index')"
    :back-label="'Daftar Shift'"
    icon="fa-solid fa-scale-unbalanced">
    <x-slot:actions>
        <form action="{{ route('web.stok-shift.selisih') }}" method="GET" class="m-0 flex items-center">
            <select name="outlet_id" id="selisihOutletSelect" class="pos-select text-xs" style="width: auto; min-width: 170px;"
                    aria-label="Pilih Outlet" onchange="this.form.submit()">
                <option value="">Semua Outlet</option>
                @foreach($outlets as $ot)
                    <option value="{{ $ot->id }}" @selected((string)request('outlet_id') === (string)$ot->id)>
                        {{ $ot->nama ?? $ot->nama_outlet }}
                    </option>
                @endforeach
            </select>
        </form>
    </x-slot:actions>
</x-pos.page>

<div class="pos-card">
    <div class="pos-card-head">
        <div>
            <h2 class="pos-card-title">Daftar Selisih Hitung Fisik vs Sistem</h2>
            <p class="pos-card-sub">Perbandingan saldo buku sistem inventori dengan realisasi opname fisik saat tutup shift</p>
        </div>
    </div>

    <div class="pos-table-wrap">
        <div class="pos-table-scroll">
            <table class="pos-table display" style="width:100%">
                <thead>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Shift</th>
                        <th scope="col">PIC</th>
                        <th scope="col">Item Bahan</th>
                        <th scope="col" class="num" style="text-align: right;">Sisa Sistem</th>
                        <th scope="col" class="num" style="text-align: right;">Sisa Fisik</th>
                        <th scope="col" class="num" style="text-align: right;">Selisih Qty</th>
                        <th scope="col">Satuan</th>
                        <th scope="col" class="num" style="text-align: right;">Estimasi Nilai (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($selisih as $s)
                        @php
                            $isRugi = (float)$s->selisih < 0;
                        @endphp
                        <tr>
                            <td class="font-semibold text-[var(--fg)] text-xs">
                                {{ \Carbon\Carbon::parse($s->tanggal)->format('d/m/Y') }}
                            </td>
                            <td>
                                <span class="pos-badge pos-badge-neutral">{{ $s->shift }}</span>
                            </td>
                            <td class="text-xs text-[var(--fg-muted)]">{{ $s->pic ?: 'Kasir' }}</td>
                            <td class="font-bold text-[var(--fg)]">{{ $s->nama_bahan }}</td>
                            <td style="text-align: right;" class="num text-[var(--fg-subtle)]">
                                {{ \App\Support\Angka::angka($s->sisa_sistem, 2) }}
                            </td>
                            <td style="text-align: right;" class="num font-semibold text-[var(--fg)]">
                                {{ \App\Support\Angka::angka($s->sisa_fisik, 2) }}
                            </td>
                            <td style="text-align: right;" class="num font-bold {{ $isRugi ? 'text-rose-600' : 'text-emerald-600' }}">
                                {{ $isRugi ? '' : '+' }}{{ \App\Support\Angka::angka($s->selisih, 2) }}
                            </td>
                            <td class="text-xs text-[var(--fg-subtle)]">
                                {{ $s->satuan_stok }}
                            </td>
                            <td style="text-align: right;" class="num font-bold {{ $isRugi ? 'text-rose-600' : 'text-emerald-600' }}">
                                {{ $isRugi ? '-' : '+' }}Rp {{ \App\Support\Angka::angka(abs($s->nilai_selisih)) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-[var(--fg-subtle)] py-8">
                                Tidak ada catatan selisih stok (Semua stok shift seimbang atau belum ada shift ditutup)
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($selisih->hasPages())
        <div class="pos-card-foot flex justify-between items-center">
            {{ $selisih->links() }}
        </div>
    @endif
</div>

@endsection
