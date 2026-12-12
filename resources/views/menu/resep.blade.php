@extends('layouts.admin')

@section('title', 'Resep: ' . $produk->nama)
@section('page_title', 'Resep ' . $produk->nama)

@section('content')

{{--
    RESEP = DAFTAR BACA, BUKAN DAFTAR KELUAR.

    Menu sendiri di-/off-kan dari /produk. Yang boleh diubah di sini hanya
    komposisi bahan per porsi, jadi halaman ini tidak punya filter, tidak ada
    pencarian, tidak ada tombol ekspor — hanya dua operasi tambah/hapus.
    Yang menggantikan semua itu adalah konter HPP di kepala halaman: komposisi
    bahan adalah angka yang paling sering jadi bahan pembicaraan sama pemilik
    ("kenapa HPP naik?"), jadi harus terlihat tanpa menggulir.

    TABELNYA BERADA DI DALAM .pos-table-scroll, bukan wrapper sendiri.
    Wrapper itu hanya bergaya overflow-x; karena .pos-table-scroll sudah
    memberikan hal yang sama pada tabel POS, punya dua kelas untuk satu
    pekerjaan berarti hanya satu yang bisa benar.
    \App\Support\Angka dipakai untuk format angka supaya halaman ini memakai
    pembulatan yang sama dengan seluruh POS lain.
--}}

@php
    $hpp = (float) ($hppItem->hpp ?? 0);
    $marginPersen = (float) ($hppItem->margin_persen ?? 0);
    $jumlahBahan = $produk->resep->count();
    $jumlahGrup = $produk->grupOpsi->count();
    $totalOpsi = $produk->grupOpsi->sum(fn ($g) => $g->opsi->count());
@endphp

<x-pos.page
    title="Resep {{ $produk->nama }}"
    :subtitle="'Komposisi bahan per 1 porsi ' . $produk->nama . ' (' . $produk->kode . ') — ' . ($produk->kategori->nama ?? 'tanpa kategori') . '. Total biaya bahan dihitung otomatis dari harga beli terakhir.'"
    icon="fa-solid fa-mortar-pestle"
    :back="route('web.produk.index')">
    <x-slot:actions>
        <a href="{{ route('web.produk.index') }}" class="pos-btn pos-btn-secondary">
            <i class="fa-solid fa-utensils" aria-hidden="true"></i> Daftar Menu
        </a>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalTambahResep">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Bahan Resep
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Harga Jual" :value="\App\Support\Angka::rupiah($produk->harga_jual)"
               icon="fa-solid fa-tags" hint="Yang dibayar pelanggan per porsi" />

    <x-pos.kpi label="HPP / Porsi" :value="\App\Support\Angka::rupiah($hpp)"
               icon="fa-solid fa-calculator" tone="caution"
               :hint="'Total biaya ' . $jumlahBahan . ' bahan'" />

    <x-pos.kpi label="Margin" :value="\App\Support\Angka::angka($marginPersen, 1) . '%'"
               icon="fa-solid fa-chart-line"
               :tone="$marginPersen >= 50 ? 'positive' : ($marginPersen >= 30 ? 'caution' : 'negative')"
               :hint="'Untung ' . \App\Support\Angka::rupiah($hppItem->margin ?? 0) . ' per porsi'" />

    <x-pos.kpi label="Bahan Dipakai" :value="$jumlahBahan"
               icon="fa-solid fa-boxes-stacked"
               :hint="$jumlahGrup . ' grup varian, ' . $totalOpsi . ' pilihan'" />
</div>

