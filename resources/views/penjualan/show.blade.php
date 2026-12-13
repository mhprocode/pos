@extends('layouts.admin')

@section('title', 'Struk #' . ($pesanan->no_struk ?: $pesanan->id))
@section('page_title', 'Detail Struk & Transaksi')

@section('content')

@php
    $waText = urlencode("Halo {$pesanan->nama_pelanggan}, ini struk pembelian Anda di Bang Amir Kebab.\nNo. Struk: {$pesanan->no_struk}\nTotal: " . \App\Support\Angka::rupiah($pesanan->total) . "\nTerima kasih atas kunjungan Anda!");
    $waUrl = "https://wa.me/" . preg_replace('/[^0-9]/', '', $pesanan->no_telepon_pelanggan ?? '') . "?text=" . $waText;
@endphp

@push('styles')
<style>
    /* Cetak struk: yang keluar di kertas HANYA notanya.
       Halaman ini tetap utuh di layar; aturan di bawah hanya aktif
       saat dialog print.visibility + posisi absolut membuat struk
       menempel di kiri-atas kertas tanpa menyisakan ruang kosong
       dari header tombol yang disembunyikan. */
    @media print {
        body * { visibility: hidden !important; }
        .pos-receipt-box, .pos-receipt-box * { visibility: visible !important; }
        .pos-receipt-box {
            position: absolute !important;
            left: 0;
            top: 0;
            background: #ffffff !important;
            box-shadow: none !important;
            border: 0 !important;
        }
        @page { margin: 4mm; }
    }
</style>
@endpush

<x-pos.page
    :title="'Transaksi ' . ($pesanan->no_struk ?: '#' . $pesanan->id)"
    :subtitle="'Detail penjualan pada ' . \Carbon\Carbon::parse($pesanan->waktu)->translatedFormat('l, d F Y H:i') . ' WIB'"
    :back="route('web.penjualan.index')"
    :back-label="'Daftar Pesanan'"
    icon="fa-solid fa-receipt">
    <x-slot:actions>
        @if($pesanan->no_telepon_pelanggan && preg_replace('/[^0-9]/', '', $pesanan->no_telepon_pelanggan ?? ''))
            <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer" class="pos-btn pos-btn-secondary pos-btn-sm text-emerald-600">
                <i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Kirim WhatsApp Struk
            </a>
        @endif

        <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" onclick="window.print()" aria-label="Cetak struk transaksi">
            <i class="fa-solid fa-print" aria-hidden="true"></i> Cetak Struk
        </button>
        <a href="{{ route('web.penjualan.tiket', $pesanan->id) }}" target="_blank" class="pos-btn pos-btn-secondary pos-btn-sm" aria-label="Buka tiket dapur">
            <i class="fa-solid fa-kitchen-set" aria-hidden="true"></i> Tiket Dapur
        </a>

        @if($pesanan->status === 'draft' && auth()->user()->bolehLihat('web.penjualan.edit'))
            <a href="{{ route('web.penjualan.edit', $pesanan->id) }}" class="pos-btn pos-btn-primary pos-btn-sm">
                <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit Draf
            </a>
            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm" onclick="openModal('modalLunasiPesanan')">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Lunasi
            </button>
        @endif

        @if($pesanan->status === 'dibayar' && (auth()->user()->isOwner() || auth()->user()->isAdmin()))
            <button type="button" class="pos-btn pos-btn-danger pos-btn-sm" onclick="openModal('modalBatalPesanan')">
                <i class="fa-solid fa-ban" aria-hidden="true"></i> Batalkan Pesanan
            </button>
        @endif
    </x-slot:actions>
</x-pos.page>

