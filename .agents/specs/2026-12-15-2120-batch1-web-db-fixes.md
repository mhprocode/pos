# Spec Batch 1 — Perbaikan DB, Timezone/BR-01, Sanitasi Nominal & Bug Operasional Web/API

- **Slug:** `2026-12-15-2120-batch1-web-db-fixes`
- **Tanggal:** 2026-12-15 21:20 WIB
- **Repo:** `c:\laragon\www\kebab-app\web`
- **Status:** Disetujui (Opsi B — Batch 1 dari 2)

---

## 1. Tujuan
Menyelesaikan seluruh bug inti Prioritas 1 pada lapisan Database/Migrasi, Timezone/BR-01, sanitasi nominal manusia (BR-04), aturan promo vs plafon diskon manual (BR-06), serta bug fungsional di `BahanController`, `ProdukController`, `KaryawanController`, `LaporanController`, `DashboardController`, dan `KasShiftController` (Web & API) tanpa merusak data riil di database `kabab`.

---

## 2. Scope In
1. **DB & Migrasi (Item 4b & 7):**
   - Perbaiki syntax error SQL (`CASE WHEN`) di `database/migrations/2026_10_04_000120_upgrade_v_kas_shift_metrics.php`.
   - Buat baseline skema database (`database/schema/mysql-schema.sql` via `php artisan schema:dump` atau migrasi guarded) agar database baru dapat di-migrate dari nol.
   - Tambah **forward-only migration** baru untuk memperbaiki `v_kas_shift` agar `kas_fisik = 0` dihitung selisihnya (`0 - kas_seharusnya`), bukan disamarkan menjadi `NULL` (hanya `kas_fisik IS NULL` yang menghasilkan `selisih = NULL`).
2. **Timezone & BR-01 (Item 5):**
   - Ubah `'timezone' => 'Asia/Jakarta'` di `config/app.php`.
   - Buat helper terpusat (mis. `App\Support\TanggalBisnis::tanggal()` / `bulan()`) yang menghitung `DATE(DATE_SUB(NOW(), INTERVAL 4 HOUR))` dan gantikan `date('Y-m-d')` / `now()->toDateString()` pada query operasional (`Web\DashboardController`, `Web\PenjualanController`, `Web\KasShiftController`, `Web\KaryawanController`, `Api\PesananController`, `Api\KasShiftController`, `Api\ProdukController`, `resources/views/layouts/admin.blade.php`).
3. **Sanitasi Nominal Manusia / BR-04 (Item 6):**
   - `Web\PenjualanController::lunasi()`: pakai `$this->cleanNumber()`, merge kembali ke `$request` sebelum `$request->validate()`.
   - `Web\PembelianController::validasi()`: bersihkan `items.*.jumlah` (`cleanDecimal`) & `items.*.harga_satuan` (`cleanNumber`) sebelum validate.
   - `Web\KasbonController::store()`: bersihkan `jumlah` (`cleanNumber`) sebelum validate.
   - `Web\KaryawanController::storeBonus()`: bersihkan `jumlah` (`cleanNumber`) sebelum validate.
   - `Web\TransferStokController::store()`: bersihkan array `jumlah.*` (`cleanDecimal`) sebelum validate.
   - `Api\KasShiftController::buka()` & `tutup()`: bersihkan `modal_awal` & `kas_fisik` (`cleanNumber`) sebelum validate.
4. **Promo > 10% vs Plafon Diskon Manual / BR-06 (Item 9):**
   - Pisahkan validasi plafon diskon manual (`Diskon::proses()` hanya mengecek diskon manual kasir/admin) dari nominal promo resmi (`Promo`), lalu gabungkan total diskonnya ke pesanan dan tetap menjaga `total_diskon <= subtotal` + cap `Promo::hitungDiskon()` maks `$subtotal` & `PromoController` maks `100%` untuk tipe `persen`.