@if ($produk->jenis === 'paket')
{{-- ================= KOMPONEN PAKET MENU ================= --}}
<section class="pos-card mb-4" aria-labelledby="komponen-paket-judul">
    <div class="pos-card-head">
        <div class="min-w-0">
            <h2 id="komponen-paket-judul" class="pos-card-title flex items-center gap-2">
                <i class="fa-solid fa-boxes-packing text-[var(--primary)]" aria-hidden="true"></i>
                Komponen Paket Menu
            </h2>
            <p class="pos-card-sub">Daftar produk/menu yang tergabung dalam 1 paket {{ $produk->nama }}.</p>
        </div>
        <button type="button" class="pos-btn pos-btn-primary pos-btn-sm ml-auto" data-modal-open="modalTambahKomponen">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Menu ke Paket
        </button>
    </div>

    @if ($produk->komponenPaket->isEmpty())
        <div class="pos-empty">
            <div class="pos-empty-icon"><i class="fa-solid fa-box-open" aria-hidden="true"></i></div>
            <p class="pos-empty-title">Belum ada menu di dalam paket</p>
            <p class="pos-empty-hint">Tambahkan menu pembentuk paket combo ini agar stok tiap menu ikut terpotong saat paket terjual.</p>
            <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalTambahKomponen">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Menu Pertama
            </button>
        </div>
    @else
        <div class="pos-table-scroll">
            <table class="pos-table">
                <thead>
                    <tr>
                        <th scope="col">Menu Komponen</th>
                        <th scope="col">Kategori</th>
                        <th scope="col" class="num">Harga Satuan</th>
                        <th scope="col" class="num">Jumlah Porsi</th>
                        <th scope="col" class="num">Subtotal Nilai</th>
                        <th scope="col" class="num">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @php $totalNilaiKomponen = 0; @endphp
                    @foreach ($produk->komponenPaket as $kp)
                        @php
                            $nilai = ($kp->komponen->harga_jual ?? 0) * $kp->jumlah;
                            $totalNilaiKomponen += $nilai;
                        @endphp
                        <tr>
                            <td>
                                <div class="pos-cell-title">{{ $kp->komponen->nama ?? '-' }}</div>
                                <div class="pos-cell-sub">{{ $kp->komponen->kode ?? '-' }}</div>
                            </td>
                            <td>
                                <span class="pos-badge pos-badge-neutral">{{ $kp->komponen->kategori->nama ?? '-' }}</span>
                            </td>
                            <td class="num pos-cell-money">{{ \App\Support\Angka::rupiah($kp->komponen->harga_jual ?? 0) }}</td>
                            <td class="num font-bold">{{ \App\Support\Angka::angka($kp->jumlah, 2) }}x</td>
                            <td class="num pos-cell-money font-bold">{{ \App\Support\Angka::rupiah($nilai) }}</td>
                            <td class="num">
                                <form action="{{ route('web.produk.komponen.destroy', ['id' => $produk->id_produk, 'komponenId' => $kp->produk_id]) }}"
                                      method="POST" class="m-0"
                                      data-confirm-delete="menu &quot;{{ $kp->komponen->nama ?? 'ini' }}&quot; dari paket">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon"
                                            aria-label="Hapus menu {{ $kp->komponen->nama ?? 'ini' }} dari paket">
                                        <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" colspan="4" class="num text-right font-extrabold">Total Nilai Normal Komponen</th>
                        <td class="num pos-cell-money font-extrabold text-[var(--primary)]">{{ \App\Support\Angka::rupiah($totalNilaiKomponen) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</section>
@endif

{{-- ================= DAFTAR BAHAN ================= --}}
<section class="pos-card mb-4" aria-labelledby="resep bahan-judul">
    <div class="pos-card-head">
        <div class="min-w-0">
            <h2 id="resep bahan-judul" class="pos-card-title">Bahan Pembuat</h2>
            <p class="pos-card-sub">Kebutuhan bahan untuk setiap 1 porsi {{ $produk->nama }}.</p>
        </div>
    </div>

    @if ($jumlahBahan === 0)
        <div class="pos-empty">
            <div class="pos-empty-icon"><i class="fa-solid fa-bowl-food" aria-hidden="true"></i></div>
            <p class="pos-empty-title">Resep masih kosong</p>
            <p class="pos-empty-hint">Tanpa bahan, HPP menu ini 0 dan stok tidak pernah terpotong saat terjual.</p>
            <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalTambahResep">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Bahan Pertama
            </button>
        </div>
    @else
        <div class="pos-table-scroll">
            <table class="pos-table">
                <caption class="sr-only">
                    Daftar bahan yang dipakai menu {{ $produk->nama }} beserta jumlah, satuan, dan estimasi biaya per porsi.
                </caption>
                <thead>
                    <tr>
                        <th scope="col">Bahan Baku</th>
                        <th scope="col" class="num">Jumlah</th>
                        <th scope="col">Satuan</th>
                        <th scope="col">Karakteristik</th>
                        <th scope="col">Berlaku Untuk</th>
                        <th scope="col" class="num">Estimasi Biaya</th>
                        <th scope="col" class="num">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($produk->resep as $r)
                        @php
                            $biayaBahan = ($r->bahan && $r->bahan->konversi > 0)
                                ? ($r->jumlah * $r->bahan->harga_beli_terakhir) / $r->bahan->konversi
                                : 0;
                        @endphp
                        <tr>
                            <td>
                                <div class="pos-cell-title">{{ $r->bahan->nama_bahan ?? '-' }}</div>
                                <div class="pos-cell-sub">{{ $r->bahan->kode ?? '-' }}</div>
                            </td>
                            <td class="num">
                                <span class="pos-cell-money">{{ \App\Support\Angka::angka($r->jumlah, 2) }}</span>
                            </td>
                            <td>
                                <span class="pos-badge pos-badge-neutral">{{ $r->bahan->satuan_resep ?? '-' }}</span>
                            </td>
                            <td>
                                @if ($r->wajib)
                                    <span class="pos-badge pos-badge-caution">
                                        <span class="pos-badge-dot" aria-hidden="true"></span> WAJIB
                                    </span>
                                    <span class="sr-only">wajib, membatasi stok porsi</span>
                                @else
                                    <span class="pos-badge pos-badge-neutral">Opsional</span>
                                @endif
                            </td>
                            <td class="pos-cell-sub" style="text-transform:capitalize">
                                {{ str_replace('_', ' ', $r->berlaku_untuk) }}
                            </td>
                            <td class="num pos-cell-money">{{ \App\Support\Angka::rupiah($biayaBahan) }}</td>
                            <td class="num">
                                <form action="{{ route('web.produk.resep.destroy', ['id' => $produk->id_produk, 'bahanId' => $r->bahan_id]) }}"
                                      method="POST" class="m-0"
                                      data-confirm-delete="bahan &quot;{{ $r->bahan->nama_bahan ?? 'ini' }}&quot; dari resep">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon"
                                            aria-label="Hapus bahan {{ $r->bahan->nama_bahan ?? 'ini' }} dari resep">
                                        <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" colspan="5" class="num" style="text-align:right">Total biaya bahan per porsi</th>
                        <td class="num pos-cell-money">{{ \App\Support\Angka::rupiah($hpp) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</section>

{{-- ================= GRUP VARIAN & EXTRA TOPPING ================= --}}
<section class="pos-card" aria-labelledby="resep-grup-judul">
    <div class="pos-card-head">
        <div class="min-w-0">
            <h2 id="resep-grup-judul" class="pos-card-title">Grup Varian &amp; Extra Topping</h2>
            <p class="pos-card-sub">Pilihan pelanggan (level pedas, keju slice, extra daging) beserta pemakaian bahan bakunya.</p>
        </div>
        <button type="button" class="pos-btn pos-btn-primary pos-btn-sm ml-auto" data-modal-open="modalTambahGrupOpsi">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Grup Varian
        </button>
    </div>

    @forelse ($produk->grupOpsi as $grup)
        <div class="pos-card-body" style="border-bottom:1px solid var(--pos-border-subtle)">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h3 class="pos-card-title">{{ $grup->nama }}</h3>
                <span class="pos-badge {{ $grup->tipe === 'pilih_satu' ? 'pos-badge-primary' : 'pos-badge-caution' }}">
                    {{ $grup->tipe === 'pilih_satu' ? 'Pilih Satu' : 'Tambahan / Extra' }}
                </span>
                @if ($grup->wajib_pilih)
                    <span class="pos-badge pos-badge-negative">Wajib Pilih</span>
                @endif
                <span class="pos-badge pos-badge-neutral">{{ $grup->opsi->count() }} pilihan</span>

                <div class="ml-auto flex items-center gap-2">
                    <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm"
                            data-ubah-grup='{!! json_encode([
                                'id' => (int) $grup->id,
                                'nama' => $grup->nama,
                                'tipe' => $grup->tipe,
                                'wajib_pilih' => (int) $grup->wajib_pilih,
                                'urutan' => (int) $grup->urutan,
                                'aktif' => (int) $grup->aktif,
                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}'
                            title="Ubah nama / tipe / urutan grup ini">
                        <i class="fa-solid fa-pen" aria-hidden="true"></i> Ubah Grup
                    </button>
                    <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm"
                            data-modal-open="modalTambahOpsi"
                            data-tambah-opsi data-grup-id="{{ $grup->id }}"
                            data-grup-nama="{{ $grup->nama }}">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Pilihan
                    </button>
                    <form action="{{ route('web.produk.grup-opsi.destroy', ['id' => $produk->id_produk, 'grupId' => $grup->id]) }}"
                          method="POST" class="m-0"
                          data-confirm-delete="grup varian &quot;{{ $grup->nama }}&quot; beserta seluruh opsinya">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon"
                                aria-label="Hapus grup {{ $grup->nama }} beserta seluruh opsinya">
                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                        </button>
                    </form>
                </div>
            </div>

            @if ($grup->opsi->isEmpty())
                <p class="pos-hint">
                    Belum ada pilihan di grup ini. Klik <strong>Tambah Pilihan</strong> untuk menambahkan.
                </p>
            @else
                <div class="pos-table-scroll">
                    <table class="pos-table">
                        <caption class="sr-only">
                            Daftar pilihan dalam grup {{ $grup->nama }}, lengkap dengan harga tambah dan bahan yang terpotong.
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Nama Pilihan</th>
                                <th scope="col" class="num">Harga Tambah</th>
                                <th scope="col">Bahan Baku Terpotong</th>
                                <th scope="col" class="num">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($grup->opsi as $op)
                                <tr>
                                    <td class="pos-cell-title">{{ $op->nama }}</td>
                                    <td class="num pos-cell-money">
                                        {{ (float) $op->harga_tambah > 0
                                            ? '+' . \App\Support\Angka::rupiah($op->harga_tambah)
                                            : 'Gratis' }}
                                    </td>
                                    <td>
                                        @if ($op->bahan->isNotEmpty())
                                            @foreach ($op->bahan as $ob)
                                                <span class="pos-badge pos-badge-neutral" style="margin-right:.25rem;margin-bottom:.25rem">
                                                    {{ $ob->bahan->nama_bahan ?? '-' }}
                                                    ({{ \App\Support\Angka::jumlah($ob->jumlah) }} {{ $ob->bahan->satuan_resep ?? '' }})
                                                    <form action="{{ route('web.produk.opsi-bahan.destroy', ['id' => $produk->id_produk, 'opsiId' => $op->id, 'bahanId' => $ob->bahan_id]) }}"
                                                          method="POST" class="m-0 inline"
                                                          data-confirm-delete="bahan {{ $ob->bahan->nama_bahan ?? '' }} dari opsi {{ $op->nama }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="ml-1 font-bold hover:text-[var(--negative-700)]" aria-label="Hapus bahan {{ $ob->bahan->nama_bahan ?? '' }} dari {{ $op->nama }}">×</button>
                                                    </form>
                                                </span>
                                            @endforeach
                                        @else
                                            <span class="pos-cell-sub">Tidak memotong bahan ekstra</span>
                                        @endif
                                        <div class="mt-1">
                                            <button type="button" class="pos-btn pos-btn-ghost pos-btn-sm"
                                                    data-modal-open="modalTambahOpsiBahan"
                                                    data-tambah-opsi-bahan data-opsi-id="{{ $op->id }}"
                                                    data-opsi-nama="{{ $op->nama }}">
                                                <i class="fa-solid fa-plus" aria-hidden="true"></i> Bahan
                                            </button>
                                        </div>
                                    </td>
                                    <td class="num">
                                        <div class="pos-row-actions justify-end">
                                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm pos-btn-icon"
                                                    data-ubah-opsi='{!! json_encode([
                                                        'id' => (int) $op->id,
                                                        'nama' => $op->nama,
                                                        'harga_tambah' => (float) $op->harga_tambah,
                                                        'urutan' => (int) $op->urutan,
                                                        'aktif' => (int) $op->aktif,
                                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}'
                                                    aria-label="Ubah opsi {{ $op->nama }} di grup {{ $grup->nama }}">
                                                <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                            </button>
                                            <form action="{{ route('web.produk.opsi.destroy', ['id' => $produk->id_produk, 'opsiId' => $op->id]) }}"
                                                  method="POST" class="m-0"
                                                  data-confirm-delete="opsi &quot;{{ $op->nama }}&quot;">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon"
                                                        aria-label="Hapus opsi {{ $op->nama }} dari grup {{ $grup->nama }}">
                                                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @empty
        <div class="pos-empty">
            <div class="pos-empty-icon"><i class="fa-solid fa-sliders" aria-hidden="true"></i></div>
            <p class="pos-empty-title">Belum ada grup varian</p>
            <p class="pos-empty-hint">
                Tambahkan bila menu ini punya pilihan level pedas, ukuran, atau topping ekstra.
            </p>
            <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalTambahGrupOpsi">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Grup Varian
            </button>
        </div>
    @endforelse
</section>

{{-- ================= HARGA & KETERSEDIAAN PER OUTLET ================= --}}
<section class="pos-card mb-4" aria-labelledby="outlet-pricing-judul">
    <div class="pos-card-head">
        <div class="min-w-0">
            <h2 id="outlet-pricing-judul" class="pos-card-title flex items-center gap-2">
                <i class="fa-solid fa-store text-[var(--primary)]" aria-hidden="true"></i>
                Harga &amp; Ketersediaan Khusus per Outlet
            </h2>
            <p class="pos-card-sub">Atur harga berbeda atau nonaktifkan menu ini di cabang outlet tertentu.</p>
        </div>
    </div>

    <div class="pos-table-scroll">
        <table class="pos-table">
            <thead>
                <tr>
                    <th scope="col">Outlet</th>
                    <th scope="col" class="num">Harga Dine-in / Takeaway</th>
                    <th scope="col" class="num">Harga Online (Ojol)</th>
                    <th scope="col" style="text-align: center;">Tersedia</th>
                    <th scope="col" style="text-align: center;">Habis Manual</th>
                    <th scope="col" class="num">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($outlets as $ot)
                    @php
                        $po = $produk->produkOutlet->firstWhere('outlet_id', $ot->id);
                        $hj = $po ? (float) $po->harga_jual : (float) $produk->harga_jual;
                        $ho = $po ? (float) ($po->harga_online ?: $hj) : (float) ($produk->harga_online ?: $hj);
                        $tersedia = $po ? (bool) $po->tersedia : true;
                        $habisManual = $po ? (bool) $po->habis_manual : false;
                    @endphp
                    <tr>
                        <form action="{{ route('web.produk.outlet.update', ['id' => $produk->id_produk, 'outletId' => $ot->id]) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <td>
                                <div class="pos-cell-title">{{ $ot->nama }}</div>
                                <div class="pos-cell-sub">{{ $ot->kode }}</div>
                            </td>
                            <td class="num">
                                <div class="pos-input-group" style="max-width: 140px; margin-left: auto;">
                                    <span class="pos-input-prefix">Rp</span>
                                    <input type="number" step="0.01" min="0" name="harga_jual" class="pos-input text-right"
                                           value="{{ $hj }}" required aria-label="Harga jual di {{ $ot->nama }}">
                                </div>
                            </td>
                            <td class="num">
                                <div class="pos-input-group" style="max-width: 140px; margin-left: auto;">
                                    <span class="pos-input-prefix">Rp</span>
                                    <input type="number" step="0.01" min="0" name="harga_online" class="pos-input text-right"
                                           value="{{ $ho }}" aria-label="Harga online di {{ $ot->nama }}">
                                </div>
                            </td>
                            <td style="text-align: center;">
                                <label class="pos-switch inline-flex" style="margin: 0 auto;">
                                    <input type="checkbox" name="tersedia" value="1" @checked($tersedia) aria-label="Tersedia di {{ $ot->nama }}">
                                    <span class="pos-switch-track" aria-hidden="true"></span>
                                    <span class="pos-switch-label sr-only">Tersedia</span>
                                </label>
                            </td>
                            <td style="text-align: center;">
                                <label class="pos-switch inline-flex" style="margin: 0 auto;" title="Tandai habis manual walau stok masih ada">
                                    <input type="checkbox" name="habis_manual" value="1" @checked($habisManual) aria-label="Tandai habis manual di {{ $ot->nama }}">
                                    <span class="pos-switch-track" aria-hidden="true"></span>
                                    <span class="pos-switch-label sr-only">Habis manual</span>
                                </label>
                                @if($habisManual)
                                    <div><span class="pos-badge pos-badge-negative mt-1">HABIS</span></div>
                                @endif
                            </td>
                            <td class="num">
                                <button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm">
                                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan
                                </button>
                            </td>
                        </form>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- ================= MODAL: TAMBAH BAHAN RESEP ================= --}}
