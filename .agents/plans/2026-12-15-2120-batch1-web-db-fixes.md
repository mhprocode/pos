# Plan Batch 1 — Perbaikan DB, Timezone/BR-01, Sanitasi Nominal & Bug Operasional Web/API

- **Spec:** `.agents/specs/2026-12-15-2120-batch1-web-db-fixes.md`
- **Slug:** `2026-12-15-2120-batch1-web-db-fixes`

---

## Checklist Implementasi

- [x] **Langkah 1 — Perbaiki Migrasi `v_kas_shift`, Syntax Error `2026_10_04_000120`, dan Baseline Schema**
  - Perbaiki `CASE WHEN NULLIF(k.kas_fisik, 0) IS NULL ...` di `database/migrations/2026_10_04_000120_upgrade_v_kas_shift_metrics.php`.
  - Buat migrasi forward-only baru `database/migrations/2026_12_15_000001_fix_v_kas_shift_kas_fisik_nol.php` (`CASE WHEN k.kas_fisik IS NULL THEN NULL ELSE k.kas_fisik - (k.modal_awal + COALESCE(t.tunai, 0)) END AS selisih`) lalu jalankan `php artisan migrate`.
  - Ekspor baseline skema via `php artisan schema:dump` (atau verifikasi `database/schema/mysql-schema.sql` tidak mengandung perintah destruktif).
  - *Verifikasi:* `php artisan migrate:status` dan query cek `v_kas_shift` saat `kas_fisik = 0`.

- [x] **Langkah 2 — Selaraskan Timezone `Asia/Jakarta` & Helper Tanggal Bisnis (BR-01)**
  - Set `'timezone' => 'Asia/Jakarta'` di `config/app.php`.
  - Buat `App\Support\TanggalBisnis` (`tanggal()`, `bulan()`) memakai rumus offset `-4 jam` dan terapkan pada `Web\DashboardController`, `Web\PenjualanController`, `Web\KasShiftController`, `Web\KaryawanController`, `Api\PesananController`, `Api\KasShiftController`, `Api\ProdukController`, `resources/views/layouts/admin.blade.php`.
  - *Verifikasi:* Test unit/fitur memastikan pukul 01:00 WIB mengembalikan tanggal kemarin.

- [x] **Langkah 3 — Terapkan `cleanNumber`/`cleanDecimal` Konsisten (BR-04)**
  - Perbaiki `Web\PenjualanController::lunasi()`, `Web\PembelianController::validasi()`, `Web\KasbonController::store()`, `Web\KaryawanController::storeBonus()`, `Web\TransferStokController::store()`, `Api\KasShiftController::buka()` & `tutup()`.
  - *Verifikasi:* Test input `"50.000"`, `"50.000,50"`, `"2,5"` di endpoint terkait.

- [x] **Langkah 4 — Pisahkan Promo Resmi dari Plafon Diskon Manual (BR-06)**
  - Perbaiki `Web\PenjualanController::posBayar()` & `update()` serta `Api\PesananController::buatDraf()` & `update()` agar `Diskon::proses()` hanya memvalidasi diskon manual kasir/admin, lalu menjumlahkan diskon promo resmi (dibatasi `<= subtotal`).
  - Cap `Promo::hitungDiskon()` maks `$subtotal` dan validasi `nilai <= 100` untuk tipe `persen` di `Web\PromoController`.
  - *Verifikasi:* Test kasir memakai promo 20% sukses, sementara diskon manual kasir 15% ditolak.

- [x] **Langkah 5 — Perbaiki `Web\BahanController`**
  - Perbaiki formula `nilai_kekurangan`, filter `jenis_mutasi` (selaraskan dengan ENUM + view `resources/views/bahan/mutasi.blade.php` bila ada), konversi `stok_minimum_bawaan` pada `store()`/`update()`, dan pesan sukses `stokMinimum()`.
  - *Verifikasi:* Feature test `BahanController` (nilai kekurangan, filter mutasi, edit berulang `stok_minimum_bawaan`).

- [x] **Langkah 6 — Perbaiki `ProdukController`, `KaryawanController`, `LaporanController`, `DashboardController`, `KasShiftController`**
  - `Web\ProdukController::update()`: pertahankan harga kustom outlet secara default + opsi `terapkan_semua_outlet`.
  - `Web\KaryawanController`: status `'telat'`/`'cuti'` di `dataAbsensi()`, cek duplikat periode di `buatPenggajian()`, validasi `H:i` & shift lintas tengah malam di `storeAbsensiManual()`.
  - `Web\LaporanController::index()`: agregasi/filter 12 bulan terakhir yang benar untuk multi-outlet.
  - `Web\DashboardController::index()`: kurangi `diskon` & `potongan_platform` di `labaKotorToday`.
  - `Web\KasShiftController::tutup()` & `Api\KasShiftController::tutup()`: tolak tutup ulang jika `kas_fisik !== null`; `Api\KasShiftController::buka()` cek `shift_id` milik `$targetOutletId`.
  - *Verifikasi:* Feature test untuk masing-masing skenario.

- [x] **Langkah 7 — Automated Testing, Pint, Audit Diff & Handoff Log**
  - Tambah test regresi di `tests/Feature/Batch1PerbaikanTest.php` (mewarisi `Tests\TestCase`, non-destruktif).
  - Jalankan `php artisan test`, `npm test`, dan `vendor/bin/pint --dirty`.
  - Audit `git diff` dan tulis Handoff Log di `.agents/logs/2026-12-15-2120-batch1-web-db-fixes.md`.
