# Plan Batch 3 — Penyelesaian Sisa Prioritas 1

- **Spec:** `.agents/specs/2026-12-15-2150-batch3-sisa-prioritas1.md`
- **Slug:** `2026-12-15-2150-batch3-sisa-prioritas1`

---

## Checklist Implementasi

- [x] **Langkah 1 — Perbaiki `Api\PesananController::batalkan()`**
  - Batasi peran hanya `owner` dan `admin` (403 untuk `kasir`).
  - Perbaiki urutan argumen `CALL sp_batalkan_pesanan(?, ?, ?, ?)` menjadi `[$pesanan->id, $validated['alasan'], $user->id, $kembalikanStok ? 1 : 0]`.
  - Hapus kebocoran `$e->getMessage()` (log ke `Log::error`, kembalikan pesan aman Bahasa Indonesia).

- [x] **Langkah 2 — Perbaiki `Web\KasShiftController::data()`**
  - Ganti `v.outlet_nama` -> `v.outlet` dan `v.kasir_nama` -> `v.kasir` pada klausa pencarian `cari`.

- [x] **Langkah 3 — Perbaiki `sp_proses_transfer` & `Web\TransferStokController::proses()`**
  - Buat forward-only migration `database/migrations/2026_12_15_000002_fix_sp_proses_transfer_transaksi_dan_cursor.php` dengan `START TRANSACTION`, `EXIT HANDLER FOR SQLEXCEPTION` (`ROLLBACK; RESIGNAL;`), `FOR UPDATE`, dan `COALESCE(MAX(...))` agar `NOT FOUND` handler tidak tertembak oleh `SELECT`.
  - Jalankan `php artisan migrate --force`.
  - Gunakan `DatabaseProcedureService::statement()` di `Web\TransferStokController::proses()`.

- [x] **Langkah 4 — Testing, Pint, Audit Diff & Handoff Log**
  - Tambah `tests/Feature/Batch3Prioritas1Test.php` dan jalankan PHPUnit + `vendor/bin/pint --dirty`.
  - Tulis `.agents/logs/2026-12-15-2150-batch3-sisa-prioritas1.md`.
