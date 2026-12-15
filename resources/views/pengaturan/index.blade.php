@extends('layouts.admin')

@section('title', 'Pengaturan Sistem')
@section('page_title', 'Pengaturan Sistem')

@section('content')

{{--
    PENGATURAN: SATU HALAMAN, ENAM TAB.

    Versi lama memakai onclick="switchTab('tab-x', this)" yang menulis
    style.display langsung ke DOM. Akibatnya markup-nya bukan markup: satu
    <form> sempat tertutup di tengah blok tombol (baris "Simpan Profil &
    Status", lalu </form> menggantung di sana), tab yang mati masih bisa
    dibaca screen reader, dan pindah tab lalu F5 selalu melempar pengguna
    balik ke tab pertama.

    Sekarang tab memakai pola ARIA yang benar (role=tablist / tab /
    tabpanel, penandaan aktif lewat atribut `hidden`) dan ditangani
    resources/js/modules/tabs.js. Semua isi tab tetap ada di HTML, jadi
    halaman yang tidak bisa menjalankan JS tetap bisa dibaca dan dicari.

    ID form memakai prefiks nama entitas ("ot1-nama"), bukan angka urut.
    ID yang diulang di dalam loop bukan hanya merusak AuditDomTest: ia
    membuat <label for> menunjuk ke input milik outlet lain, jadi klik
    label mengubah cabang yang keliru.
--}}

@php
    $jumlahOutlet = $outlets->count();
    $outletAktif = $outlets->where('aktif', true)->count();
    $metodeAktif = $metodeList->where('aktif', true)->count();
    $kasir = $penggunaList->where('peran', 'kasir')->count();
    $shiftAktif = $shifts->where('aktif', true)->count();
@endphp

<x-pos.page
    title="Pengaturan Sistem"
    subtitle="Cabang, metode pembayaran, aturan pajak, akun pengguna, shift kerja, dan bonus omset."
    icon="fa-solid fa-gear">

    <x-slot:actions>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalTambahOutlet">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Outlet
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Outlet" :value="$jumlahOutlet" icon="fa-solid fa-store"
               :tone="$outletAktif === $jumlahOutlet ? 'positive' : 'caution'"
               :hint="$outletAktif . ' dari ' . $jumlahOutlet . ' cabang beroperasi'" />

    <x-pos.kpi label="Metode Bayar" :value="$metodeAktif" icon="fa-solid fa-credit-card"
               tone="info" :hint="$metodeList->count() . ' metode terdaftar'" />

    <x-pos.kpi label="Akun Pengguna" :value="$penggunaList->count()"
               icon="fa-solid fa-users-gear" :hint="$kasir . ' akun berperan kasir'" />

    <x-pos.kpi label="Shift Aktif" :value="$shiftAktif" icon="fa-solid fa-clock"
               :tone="$shiftAktif ? 'default' : 'negative'"
               :hint="$shiftAktif ? 'Dipakai kasir untuk absensi' : 'Kasir tidak bisa absensi'" />
</div>

<div class="pos-tabs" role="tablist" aria-label="Bagian pengaturan">
    <button type="button" class="pos-tab" role="tab" id="tabBtnOutlet"
            aria-controls="tabOutlet" aria-selected="true" data-tab-target="tabOutlet">
        <i class="fa-solid fa-store" aria-hidden="true"></i> Outlet Cabang
    </button>
    <button type="button" class="pos-tab" role="tab" id="tabBtnMetode" tabindex="-1"
            aria-controls="tabMetode" aria-selected="false" data-tab-target="tabMetode">
        <i class="fa-solid fa-credit-card" aria-hidden="true"></i> Metode Pembayaran
    </button>
    <button type="button" class="pos-tab" role="tab" id="tabBtnSistem" tabindex="-1"
            aria-controls="tabSistem" aria-selected="false" data-tab-target="tabSistem">
        <i class="fa-solid fa-sliders" aria-hidden="true"></i> Aturan &amp; Pajak
    </button>
    <button type="button" class="pos-tab" role="tab" id="tabBtnPengguna" tabindex="-1"
            aria-controls="tabPengguna" aria-selected="false" data-tab-target="tabPengguna">
        <i class="fa-solid fa-users-gear" aria-hidden="true"></i> Akun Pengguna
    </button>
    <button type="button" class="pos-tab" role="tab" id="tabBtnShift" tabindex="-1"
            aria-controls="tabShift" aria-selected="false" data-tab-target="tabShift">
        <i class="fa-solid fa-clock" aria-hidden="true"></i> Shift Kerja
    </button>
    <button type="button" class="pos-tab" role="tab" id="tabBtnBonus" tabindex="-1"
            aria-controls="tabBonus" aria-selected="false" data-tab-target="tabBonus">
        <i class="fa-solid fa-gift" aria-hidden="true"></i> Aturan Bonus Omset
    </button>
    <button type="button" class="pos-tab" role="tab" id="tabBtnGaleri" tabindex="-1"
            aria-controls="tabGaleri" aria-selected="false" data-tab-target="tabGaleri">
        <i class="fa-solid fa-images" aria-hidden="true"></i> Galeri Landing
    </button>
</div>

{{-- ================= TAB 1: OUTLET CABANG ================= --}}
<section id="tabOutlet" class="pos-tabpanel" role="tabpanel"
         aria-labelledby="tabBtnOutlet" tabindex="0">
    <h2 class="sr-only">Manajemen cabang dan jam operasional</h2>

    <div class="pos-grid">
        @foreach ($outlets as $ot)
            @php $hariIni = $ot->hari_ini; $prefix = 'ot' . $ot->id; @endphp

            <div class="pos-col-6">
                <section class="pos-card h-full" aria-labelledby="{{ $prefix }}-judul">
                    <div class="pos-card-head">
                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                            <span class="pos-badge pos-badge-primary pos-cell-code">{{ $ot->kode }}</span>
                            <h3 id="{{ $prefix }}-judul" class="pos-card-title">{{ $ot->nama }}</h3>
                        </div>
                        @if ($ot->aktif)
                            <span class="pos-badge pos-badge-positive ml-auto">
                                <span class="pos-badge-dot" aria-hidden="true"></span> Beroperasi
                            </span>
                        @else
                            <span class="pos-badge pos-badge-negative ml-auto">
                                <span class="pos-badge-dot" aria-hidden="true"></span> Ditutup
                            </span>
                        @endif
                    </div>

                    <div class="pos-card-body">
                        @if (! $ot->aktif)
                            <div class="pos-alert pos-alert-danger" role="status">
                                <i class="fa-solid fa-store-slash" aria-hidden="true"></i>
                                <span>Cabang sedang nonaktif. Kasir POS di outlet ini tidak menerima pesanan.</span>
                            </div>
                        @elseif ($hariIni && $hariIni->status)
                            <div class="pos-alert pos-alert-success" role="status">
                                <i class="fa-regular fa-clock" aria-hidden="true"></i>
                                <span>Hari ini ({{ $hariIni->hari }}) buka
                                    {{ $hariIni->jam_buka_formatted }}&ndash;{{ $hariIni->jam_tutup_formatted }} WIB.</span>
                            </div>
                        @else
                            <div class="pos-alert pos-alert-caution" role="status">
                                <i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i>
                                <span>Hari ini ({{ $hariIni?->hari ?? 'hari ini' }}) tercatat tutup atau libur.</span>
                            </div>
                        @endif

                        <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm mb-3"
                                data-jam-outlet='@json(['id' => $ot->id, 'nama' => $ot->nama])'>
                            <i class="fa-solid fa-business-time" aria-hidden="true"></i>
                            Atur Jam 7 Hari
                        </button>

                        <form action="{{ route('web.pengaturan.outlet.update', $ot->id) }}" method="POST">
                            @csrf
                            @method('PUT')

                            <div class="pos-grid">
                                <div class="pos-field pos-col-8">
                                    <label class="pos-label" for="{{ $prefix }}-nama">Nama Cabang <span class="req">*</span></label>
                                    <input type="text" id="{{ $prefix }}-nama" name="nama" class="pos-input"
                                           value="{{ $ot->nama }}" required maxlength="100">
                                </div>
                                <div class="pos-field pos-col-4">
                                    <label class="pos-label" for="{{ $prefix }}-aktif">Status Operasional</label>
                                    <select id="{{ $prefix }}-aktif" name="aktif" class="pos-select" data-tom-select>
                                        <option value="1" @selected($ot->aktif)>Aktif / Buka</option>
                                        <option value="0" @selected(! $ot->aktif)>Ditutup</option>
                                    </select>
                                </div>
                                <div class="pos-field pos-col-12">
                                    <label class="pos-label" for="{{ $prefix }}-alamat">Alamat Lengkap</label>
                                    <textarea id="{{ $prefix }}-alamat" name="alamat" class="pos-input" rows="2"
                                              placeholder="Alamat jalan, nomor, patokan toko">{{ $ot->alamat }}</textarea>
                                </div>
                                <div class="pos-field pos-col-6">
                                    <label class="pos-label" for="{{ $prefix }}-telepon">Nomor Telepon / WA</label>
                                    <input type="text" id="{{ $prefix }}-telepon" name="no_telepon" class="pos-input"
                                           value="{{ $ot->no_telepon }}" placeholder="08xxxxxxxxxx" maxlength="20">
                                </div>
                                <div class="pos-field pos-col-6">
                                    <label class="pos-label" for="{{ $prefix }}-footer">Pesan Kaki Struk</label>
                                    <input type="text" id="{{ $prefix }}-footer" name="footer_struk" class="pos-input"
                                           value="{{ $ot->footer_struk }}" placeholder="Terima kasih atas kunjungan Anda!">
                                </div>
                                <div class="pos-field pos-col-4">
                                    <label class="pos-label" for="{{ $prefix }}-lat">Latitude GPS</label>
                                    <input type="number" step="0.0000001" id="{{ $prefix }}-lat" name="latitude"
                                           class="pos-input" value="{{ $ot->latitude }}" placeholder="-7.3255123">
                                    <span class="pos-hint">Dipakai geofencing absensi.</span>
                                    <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm mt-2"
                                            data-ambil-lokasi="{{ $prefix }}-lat|{{ $prefix }}-lon">
                                        <i class="fa-solid fa-location-crosshairs mr-1" aria-hidden="true"></i>Ambil Lokasi Sekarang
                                    </button>
                                </div>
                                <div class="pos-field pos-col-4">
                                    <label class="pos-label" for="{{ $prefix }}-lon">Longitude GPS</label>
                                    <input type="number" step="0.0000001" id="{{ $prefix }}-lon" name="longitude"
                                           class="pos-input" value="{{ $ot->longitude }}" placeholder="112.7812345">
                                </div>
                                <div class="pos-field pos-col-4">
                                    <label class="pos-label" for="{{ $prefix }}-radius">Radius Absen (Meter)</label>
                                    <input type="number" id="{{ $prefix }}-radius" name="radius_meter" class="pos-input"
                                           value="{{ $ot->radius_meter ?? 100 }}" min="10">
                                </div>
                                <div class="pos-field pos-col-4">
                                    <label class="pos-label" for="{{ $prefix }}-pajak">Pajak Outlet (%)</label>
                                    <input type="number" step="0.1" id="{{ $prefix }}-pajak" name="pajak_persen" class="pos-input"
                                           value="{{ $ot->pajak_persen }}" min="0" max="100" placeholder="Kosong = ikut global">
                                    <span class="pos-hint">Kosongkan untuk ikut pajak global.</span>
                                </div>
                            </div>

                            <div class="mt-3 flex flex-wrap items-center gap-2" style="border-top:1px solid var(--pos-border);padding-top:.75rem">
                                <button type="submit" class="pos-btn pos-btn-primary pos-btn-sm">
                                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Profil
                                </button>

                                {{-- Status PIN outlet. Tanpa PIN, outlet tidak bisa dibuka
                                     sama sekali — jadi ini yang membuat aturannya
                                     jelas, bukan sekadar opsional. --}}
                                <span class="pos-badge pos-badge-{{ $ot->punyaPin() ? 'success' : 'caution' }}">
                                    <i class="pos-badge-dot" aria-hidden="true"></i>
                                    {{ $ot->punyaPin() ? 'PIN aktif' : 'Belum ada PIN' }}
                                </span>

                                <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm"
                                        data-modal-open="modalPinOutlet" data-set-pin="{{ $ot->id }}">
                                    <i class="fa-solid fa-key" aria-hidden="true"></i>
                                    {{ $ot->punyaPin() ? 'Ganti PIN' : 'Tetapkan PIN' }}
                                </button>

                                <form action="{{ route('web.pengaturan.outlet.toggle', $ot->id) }}" method="POST"
                                      class="ml-auto m-0"
                                      data-confirm="{{ $ot->aktif ? 'Tutup operasional cabang ini sementara?' : 'Buka dan aktifkan kembali cabang ini?' }}"
                                      data-confirm-title="{{ $ot->aktif ? 'Tutup Cabang Sementara' : 'Buka Cabang Kembali' }}">
                                    @csrf
                                    <button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm">
                                        <i class="fa-solid {{ $ot->aktif ? 'fa-store-slash' : 'fa-door-open' }}" aria-hidden="true"></i>
                                        {{ $ot->aktif ? 'Tutup Sementara' : 'Buka Kembali' }}
                                    </button>
                                </form>

                                <form action="{{ route('web.pengaturan.outlet.destroy', $ot->id) }}" method="POST"
                                      class="m-0" data-confirm-delete="cabang outlet &quot;{{ $ot->nama }}&quot;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon"
                                            aria-label="Hapus outlet {{ $ot->nama }}">
                                        <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                    </button>
                                </form>
                            </div>
                        </form>
                    </div>
                </section>
            </div>
        @endforeach
    </div>
</section>

{{-- ================= TAB 2: METODE PEMBAYARAN ================= --}}
<section id="tabMetode" class="pos-tabpanel" role="tabpanel" tabindex="0" hidden
         aria-labelledby="tabBtnMetode">
    <div class="pos-card">
        <div class="pos-card-head">
            <div class="min-w-0">
                <h2 class="pos-card-title">Metode Pembayaran Kasir</h2>
                <p class="pos-card-sub">Metode yang muncul di layar kasir POS. Metode nonaktif disembunyikan dari kasir, tapi struk lamanya tetap utuh.</p>
            </div>
            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm ml-auto" data-modal-open="modalTambahMetode">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Metode
            </button>
        </div>

        <div class="pos-table-scroll">
            <table class="pos-table">
                <caption class="sr-only">Daftar metode pembayaran kasir beserta kategori dan status.</caption>
                <thead>
                    <tr>
                        <th scope="col">Nama Metode</th>
                        <th scope="col">Kategori</th>
                        <th scope="col" class="center">Status</th>
                        <th scope="col" class="num">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($metodeList as $m)
                        <tr>
                            <td>
                                <div class="pos-cell-title">{{ $m->nama }}</div>
                                <div class="pos-cell-sub">#{{ $m->id }}</div>
                            </td>
                            <td>
                                <span class="pos-badge pos-badge-neutral">{{ strtoupper(str_replace('_', ' ', $m->jenis)) }}</span>
                            </td>
                            <td class="center">
                                @if ($m->aktif)
                                    <span class="pos-badge pos-badge-positive">
                                        <span class="pos-badge-dot" aria-hidden="true"></span> Aktif
                                    </span>
                                @else
                                    <span class="pos-badge pos-badge-negative">
                                        <span class="pos-badge-dot" aria-hidden="true"></span> Nonaktif
                                    </span>
                                @endif
                            </td>
                            <td class="num">
                                <div class="pos-row-actions">
                                    <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm pos-btn-icon"
                                            data-edit-metode='@json(['id' => $m->id, 'nama' => $m->nama, 'jenis' => $m->jenis])'
                                            aria-label="Edit metode pembayaran {{ $m->nama }}">
                                        <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i>
                                    </button>
                                    <form action="{{ route('web.pengaturan.metode.toggle', $m->id) }}" method="POST" class="m-0">
                                        @csrf
                                        <button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm"
                                                aria-label="{{ $m->aktif ? 'Nonaktifkan' : 'Aktifkan' }} metode {{ $m->nama }}">
                                            {{ $m->aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <form action="{{ route('web.pengaturan.metode.destroy', $m->id) }}" method="POST"
                                          class="m-0" data-confirm-delete="metode pembayaran &quot;{{ $m->nama }}&quot;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon"
                                                aria-label="Hapus metode pembayaran {{ $m->nama }}">
                                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <div class="pos-empty">
                                    <div class="pos-empty-icon"><i class="fa-solid fa-credit-card" aria-hidden="true"></i></div>
                                    <p class="pos-empty-title">Belum ada metode pembayaran</p>
                                    <p class="pos-empty-hint">Kasir hanya bisa menerima uang tunai sampai metode pertama ditambahkan.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

{{-- ================= TAB 3: ATURAN & PAJAK ================= --}}
<section id="tabSistem" class="pos-tabpanel" role="tabpanel" tabindex="0" hidden
         aria-labelledby="tabBtnSistem">
    <div class="pos-card" style="max-width:40rem">
        <div class="pos-card-head">
            <div class="min-w-0">
                <h2 class="pos-card-title">Parameter Sistem &amp; Penggajian</h2>
                <p class="pos-card-sub">Tarif global yang dipakai kalkulator POS dan penggajian. Berlaku untuk semua outlet.</p>
            </div>
        </div>

        <form action="{{ route('web.pengaturan.sistem.update') }}" method="POST">
            @csrf
            <div class="pos-card-body">
                <div class="pos-field">
                    <label class="pos-label" for="sys-pajak">Pajak Restoran / PB1 (%)</label>
                    <div class="pos-input-group">
                        <input type="number" step="0.1" id="sys-pajak" name="pajak_persen" class="pos-input"
                               value="{{ $settings['pajak_persen'] ?? 0 }}" required min="0" max="100">
                    </div>
                    <span class="pos-hint">Isi 0 kalau harga jual di struk sudah nett, tanpa pajak tambahan.</span>
                </div>

                <div class="pos-field">
                    <label class="pos-label" for="sys-telat">Potongan Keterlambatan (Rp per Menit)</label>
                    <div class="pos-input-group">
                        <span class="pos-input-prefix">Rp</span>
                        <input type="number" id="sys-telat" name="potongan_telat_per_menit" class="pos-input"
                               value="{{ $settings['potongan_telat_per_menit'] ?? 0 }}" required min="0">
                    </div>
                    <span class="pos-hint">Dipakai stored procedure sp_hitung_penggajian saat menghitung gaji bulanan.</span>
                </div>

                <div class="pos-field">
                    <label class="pos-label" for="sys-hari">Standar Hari Kerja per Bulan</label>
                    <input type="number" id="sys-hari" name="hari_kerja_per_bulan" class="pos-input"
                           value="{{ $settings['hari_kerja_per_bulan'] ?? 26 }}" required min="1" max="31">
                    <span class="pos-hint">Pembagi potongan alpha untuk karyawan gaji bulanan tetap.</span>
                </div>
            </div>

            {{-- Kontrol diskon manual. Dua angka ini yang menentukan kapan
                 kasir boleh memberi diskon tanpa persetujuan, kapan wajib
                 menulis alasan, dan kapan harus minta owner. --}}
            {{-- Matriks izin ditampilkan, bukan hanya ditegakkan di server.
                 Pemilik toko perlu bisa membaca siapa boleh apa tanpa membuka
                 kode, dan admin perlu tahu kenapa tidak bisa membuka halaman
                 tertentu. --}}
            <div class="pos-card-head">
                <div class="min-w-0">
                    <h2 class="pos-card-title">Matriks Hak Akses</h2>
                    <p class="pos-card-sub">Sesuai PRD 9.1. Diterapkan di server pada setiap rute, bukan hanya dengan menyembunyikan tombol.</p>
                </div>
            </div>
            <div class="pos-table-wrap">
                <div class="pos-table-scroll">
                    <table class="pos-table" style="width:100%">
                        <thead>
                            <tr>
                                <th scope="col">Modul</th>
                                <th scope="col" style="width:26%">Owner</th>
                                <th scope="col" style="width:26%">Admin</th>
                                <th scope="col" style="width:32%">Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(\App\Support\Izin::matriks() as $m)
                                @php
                                    $label = \Illuminate\Support\Str::of($m['modul'])->after('web.')->replace('-', ' ');
                                    $catatan = match ($m['modul']) {
                                        'web.pengaturan' => 'PRD 9.1: admin tidak punya akses',
                                        'web.karyawan.penggajian' => 'PRD 9.1: admin lihat saja',
                                        'web.log' => 'Jejak audit hanya untuk owner',
                                        default => '',
                                    };
                                    $tanda = fn (array $p) => in_array('owner', $p, true) ? 'penuh' : (in_array('admin', $p, true) ? 'baca' : 'tidak ada');
                                @endphp
                                <tr>
                                    <td><span style="text-transform:capitalize">{{ $label }}</span></td>
                                    <td class="num">{{ $tanda($m['baca']) }} / {{ $tanda($m['tulis']) }}</td>
                                    <td class="num">{{ $tanda($m['baca']) }} / {{ $tanda($m['tulis']) }}</td>
                                    <td class="text-xs" style="color:var(--fg-subtle)">{{ $catatan }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="pos-hint mt-2">Kolom menunjukkan “baca / tulis”. Modul yang tidak disebut secara khusus mengikuti aturan umum: owner dan admin boleh membaca dan menulis.</p>

            <div class="pos-card-head">
                <h2 class="pos-card-title">Kontrol Diskon Manual</h2>
                <i class="fa-solid fa-percent text-[var(--primary)]" aria-hidden="true"></i>
            </div>
            <div class="pos-card-body">
                <div class="pos-field">
                    <label class="pos-label" for="sys-diskon-ambang">Diskon Wajib Alasan (%)</label>
                    <input type="number" id="sys-diskon-ambang" name="diskon_wajib_alasan_persen" class="pos-input"
                           value="{{ $settings['diskon_wajib_alasan_persen'] ?? 5 }}" required min="0" max="100" step="0.01">
                    <span class="pos-hint">Mulai diskon ini, kasir wajib menulis alasan yang tersimpan di struk.</span>
                </div>

                <div class="pos-field">
                    <label class="pos-label" for="sys-diskon-maks">Batas Diskon Tanpa Persetujuan (%)</label>
                    <input type="number" id="sys-diskon-maks" name="diskon_maks_persen" class="pos-input"
                           value="{{ $settings['diskon_maks_persen'] ?? 10 }}" required min="0" max="100" step="0.01">
                    <span class="pos-hint">Di atas batas ini hanya owner yang boleh memberi diskon, dan tercatat sebagai disetujui atasan.</span>
                </div>
            </div>

            <div class="pos-card-head" style="justify-content:flex-end">
                <button type="submit" class="pos-btn pos-btn-primary">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Pengaturan
                </button>
            </div>
        </form>
    </div>
</section>

{{-- ================= TAB 4: AKUN PENGGUNA ================= --}}
<section id="tabPengguna" class="pos-tabpanel" role="tabpanel" tabindex="0" hidden
         aria-labelledby="tabBtnPengguna">
    <div class="pos-card">
        <div class="pos-card-head">
            <div class="min-w-0">
                <h2 class="pos-card-title">Akun Pengguna</h2>
                <p class="pos-card-sub">Siapa yang bisa login ke Web Admin. Akun kasir wajib punya outlet, dan hanya satu akun owner boleh aktif.</p>
            </div>
            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm ml-auto" data-modal-open="modalTambahPengguna">
                <i class="fa-solid fa-user-plus" aria-hidden="true"></i> Tambah Akun
            </button>
        </div>

        <div class="pos-table-scroll">
            <table class="pos-table">
                <caption class="sr-only">Daftar akun pengguna beserta peran, outlet akses, dan status aktif.</caption>
                <thead>
                    <tr>
                        <th scope="col">Username</th>
                        <th scope="col">Nama Staf</th>
                        <th scope="col">Peran</th>
                        <th scope="col">Outlet Akses</th>
                        <th scope="col">Login Terakhir</th>
                        <th scope="col" class="center">Status</th>
                        <th scope="col" class="num">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($penggunaList as $u)
                        @php
                            $payloadEdit = [
                                'id' => $u->id,
                                'username' => $u->username,
                                'peran' => $u->peran,
                                'outlet_id' => $u->outlet_id ?? '',
                                'karyawan_id' => $u->karyawan_id ?? '',
                            ];
                        @endphp
                        <tr>
                            <td class="pos-cell-title">{{ $u->username }}</td>
                            <td>{{ $u->karyawan?->nama ?? '—' }}</td>
                            <td>
                                <span class="pos-badge {{ match ($u->peran) {
                                    'owner' => 'pos-badge-primary',
                                    'admin' => 'pos-badge-neutral',
                                    default => 'pos-badge-caution',
                                } }}">{{ strtoupper($u->peran) }}</span>
                            </td>
                            <td>{{ $u->outlet?->nama ?? $u->outlet?->nama_outlet ?? 'Semua Outlet' }}</td>
                            <td class="pos-cell-sub">
                                {{ $u->login_terakhir ? \Carbon\Carbon::parse($u->login_terakhir)->format('d/m/Y H:i') : 'Belum pernah' }}
                            </td>
                            <td class="center">
                                @if ($u->aktif)
                                    <span class="pos-badge pos-badge-positive">
                                        <span class="pos-badge-dot" aria-hidden="true"></span> Aktif
                                    </span>
                                @else
                                    <span class="pos-badge pos-badge-negative">
                                        <span class="pos-badge-dot" aria-hidden="true"></span> Nonaktif
                                    </span>
                                @endif
                            </td>
                            <td class="num">
                                <div class="pos-row-actions">
                                    <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm"
                                            data-edit-pengguna='@json($payloadEdit)'
                                            aria-label="Edit akun {{ $u->username }}">
                                        <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i> Edit
                                    </button>
                                    <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm"
                                            data-reset-sandi='@json(['id' => $u->id, 'username' => $u->username])'
                                            aria-label="Reset kata sandi {{ $u->username }}">
                                        <i class="fa-solid fa-key" aria-hidden="true"></i> Reset Sandi
                                    </button>

                                    @if (! $u->isOwner())
                                        <form action="{{ route('web.pengaturan.pengguna.toggle', $u->id) }}" method="POST" class="m-0">
                                            @csrf
                                            <button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm pos-btn-icon"
                                                    aria-label="{{ $u->aktif ? 'Nonaktifkan' : 'Aktifkan' }} akun {{ $u->username }}">
                                                <i class="fa-solid fa-power-off" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                        <form action="{{ route('web.pengaturan.pengguna.destroy', $u->id) }}" method="POST"
                                              class="m-0" data-confirm-delete="akun pengguna &quot;{{ $u->username }}&quot;">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon"
                                                    aria-label="Hapus akun {{ $u->username }}">
                                                <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

{{-- ================= TAB 5: SHIFT KERJA ================= --}}
<section id="tabShift" class="pos-tabpanel" role="tabpanel" tabindex="0" hidden
         aria-labelledby="tabBtnShift">
    <div class="pos-card">
        <div class="pos-card-head">
            <div class="min-w-0">
                <h2 class="pos-card-title">Master Shift Kerja</h2>
                <p class="pos-card-sub">Jam operasional dan toleransi keterlambatan. Kasir yang clock-in lewat toleransi dihitung telat dan dipotong gajinya.</p>
            </div>
            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm ml-auto" data-modal-open="modalTambahShift">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Shift
            </button>
        </div>

        <div class="pos-table-scroll">
            <table class="pos-table">
                <caption class="sr-only">Daftar shift kerja beserta jam mulai, jam selesai, toleransi keterlambatan, dan status.</caption>
                <thead>
                    <tr>
                        <th scope="col">Outlet</th>
                        <th scope="col">Nama Shift</th>
                        <th scope="col">Mulai</th>
                        <th scope="col">Selesai</th>
                        <th scope="col" class="center">Toleransi Telat</th>
                        <th scope="col" class="center">Status</th>
                        <th scope="col" class="num">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($shifts as $sh)
                        @php
                            $payloadShift = [
                                'id' => $sh->id,
                                'nama' => $sh->nama,
                                'mulai' => substr($sh->jam_mulai, 0, 5),
                                'selesai' => substr($sh->jam_selesai, 0, 5),
                                'toleransi' => (int) $sh->toleransi_telat_menit,
                                'aktif' => $sh->aktif ? '1' : '0',
                            ];
                        @endphp
                        <tr>
                            <td>{{ $sh->outlet?->nama ?? $sh->outlet?->nama_outlet ?? 'Semua Outlet' }}</td>
                            <td class="pos-cell-title">{{ $sh->nama }}</td>
                            <td class="num pos-cell-money">{{ substr($sh->jam_mulai, 0, 5) }}</td>
                            <td class="num pos-cell-money">{{ substr($sh->jam_selesai, 0, 5) }}</td>
                            <td class="center">{{ $sh->toleransi_telat_menit ?? 0 }} menit</td>
                            <td class="center">
                                @if ($sh->aktif)
                                    <span class="pos-badge pos-badge-positive">
                                        <span class="pos-badge-dot" aria-hidden="true"></span> Aktif
                                    </span>
                                @else
                                    <span class="pos-badge pos-badge-negative">
                                        <span class="pos-badge-dot" aria-hidden="true"></span> Nonaktif
                                    </span>
                                @endif
                            </td>
                            <td class="num">
                                <div class="pos-row-actions">
                                    <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm"
                                            data-edit-shift='@json($payloadShift)'
                                            aria-label="Edit shift {{ $sh->nama }}">
                                        <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i> Edit
                                    </button>
                                    <form action="{{ route('web.pengaturan.shift.toggle', $sh->id) }}" method="POST" class="m-0">
                                        @csrf
                                        <button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm pos-btn-icon"
                                                aria-label="{{ $sh->aktif ? 'Nonaktifkan' : 'Aktifkan' }} shift {{ $sh->nama }}">
                                            <i class="fa-solid fa-power-off" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                    <form action="{{ route('web.pengaturan.shift.destroy', $sh->id) }}" method="POST"
                                          class="m-0" data-confirm-delete="shift &quot;{{ $sh->nama }}&quot;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon"
                                                aria-label="Hapus shift {{ $sh->nama }}">
                                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="pos-empty">
                                    <div class="pos-empty-icon"><i class="fa-solid fa-clock" aria-hidden="true"></i></div>
                                    <p class="pos-empty-title">Belum ada shift kerja</p>
                                    <p class="pos-empty-hint">Kasir tidak bisa memilih shift maupun absensi sebelum shift pertama dibuat.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

{{-- ================= TAB 6: ATURAN BONUS OMSET ================= --}}
<section id="tabBonus" class="pos-tabpanel" role="tabpanel" tabindex="0" hidden
         aria-labelledby="tabBtnBonus">
    <div class="pos-card">
        <div class="pos-card-head">
            <div class="min-w-0">
                <h2 class="pos-card-title">Aturan Bonus Omset</h2>
                <p class="pos-card-sub">Bonus otomatis berdasarkan pencapaian target penjualan outlet, dengan syarat minimum kehadiran.</p>
            </div>
            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm ml-auto" data-modal-open="modalTambahBonus">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Aturan
            </button>
        </div>

        <div class="pos-table-scroll">
            <table class="pos-table">
                <caption class="sr-only">Daftar aturan bonus omset beserta target, nilai bonus, metode pembagian, dan syarat kehadiran.</caption>
                <thead>
                    <tr>
                        <th scope="col">Nama Aturan</th>
                        <th scope="col">Outlet</th>
                        <th scope="col" class="num">Target Omset Min</th>
                        <th scope="col" class="num">Nilai Bonus</th>
                        <th scope="col">Pembagian</th>
                        <th scope="col" class="center">Min. Hadir</th>
                        <th scope="col" class="num">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($aturanBonusList as $ab)
                        @php
                            $payloadBonus = [
                                'id' => $ab->id,
                                'nama' => $ab->nama,
                                'outlet_id' => $ab->outlet_id ?? '',
                                'tipe' => $ab->tipe,
                                'omset_min' => (float) $ab->omset_min,
                                'nominal' => (float) $ab->nominal,
                                'persen' => (float) $ab->persen,
                                'pembagian' => $ab->pembagian,
                                'min_hari_hadir' => (int) $ab->min_hari_hadir,
                                'berlaku_mulai' => $ab->berlaku_mulai
                                    ? \Carbon\Carbon::parse($ab->berlaku_mulai)->format('Y-m-d')
                                    : '',
                            ];
                        @endphp
                        <tr>
                            <td class="pos-cell-title">{{ $ab->nama }}</td>
                            <td>{{ $ab->outlet?->nama ?? $ab->outlet?->nama_outlet ?? 'Semua Outlet' }}</td>
                            <td class="num pos-cell-money">{{ \App\Support\Angka::rupiah($ab->omset_min) }}</td>
                            <td class="num">
                                <span class="pos-badge pos-badge-primary">
                                    {{ $ab->tipe === 'persen_omset'
                                        ? rtrim(rtrim(\App\Support\Angka::angka((float) $ab->persen, 2), '0'), ',') . '%'
                                        : \App\Support\Angka::rupiah($ab->nominal) }}
                                </span>
                            </td>
                            <td style="text-transform:capitalize">{{ str_replace('_', ' ', $ab->pembagian) }}</td>
                            <td class="center">{{ $ab->min_hari_hadir }} hari</td>
                            <td class="num">
                                <div class="pos-row-actions">
                                    <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm"
                                            data-edit-bonus='@json($payloadBonus)'
                                            aria-label="Edit aturan bonus {{ $ab->nama }}">
                                        <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i> Edit
                                    </button>
                                    <form action="{{ route('web.pengaturan.bonus.destroy', $ab->id) }}" method="POST"
                                          class="m-0" data-confirm-delete="aturan bonus &quot;{{ $ab->nama }}&quot;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon"
                                                aria-label="Hapus aturan bonus {{ $ab->nama }}">
                                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="pos-empty">
                                    <div class="pos-empty-icon"><i class="fa-solid fa-gift" aria-hidden="true"></i></div>
                                    <p class="pos-empty-title">Belum ada aturan bonus</p>
                                    <p class="pos-empty-hint">Tidak ada bonus yang dihitung pada payroll berikutnya.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

{{-- ================= TAB 7: GALERI LANDING PAGE ================= --}}
<section id="tabGaleri" class="pos-tabpanel" role="tabpanel"
         aria-labelledby="tabBtnGaleri" tabindex="0" hidden>
    <div class="pos-card">
        <div class="pos-card-head">
            <div>
                <h2 class="pos-card-title">Galeri Menu Halaman Depan</h2>
                <p class="pos-card-sub">Foto pada bagian "Sajian kami — Galeri menu" di beranda publik (khusus Owner).</p>
            </div>
            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm" data-modal-open="modalTambahGaleri">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Foto Galeri
            </button>
        </div>

        <div class="pos-table-wrap">
            <table class="pos-table">
                <thead>
                    <tr>
                        <th>Urutan</th>
                        <th>Foto</th>
                        <th>Judul Sajian</th>
                        <th>Kategori</th>
                        <th class="text-center">Status</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($galeriList as $g)
                        @php
                            $payloadGaleri = [
                                'id' => $g->id,
                                'judul' => $g->judul,
                                'kategori' => $g->kategori,
                                'urutan' => $g->urutan,
                                'crop' => $g->crop ? '1' : '0',
                                'aktif' => $g->aktif ? '1' : '0',
                            ];
                        @endphp
                        <tr>
                            <td class="num font-semibold">{{ $g->urutan }}</td>
                            <td>
                                <img src="{{ $g->foto_url }}" alt="{{ $g->judul }}"
                                     class="w-16 h-12 object-cover rounded-lg border border-[var(--border)]">
                            </td>
                            <td class="font-semibold text-[var(--fg)]">{{ $g->judul }}</td>
                            <td><span class="pos-badge pos-badge-neutral">{{ $g->kategori }}</span></td>
                            <td class="text-center">
                                <span class="pos-badge {{ $g->aktif ? 'pos-badge-positive' : 'pos-badge-neutral' }}">
                                    {{ $g->aktif ? 'Tampil' : 'Disembunyikan' }}
                                </span>
                            </td>
                            <td class="text-right">
                                <div class="pos-row-actions">
                                    <form action="{{ route('web.pengaturan.galeri.toggle', $g->id) }}" method="POST" class="m-0">
                                        @csrf
                                        <button type="submit" class="pos-btn pos-btn-secondary pos-btn-sm">
                                            {{ $g->aktif ? 'Sembunyikan' : 'Tampilkan' }}
                                        </button>
                                    </form>
                                    <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm"
                                            data-edit-galeri='@json($payloadGaleri)'
                                            aria-label="Edit galeri {{ $g->judul }}">
                                        <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i> Edit
                                    </button>
                                    <form action="{{ route('web.pengaturan.galeri.destroy', $g->id) }}" method="POST"
                                          class="m-0" data-confirm-delete="foto galeri &quot;{{ $g->judul }}&quot;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="pos-btn pos-btn-danger pos-btn-sm pos-btn-icon"
                                                aria-label="Hapus galeri {{ $g->judul }}">
                                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="pos-empty">
                                    <div class="pos-empty-icon"><i class="fa-solid fa-images" aria-hidden="true"></i></div>
                                    <p class="pos-empty-title">Belum ada foto galeri</p>
                                    <p class="pos-empty-hint">Tambahkan foto sajian terbaik agar tampil di beranda publik.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
{{-- ================= MODAL: TAMBAH OUTLET ================= --}}
<x-pos.modal id="modalTambahOutlet" title="Tambah Outlet Cabang" size="pos-modal-lg"
             subtitle="Shift standar, ketersediaan menu, dan inventori bahan outlet baru dibuat otomatis."
             :action="route('web.pengaturan.outlet.store')" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="to-kode">Kode Outlet <span class="req">*</span></label>
                <input type="text" id="to-kode" name="kode" class="pos-input" placeholder="OUT-03" required maxlength="20">
            </div>
            <div class="pos-field pos-col-8">
                <label class="pos-label" for="to-nama">Nama Outlet <span class="req">*</span></label>
                <input type="text" id="to-nama" name="nama" class="pos-input" placeholder="Cabang Merr Rungkut" required maxlength="100">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="to-alamat">Alamat Lengkap</label>
                <textarea id="to-alamat" name="alamat" class="pos-input" rows="2" placeholder="Jl. Raya Merr No. 45, Surabaya"></textarea>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="to-telepon">No. Telepon / WhatsApp</label>
                <input type="text" id="to-telepon" name="no_telepon" class="pos-input" placeholder="08123456789" maxlength="20">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="to-footer">Pesan Kaki Struk</label>
                <input type="text" id="to-footer" name="footer_struk" class="pos-input" placeholder="Terima kasih atas kunjungan Anda!">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="to-lat">Latitude GPS</label>
                <input type="number" step="0.0000001" id="to-lat" name="latitude" class="pos-input" placeholder="-7.3123456">
                <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm mt-2"
                        data-ambil-lokasi="to-lat|to-lon">
                    <i class="fa-solid fa-location-crosshairs mr-1" aria-hidden="true"></i>Ambil Lokasi Sekarang
                </button>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="to-lon">Longitude GPS</label>
                <input type="number" step="0.0000001" id="to-lon" name="longitude" class="pos-input" placeholder="112.7812345">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="to-radius">Radius Absen (Meter)</label>
                <input type="number" id="to-radius" name="radius_meter" class="pos-input" value="100" min="10">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="to-pajak">Pajak Outlet (%)</label>
                <input type="number" step="0.1" id="to-pajak" name="pajak_persen" class="pos-input" min="0" max="100" placeholder="Kosong = ikut global">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="to-kode-help">Catatan</label>
                <span class="pos-hint">Pajak kosong = pakai pajak global di Tab Sistem.</span>
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Outlet</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: METODE PEMBAYARAN ================= --}}
<x-pos.modal id="modalTambahMetode" title="Tambah Metode Pembayaran" validate
             :action="route('web.pengaturan.metode.store')">
    <x-slot:body>
        <div class="pos-field">
            <label class="pos-label" for="tm-nama">Nama Metode <span class="req">*</span></label>
            <input type="text" id="tm-nama" name="nama" class="pos-input" placeholder="Contoh: QRIS BCA / OVO" required maxlength="50">
        </div>
        <div class="pos-field">
            <label class="pos-label" for="tm-jenis">Kategori <span class="req">*</span></label>
            <select id="tm-jenis" name="jenis" class="pos-select" data-tom-select required>
                <option value="non_tunai">Non Tunai (Elektronik / Transfer)</option>
                <option value="tunai">Tunai (Cash)</option>
            </select>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Metode</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalEditMetode" title="Edit Metode Pembayaran" method="PUT" validate>
    <x-slot:body>
        <div class="pos-field">
            <label class="pos-label" for="em-nama">Nama Metode <span class="req">*</span></label>
            <input type="text" id="em-nama" name="nama" class="pos-input" required maxlength="50">
        </div>
        <div class="pos-field">
            <label class="pos-label" for="em-jenis">Kategori <span class="req">*</span></label>
            <select id="em-jenis" name="jenis" class="pos-select" data-tom-select required>
                <option value="non_tunai">Non Tunai (Elektronik / Transfer)</option>
                <option value="tunai">Tunai (Cash)</option>
            </select>
        </div>
        <div class="pos-field">
            <span class="pos-hint">
                Mengubah metode dari non-tunai jadi tunai tidak mengubah struk yang sudah tersimpan.
            </span>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Perubahan</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: AKUN PENGGUNA ================= --}}
