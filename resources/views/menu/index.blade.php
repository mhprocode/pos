@extends('layouts.admin')

@section('title', 'Menu & Resep')
@section('page_title', 'Menu & Resep')

@section('content')

<x-pos.page
    title="Menu & Resep"
    :subtitle="'Harga, HPP, dan margin dihitung dari resep yang aktif. Sisa porsi mengikuti stok bahan di outlet ' . ($outlets->firstWhere('id', $selectedOutletId)?->nama ?? '—') . '.'"
    icon="fa-solid fa-burger">
    <x-slot:actions>
        <a href="{{ route('web.pengaturan.index', ['tab' => 'kategori']) }}" class="pos-btn pos-btn-secondary">
            <i class="fa-solid fa-tags" aria-hidden="true"></i> Kategori
        </a>
        <button type="button" class="pos-btn pos-btn-primary" data-modal-open="modalProduk">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Menu
        </button>
    </x-slot:actions>
</x-pos.page>

<div class="pos-kpis">
    <x-pos.kpi label="Jumlah Menu" icon="fa-solid fa-burger"
               counter="total" format="count" live hint="Termasuk menu nonaktif" />

    <x-pos.kpi label="Menu Aktif" icon="fa-solid fa-circle-check" tone="positive"
               counter="aktif" format="count" live hint="Bisa dijual di kasir" />

    <x-pos.kpi label="Stok Habis" icon="fa-solid fa-box-open" tone="caution"
               counter="habis" format="count" live hint="Sisa porsi nol" />

    <x-pos.kpi label="Margin Rata" icon="fa-solid fa-percent" tone="info"
               counter="margin_rata" format="angka" live hint="Persen, yang ber resep" />

    <x-pos.kpi label="Menu Merugi" icon="fa-solid fa-arrow-trend-down" tone="negative"
               counter="merugi" format="count" live hint="HPP di atas harga jual" />

    <x-pos.kpi label="Nilai Stok" icon="fa-solid fa-sack-dollar"
               counter="nilai_stok" format="rupiah" live hint="Sisa porsi × harga" />
</div>

<x-pos.filters>
    <x-pos.select name="kategori_id" label="Kategori" id="menu-kategori"
                  :options="$kategoriList->pluck('nama', 'id')->all()"
                  placeholder="Semua kategori" width="w-[12rem]" />

    <x-pos.select name="jenis" label="Jenis" id="menu-jenis"
                  :options="['racikan' => 'Racikan', 'beli_jadi' => 'Beli Jadi', 'paket' => 'Paket Combo']"
                  placeholder="Semua jenis" width="w-[10rem]" />

    <x-pos.select name="status" label="Status" id="menu-status"
                  :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'habis' => 'Stok Habis']"
                  placeholder="Semua status" width="w-[11rem]" />
</x-pos.filters>

<x-pos.table
    id="menu"
    :url="route('web.produk.data', ['outlet_id' => $selectedOutletId])"
    search-param="q"
    search-placeholder="Cari nama menu atau kode…"
    :page-length="25"
    :order="[[1, 'asc']]"
    :filters="['kategori_id' => '#menu-kategori', 'jenis' => '#menu-jenis', 'status' => '#menu-status']"
    :columns="[
        ['data' => 'kode', 'title' => 'Kode', 'sortable' => true, 'mobile' => 'sub', 'class' => 'nowrap'],
        ['data' => 'nama', 'title' => 'Menu', 'sortable' => true, 'mobile' => 'title'],
        ['data' => 'harga', 'title' => 'Harga Jual', 'sortable' => true, 'align' => 'right'],
        ['data' => 'hpp', 'title' => 'HPP', 'sortable' => true, 'align' => 'right', 'mobile' => 'sub'],
        ['data' => 'margin', 'title' => 'Margin', 'sortable' => true, 'align' => 'center', 'mobile' => 'status'],
        ['data' => 'sisa', 'title' => 'Sisa Porsi', 'sortable' => true, 'align' => 'right', 'mobile' => 'amount'],
        ['data' => 'status', 'title' => 'Status', 'align' => 'center'],
        ['data' => 'aksi', 'title' => '', 'sortable' => false, 'mobile' => 'action'],
    ]" />

