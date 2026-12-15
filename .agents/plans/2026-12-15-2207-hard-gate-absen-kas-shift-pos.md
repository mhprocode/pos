# Plan — Hard Gate Absensi & Kas Shift Sebelum POS (Opsi A)

- **Spec:** `.agents/specs/2026-12-15-2207-hard-gate-absen-kas-shift-pos.md`
- **Slug:** `2026-12-15-2207-hard-gate-absen-kas-shift-pos`

---

## Checklist Implementasi

- [x] **Langkah 1 — Buat `App\Support\GerbangPos` & Terapkan di Backend Web/API**
  - Buat `app/Support/GerbangPos.php`.
  - Terapkan di `Web\PenjualanController::posIndex()` & `posBayar()`.
  - Terapkan di `Api\PesananController::store()` dan tambahkan `gerbang_pos` pada `Api\DashboardController::ringkasan()`.

- [x] **Langkah 2 — Buat UI Checklist 2 Langkah di Web POS**
  - Perbarui `resources/views/penjualan/pos.blade.php` untuk menampilkan kartu checklist 2 langkah saat `!$gerbangPos['lolos']` dan mengunci layar POS.

- [x] **Langkah 3 — Buat UI Checklist 2 Langkah di Android POS**
  - Tambah `GerbangPosDto` di `Models.kt` dan field `gerbangPos` di `DashboardRingkasanResponse`.
  - Perbarui `NavGraph.kt` dan `PosScreen.kt` untuk memuat status gerbang dan menampilkan kartu checklist 2 langkah dengan tombol pintas ke `Absensi` & `Kas Shift`.

- [x] **Langkah 4 — Automated Testing (PHPUnit + Gradle), Pint & Handoff Log**
  - Buat `tests/Feature/HardGatePosTest.php` dan sesuaikan test kasir eksisting bila perlu.
  - Jalankan PHPUnit, `vendor/bin/pint --dirty`, dan `.\gradlew.bat testDebugUnitTest`.
  - Tulis Handoff Log di `.agents/logs/2026-12-15-2207-hard-gate-absen-kas-shift-pos.md`.