<x-pos.modal id="modalTambahResep" title="Tambah Bahan ke Resep" size="pos-modal-lg"
             :subtitle="'Setiap baris di sini memotong stok ' . $produk->nama . ' saat terjual.'"
             :action="route('web.produk.resep.store', $produk->id_produk)" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="r-bahan">Pilih Bahan Baku <span class="req">*</span></label>
                <select name="bahan_id" id="r-bahan" class="pos-select" data-tom-select required>
                    <option value="">-- Pilih Bahan --</option>
                    @foreach ($bahanList as $b)
                        <option value="{{ $b->id_bahan }}" data-satuan="{{ $b->satuan_resep }}">
                            {{ $b->nama_bahan }} ({{ $b->satuan_resep }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="pos-field pos-col-6">
                <label class="pos-label" for="r-jumlah">
                    Jumlah Pemakaian (<span id="r-satuan">Satuan Resep</span>) <span class="req">*</span>
                </label>
                <input type="number" step="0.001" name="jumlah" id="r-jumlah" class="pos-input"
                       placeholder="Contoh: 1 pcs, 50 gram, 15 ml" required min="0.001">
                <span class="pos-hint">Satuan mengikuti satuan resep bahan yang dipilih di atas.</span>
            </div>

            <div class="pos-field pos-col-6">
                <label class="pos-label" for="r-wajib">Karakteristik <span class="req">*</span></label>
                <select name="wajib" id="r-wajib" class="pos-select" data-tom-select required>
                    <option value="1">Wajib (Membatasi Stok Porsi)</option>
                    <option value="0">Opsional (Dapat ditiadakan)</option>
                </select>
            </div>

            <div class="pos-field pos-col-12">
                <label class="pos-label" for="r-berlaku">Berlaku Untuk <span class="req">*</span></label>
                <select name="berlaku_untuk" id="r-berlaku" class="pos-select" data-tom-select required>
                    <option value="semua">Semua Pesanan</option>
                    <option value="bungkus">Bungkus / Takeaway Saja</option>
                    <option value="makan_di_tempat">Makan di Tempat Saja</option>
                </select>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan ke Resep</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: TAMBAH GRUP VARIAN ================= --}}