<div class="flex justify-center mb-6">
    <!-- Digital Thermal Slip Preview -->
    <div class="pos-receipt-box">
        <div class="pos-receipt-header">
            <h2 class="pos-receipt-brand">BANG AMIR KEBAB</h2>
            <div class="pos-receipt-sub">{{ $strukHeader->outlet ?? $pesanan->outlet?->nama ?? $pesanan->outlet?->nama_outlet ?? 'Outlet' }}</div>
            <div class="text-[0.72rem] text-[var(--fg-subtle)] mt-0.5">{{ $strukHeader->outlet_alamat ?? $pesanan->outlet?->alamat ?? '' }}</div>
            <div class="text-[0.72rem] text-[var(--fg-subtle)]">Telp: {{ $strukHeader->outlet_telepon ?? $pesanan->outlet?->no_telepon ?? '-' }}</div>
        </div>

        @if($pesanan->status === 'batal')
            <div class="text-center font-extrabold text-base text-rose-600 py-1 mb-3 border-2 border-rose-500 tracking-widest">
                *** BATAL ***
            </div>
        @else
            <div class="text-center font-bold text-xs text-[var(--fg-muted)] py-1 mb-3 border border-dashed border-[var(--pos-border-strong)] tracking-wider">
                -- SALINAN STRUK --
            </div>
        @endif

        <div class="pos-receipt-meta space-y-1">
            <div class="pos-receipt-row">
                <span>No. Struk:</span>
                <strong class="font-bold text-[var(--fg)]">{{ $pesanan->no_struk ?: '-' }}</strong>
            </div>
            <div class="pos-receipt-row">
                <span>Waktu:</span>
                <span>{{ \Carbon\Carbon::parse($pesanan->waktu)->format('d/m/Y H:i') }}</span>
            </div>
            <div class="pos-receipt-row">
                <span>Kasir:</span>
                <span>{{ $pesanan->kasir?->nama ?? $pesanan->kasir?->username ?? 'Kasir' }}</span>
            </div>
            <div class="pos-receipt-row">
                <span>Pelanggan:</span>
                <span>{{ $pesanan->nama_pelanggan ?: 'Umum' }}{{ $pesanan->member ? ' · Member' : '' }}{{ $pesanan->promo_kode ? ' · Promo ' . $pesanan->promo_kode : '' }}</span>
            </div>
            <div class="pos-receipt-row">
                <span>Pesanan:</span>
                <span class="uppercase font-semibold">{{ str_replace('_', ' ', $pesanan->jenis_pesanan) }}{{ $pesanan->platform_online ? ' · ' . $pesanan->platform_online : '' }}</span>
            </div>
        </div>

        <!-- Items -->
        <div class="pos-receipt-items">
            @foreach($strukItems as $item)
                <div class="pos-receipt-item">
                    <div class="flex justify-between font-bold text-sm text-[var(--fg)]">
                        <span>{{ $item->nama_produk }}</span>
                        <span class="num">Rp {{ \App\Support\Angka::angka($item->subtotal) }}</span>
                    </div>
                    <div class="flex justify-between text-xs text-[var(--fg-subtle)]">
                        <span class="num">{{ \App\Support\Angka::qty($item->jumlah) }} x Rp {{ \App\Support\Angka::angka($item->harga) }}</span>
                    </div>
                    @if($item->varian)
                        <div class="text-[0.6875rem] text-amber-700 italic">
                            + {{ $item->varian }}
                        </div>
                    @endif
                    @if($item->tanpa)
                        <div class="text-[0.6875rem] text-rose-600 italic">
                            Tanpa: {{ $item->tanpa }}
                        </div>
                    @endif
                    @if($item->catatan)
                        <div class="text-[0.6875rem] text-[var(--fg-subtle)]">
                            Catatan: {{ $item->catatan }}
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <!-- Totals -->
        <div class="pos-receipt-totals space-y-1">
            <div class="pos-receipt-row">
                <span>Subtotal:</span>
                <span class="num">Rp {{ \App\Support\Angka::angka($pesanan->subtotal) }}</span>
            </div>
            @if((float)$pesanan->diskon > 0)
                <div class="pos-receipt-row text-rose-600">
                    <span>Diskon{{ $pesanan->diskon_persen ? ' (' . rtrim(rtrim(\App\Support\Angka::angka($pesanan->diskon_persen, 2), '0'), ',') . '%)' : '' }}:</span>
                    <span class="num">-Rp {{ \App\Support\Angka::angka($pesanan->diskon) }}</span>
                </div>
                @if($pesanan->diskon_alasan || $pesanan->diskon_disetujui_oleh)
                    <div class="pos-receipt-row text-[0.6875rem] text-[var(--fg-subtle)]">
                        <span>
                            {{ $pesanan->diskon_disetujui_oleh ? 'Disetujui owner' : 'Diskon oleh kasir' }}
                            @if($pesanan->diskon_alasan) — {{ $pesanan->diskon_alasan }} @endif
                        </span>
                    </div>
                @endif
            @endif
            @if((float)$pesanan->pajak > 0)
                <div class="pos-receipt-row">
                    <span>Pajak (PB1):</span>
                    <span class="num">Rp {{ \App\Support\Angka::angka($pesanan->pajak) }}</span>
                </div>
            @endif
            @if((float)($pesanan->potongan_platform ?? 0) > 0)
                <div class="pos-receipt-row text-[0.75rem] text-[var(--fg-subtle)]">
                    <span>Komisi {{ $pesanan->platform_online ?: 'platform' }} (info laba):</span>
                    <span class="num">Rp {{ \App\Support\Angka::angka($pesanan->potongan_platform) }}</span>
                </div>
            @endif
            <div class="pos-receipt-grand">
                <span>TOTAL:</span>
                <span class="num text-[var(--fg)]">Rp {{ \App\Support\Angka::angka($pesanan->total) }}</span>
            </div>
            <div class="pos-receipt-row mt-2 font-medium">
                <span>Metode Bayar:</span>
                <strong class="uppercase text-[var(--fg)]">{{ $pesanan->metodeBayar->nama ?? 'TUNAI' }}</strong>
            </div>
            @if((float)$pesanan->uang_diterima > 0)
                <div class="pos-receipt-row">
                    <span>Bayar (Diterima):</span>
                    <span class="num">Rp {{ \App\Support\Angka::angka($pesanan->uang_diterima) }}</span>
                </div>
                <div class="pos-receipt-row font-semibold text-emerald-700">
                    <span>Kembalian:</span>
                    <span class="num">Rp {{ \App\Support\Angka::angka($pesanan->kembalian) }}</span>
                </div>
            @endif
        </div>

        <!-- Footer -->
        <div class="pos-receipt-footer">
            {{ $strukHeader->footer_struk ?: 'Terima kasih atas kunjungan Anda! Selamat menikmati hidangan kami.' }}
            <div class="mt-2 text-[0.6875rem] text-[var(--fg-subtle)]">
                Bang Amir POS &bull; {{ $pesanan->status }}
            </div>
        </div>
    </div>
