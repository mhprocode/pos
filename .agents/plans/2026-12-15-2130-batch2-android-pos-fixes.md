# Plan Batch 2 — Perbaikan Bug Transaksi Inti & UI Android POS

- **Spec:** `.agents/specs/2026-12-15-2130-batch2-android-pos-fixes.md`
- **Slug:** `2026-12-15-2130-batch2-android-pos-fixes`

---

## Checklist Implementasi

- [x] **Langkah 1 — Perbaiki Startup 401 Storm & Reset State Logout**
  - Hapus auto-fetch `init {}` tanpa cek login pada `PosViewModel`, `AbsensiViewModel`, `KasShiftViewModel` (atau guard dengan `repository.isLoggedIn()`).
  - Tambah fungsi `resetState()` di `PosViewModel`, `AbsensiViewModel`, `KasShiftViewModel` dan panggil saat `onLogout` di `NavGraph.kt` / `HomeScreen.kt`.
  - *Verifikasi:* Unit test ViewModel memverifikasi state bersih setelah `resetState()`.

- [x] **Langkah 2 — Perbaiki Harga Online `CartItem` & Multi-Select Opsi `tambahan`**
  - Tambah properti/parameter `jenisPesanan` (atau `hargaUntuk`) di `CartItem` (`Models.kt`) + perbarui `PosViewModel` saat `addToCart` / `setJenisPesanan`.
  - Perbaiki `ProductDetailBottomSheet` di `PosScreen.kt` agar grup `tambahan` mendukung multi-select dan `remember` memakai key isi pilihan (`selectedOpsi`).
  - *Verifikasi:* Unit test `CartItem` & `PosViewModel` untuk harga `online` vs `bungkus`.

- [x] **Langkah 3 — Perbaiki `PaymentScreen`, Antrean Offline, `HistoryScreen` & `muatDrafKeKeranjang`**
  - Perbaiki default `platformOnline` (`"GoFood"`) dan validasi/disable tombol Bayar berdasarkan `isUangCukup` di `PaymentScreen.kt`.
  - Perbaiki `PenyimpananLokal.tambahAntrean()` mengembalikan `Boolean` (`false` jika `>= MAKS_ANTREAN`), serta `PosViewModel.antrekanPesanan()` meneruskan `diskon`/`diskonAlasan` dan `kirimAntrean()` memperbaiki retry counter semua item gagal.
  - Perbaiki `PosViewModel.loadStruk()` (clear `_currentStruk` dulu) & `muatDrafKeKeranjang()` (pertahankan `pesananId` di `_draftOrder`).
  - *Verifikasi:* Unit test `PenyimpananLokal` / `PosViewModel` antrean penuh, diskon offline, retry counter.

- [x] **Langkah 4 — Perbaiki `KasShiftScreen` & `WidgetMemberPromo`**
  - `KasShiftScreen.kt`: tombol `"Muat Ulang Data"` panggil `viewModel.loadStatus()`, validasi `modalAwal` tidak diam-diam mengirim `0L`.
  - `WidgetMemberPromo.kt`: format promo `"persen"` dengan `%` dan `"nominal"` dengan `formatRupiah`.
  - *Verifikasi:* Compile & unit test.

- [x] **Langkah 5 — Tambah Unit Test Android, Jalankan `gradlew testDebugUnitTest`, Audit Diff & Handoff Log**
  - Tambah `PosViewModelTest.kt` (pakai `RepositoryPalsu`).
  - Jalankan `.\gradlew testDebugUnitTest` di `d:\developer\android\kebab\android`.
  - Audit `git diff` dan tulis `.agents/logs/2026-12-15-2130-batch2-android-pos-fixes.md`.