<x-pos.modal id="modalTambahGrupOpsi" title="Tambah Grup Varian / Opsi Baru"
             :action="route('web.produk.grup-opsi.store', $produk->id_produk)" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="g-nama">Nama Grup Opsi <span class="req">*</span></label>
                <input type="text" name="nama" id="g-nama" class="pos-input"
                       placeholder="Contoh: Level Pedas, Extra Topping" required maxlength="50">
            </div>

            <div class="pos-field pos-col-8">
                <label class="pos-label" for="g-tipe">Tipe Pilihan <span class="req">*</span></label>
                <select name="tipe" id="g-tipe" class="pos-select" data-tom-select required>
                    <option value="pilih_satu">Pilih Satu — mis. Level Pedas</option>
                    <option value="tambahan">Tambahan / Extra — mis. Topping Keju</option>
                </select>
            </div>

            <div class="pos-field pos-col-4">
                <label class="pos-label" for="g-urutan">Urutan</label>
                <input type="number" name="urutan" id="g-urutan" class="pos-input" value="1" min="1">
            </div>

            <div class="pos-field pos-col-12">
                <label class="pos-switch" for="g-wajib">
                    <input type="checkbox" name="wajib_pilih" id="g-wajib" value="1">
                    <span class="pos-switch-track" aria-hidden="true"></span>
                    <span class="pos-switch-label">Wajib dipilih kasir / pelanggan</span>
                </label>
                <span class="pos-hint">Kalau aktif, kasir tidak bisa menutup struk sebelum grup ini terisi.</span>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Grup</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: TAMBAH PILIHAN OPSI ================= --}}