</div>

<!-- Modal Batal Pesanan -->
<x-pos.modal id="modalLunasiPesanan" title="Lunasi Pesanan Draf Ini" subtitle="Potong stok, kunci HPP, dan catat pembayaran. Sama seperti checkout POS."
             :action="route('web.penjualan.lunasi', $pesanan->id)" method="POST">
    <x-slot:body>
        <div class="pos-field mb-3">
            <label class="pos-label" for="lunasi-metode">Metode Bayar</label>
            <select id="lunasi-metode" name="metode_bayar_id" class="pos-select" required>
                @foreach($metodeAktif as $m)
                    <option value="{{ $m->id }}">{{ $m->nama }}</option>
                @endforeach
            </select>
        </div>

        <div class="pos-field">
            <label class="pos-label" for="lunasi-uang">Uang Diterima <span class="text-[var(--fg-subtle)]">(kosongkan jika pas Rp {{ number_format((float) $pesanan->total, 0, ',', '.') }})</span></label>
            <input type="text" id="lunasi-uang" name="uang_diterima" class="pos-input"
                   inputmode="numeric" placeholder="{{ number_format((float) $pesanan->total, 0, ',', '.') }}" autocomplete="off">
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Konfirmasi Lunas</button>
    </x-slot:footer>
</x-pos.modal>

@if($pesanan->status === 'draft' && request()->query('lunasi') === '1')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof openModal === 'function') { openModal('modalLunasiPesanan'); }
        });
    </script>
@endif

<x-pos.modal id="modalBatalPesanan" title="Batalkan Pesanan Ini" subtitle="Pembatalan transaksi akan dicatat pada jejak audit sistem."
             :action="route('web.penjualan.batalkan', $pesanan->id)" method="POST">
    <x-slot:body>
        <div class="pos-field mb-3">
            <label class="pos-label" for="batal-alasan">Alasan Pembatalan</label>
            <input type="text" id="batal-alasan" name="alasan" class="pos-input"
                   placeholder="Contoh: Pelanggan salah pesan / batal bayar" required>
        </div>

        <div class="pos-field">
            <label class="pos-label" for="batal-kembalikan-stok">Pengembalian Stok Bahan Baku</label>
            <select id="batal-kembalikan-stok" name="kembalikan_stok" class="pos-select" required>
                <option value="1">Ya, kembalikan stok bahan (makanan belum dimasak)</option>
                <option value="0">Tidak, stok tetap berkurang (makanan terlanjur dibuat / rusak)</option>
            </select>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-danger">Konfirmasi Batalkan</button>
    </x-slot:footer>
</x-pos.modal>

@if(!empty($jejak))
    <div class="pos-card mt-6">
        <div class="pos-card-head">
            <div>
                <h3 class="pos-card-title"><i class="fa-solid fa-clipboard-list mr-1 text-[var(--primary)]" aria-hidden="true"></i> Riwayat Perubahan Pesanan Ini</h3>
                <p class="pos-card-sub">Jejak audit pencatatan diskon, perubahan, atau pembatalan</p>
            </div>
        </div>
        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table display" style="width:100%">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 20%;">Waktu</th>
                            <th scope="col" style="width: 20%;">Pelaku</th>
                            <th scope="col" style="width: 25%;">Aksi</th>
                            <th scope="col">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($jejak as $j)
                            <tr>
                                <td class="text-xs text-[var(--fg)] whitespace-nowrap">{{ $j['waktu'] }}</td>
                                <td class="text-xs font-semibold text-[var(--fg)]">{{ $j['oleh'] }}</td>
                                <td class="text-xs">{{ $j['aksi'] }}</td>
                                <td class="text-xs text-[var(--fg-muted)]">{{ $j['keterangan'] ?: '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif

@endsection