<x-pos.modal id="modalTambahPengguna" title="Tambah Akun Pengguna" size="pos-modal-lg" validate
             :action="route('web.pengaturan.pengguna.store')">
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="tp-username">Username <span class="req">*</span></label>
                <input type="text" id="tp-username" name="username" class="pos-input" placeholder="kasir3" required maxlength="50" autocomplete="off">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="tp-password">Kata Sandi <span class="req">*</span></label>
                <input type="password" id="tp-password" name="password" class="pos-input" placeholder="Minimal 6 karakter" required minlength="6" autocomplete="new-password">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="tp-peran">Peran (Hak Akses) <span class="req">*</span></label>
                <select id="tp-peran" name="peran" class="pos-select" data-tom-select required>
                    <option value="kasir">Kasir (hanya POS &amp; absensi)</option>
                    <option value="admin">Admin Outlet</option>
                    <option value="owner">Owner (akses penuh)</option>
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="tp-outlet">Penempatan Outlet</label>
                <select id="tp-outlet" name="outlet_id" class="pos-select" data-tom-select>
                    <option value="">Semua Outlet (khusus owner)</option>
                    @foreach ($outlets as $ot)
                        <option value="{{ $ot->id }}">{{ $ot->nama }}</option>
                    @endforeach
                </select>
                <span class="pos-hint">Akun kasir wajib punya outlet, kalau tidak akan ditolak server.</span>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="tp-karyawan">Tautkan ke Karyawan</label>
                <select id="tp-karyawan" name="karyawan_id" class="pos-select" data-tom-select>
                    <option value="">-- Tanpa Karyawan --</option>
                    @foreach ($karyawanList as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }} ({{ $k->nip }})</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Buat Akun</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalEditPengguna" title="Edit Akun Pengguna" size="pos-modal-lg" method="PUT" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ep-username">Username <span class="req">*</span></label>
                <input type="text" id="ep-username" name="username" class="pos-input" required maxlength="50" autocomplete="off">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ep-peran">Peran <span class="req">*</span></label>
                <select id="ep-peran" name="peran" class="pos-select" data-tom-select required>
                    <option value="kasir">Kasir (hanya POS &amp; absensi)</option>
                    <option value="admin">Admin Outlet</option>
                    <option value="owner">Owner (akses penuh)</option>
                </select>
                <span class="pos-hint" id="ep-sandi">
                    Kata sandi tidak ikut diubah di sini. Pakai tombol Reset Sandi.
                </span>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ep-outlet">Penempatan Outlet</label>
                <select id="ep-outlet" name="outlet_id" class="pos-select" data-tom-select>
                    <option value="">Semua Outlet (khusus owner)</option>
                    @foreach ($outlets as $ot)
                        <option value="{{ $ot->id }}">{{ $ot->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ep-karyawan">Tautkan ke Karyawan</label>
                <select id="ep-karyawan" name="karyawan_id" class="pos-select" data-tom-select>
                    <option value="">-- Tanpa Karyawan --</option>
                    @foreach ($karyawanList as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }} ({{ $k->nip }})</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="pos-alert pos-alert-caution" role="note">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            <span>
                Peran owner utama tidak bisa diturunkan lewat form ini, dan promote akun kedua
                ditolak selama masih ada owner aktif — kalau tidak, dua orang bisa menutup kas
                bersamaan.
            </span>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Akun</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalResetSandi" title="Reset Kata Sandi" validate>
    <x-slot:body>
        <div class="pos-field">
            <label class="pos-label" for="rs-username">Username</label>
            <input type="text" id="rs-username" class="pos-input" readonly>
            <span class="pos-hint">Nama akun yang sandinya diganti. Tidak bisa diubah dari sini.</span>
        </div>
        <div class="pos-field">
            <label class="pos-label" for="rs-password">Kata Sandi Baru <span class="req">*</span></label>
            <input type="password" id="rs-password" name="password" class="pos-input"
                   placeholder="Minimal 6 karakter" required minlength="6" autocomplete="new-password">
            <span class="pos-hint">Akun langsung aktif dengan sandi baru — sampaikan ke pemiliknya lewat kanal pribadi.</span>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Sandi Baru</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: SHIFT KERJA ================= --}}