<x-pos.modal id="modalTambahOpsi" title="Tambah Pilihan Opsi" size="pos-modal-lg"
             validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="o-nama">Nama Pilihan Opsi <span class="req">*</span></label>
                <input type="text" name="nama" id="o-nama" class="pos-input"
                       placeholder="Contoh: Pedas Banget, Keju Mozzarella" required maxlength="50">
                <span class="pos-hint">Masuk ke grup: <strong id="o-grup">—</strong></span>
            </div>

            <div class="pos-field pos-col-6">
                <label class="pos-label" for="o-harga">Harga Tambah (Rp)</label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" name="harga_tambah" id="o-harga" class="pos-input" min="0" value="0">
                </div>
                <span class="pos-hint">Isi 0 kalau pilihan ini gratis.</span>
            </div>

            <div class="pos-field pos-col-6">
                <label class="pos-label" for="o-urutan">Urutan Tampilan</label>
                <input type="number" name="urutan" id="o-urutan" class="pos-input" value="1" min="1">
            </div>

            <div class="pos-field pos-col-12">
                <div class="pos-divider"></div>
                <p class="pos-label">Pemotongan Stok Bahan (opsional)</p>
            </div>

            <div class="pos-field pos-col-6">
                <label class="pos-label" for="o-bahan">Bahan yang Berkurang</label>
                <select name="bahan_id" id="o-bahan" class="pos-select" data-tom-select>
                    <option value="">-- Tidak memotong bahan ekstra --</option>
                    @foreach ($bahanList as $b)
                        <option value="{{ $b->id_bahan }}">{{ $b->nama_bahan }} ({{ $b->satuan_resep }})</option>
                    @endforeach
                </select>
            </div>

            <div class="pos-field pos-col-6">
                <label class="pos-label" for="o-jumlah">Jumlah Bahan Terpotong</label>
                <input type="number" step="0.001" name="jumlah_bahan" id="o-jumlah" class="pos-input"
                       placeholder="Contoh: 1 pcs, 25 gram" min="0.001">
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Pilihan</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: UBAH GRUP VARIAN ================= --}}
{{-- Action-nya dirakit dari baris tabel (row-actions.js), karena satu modal
     melayani semua grup di halaman ini. --}}
