# Spec Batch 3 — Penyelesaian Sisa Prioritas 1 (Blocker Rilis & Bug Inti)

- **Slug:** `2026-12-15-2150-batch3-sisa-prioritas1`
- **Tanggal:** 2026-12-15 21:50 WIB
- **Repo:** `c:\laragon\www\kebab-app\web`

---

## 1. Tujuan
Menuntaskan 3 blocker rilis terakhir dari Prioritas 1 hasil audit awal:
1. Memperbaiki `Api\PesananController::batalkan()` (urutan parameter `sp_batalkan_pesanan`, pembatasan peran `owner`/`admin`, dan penghapusan kebocoran `$e->getMessage()`).
2. Memperbaiki SQL crash 500 pada pencarian `Web\KasShiftController::data()`.
3. Memperbaiki `sp_proses_transfer` (transaksi atomik + `EXIT HANDLER` rollback + `FOR UPDATE` + perbaikan bug `CONTINUE HANDLER FOR NOT FOUND`) via forward-only migration, serta memanggilnya melalui `DatabaseProcedureService`.

---

## 2. Acceptance Criteria
1. `POST /api/v1/pesanan/{id}/batal` menolak `kasir` dengan HTTP `403`, memanggil `sp_batalkan_pesanan(pesanan_id, alasan, pengguna_id, kembalikan_stok)` dengan urutan benar untuk `owner`/`admin`, mengembalikan stok bahan, dan tidak membocorkan raw exception.
2. `GET /kas-shift/data?cari=...` mengembalikan HTTP `200` dan memfilter `v.outlet`, `v.kasir`, dan `v.catatan` tanpa error SQL `Unknown column`.
3. `sp_proses_transfer` melakukan `ROLLBACK` penuh saat item ke-2 gagal (stok item ke-1 tidak berubah dan tidak menjadi minus) serta memproses item ke-3 saat item ke-2 atau sebelumnya tidak punya baris `stok_bahan` (ditolak bersih bila stok 0).
4. Seluruh test baru Batch 3 + test regresi (`MatriksPeranApiTest`, `IzinDiskonAuditTransferTest`, `PenjualanBatalTest`) lulus dan `vendor/bin/pint --dirty` bersih.