<x-pos.modal id="modalTambahShift" title="Tambah Shift Kerja" size="pos-modal-lg" validate
             :action="route('web.pengaturan.shift.store')">
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ts-outlet">Outlet <span class="req">*</span></label>
                <select id="ts-outlet" name="outlet_id" class="pos-select" data-tom-select required>
                    @foreach ($outlets as $ot)
                        <option value="{{ $ot->id }}">{{ $ot->nama ?? $ot->nama_outlet }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="ts-nama">Nama Shift <span class="req">*</span></label>
                <input type="text" id="ts-nama" name="nama" class="pos-input" placeholder="Contoh: Shift Malam" required maxlength="50">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="ts-mulai">Jam Mulai <span class="req">*</span></label>
                <input type="time" id="ts-mulai" name="jam_mulai" class="pos-input" required>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="ts-selesai">Jam Selesai <span class="req">*</span></label>
                <input type="time" id="ts-selesai" name="jam_selesai" class="pos-input" required>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="ts-toleransi">Toleransi Telat (Menit) <span class="req">*</span></label>
                <input type="number" id="ts-toleransi" name="toleransi_telat_menit" class="pos-input" value="15" min="0" required>
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Shift</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalEditShift" title="Edit Jam Shift" size="pos-modal-lg" method="PUT" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="es-nama">Nama Shift <span class="req">*</span></label>
                <input type="text" id="es-nama" name="nama" class="pos-input" required maxlength="50">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="es-mulai">Jam Mulai <span class="req">*</span></label>
                <input type="time" id="es-mulai" name="jam_mulai" class="pos-input" required>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="es-selesai">Jam Selesai <span class="req">*</span></label>
                <input type="time" id="es-selesai" name="jam_selesai" class="pos-input" required>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="es-aktif">Status Shift</label>
                <select id="es-aktif" name="aktif" class="pos-select" data-tom-select>
                    <option value="1">Aktif (bisa dipilih kasir)</option>
                    <option value="0">Nonaktif sementara</option>
                </select>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="es-toleransi">Toleransi Keterlambatan (Menit) <span class="req">*</span></label>
                <input type="number" id="es-toleransi" name="toleransi_telat_menit" class="pos-input" min="0" required>
                <span class="pos-hint">Clock-in melewati angka ini dihitung telat dan dikenakan potongan.</span>
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Perubahan</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: ATURAN BONUS OMSET ================= --}}
<x-pos.modal id="modalTambahBonus" title="Tambah Aturan Bonus Omset" size="pos-modal-lg" validate
             :action="route('web.pengaturan.bonus.store')">
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="tb-nama">Nama Aturan <span class="req">*</span></label>
                <input type="text" id="tb-nama" name="nama" class="pos-input"
                       placeholder="Bonus Target Omset Bulanan 30 Juta" required maxlength="100">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="tb-outlet">Outlet Berlaku</label>
                <select id="tb-outlet" name="outlet_id" class="pos-select" data-tom-select>
                    <option value="">Semua Outlet</option>
                    @foreach ($outlets as $ot)
                        <option value="{{ $ot->id }}">{{ $ot->nama ?? $ot->nama_outlet }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="tb-tipe">Tipe Bonus <span class="req">*</span></label>
                <select id="tb-tipe" name="tipe" class="pos-select" data-tom-select data-bonus-tipe required>
                    <option value="target_omset">Nominal Tetap (Rp)</option>
                    <option value="persen_omset">Persentase Omset (%)</option>
                </select>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="tb-omset">Target Omset Minimum (Rp) <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" step="any" id="tb-omset" name="omset_min" class="pos-input"
                           placeholder="30000000" min="0" required>
                </div>
                <span class="pos-hint">Omset bulanan outlet di bawah angka ini tidak menghasilkan bonus.</span>
            </div>
            <div class="pos-field pos-col-6" data-bonus-bagian="nominal">
                <label class="pos-label" for="tb-nominal">Nominal Bonus (Rp)</label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" step="any" id="tb-nominal" name="nominal" class="pos-input"
                           placeholder="500000" min="0" value="500000">
                </div>
            </div>
            <div class="pos-field pos-col-6" data-bonus-bagian="persen" hidden>
                <label class="pos-label" for="tb-persen">Persen Bonus</label>
                <div class="pos-input-group">
                    <input type="number" step="any" id="tb-persen" name="persen" class="pos-input"
                           placeholder="2.5" min="0" max="100" value="0" disabled>
                    <span class="pos-input-prefix" style="left:auto;right:.75rem">%</span>
                </div>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="tb-pembagian">Metode Pembagian <span class="req">*</span></label>
                <select id="tb-pembagian" name="pembagian" class="pos-select" data-tom-select required>
                    <option value="rata">Dibagi rata seluruh karyawan</option>
                    <option value="sesuai_hari_hadir">Proporsional sesuai hari hadir</option>
                    <option value="per_orang">Nominal penuh per orang</option>
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="tb-minhadir">Minimum Kehadiran (Hari) <span class="req">*</span></label>
                <input type="number" id="tb-minhadir" name="min_hari_hadir" class="pos-input" value="20" min="0" required>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="tb-mulai">Berlaku Mulai Tanggal <span class="req">*</span></label>
                <input type="date" id="tb-mulai" name="berlaku_mulai" class="pos-input" value="{{ date('Y-m-01') }}" required>
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Aturan</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalEditBonus" title="Edit Aturan Bonus Omset" size="pos-modal-lg" method="PUT" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="eb-nama">Nama Aturan <span class="req">*</span></label>
                <input type="text" id="eb-nama" name="nama" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="eb-outlet">Outlet Berlaku</label>
                <select id="eb-outlet" name="outlet_id" class="pos-select" data-tom-select>
                    <option value="">Semua Outlet</option>
                    @foreach ($outlets as $ot)
                        <option value="{{ $ot->id }}">{{ $ot->nama ?? $ot->nama_outlet }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="eb-tipe">Tipe Bonus <span class="req">*</span></label>
                <select id="eb-tipe" name="tipe" class="pos-select" data-tom-select data-bonus-tipe required>
                    <option value="target_omset">Nominal Tetap (Rp)</option>
                    <option value="persen_omset">Persentase Omset (%)</option>
                </select>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="eb-omset">Target Omset Minimum (Rp) <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" step="any" id="eb-omset" name="omset_min" class="pos-input" min="0" required>
                </div>
            </div>
            <div class="pos-field pos-col-6" data-bonus-bagian="nominal">
                <label class="pos-label" for="eb-nominal">Nominal Bonus (Rp)</label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" step="any" id="eb-nominal" name="nominal" class="pos-input" min="0">
                </div>
            </div>
            <div class="pos-field pos-col-6" data-bonus-bagian="persen" hidden>
                <label class="pos-label" for="eb-persen">Persen Bonus</label>
                <div class="pos-input-group">
                    <input type="number" step="any" id="eb-persen" name="persen" class="pos-input" min="0" max="100" disabled>
                    <span class="pos-input-prefix" style="left:auto;right:.75rem">%</span>
                </div>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="eb-pembagian">Metode Pembagian <span class="req">*</span></label>
                <select id="eb-pembagian" name="pembagian" class="pos-select" data-tom-select required>
                    <option value="rata">Dibagi rata seluruh karyawan</option>
                    <option value="sesuai_hari_hadir">Proporsional sesuai hari hadir</option>
                    <option value="per_orang">Nominal penuh per orang</option>
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="eb-minhadir">Minimum Kehadiran (Hari) <span class="req">*</span></label>
                <input type="number" id="eb-minhadir" name="min_hari_hadir" class="pos-input" min="0" required>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="eb-mulai">Berlaku Mulai Tanggal <span class="req">*</span></label>
                <input type="date" id="eb-mulai" name="berlaku_mulai" class="pos-input" required>
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Perubahan</button>
    </x-slot:footer>
</x-pos.modal>

{{-- ================= MODAL: JADWAL JAM OPERASIONAL 7 HARI ================= --}}
<x-pos.modal id="modalJamOperasional" title="Jadwal Jam Operasional" size="pos-modal-xl" method="PUT"
             subtitle="Hari yang ditutup tidak mengirim jam buka/tutup, sehingga tidak membekukan sisa jam terakhir yang diketik."
             validate>
    <x-slot:body>
        <div class="pos-card mb-3">
            <div class="pos-card-head">
                <div class="min-w-0">
                    <p class="pos-card-title">Atur Cepat</p>
                    <p class="pos-card-sub">Terapkan ke semua hari yang berstatus buka. Hari libur tidak tersentuh.</p>
                </div>
            </div>
            <div class="pos-card-body">
                <div class="pos-grid items-end">
                    <div class="pos-field pos-col-3">
                        <label class="pos-label" for="bulkJamBuka">Jam Buka Massal</label>
                        <input type="time" id="bulkJamBuka" value="10:00" class="pos-input">
                    </div>
                    <div class="pos-field pos-col-3">
                        <label class="pos-label" for="bulkJamTutup">Jam Tutup Massal</label>
                        <input type="time" id="bulkJamTutup" value="22:00" class="pos-input">
                    </div>
                    <div class="pos-field pos-col-6">
                        <span class="pos-label">Preset</span>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-jam-preset="10:00|22:00">10:00&ndash;22:00</button>
                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-jam-preset="09:00|21:00">09:00&ndash;21:00</button>
                            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-jam-preset="13:00|23:00">13:00&ndash;23:00</button>
                            <button type="button" class="pos-btn pos-btn-primary pos-btn-sm" data-jam-terapkan>
                                <i class="fa-solid fa-check-double" aria-hidden="true"></i> Terapkan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="pos-table-wrap">
            <div class="pos-table-scroll">
                <table class="pos-table">
                    <caption class="sr-only">
                        Jadwal buka-tutup per hari untuk outlet
                        <span id="jamOutletNama">—</span>.
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Hari</th>
                            <th scope="col" class="center">Status</th>
                            <th scope="col">Jam Buka</th>
                            <th scope="col">Jam Tutup</th>
                            <th scope="col" class="center">Ringkasan</th>
                        </tr>
                    </thead>
                    <tbody id="jamOperasionalBody">
                        <tr>
                            <td colspan="5">
                                <div class="pos-empty">
                                    <div class="pos-empty-icon"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i></div>
                                    <p class="pos-empty-title">Memuat jadwal 7 hari</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Jadwal 7 Hari
        </button>
    </x-slot:footer>
</x-pos.modal>

{{--
    Pemetaan baris -> modal.

    Dulu setiap tombol Edit menulis onclick="openEditXModal(id, nama, jam, ...)"
    dengan delapan argumen yang dirangkai di dalam string HTML. Nama yang
    mengandung tanda kutip saja sudah cukup untuk merusak atribut itu. Semua
    tombol baris sekarang membawa payload JSON, dan blok di bawah yang
    memutuskan field mana yang diisi dari key mana.

    Peta ini ditulis sebagai variabel PHP, bukan langsung jadi @json([...]).
    Directive @json hanya mengambil satu argumen yang dipotong di tanda
    kurung pertama, jadi larik yang ditulis multiline di dalamnya akan
    terpotong dan halaman gagal render.
--}}
@php
    $petaRowAction = [
        'modalEditMetode' => [
            'attr' => 'data-edit-metode',
            'actionBase' => url('/pengaturan/metode') . '/',
            'fields' => ['em-nama' => 'nama', 'em-jenis' => 'jenis'],
        ],
        'modalEditPengguna' => [
            'attr' => 'data-edit-pengguna',
            'actionBase' => url('/pengaturan/pengguna') . '/',
            'fields' => [
                'ep-username' => 'username',
                'ep-peran' => 'peran',
                'ep-outlet' => 'outlet_id',
                'ep-karyawan' => 'karyawan_id',
            ],
        ],
        'modalResetSandi' => [
            'attr' => 'data-reset-sandi',
            'actionBase' => url('/pengaturan/pengguna') . '/',
            'actionSuffix' => '/password',
            'fields' => ['rs-username' => 'username'],
        ],
        'modalEditShift' => [
            'attr' => 'data-edit-shift',
            'actionBase' => url('/pengaturan/shift') . '/',
            'fields' => [
                'es-nama' => 'nama',
                'es-mulai' => 'mulai',
                'es-selesai' => 'selesai',
                'es-toleransi' => 'toleransi',
                'es-aktif' => 'aktif',
            ],
        ],
        'modalEditBonus' => [
            'attr' => 'data-edit-bonus',
            'actionBase' => url('/pengaturan/aturan-bonus') . '/',
            'fields' => [
                'eb-nama' => 'nama',
                'eb-outlet' => 'outlet_id',
                'eb-tipe' => 'tipe',
                'eb-omset' => 'omset_min',
                'eb-nominal' => 'nominal',
                'eb-persen' => 'persen',
                'eb-pembagian' => 'pembagian',
                'eb-minhadir' => 'min_hari_hadir',
                'eb-mulai' => 'berlaku_mulai',
            ],
        ],
        'modalJamOperasional' => [
            'attr' => 'data-jam-outlet',
            'actionBase' => url('/pengaturan/outlet') . '/',
            'actionSuffix' => '/jam-operasional',
        ],
        'modalEditGaleri' => [
            'attr' => 'data-edit-galeri',
            'actionBase' => url('/pengaturan/galeri') . '/',
            'fields' => [
                'eg-judul' => 'judul',
                'eg-kategori' => 'kategori',
                'eg-urutan' => 'urutan',
                'eg-crop' => 'crop',
                'eg-aktif' => 'aktif',
            ],
        ],
    ];
@endphp

<x-pos.modal id="modalTambahGaleri" title="Tambah Foto Galeri Landing" size="pos-modal-md"
             :action="route('web.pengaturan.galeri.store')" enctype="multipart/form-data" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="tg-judul">Judul Sajian <span class="req">*</span></label>
                <input type="text" id="tg-judul" name="judul" class="pos-input" placeholder="Mis. Kebab Spesial Keju" required maxlength="100">
            </div>
            <div class="pos-field pos-col-8">
                <label class="pos-label" for="tg-kategori">Kategori <span class="req">*</span></label>
                <input type="text" id="tg-kategori" name="kategori" class="pos-input" placeholder="Mis. Kebab / Roti Maryam" required maxlength="60">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="tg-urutan">Urutan</label>
                <input type="number" id="tg-urutan" name="urutan" class="pos-input" value="{{ ($galeriList->max('urutan') ?? 0) + 1 }}" min="0">
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="tg-foto">File Foto (JPG/PNG/WebP, maks 4 MB) <span class="req">*</span></label>
                <input type="file" id="tg-foto" name="foto" class="pos-input" accept="image/jpeg,image/png,image/webp" required>
            </div>
            <div class="pos-field pos-col-12">
                <label class="inline-flex items-center gap-2 text-sm text-[var(--fg)] cursor-pointer">
                    <input type="checkbox" name="crop" value="1">
                    <span>Terapkan crop fokus atas (`lp-galeri-foto--crop`)</span>
                </label>
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Foto</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalEditGaleri" title="Edit Foto Galeri Landing" size="pos-modal-md"
             method="PUT" enctype="multipart/form-data" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="eg-judul">Judul Sajian <span class="req">*</span></label>
                <input type="text" id="eg-judul" name="judul" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-8">
                <label class="pos-label" for="eg-kategori">Kategori <span class="req">*</span></label>
                <input type="text" id="eg-kategori" name="kategori" class="pos-input" required maxlength="60">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="eg-urutan">Urutan</label>
                <input type="number" id="eg-urutan" name="urutan" class="pos-input" min="0">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="eg-crop">Crop Fokus</label>
                <select id="eg-crop" name="crop" class="pos-select">
                    <option value="0">Normal</option>
                    <option value="1">Crop Fokus</option>
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="eg-aktif">Status Tampil</label>
                <select id="eg-aktif" name="aktif" class="pos-select">
                    <option value="1">Tampil</option>
                    <option value="0">Disembunyikan</option>
                </select>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="eg-foto">Ganti Foto (opsional, maks 4 MB)</label>
                <input type="file" id="eg-foto" name="foto" class="pos-input" accept="image/jpeg,image/png,image/webp">
            </div>
        </div>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Perubahan</button>
    </x-slot:footer>
</x-pos.modal>
<script type="application/json" data-row-action>@json($petaRowAction)</script>
{{-- Modal penetapan PIN outlet. Owner hanya — rute ini dikecualikan dari
     gerbang PIN karena tanpa PIN tidak ada yang bisa membukanya. --}}
<x-pos.modal id="modalPinOutlet" title="Atur PIN Outlet" size="pos-modal-sm">
    <x-slot:body>
        <input type="hidden" name="id" id="pin-outlet-id" value="">

        <p class="text-xs text-[var(--fg-subtle)]">
            PIN ini dipakai setiap orang sebelum mengisi data atau menjual di outlet tersebut.
            Berlaku {{ \App\Support\KunciOutlet::MASA_MENIT }} menit sejak dibuka, lalu diminta lagi.
        </p>

        <div class="pos-field mt-3">
            <label class="pos-label" for="pin-baru">PIN Baru</label>
            <input type="password" id="pin-baru" name="pin" class="pos-input num text-center tracking-[0.4em]"
                   inputmode="numeric" minlength="4" maxlength="32" autocomplete="new-password"
                   placeholder="••••">
            <span class="pos-hint">Minimal 4 angka. Disimpan sebagai hash — tidak bisa dibaca kembali nanti.</span>
        </div>

        <label class="flex items-center gap-2 mt-3 text-xs text-[var(--fg)] cursor-pointer">
            <input type="checkbox" name="hapus_pin" id="hapus_pin" value="1" class="pos-checkbox">
            <span>Cabut PIN outlet ini (outlet menjadi tidak bisa dibuka)</span>
        </label>

        <div class="pos-alert pos-alert-warning mt-3 text-xs" data-sembunyi>
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            Mengganti atau mencabut PIN akan langsung menutup semua kunci outlet yang
            sedang aktif di perangkat mana pun.
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-ghost" data-modal-close>Batal</button>
        <button type="button" class="pos-btn pos-btn-primary" id="btnSimpanPin">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan PIN
        </button>
    </x-slot:footer>
</x-pos.modal>

<script>
    (function () {
        const inputId = document.getElementById('pin-outlet-id');
        const inputPin = document.getElementById('pin-baru');
        const checkHapus = document.querySelector('input[name="hapus_pin"]');
        const btn = document.getElementById('btnSimpanPin');
        if (!inputId || !btn) return;

        document.querySelectorAll('[data-set-pin]').forEach((tombol) => {
            tombol.addEventListener('click', () => {
                inputId.value = tombol.dataset.setPin;
                if (inputPin) inputPin.value = '';
                if (checkHapus) checkHapus.checked = false;
            });
        });

        btn.addEventListener('click', async () => {
            const id = inputId.value;
            if (!id) return;

            const hapus = checkHapus ? checkHapus.checked : false;
            const pin = inputPin ? inputPin.value : '';

            if (!hapus && pin.length < 4) {
                window.UI?.toast?.error?.('PIN belum diisi', 'Minimal 4 angka.');
                return;
            }

            btn.disabled = true;
            try {
                const res = await fetch(`/pengaturan/outlet/${id}/pin`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ pin, hapus_pin: hapus ? 1 : 0 }),
                });

                const data = await res.json().catch(() => ({}));

                if (res.ok) {
                    window.location.reload();
                } else {
                    window.UI?.toast?.error?.('Gagal menyimpan PIN', data.pesan || data.message || 'Terjadi kesalahan.');
                }
            } finally {
                btn.disabled = false;
            }
        });
    })();