<x-pos.modal id="modalUbahGrupOpsi" title="Ubah Grup Varian"
             subtitle="Mengubah tipe atau menandai grup nonaktif tidak menghapus pilihannya.">
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="ug-nama">Nama Grup Opsi <span class="req">*</span></label>
                <input type="text" name="nama" id="ug-nama" class="pos-input" required maxlength="60">
            </div>

            <div class="pos-field pos-col-8">
                <label class="pos-label" for="ug-tipe">Tipe Pilihan <span class="req">*</span></label>
                <select name="tipe" id="ug-tipe" class="pos-select" data-tom-select required>
                    <option value="pilih_satu">Pilih Satu</option>
                    <option value="tambahan">Tambahan / Extra</option>
                </select>
            </div>

            <div class="pos-field pos-col-4">
                <label class="pos-label" for="ug-urutan">Urutan</label>
                <input type="number" name="urutan" id="ug-urutan" class="pos-input" min="0">
            </div>

            <div class="pos-field pos-col-6">
                <label class="pos-switch" for="ug-wajib">
                    <input type="hidden" name="wajib_pilih" value="0">
                    <input type="checkbox" name="wajib_pilih" id="ug-wajib" value="1">
                    <span class="pos-switch-track" aria-hidden="true"></span>
                    <span class="pos-switch-label">Wajib dipilih</span>
                </label>
            </div>

            <div class="pos-field pos-col-6">
                <label class="pos-switch" for="ug-aktif">
                    <input type="hidden" name="aktif" value="0">
                    <input type="checkbox" name="aktif" id="ug-aktif" value="1">
                    <span class="pos-switch-track" aria-hidden="true"></span>
                    <span class="pos-switch-label">Grup aktif di kasir</span>
                </label>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Perubahan</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: UBAH PILIHAN OPSI ================= --}}
