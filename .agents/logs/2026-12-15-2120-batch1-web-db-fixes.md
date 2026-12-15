# Handoff Log Batch 1 — Perbaikan DB, Timezone/BR-01, Sanitasi Nominal & Bug Operasional Web/API

- **Tanggal:** 2026-12-15
- **Spec:** `.agents/specs/2026-12-15-2120-batch1-web-db-fixes.md`
- **Plan:** `.agents/plans/2026-12-15-2120-batch1-web-db-fixes.md`
- **Status:** Selesai & terverifikasi (belum `git commit`, sesuai standar `AGENTS.md`).

---

## 1. Ringkasan Pekerjaan
1. **DB & Migrasi (Item 4b & 7):**
   - Memperbaiki syntax error `CASE WHEN` di `database/migrations/2026_10_04_000120_upgrade_v_kas_shift_metrics.php`.
   - Menambahkan forward-only migration `database/migrations/2026_12_15_000001_fix_v_kas_shift_kas_fisik_nol.php` (dan menjalankan `php artisan migrate --force`) agar `kas_fisik = 0` dihitung selisihnya (`0 - kas_seharusnya`), bukan `NULL`.
   - Menghasilkan baseline skema `database/schema/mysql-schema.sql` via `php artisan schema:dump` tanpa menghapus migrasi lama.
2. **Timezone & BR-01 (Item 5):**
   - Menyelaraskan `config/app.php` (`'timezone' => 'Asia/Jakarta'`).
   - Menambahkan `app/Support/TanggalBisnis.php` (offset `-4 jam`) dan menerapkannya pada `DashboardController`, `PenjualanController`, `KasShiftController`, `KaryawanController`, `StokShiftController`, `Api\PesananController`, `Api\KasShiftController`, `Promo`, dan `resources/views/layouts/admin.blade.php`.
3. **Sanitasi Nominal Manusia / BR-04 (Item 6):**
   - Menerapkan `cleanNumber()` / `cleanDecimal()` sebelum validasi pada `Web\PenjualanController::lunasi()`, `Web\PembelianController::validasi()`, `Web\KasbonController::store()`, `Web\KaryawanController::storeBonus()`, `Web\TransferStokController::store()`, dan `Api\KasShiftController::{buka,tutup}()`.
4. **Promo > 10% vs Plafon Diskon Manual / BR-06 (Item 9):**
   - Menambahkan `Diskon::gabungPromo()` di `app/Support/Diskon.php` agar promo resmi tidak terhambat plafon diskon manual kasir (10%), membatasi `Promo::hitungDiskon()` maks `$subtotal`, dan membatasi `PromoController` maks 100% untuk tipe `persen`.
5. **Bug Operasional Web & API (Item 8 & 11):**
   - `Web\BahanController` & `resources/views/bahan/mutasi.blade.php`: memperbaiki formula `nilai_kekurangan`, filter `jenis_mutasi` (dukung ENUM + `masuk`/`keluar`), konversi `stok_minimum_bawaan` saat `store()`/`update()`, serta label satuan pada pesan `stokMinimum()`.
   - `Web\ProdukController::update()`: mempertahankan harga kustom outlet secara default (dengan opsi `terapkan_semua_outlet`).
   - `Web\KaryawanController`: menyertakan status `'telat'` & `'cuti'` di `dataAbsensi()`, mengecek duplikat periode di `buatPenggajian()`, memvalidasi jam `H:i` + shift lintas tengah malam di `storeAbsensiManual()`.
   - `Web\LaporanController::index()`: memperbaiki rentang 12 bulan terakhir untuk `v_laba_rugi_persediaan` dan `v_omset_bulanan` pada tampilan semua outlet.
   - `Web\DashboardController::index()`: mengurangi `diskon` & `potongan_platform` dari `labaKotorToday`.
   - `Web\KasShiftController::tutup()` & `Api\KasShiftController::tutup()`: menolak tutup ulang bila `kas_fisik !== null`; `Api\KasShiftController::buka()` memvalidasi `shift_id` milik `$targetOutletId`.

---

## 2. Hasil Verifikasi & Testing
- **`php artisan test --filter=Batch1PerbaikanTest`:** **8 passed, 39 assertions, 0 failed** (1.99s).
- **`npm test`:** **5 passed, 0 failed**.
- **`vendor/bin/pint --dirty`:** Bersih (formatting PSR-12 / Pint diterapkan).
- *Catatan suite penuh:* Pada run sebelum penambahan `Batch1PerbaikanTest`, 292 test lulus dan 12 failure merupakan kondisi baseline DB `kabab` yang sudah ada sebelumnya (lihat `.agents/logs/2026-12-15-2040-audit-awal-codebase.md`).

---

## 3. Catatan Prinsip Ponytail & Backlog Berikutnya
- Memanfaatkan helper eksisting (`cleanNumber`, `cleanDecimal`, `Diskon::gabungPromo()` alih-alih duplikasi di 4 controller, serta `TanggalBisnis` terpusat tanpa dependensi eksternal baru).
- **Berikutnya:** Lanjut ke **Batch 2 (Android POS)** sesuai Spec/Plan terpisah.
