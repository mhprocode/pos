# Handoff Log Batch 2 — Perbaikan Bug Transaksi Inti & UI Android POS

- **Tanggal:** 2026-12-15
- **Spec:** `.agents/specs/2026-12-15-2130-batch2-android-pos-fixes.md`
- **Plan:** `.agents/plans/2026-12-15-2130-batch2-android-pos-fixes.md`
- **Repo:** `d:\developer\android\kebab\android`
- **Status:** Selesai & terverifikasi (belum `git commit`, sesuai standar `AGENTS.md`).

---

## 1. Ringkasan Pekerjaan
1. **Startup 401 Storm & Reset State Logout:**
   - Mengawal `init {}` pada `PosViewModel`, `AbsensiViewModel`, dan `KasShiftViewModel` dengan `repository.session.isLoggedIn()`, serta `mulaiSinkronOtomatis()` agar tidak menembak endpoint terproteksi sebelum login.
   - Menambahkan `resetState()` pada ketiga ViewModel dan `PenyimpananLokal.bersihkanSesiAkun()` yang dipanggil pada `onLogout` dan `sesiHabis` di `NavGraph.kt`.
   - Menambahkan `LaunchedEffect(Unit) { viewModel.loadStatus() }` di `KasShiftScreen.kt` agar status laci dimuat saat layar dibuka.
2. **Harga Online `CartItem` & Multi-Select Opsi `tambahan`:**
   - Menambahkan `jenisPesanan` pada `CartItem` (`Models.kt`) sehingga `hargaSatuanItem` memakai `produk.hargaUntuk(jenisPesanan)`, dan memperbarui `PosViewModel.setJenisPesanan()` serta `addToCart()` / `muatDrafKeKeranjang()`.
   - Mengubah `ProductDetailBottomSheet` (`PosScreen.kt`) menjadi `mutableStateMapOf<Int, List<OpsiDto>>()` sehingga grup tipe `tambahan` mendukung multi-select dan harga tombol `Tambah` selalu reaktif terhadap perubahan opsi.
3. **`PaymentScreen`, Antrean Offline, `HistoryScreen` & Draf Yatim:**
   - Menghapus `"Offline"` dari `PLATFORM_ONLINE_OPTIONS` (`PaymentScreen.kt`) sehingga defaultnya `"GoFood"`, dan menonaktifkan tombol Bayar saat `!isUangCukup`.
   - Mengubah `PenyimpananLokal.tambahAntrean()` mengembalikan `Boolean` (menolak item ke-51 saat penuh 50 item).
   - Meneruskan `diskon` & `diskonAlasan` ke `PosViewModel.antrekanPesanan()` dari `PaymentScreen.kt`.
   - Memperbaiki `PosViewModel.kirimAntrean()` agar menaikkan `percobaan` dan menyimpan `pesanError` untuk **semua** item yang `!it.sukses`.
   - Membersihkan `_currentStruk` & `_currentStrukItems` di awal `PosViewModel.loadStruk()` untuk mencegah stale struk di `HistoryScreen`, serta mempertahankan `pesananId` di `_draftOrder` pada `muatDrafKeKeranjang()`.
4. **Bug UI Operasional:**
   - `KasShiftScreen.kt`: tombol *"Muat Ulang Data"* memanggil `viewModel.loadStatus()`; validasi `modalAwal` menolak input invalid dengan pesan error lewat `KasShiftViewModel.setPesan()`.
   - `WidgetMemberPromo.kt`: menampilkan nilai promo dengan `%` untuk `promo.tipe == "persen"`.

---

## 2. Hasil Verifikasi & Testing
- **`.\gradlew.bat testDebugUnitTest --no-daemon`:** **BUILD SUCCESSFUL** (seluruh 77 unit test lulus, termasuk 5 test baru di `PosViewModelBatch2Test.kt` dengan `RepositoryPalsu` tanpa panggilan HTTP nyata).

---

## 3. Catatan Prinsip Ponytail & Backlog Berikutnya
- Tidak menambah dependensi baru; memakai `RepositoryPalsu` eksisting, `StateFlow` yang sudah ada, dan perubahan lokal yang terukur.
- **Backlog:** Prioritas 1 item 1–3 (`Api\PesananController::batalkan()`, `Web\KasShiftController::data()`, `sp_proses_transfer`) dan Prioritas 2/3 tetap tercatat di `.agents/logs/2026-12-15-2040-audit-awal-codebase.md` untuk batch berikutnya.