5. **Bug `Web\BahanController` (Item 8):**
   - Perbaiki formula `nilai_kekurangan`: `SUM(CASE WHEN vs.stok_minimum > vs.jumlah_satuan_resep THEN b.harga_beli_terakhir * ((vs.stok_minimum - vs.jumlah_satuan_resep) / GREATEST(b.konversi, 0.0001)) ELSE 0 END)`.
   - Perbaiki filter `jenis_mutasi` di `dataMutasi()` agar cocok dengan ENUM DB (`pembelian`, `penjualan`, `transfer_masuk`, `transfer_keluar`, `batal_jual`, `selisih`, `awal`) serta opsi filter UI (`mutasi.blade.php` jika perlu).
   - Perbaiki konversi `stok_minimum_bawaan` di `store()` & `update()` (input dalam `satuan_stok` dikali `konversi` saat disimpan ke kolom `satuan_resep`), serta perbaiki pesan sukses `stokMinimum()` agar menampilkan angka dalam `satuan_stok` bukan `satuan_resep`.
6. **Bug Fungsional Web & API Lainnya (Item 11):**
   - `Web\ProdukController::update()`: pertahankan harga kustom outlet (`produk_outlet` yang berbeda dari harga master lama) secara default; hanya update baris yang masih mengikuti harga master lama, atau timpa semua jika user mencentang `terapkan_semua_outlet`.
   - `Web\KaryawanController`: `dataAbsensi()` sertakan `'telat'` & `'cuti'` di filter/counter (`hadir` = `hadir`/`telat`, `belum_pulang` & `jam_kerja` ikut `'telat'`); `buatPenggajian()` cek duplikat `(periode_mulai, periode_selesai)` dengan pesan validasi ramah; `storeAbsensiManual()` validasi format jam `H:i` dan tangani shift lewat tengah malam (`clock_out < clock_in` -> +1 hari).
   - `Web\LaporanController::index()`: perbaiki query `v_laba_rugi_persediaan` & `v_omset_bulanan` saat "Semua Outlet" agar tidak terpotong `limit(12)` sebelum agregasi per bulan (agregasi per bulan di SQL atau filter 12 bulan terakhir).
   - `Web\DashboardController::index()`: kurangi `pesanan.diskon` dan `pesanan.potongan_platform` pada `labaKotorToday` agar konsisten dengan `v_laba_rugi_bulanan`.
   - `Web\KasShiftController::tutup()` & `Api\KasShiftController::tutup()`: tolak penutupan ulang bila `kas_fisik !== null`; di `Api\KasShiftController::buka()` validasi `shift_id` milik `$targetOutletId`.

---

## 3. Scope Out (Ditunda ke Batch/Task Berikutnya)
- Batch 2: Perbaikan Android POS (Item 10 & 11 Android).
- Prioritas 2/3 lainnya (`Api\PesananController::batalkan()`, `sp_proses_transfer`, FK constraints massal, rate limiting, `KunciOutletController` open redirect, penghapusan `web.zip`/`scratch/`) — kecuali bila bersinggungan langsung.

---

## 4. Acceptance Criteria Terukur
1. `2026_10_04_000120` valid secara sintaks SQL; `v_kas_shift` menghitung `selisih = 0 - kas_seharusnya` ketika `kas_fisik = 0`, dan `NULL` hanya ketika `kas_fisik IS NULL`.
2. `config('app.timezone') === 'Asia/Jakarta'` dan tanggal bisnis pukul 00:00–03:59 WIB tetap memakai tanggal hari sebelumnya.
3. Input `"50.000"` / `"50.000,50"` / `"2,5"` tersimpan tepat di `lunasi`, `pembelian`, `kasbon`, `bonus`, `transfer`, dan `api/kas-shift`.
4. Kasir dapat memakai promo resmi > 10% (mis. 20%) tanpa ditolak plafon diskon manual 10%, sementara diskon manual kasir > 10% tetap ditolak.
5. `BahanController` menghitung `nilai_kekurangan >= 0` yang benar, filter mutasi bekerja untuk semua jenis ENUM, dan edit bahan mempertahankan `stok_minimum_bawaan` tanpa menyusut.
6. `ProdukController::update()` menjaga harga kustom outlet secara default.
7. `KaryawanController`, `LaporanController`, `DashboardController`, dan `KasShiftController` lolos test regresi dan test baru.
8. Seluruh test suite (`php artisan test` & `npm test`) hijau dan `vendor/bin/pint --dirty` bersih.