</script>

<script>
    /*
     * "Ambil Lokasi Sekarang": koordinat outlet diisi dari GPS/posisi
     * browser (Geolocation API), jadi owner tidak perlu membuka peta
     * untuk mencari latitude/longitude manual. Aman dipakai di localhost
     * (browser memperlakukan 127.0.0.1/localhost sebagai konteks aman).
     *
     * Presisi browser di laptop ±10-100 m, jadi tombol ini mengisi titik
     * KASAR: untuk geofencing, berdiri di depan warung lalu simpan, dan
     * naikkan radius seperlunya. Titik tiap tombol ditentukan dari
     * data-ambil-lokasi="idLat|idLon" supaya satu handler melayani form
     * edit per-outlet dan form tambah tanpa duplikasi kode.
     */
    (function () {
        const PESAN_GALAT = {
            1: 'Izin lokasi ditolak browser. Aktifkan izin untuk situs ini lalu coba lagi.',
            2: 'Perangkat tidak bisa memberikan posisi. Pastikan GPS/lokasi aktif.',
            3: 'Waktu pencarian posisi habis. Coba lagi di tempat terbuka.',
        };

        document.querySelectorAll('[data-ambil-lokasi]').forEach((tombol) => {
            tombol.addEventListener('click', () => {
                const latEl = document.getElementById(tombol.dataset.ambilLokasi.split('|')[0]);
                const lonEl = document.getElementById(tombol.dataset.ambilLokasi.split('|')[1]);
                if (!latEl || !lonEl) return;

                if (!('geolocation' in navigator)) {
                    window.UI?.toast?.error?.('Browser tidak mendukung lokasi', 'Gunakan Chrome/Firefox terbaru, atau isi latitude/longitude manual.');
                    return;
                }
                if (!window.isSecureContext) {
                    window.UI?.toast?.error?.('Halaman tidak aman (bukan HTTPS/localhost)', 'Browser hanya memberi akses lokasi di HTTPS atau 127.0.0.1. Buka lewat http://127.0.0.1:8000.');
                    return;
                }

                const labelAsli = tombol.innerHTML;
                tombol.disabled = true;
                tombol.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1" aria-hidden="true"></i>Mencari posisi...';

                navigator.geolocation.getCurrentPosition(
                    (pos) => {
                        latEl.value = pos.coords.latitude.toFixed(7);
                        lonEl.value = pos.coords.longitude.toFixed(7);
                        tombol.disabled = false;
                        tombol.innerHTML = labelAsli;
                        window.UI?.toast?.success?.(
                            'Koordinat terisi',
                            'Akurasi ±' + Math.round(pos.coords.accuracy) + ' m. Geser/double-check titik sebelum disimpan bila akurasi besar.'
                        );
                    },
                    (err) => {
                        tombol.disabled = false;
                        tombol.innerHTML = labelAsli;
                        window.UI?.toast?.error?.('Gagal mengambil lokasi', PESAN_GALAT[err.code] || ('Kode ' + err.code + ': ' + err.message));
                    },
                    { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
                );
            });
        });
    })();
</script>
@endsection