<x-pos.modal id="modalUbahOpsi" title="Ubah Pilihan Opsi"
             subtitle="Harga tambahan langsung ikut terhitung di kasir setelah disimpan.">
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="uo-nama">Nama Pilihan Opsi <span class="req">*</span></label>
                <input type="text" name="nama" id="uo-nama" class="pos-input" required maxlength="50">
            </div>

            <div class="pos-field pos-col-6">
                <label class="pos-label" for="uo-harga">Harga Tambah (Rp)</label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" name="harga_tambah" id="uo-harga" class="pos-input" min="0">
                </div>
            </div>

            <div class="pos-field pos-col-6">
                <label class="pos-label" for="uo-urutan">Urutan Tampilan</label>
                <input type="number" name="urutan" id="uo-urutan" class="pos-input" min="0">
            </div>

            <div class="pos-field pos-col-12">
                <label class="pos-switch" for="uo-aktif">
                    <input type="hidden" name="aktif" value="0">
                    <input type="checkbox" name="aktif" id="uo-aktif" value="1">
                    <span class="pos-switch-track" aria-hidden="true"></span>
                    <span class="pos-switch-label">Pilihan aktif di kasir</span>
                </label>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Perubahan</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: TAMBAH BAHAN OPSI ================= --}}
<x-pos.modal id="modalTambahOpsiBahan" title="Tambah Bahan ke Opsi" size="pos-modal-md"
             subtitle="Satu opsi bisa memotong beberapa bahan sekaligus."
             validate>
    <x-slot:body>
        <p class="pos-hint mb-3">Opsi: <strong id="ob-opsi-nama">—</strong></p>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="ob-bahan">Bahan <span class="req">*</span></label>
                <select name="bahan_id" id="ob-bahan" class="pos-select" data-tom-select required>
                    <option value="">-- Pilih bahan --</option>
                    @foreach ($bahanList as $b)
                        <option value="{{ $b->id_bahan }}">{{ $b->nama_bahan }} ({{ $b->satuan_resep }})</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="ob-jumlah">Jumlah (satuan resep) <span class="req">*</span></label>
                <input type="number" step="0.001" min="0.001" name="jumlah" id="ob-jumlah" class="pos-input" required placeholder="Contoh: 25">
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Bahan</button>
    </x-slot:footer>
</x-pos.modal>

