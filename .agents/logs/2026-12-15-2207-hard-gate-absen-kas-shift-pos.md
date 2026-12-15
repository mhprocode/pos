# Handoff Log — Hard Gate Absensi & Kas Shift Sebelum POS (Opsi A)

- **Tanggal:** 2026-12-15
- **Spec:** `.agents/specs/2026-12-15-2207-hard-gate-absen-kas-shift-pos.md`
- **Plan:** `.agents/plans/2026-12-15-2207-hard-gate-absen-kas-shift-pos.md`
- **Status:** Selesai & terverifikasi di Web/API dan Android POS (belum `git commit`).

---

## 1. Ringkasan Pekerjaan
1. **Backend (`c:\laragon\www\kebab-app\web`):**
   - Menambahkan [GerbangPos.php](file:///c:/laragon/www/kebab-app/web/app/Support/GerbangPos.php) sebagai sumber kebenaran tunggal untuk pengecekan:
     - Peran `owner` & `admin` otomatis bypass (`lolos = true`).
     - Peran `kasir` wajib punya `absensi` aktif hari bisnis ini (`hadir`/`telat`, `clock_out IS NULL`, bila punya `karyawan_id`) DAN `kas_shift` terbuka (`kas_fisik IS NULL`) di outlet terkait.
   - Menegakkan `GerbangPos::periksa()` pada `Web\PenjualanController::posIndex()` & `posBayar()`, `Api\PesananController::store()` (HTTP 422 `kode: gerbang_pos_belum_lengkap`), serta menyertakan `gerbang_pos` di `Api\DashboardController::ringkasan()`.
   - Endpoint antrean offline `POST /api/v1/pesanan/bulk` sengaja tetap terbuka agar transaksi offline tidak hilang.
2. **Web POS UI:**
   - Memperbarui [pos.blade.php](file:///c:/laragon/www/kebab-app/web/resources/views/penjualan/pos.blade.php) untuk menampilkan kartu checklist 2 langkah (**1. Absen Masuk** → `/absensi`, **2. Buka Kas Shift** → `/kas-shift`, plus tombol **Muat Ulang Status**) dan menyembunyikan layar POS bila `!$gerbangPos['lolos']`.
3. **Android POS (`d:\developer\android\kebab\android`):**
   - Menambahkan `GerbangPosDto` dan field `gerbangPos` di `DashboardRingkasanResponse` ([Models.kt](file:///d:/developer/android/kebab/android/app/src/main/java/id/bang_amir/kebab/model/Models.kt)).
   - Memperbarui [NavGraph.kt](file:///d:/developer/android/kebab/android/app/src/main/java/id/bang_amir/kebab/ui/navigation/NavGraph.kt) dan [PosScreen.kt](file:///d:/developer/android/kebab/android/app/src/main/java/id/bang_amir/kebab/ui/screens/PosScreen.kt) dengan `GerbangPosChecklistScreen` (checklist 2 langkah + tombol pintas ke **Absensi**, **Kas Shift**, dan **Muat Ulang Status**).

---

## 2. Hasil Verifikasi & Testing
- **Web PHPUnit (`HardGatePosTest|Batch1PerbaikanTest|Batch3Prioritas1Test|ApiPosTest`):** **23 passed, 190 assertions, 0 failed**.
- **`vendor/bin/pint --dirty`:** Bersih.
- **Android (`.\gradlew.bat testDebugUnitTest --no-daemon`):** **BUILD SUCCESSFUL** (seluruh 77 unit test lulus).