<x-pos.modal id="modalProduk" title="Tambah Menu" size="pos-modal-lg"
             subtitle="Setelah menu dibuat, lengkapi resepnya agar HPP dan margin terhitung."
             :action="route('web.produk.store')" enctype="multipart/form-data" validate>
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="p-kode">Kode Menu <span class="req">*</span></label>
                <input type="text" id="p-kode" name="kode" class="pos-input" placeholder="KBB-01" required maxlength="20">
            </div>
            <div class="pos-field pos-col-8">
                <label class="pos-label" for="p-nama">Nama Menu <span class="req">*</span></label>
                <input type="text" id="p-nama" name="nama" class="pos-input" placeholder="Kebab Daging Sapi Sedang" required maxlength="100">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="p-kategori">Kategori <span class="req">*</span></label>
                <select id="p-kategori" name="kategori_id" class="pos-select" data-tom-select data-allow-empty-option required>
                    <option value="">Pilih kategori</option>
                    @foreach($kategoriList as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="p-kategori-baru">Kategori Baru <span class="text-[var(--fg-subtle)] font-normal">(opsional)</span></label>
                <input type="text" id="p-kategori-baru" name="kategori_nama_baru" class="pos-input" placeholder="Isi bila kategori belum ada" maxlength="50">
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="p-jenis">Jenis <span class="req">*</span></label>
                <select id="p-jenis" name="jenis" class="pos-select" data-tom-select required>
                    <option value="racikan">Racikan (pakai resep)</option>
                    <option value="beli_jadi">Beli Jadi / Siap Saji</option>
                    <option value="paket">Paket Combo / Bundling</option>
                </select>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="p-harga">Harga Jual <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="p-harga" name="harga_jual" class="pos-input" step="0.01" min="0" required>
                </div>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="p-harga-online">Harga Online</label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="p-harga-online" name="harga_online" class="pos-input" step="0.01" min="0">
                </div>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-switch">
                    <input type="checkbox" name="aktif" value="1" checked>
                    <span class="pos-switch-track" aria-hidden="true"></span>
                    <span class="pos-switch-label">Tampilkan menu ini di kasir</span>
                </label>
            </div>
            <div class="pos-field pos-col-12">
                <label class="pos-label" for="p-foto">Foto Menu <span class="text-[var(--fg-subtle)] font-normal">(opsional)</span></label>
                <input type="file" id="p-foto" name="foto" class="pos-input" accept="image/jpeg,image/png,image/webp">
                <span class="pos-hint">JPG/PNG/WebP maks 4 MB — otomatis dikecilkan ke 800 px. Bisa juga dipasang nanti lewat tombol Foto di tabel.</span>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Menu</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalFotoProduk" title="Foto Menu" size="pos-modal"
             subtitle="Foto tampil di halaman menu publik dan kartu produk pada kasir web (tidak dikirim ke aplikasi Android)."
             enctype="multipart/form-data">
    <x-slot:body>
        <div class="mb-3">
            <p class="pos-label mb-1">Foto saat ini</p>
            <div id="pf-current" class="hidden items-center gap-3">
                <img id="pf-preview" alt="Foto menu" class="h-20 w-20 rounded-xl object-cover ring-1 ring-[var(--line)]">
                <span class="text-xs text-[var(--fg-subtle)]">Foto dipasang otomatis dikecilkan ke sisi terpanjang 800 px.</span>
            </div>
            <p id="pf-kosong" class="text-xs text-[var(--fg-subtle)]">Menu ini belum punya foto.</p>
        </div>
        <div class="pos-field">
            <label class="pos-label" for="pf-file">Pasang / ganti foto</label>
            <input type="file" id="pf-file" name="foto" class="pos-input" accept="image/jpeg,image/png,image/webp">
            <span class="pos-hint">JPG/PNG/WebP, maksimal 4 MB. Berkas lama dihapus saat diganti.</span>
        </div>
        <label class="pos-switch mt-3">
            <input type="checkbox" id="pf-hapus" name="hapus" value="1">
            <span class="pos-switch-track" aria-hidden="true"></span>
            <span class="pos-switch-label">Hapus foto (kosongkan kolom berkas)</span>
        </label>
    </x-slot:body>
    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Foto</button>
    </x-slot:footer>
</x-pos.modal>

<x-pos.modal id="modalEditProduk" title="Edit Menu" size="pos-modal-lg" method="PUT">
    <x-slot:body>
        <div class="pos-grid">
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="pe-kode">Kode Menu</label>
                <input type="text" id="pe-kode" class="pos-input" readonly>
            </div>
            <div class="pos-field pos-col-8">
                <label class="pos-label" for="pe-nama">Nama Menu <span class="req">*</span></label>
                <input type="text" id="pe-nama" name="nama" class="pos-input" required maxlength="100">
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="pe-kategori">Kategori <span class="req">*</span></label>
                <select id="pe-kategori" name="kategori_id" class="pos-select" data-tom-select required>
                    <option value="">Pilih kategori</option>
                    @foreach($kategoriList as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pos-field pos-col-6">
                <label class="pos-label" for="pe-jenis">Jenis <span class="req">*</span></label>
                <select id="pe-jenis" name="jenis" class="pos-select" data-tom-select required>
                    <option value="racikan">Racikan</option>
                    <option value="beli_jadi">Beli Jadi</option>
                    <option value="paket">Paket Combo</option>
                </select>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="pe-harga">Harga Jual <span class="req">*</span></label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="pe-harga" name="harga_jual" class="pos-input" step="0.01" min="0" required>
                </div>
            </div>
            <div class="pos-field pos-col-4">
                <label class="pos-label" for="pe-harga-online">Harga Online</label>
                <div class="pos-input-group">
                    <span class="pos-input-prefix">Rp</span>
                    <input type="number" id="pe-harga-online" name="harga_online" class="pos-input" step="0.01" min="0">
                </div>
            </div>
            <div class="pos-field pos-col-4">
                <span class="pos-label">Status</span>
                <label class="pos-switch">
                    <input type="checkbox" id="pe-aktif" name="aktif" value="1" checked>
                    <span class="pos-switch-track" aria-hidden="true"></span>
                    <span class="pos-switch-label" id="pe-aktif-label">Tampil di kasir</span>
                </label>
            </div>
        </div>
    </x-slot:body>

    <x-slot:footer>
        <button type="button" class="pos-btn pos-btn-secondary" data-modal-close>Batal</button>
        <button type="submit" class="pos-btn pos-btn-primary">Simpan Perubahan</button>
    </x-slot:footer>
</x-pos.modal>

{{-- Peta aksi baris: tombol di tabel mengisi modal edit ini. --}}
<script type="application/json" data-row-action>
{
"modalFotoProduk": {
    "attr": "data-foto-produk",
    "actionBase": "{{ url('/produk') }}/",
    "actionSuffix": "/foto"
},
"modalEditProduk": {
    "attr": "data-edit-produk",
    "actionBase": "{{ url('/produk') }}/",
    "fields": {
        "pe-kode": "kode",
        "pe-nama": "nama",
        "pe-kategori": "kategori_id",
        "pe-jenis": "jenis",
        "pe-harga": "harga_jual",
        "pe-harga-online": "harga_online",
        "pe-aktif": "aktif"
    }
} }
</script>

<script>
    /*
     * Pratinjau modal Foto. Perintah pengisian form (action, fields) sudah
     * ditangani modul row-action generik; yang tersisa hanyalah gambar
     * pratinjau — elemen yang tidak bisa diisi lewat mekanisme "value", jadi
     * dibaca terpisah dari payload tombol yang sama.
     */
    (function () {
        document.body.addEventListener('click', (e) => {
            const pemicu = e.target.closest('[data-foto-produk]');
            if (!pemicu) return;

            let data = {};
            try { data = JSON.parse(pemicu.getAttribute('data-foto-produk')) || {}; } catch (err) { return; }

            const gambar = document.getElementById('pf-preview');
            const current = document.getElementById('pf-current');
            const kosong = document.getElementById('pf-kosong');
            const file = document.getElementById('pf-file');
            const hapus = document.getElementById('pf-hapus');

            if (file) file.value = '';
            if (hapus) hapus.checked = false;

            if (data.foto && gambar) {
                gambar.src = '/storage/' + data.foto;
                current?.classList.remove('hidden');
                current?.classList.add('flex');
                if (kosong) kosong.classList.add('hidden');
            } else {
                current?.classList.add('hidden');
                current?.classList.remove('flex');
                if (kosong) kosong.classList.remove('hidden');
            }
        });
    })();
</script>

@endsection