<script type="application/json" data-row-action>
{
    "modalUbahGrupOpsi": {
        "attr": "data-ubah-grup",
        "actionBase": @json(url('/produk/' . $produk->id_produk . '/grup-opsi') . '/'),
        "httpMethod": "PUT",
        "fields": {
            "ug-nama": "nama",
            "ug-tipe": "tipe",
            "ug-wajib": "wajib_pilih",
            "ug-urutan": "urutan",
            "ug-aktif": "aktif"
        }
    },
    "modalUbahOpsi": {
        "attr": "data-ubah-opsi",
        "actionBase": @json(url('/produk/' . $produk->id_produk . '/opsi') . '/'),
        "httpMethod": "PUT",
        "fields": {
            "uo-nama": "nama",
            "uo-harga": "harga_tambah",
            "uo-urutan": "urutan",
            "uo-aktif": "aktif"
        }
    }
}
</script>

@push('scripts')
<script>
    /*
     * Dua perilaku yang benar-benar milik halaman ini.
     *
     * 1) Satuan label ikut bahan yang dipilih. Native `change` tetap dipakai,
     *    bukan event TomSelect: initTomSelect meneruskan perubahan ke <select>
     *    asli sebagai event change biasa (forms.js), jadi satu listener cukup
     *    untuk dua kemungkinan widget.
     * 2) Tombol "Tambah Pilihan" hidup di dalam loop, jadi form action-nya
     *    tidak bisa ditulis di markup. Alamatnya dirakit di sini dari grup id
     *    pada tombol — bukan dari onclick= yang dulu, karena inline handler
     *    tidak pernah ikut diaudit oleh AuditDomTest.
     */
    (function () {
        var selectBahan = document.getElementById('r-bahan');
        var labelSatuan = document.getElementById('r-satuan');
        if (selectBahan && labelSatuan) {
            selectBahan.addEventListener('change', function () {
                var opt = this.options[this.selectedIndex];
                labelSatuan.textContent = (opt && opt.dataset.satuan) || 'Satuan Resep';
            });
        }

        var formOpsi = document.getElementById('modalTambahOpsi').querySelector('form');
        var labelGrup = document.getElementById('o-grup');
        var basisUrl = @json(url('/produk/' . $produk->id_produk . '/grup-opsi'));

        document.body.addEventListener('click', function (e) {
            var pemicu = e.target.closest('[data-tambah-opsi]');
            if (!pemicu) return;

            formOpsi.action = basisUrl + '/' + encodeURIComponent(pemicu.dataset.grupId) + '/opsi';
            if (labelGrup) labelGrup.textContent = pemicu.dataset.grupNama || '—';
        });

        var formOb = document.getElementById('modalTambahOpsiBahan').querySelector('form');
        var labelOpsi = document.getElementById('ob-opsi-nama');
        var basisOb = @json(url('/produk/' . $produk->id_produk . '/opsi'));
        document.body.addEventListener('click', function (e) {
            var pemicu = e.target.closest('[data-tambah-opsi-bahan]');
            if (!pemicu) return;
            formOb.action = basisOb + '/' + encodeURIComponent(pemicu.dataset.opsiId) + '/bahan';
            if (labelOpsi) labelOpsi.textContent = pemicu.dataset.opsiNama || '—';
        });
    })();
</script>
@endpush
@if ($produk->jenis === 'paket')
{{-- ================= MODAL: TAMBAH KOMPONEN PAKET ================= --}}
<x-pos.modal id="modalTambahKomponen" title="Tambah Menu ke Paket" size="pos-modal-md"
             subtitle="Pilih menu penyusun dan tentukan berapa porsi yang disertakan dalam paket ini."
             :action="route('web.produk.komponen.store', $produk->id_produk)" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="kp-produk">Pilih Menu Produk <span class="req">*</span></label>
                <select name="produk_id" id="kp-produk" class="pos-select" data-tom-select required>
                    <option value="">-- Pilih Menu --</option>
                    @foreach ($pilihanProduk as $p)
                        <option value="{{ $p->id_produk }}">
                            {{ $p->nama }} ({{ $p->kategori->nama ?? 'Menu' }}) - {{ \App\Support\Angka::rupiah($p->harga_jual) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="kp-jumlah">Jumlah Porsi dalam Paket <span class="req">*</span></label>
                <input type="number" step="0.01" min="0.01" name="jumlah" id="kp-jumlah" class="pos-input"
                       value="1" required placeholder="Contoh: 1">
                <span class="pos-hint">Misal 1 untuk 1 porsi, atau 2 jika paket berisi 2 porsi menu ini.</span>
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Tambahkan ke Paket</button>
    </x-slot:footer>
</x-pos.modal>
@endif
@endsection