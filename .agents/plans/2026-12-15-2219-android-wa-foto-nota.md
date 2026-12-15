# Plan — Kirim Nota Foto (PNG) atau Teks ke WhatsApp

- **Spec:** `.agents/specs/2026-12-15-2219-android-wa-foto-nota.md`
- **Slug:** `2026-12-15-2219-android-wa-foto-nota`

---

## Checklist Implementasi

- [x] **Langkah 1 — Konfigurasi `FileProvider` & `file_paths.xml`**
  - Tambah `app/src/main/res/xml/file_paths.xml`.
  - Daftarkan `<provider android:name="androidx.core.content.FileProvider" ...>` di `AndroidManifest.xml`.

- [x] **Langkah 2 — Buat `StrukShareHelper.kt` & `DialogPilihFormatWA`**
  - Implementasi `renderStrukBitmap`, `simpanStrukPng`, `bagikanStrukFoto`, `bagikanStrukTeks`, dan `@Composable fun DialogPilihFormatWA`.

- [x] **Langkah 3 — Terapkan di `SuccessScreen.kt` & `HistoryScreen.kt`**
  - Hapus duplikasi `bagikanStrukWA` di kedua screen dan tampilkan `DialogPilihFormatWA`.

- [x] **Langkah 4 — Unit Test & Verifikasi (`gradlew testDebugUnitTest`) + Handoff Log**
  - Tambah `StrukShareHelperTest.kt` (Robolectric) dan jalankan `.\gradlew.bat testDebugUnitTest --no-daemon`.
  - Tulis Handoff Log di `.agents/logs/2026-12-15-2219-android-wa-foto-nota.md`.
