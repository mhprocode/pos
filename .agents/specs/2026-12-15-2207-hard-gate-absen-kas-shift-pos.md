# Spec — Hard Gate Absensi & Kas Shift Sebelum Masuk/Transaksi POS (Opsi A)

- **Slug:** `2026-12-15-2207-hard-gate-absen-kas-shift-pos`
- **Tanggal:** 2026-12-15 22:07 WIB
- **Repo:** `c:\laragon\www\kebab-app\web` & `d:\developer\android\kebab\android`

---

## 1. Tujuan
Menerapkan **Hard Gate Penuh (UI + Backend)** di Web POS dan Android POS sehingga pengguna berperan **`kasir`** wajib:
1. Sudah **Absen Masuk** (memiliki `absensi` hari bisnis ini berstatus `hadir` atau `telat` dengan `clock_out IS NULL`), DAN
2. Outlet sudah memiliki **Kas Shift aktif** (`kas_shift` terbuka dengan `kas_fisik IS NULL` pada tanggal bisnis ini)
sebelum dapat membuka antarmuka POS maupun membuat/membayar transaksi.

---

## 2. Aturan Bisnis & Edge Case
1. **Khusus Peran `kasir`:** Peran `owner` dan `admin` otomatis bypass (`lolos = true`).
2. **Multi-Kasir di Outlet Sama:** `absensi` dicek per `karyawan_id` kasir, sedangkan `kas_shift` dicek per `outlet_id` (kasir kedua tidak perlu membuka laci kas ganda).
3. **Kasir Tanpa `karyawan_id`:** Dianggap syarat absensi terpenuhi agar tidak terkunci permanen; syarat `kas_shift` tetap berlaku.
4. **Antrean Offline (`/api/v1/pesanan/bulk`):** Tetap diterima tanpa hard-block agar transaksi yang telanjur dicatat saat offline tidak hilang.
5. **Tanggal Bisnis (BR-01):** Memakai `App\Support\TanggalBisnis::tanggal()` (offset `-4 jam` WIB).

---

## 3. Acceptance Criteria
1. **Backend Web (`Web\PenjualanController::posBayar`) & API (`Api\PesananController::store`):**
   - Menolak `kasir` (HTTP 422 JSON / redirect error Web) jika belum absen masuk atau kas shift outlet belum dibuka.
   - Mengizinkan `kasir` setelah absensi aktif dan kas shift aktif tersedia.
   - Selalu mengizinkan `owner` dan `admin`.
2. **Web POS UI (`resources/views/penjualan/pos.blade.php`):**
   - Jika `!$gerbangPos['lolos']`, menampilkan kartu checklist 2 langkah (1. Absen Masuk → link `/absensi`, 2. Buka Kas Shift → link `/kas-shift`) dan menyembunyikan katalog/keranjang POS.
3. **Android POS UI (`PosScreen.kt`, `NavGraph.kt`, `Models.kt`):**
   - `GET /api/v1/dashboard/ringkasan` menyertakan objek `gerbang_pos`.
   - Saat kasir membuka `PosScreen` dalam kondisi `!gerbangPos.lolos`, layar menampilkan checklist 2 langkah dengan tombol pintas langsung ke `AbsensiScreen`, `KasShiftScreen`, dan tombol *"Muat Ulang Status"*.
4. **Testing:** PHPUnit test baru (`HardGatePosTest`), regresi Web/API, Pint bersih, dan Android `gradlew testDebugUnitTest` (termasuk test baru) lulus 100%.
